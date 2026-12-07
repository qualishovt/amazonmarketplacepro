<?php
/**
 * Amazon Marketplace Pro
 *
 * NOTICE OF LICENCE
 *
 * This software is commercial and licensed, not sold. The licence is
 * bundled with this package in the file LICENSE.txt. Redistribution,
 * resale and publication of the source are prohibited.
 *
 *  @author    IntelliPresta
 *  @copyright 2026 IntelliPresta
 *  @license   Proprietary. See LICENSE.txt - redistribution prohibited.
 */

/*
 * Two-way product reconciliation between PrestaShop and Amazon.
 *
 * Links products by SKU (PrestaShop `reference` == Amazon `SellerSKU`),
 * snapshots both sides into amazonmarketplacepro_product, and computes a
 * `sync_direction` per row (ps_only / amazon_only / conflict / in_sync).
 *
 * Now captures full product data: description, bullet points, brand, images,
 * category mapping, EAN, manufacturer. Pushes complete listings (not just
 * offer-only) when a category mapping exists.
 *
 * Multistore: every staged row belongs to one shop. Syncs, pushes and
 * deletions work on the shop the request acts for (AmzproShop::actingId()),
 * read that shop's catalogue (product_shop, product_attribute_shop,
 * image_shop, its stock and its URL), and resolve category mappings,
 * profiles and product overrides as the shop's own row over the shared one.
 *
 * PHP 5.6+ compatible (no scalar type hints, no ?? operator, no enums).
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/AmazonI18n.php';
require_once dirname(__FILE__) . '/AmzproShop.php';

class AmazonProductSync
{
    /** Native content language (ISO 639-1) per marketplace, for auto mode. */
    private static $marketplaceLanguages = [
        'ATVPDKIKX0DER' => 'en', // US
        'A2EUQ1WTGCTBG2' => 'en', // Canada
        'A1AM78C64UM0Y8' => 'es', // Mexico
        'A2Q3Y263D00KMC' => 'pt', // Brazil
        'A1F83G8C2ARO7P' => 'en', // UK
        'A1PA6795UKMFR9' => 'de', // Germany
        'A13V1IB3VIYZZH' => 'fr', // France
        'APJ6JRA9NG5V4' => 'it', // Italy
        'A1RKKUPIHCS9HS' => 'es', // Spain
        'A1805IZSGTT6HS' => 'nl', // Netherlands
        'A1C3SOZRARQ6R3' => 'pl', // Poland
        'A2NODRKZP88ZB9' => 'sv', // Sweden
        'AMEN7PMS3EDWL' => 'fr', // Belgium
        'A28R8C7NBKEWEA' => 'en', // Ireland
        'ARBP9OOSHTCHU' => 'ar', // Egypt
        'AE08WJ6YKNBMC' => 'en', // South Africa
        'A33AVAJ2PDY3EV' => 'tr', // Turkey
        'A21TJRUUN4KGV' => 'en', // India
        'A2VIGQ35RCS4UG' => 'en', // UAE
        'A17E79C6D8DWNP' => 'en', // Saudi Arabia
        'A19VAU5U5O7RUS' => 'en', // Singapore
        'A39IBJ37TRP1C6' => 'en', // Australia
        'A1VC38T7YXB528' => 'ja', // Japan
    ];

    /** Cap how many products we scan per run, to stay responsive. */
    public static $MAX_PRODUCTS = 2000;

    /** @var AmazonSpApiClient */
    private $client;
    private $marketplaceId;
    private $sellerId;
    /** @var array|null This marketplace's Multi-Account row, once read */
    private $mpConfig;
    /** @var array|null|false Amazon's offer options; false = not asked yet */
    private $offerOptions = false;
    /** @var bool The template list was already read again in this run */
    private $templatesRefreshed = false;
    private $lastError;
    private $notices = [];
    private $useMock = false;
    /** Whether the last catalogue scan read the whole catalogue, not a delta window. */
    private $lastScanWasFull = true;

    public function __construct(AmazonSpApiClient $client, $marketplaceId, $sellerId = '')
    {
        $this->client = $client;
        $this->marketplaceId = $marketplaceId;
        $this->sellerId = trim((string) $sellerId);
    }

    /**
     * Enable the dev mock: Amazon read/list/reconcile/push paths use labeled
     * SAMPLE data instead of (or in addition to) live API calls.
     */
    public function setMock($enabled)
    {
        $this->useMock = (bool) $enabled;
    }

    public function getLastError()
    {
        return $this->lastError;
    }

    /**
     * @return array Human-readable notices about the run (e.g. skipped Amazon side).
     */
    public function getNotices()
    {
        return $this->notices;
    }

    /**
     * The shop this sync works for. Actions are refused in "All shops" by the
     * callers; should one run anyway it works on the default shop, which is
     * also the shop whose connection the client was built with.
     *
     * @return int
     */
    private function shopId()
    {
        return AmzproShop::actingId();
    }

    /**
     * Which marketplace's comparison rows this sync works on: '' for the
     * shop's main marketplace (Settings), the marketplace id for one added
     * under Multi-Account. Each marketplace keeps its own rows, so a product
     * live on one is still sent to the others.
     *
     * @return string
     */
    private function marketplaceKey()
    {
        $main = (string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $this->shopId());

        return ($this->marketplaceId === '' || $this->marketplaceId === $main) ? '' : (string) $this->marketplaceId;
    }

    /**
     * SQL condition limiting staged rows to this sync's marketplace.
     *
     * @param string $alias table alias, '' for none
     *
     * @return string
     */
    private function marketplaceWhere($alias = '')
    {
        $column = ($alias !== '' ? '`' . bqSQL($alias) . '`.' : '') . '`marketplace_id`';

        return ' AND ' . $column . ' = \'' . pSQL($this->marketplaceKey()) . '\'';
    }

    /**
     * Join condition for a shared table keyed per shop: the row of the staged
     * row's shop when it has one, else the row for all shops.
     *
     * @param string $table table name without prefix
     * @param string $alias alias used in the outer query
     * @param array $match column => SQL expression identifying the row
     * @param string $shopExpr SQL expression of the shop id (e.g. p.`id_shop`)
     *
     * @return string
     */
    private static function preferShopJoin($table, $alias, array $match, $shopExpr)
    {
        $outer = [];
        $inner = [];
        foreach ($match as $column => $expr) {
            $outer[] = '`' . bqSQL($alias) . '`.`' . bqSQL($column) . '` = ' . $expr;
            $inner[] = 'x.`' . bqSQL($column) . '` = ' . $expr;
        }
        $inner[] = 'x.`id_shop` IN (0, ' . $shopExpr . ')';

        return implode(' AND ', $outer)
            . ' AND `' . bqSQL($alias) . '`.`id_shop` = (SELECT MAX(x.`id_shop`) FROM `'
            . _DB_PREFIX_ . bqSQL($table) . '` x WHERE ' . implode(' AND ', $inner) . ')';
    }

    /**
     * The joins every push/feed query shares: category mapping, listing
     * profile and per-product overrides, each resolved for the row's shop.
     *
     * @param string $p alias of the staged product table
     *
     * @return string
     */
    /**
     * The per-product sync switch, on its own, for queries that only need to
     * know whether a row may be sent. Same `ov` alias as listingJoins().
     *
     * @param string $p alias of the staged product table
     */
    private function syncSwitchJoin($p)
    {
        return ' LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_product_setting` ov
                 ON (' . self::preferShopJoin(
            'amazonmarketplacepro_product_setting', 'ov',
            ['id_product' => '`' . bqSQL($p) . '`.`id_product`'],
            '`' . bqSQL($p) . '`.`id_shop`'
        ) . ')';
    }

    /** A product switched off on its own settings is never pushed. */
    private function syncSwitchWhere()
    {
        return ' AND (ov.`sync` IS NULL OR ov.`sync` = 1)';
    }

    /**
     * Which pending rows can be sent at all. A product not on Amazon, with no
     * ASIN to offer on and no product type to create it with, cannot be
     * listed: Amazon would only reject it, on every run (1.6.29). On a
     * marketplace added under Multi-Account, the ASIN the product has on the
     * main marketplace counts too: adaptRowsForMarketplace() fills it in
     * after the query. Needs the joins of listingJoins('p') (1.6.31).
     */
    private function sendableWhere()
    {
        $hasAsin = 'p.`amazon_asin` <> \'\' OR IFNULL(ov.`asin`, \'\') <> \'\'
            OR IFNULL(ov.`combination_settings`, \'\') LIKE \'%"asin"%\'';
        if ($this->marketplaceKey() !== '') {
            $hasAsin .= ' OR EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` mp
                WHERE mp.`id_shop` = p.`id_shop` AND mp.`marketplace_id` = \'\'
                  AND mp.`seller_sku` = p.`seller_sku` AND mp.`amazon_asin` <> \'\')';
        }
        $where = ' AND (p.`amazon_exists` = 1 OR p.`is_parent` = 1 OR ' . $hasAsin . '
            OR IFNULL(cm.`amazon_product_type`, \'\') <> \'\' OR pr.`id_amazonmarketplacepro_profile` IS NOT NULL)';
        if ((bool) AmzproShop::get('AMZPRO_ONLY_WITH_ASIN', $this->shopId())) {
            $where .= ' AND (p.`is_parent` = 1 OR ' . $hasAsin . ')';
        }
        if ($this->marketplaceKey() !== '') {
            // The product's own choice for this marketplace; without one, new
            // offers are added for every product or only for chosen ones.
            $like = 'IFNULL(ov.`marketplace_settings`, \'\') LIKE \'%"' . pSQL($this->marketplaceId) . '":{"send":';
            $where .= ' AND NOT (' . $like . '0%\')';
            $config = $this->marketplaceConfig();
            if (!empty($config['new_offers_chosen'])) {
                $where .= ' AND (p.`amazon_exists` = 1 OR ' . $like . '1%\')';
            }
        }

        return $where;
    }

    /** This marketplace's row under Multi-Account; empty for the main one. */
    private function marketplaceConfig()
    {
        if ($this->mpConfig === null) {
            $this->mpConfig = [];
            if ($this->marketplaceKey() !== '') {
                require_once dirname(__FILE__) . '/AmazonMultiMarketplace.php';
                $row = (new AmazonMultiMarketplace())->getMarketplaceConfig($this->marketplaceId, $this->shopId());
                $this->mpConfig = is_array($row) ? $row : [];
            }
        }

        return $this->mpConfig;
    }

    /**
     * What Amazon accepts in this seller's offers here (shipping templates,
     * GPSR fields), or null when it did not answer.
     */
    private function offerOptions($forceRefresh = false)
    {
        if ($this->offerOptions === false || $forceRefresh) {
            $this->offerOptions = null;
            if (!$this->useMock) {
                require_once dirname(__FILE__) . '/AmazonProductTypeDefinitions.php';
                $definitions = new AmazonProductTypeDefinitions($this->client, $this->marketplaceId);
                $this->offerOptions = $definitions->offerOptions($forceRefresh, $this->sellerId);
            }
        }

        return $this->offerOptions;
    }

    /**
     * The id Amazon uses for a shipping template given by name or id.
     *
     * @return string|null null when Amazon's list is known and has no such template
     */
    private function shippingTemplateId($template)
    {
        for ($i = 0; $i < 2; ++$i) {
            // A template created today is missing from the kept list: ask once more.
            $options = $this->offerOptions($i === 1 && !$this->templatesRefreshed);
            if ($i === 1) {
                $this->templatesRefreshed = true;
            }
            if (!$options || empty($options['templates'])) {
                return $template;
            }
            foreach ($options['templates'] as $id => $name) {
                if ((string) $id === $template || Tools::strtolower(trim($name)) === Tools::strtolower($template)) {
                    return (string) $id;
                }
            }
        }

        return null;
    }

    /**
     * Last step of every body that creates an offer: the shipping template by
     * its id, and on an added marketplace that marketplace's own template.
     */
    private function applyShippingTemplate($attributes, $r)
    {
        $value = isset($attributes['merchant_shipping_group'][0]['value'])
            ? trim((string) $attributes['merchant_shipping_group'][0]['value']) : '';
        $own = '';
        if ($this->marketplaceKey() !== '') {
            $setting = AmazonProductOverride::marketplaceSetting(
                ['marketplace_settings' => isset($r['ov_marketplace_settings']) ? $r['ov_marketplace_settings'] : ''],
                $this->marketplaceId
            );
            $config = $this->marketplaceConfig();
            $own = $setting['template'] !== '' ? $setting['template']
                : (isset($config['shipping_template']) ? trim((string) $config['shipping_template']) : '');
        }
        unset($attributes['merchant_shipping_group']);
        $template = $own !== '' ? $own : $value;
        if ($template === '') {
            return $attributes;
        }
        $id = $this->shippingTemplateId($template);
        if ($id === null) {
            // The main marketplace's template does not exist here: Amazon's
            // default applies. A template chosen for this marketplace is sent
            // as it is, so that Amazon names the mistake.
            if ($this->marketplaceKey() !== '' && $own === '') {
                return $attributes;
            }
            $id = $template;
        }
        $attributes['merchant_shipping_group'] = [['value' => $id, 'marketplace_id' => $this->marketplaceId]];

        return $attributes;
    }

    /**
     * GPSR: the manufacturer's e-mail as registered in Seller Central, and the
     * merchant's statement that the product needs no safety information.
     *
     * @param array|null $allowed attribute names Amazon accepts; null = all
     */
    private function gpsrAttributes($r, $allowed = null)
    {
        $idProduct = isset($r['id_product']) ? (int) $r['id_product'] : 0;
        $email = !empty($r['ov_gpsr_contact']) ? trim((string) $r['ov_gpsr_contact'])
            : AmazonListingSettings::resolveGpsrContact($idProduct);
        $out = [];
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $out['gpsr_manufacturer_reference'] = [[
                'gpsr_manufacturer_email_address' => $email,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }
        if (!empty($r['ov_gpsr_safe'])) {
            $out['gpsr_safety_attestation'] = [['value' => true, 'marketplace_id' => $this->marketplaceId]];
        }
        // The EU responsible person, by the e-mail of its record in Seller Central.
        $responsible = trim((string) AmzproShop::get('AMZPRO_GPSR_RESPONSIBLE', $this->shopId()));
        if ($responsible !== '' && filter_var($responsible, FILTER_VALIDATE_EMAIL)) {
            $out['dsa_responsible_party_address'] = [['value' => $responsible, 'marketplace_id' => $this->marketplaceId]];
        }

        return $allowed === null ? $out : array_intersect_key($out, array_flip($allowed));
    }

    private function listingJoins($p)
    {
        $shopExpr = '`' . bqSQL($p) . '`.`id_shop`';
        $category = '`' . bqSQL($p) . '`.`ps_id_category_default`';
        // Mappings and profiles are set up for the main marketplace; product
        // types are the same on every Amazon marketplace, so the others use
        // those too (adaptRowsForMarketplace() drops the browse nodes).
        $mappingMarketplace = ($this->marketplaceKey() === '')
            ? $this->marketplaceId
            : (string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $this->shopId());
        $marketplace = '\'' . pSQL($mappingMarketplace) . '\'';

        return ' LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_category_map` cm
                 ON (' . self::preferShopJoin(
            'amazonmarketplacepro_category_map', 'cm',
            ['id_category' => $category, 'marketplace_id' => $marketplace],
            $shopExpr
        ) . ')
             LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_profile_category` pc
                 ON (' . self::preferShopJoin(
            'amazonmarketplacepro_profile_category', 'pc',
            ['id_category' => $category, 'marketplace_id' => $marketplace],
            $shopExpr
        ) . ')
             LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_product_setting` ov
                 ON (' . self::preferShopJoin(
            'amazonmarketplacepro_product_setting', 'ov',
            ['id_product' => '`' . bqSQL($p) . '`.`id_product`'],
            $shopExpr
        ) . ')
             LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_profile` pr
                 ON (pr.`id_amazonmarketplacepro_profile` = IF(IFNULL(ov.`id_profile`, 0) > 0, ov.`id_profile`, pc.`id_profile`)
                     AND pr.`active` = 1 AND pr.`marketplace_id` = ' . $marketplace . '
                     AND pr.`id_shop` IN (0, ' . $shopExpr . '))';
    }

    /**
     * Rows read for a marketplace added under Multi-Account: an ASIN found on
     * the main marketplace is suggested here too (Amazon's catalogue is
     * shared, so the page is the same), and the main marketplace's browse
     * nodes are dropped, since node ids differ per marketplace.
     *
     * @param array $rows push/feed rows
     *
     * @return array
     */
    private function adaptRowsForMarketplace(array $rows)
    {
        if ($this->marketplaceKey() === '' || empty($rows)) {
            return $rows;
        }

        $missing = [];
        foreach ($rows as $r) {
            if ((string) $r['amazon_asin'] === '') {
                $missing[] = '\'' . pSQL($r['seller_sku']) . '\'';
            }
        }
        $mainAsins = [];
        if ($missing) {
            $found = Db::getInstance()->executeS(
                'SELECT `seller_sku`, `amazon_asin` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                 WHERE `id_shop` = ' . (int) $this->shopId() . ' AND `marketplace_id` = \'\'
                   AND `amazon_asin` <> \'\' AND `seller_sku` IN (' . implode(',', $missing) . ')'
            );
            foreach ((array) $found as $f) {
                $mainAsins[$f['seller_sku']] = $f['amazon_asin'];
            }
        }

        $main = (string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $this->shopId());
        foreach ($rows as $i => $r) {
            if ((string) $r['amazon_asin'] === '' && isset($mainAsins[$r['seller_sku']])) {
                $rows[$i]['amazon_asin'] = $mainAsins[$r['seller_sku']];
            }
            $rows[$i]['amazon_browse_node'] = '';
            $rows[$i]['profile_browse_nodes'] = '';
            $rows[$i]['ov_browse_node'] = '';
            // Raw attributes name the main marketplace they were written for.
            foreach (['attributes_json', 'profile_raw_attributes_json'] as $field) {
                if (!empty($r[$field]) && $main !== '') {
                    $rows[$i][$field] = str_replace($main, $this->marketplaceId, $r[$field]);
                }
            }
        }

        return $rows;
    }

    public function ensureTables()
    {
        $engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';

        // Profile / override tables are joined by the push/feed queries below.
        require_once dirname(__FILE__) . '/AmazonProfile.php';
        require_once dirname(__FILE__) . '/AmazonProductOverride.php';
        AmazonProfile::ensureTables();
        AmazonProductOverride::ensureTable();

        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` (
            `id_amazonmarketplacepro_product` INT(11) NOT NULL AUTO_INCREMENT,
            `seller_sku` VARCHAR(255) NOT NULL,
            `id_product` INT(11) NOT NULL DEFAULT 0,
            `id_product_attribute` INT(11) NOT NULL DEFAULT 0,
            `ps_exists` TINYINT(1) NOT NULL DEFAULT 0,
            `ps_name` VARCHAR(255) NOT NULL DEFAULT \'\',
            `ps_price` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `ps_quantity` INT(11) NOT NULL DEFAULT 0,
            `ps_description` TEXT NULL,
            `ps_description_short` TEXT NULL,
            `ps_manufacturer` VARCHAR(128) NOT NULL DEFAULT \'\',
            `ps_ean13` VARCHAR(16) NOT NULL DEFAULT \'\',
            `ps_id_category_default` INT(11) NOT NULL DEFAULT 0,
            `ps_images` TEXT NULL,
            `amazon_exists` TINYINT(1) NOT NULL DEFAULT 0,
            `amazon_asin` VARCHAR(32) NOT NULL DEFAULT \'\',
            `amazon_title` VARCHAR(512) NOT NULL DEFAULT \'\',
            `amazon_price` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `amazon_quantity` INT(11) NOT NULL DEFAULT 0,
            `amazon_status` VARCHAR(64) NOT NULL DEFAULT \'\',
            `amazon_description` TEXT NULL,
            `amazon_bullet_points` TEXT NULL,
            `amazon_brand` VARCHAR(128) NOT NULL DEFAULT \'\',
            `amazon_images` TEXT NULL,
            `amazon_product_type` VARCHAR(128) NOT NULL DEFAULT \'\',
            `amazon_browse_node` VARCHAR(32) NOT NULL DEFAULT \'\',
            `sync_direction` VARCHAR(32) NOT NULL DEFAULT \'\',
            `parent_sku` VARCHAR(255) NOT NULL DEFAULT \'\',
            `is_parent` TINYINT(1) NOT NULL DEFAULT 0,
            `variation_theme` VARCHAR(64) NOT NULL DEFAULT \'\',
            `variation_attributes` TEXT NULL,
            `raw_amazon_json` LONGTEXT NULL,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            `id_shop` INT(11) UNSIGNED NOT NULL DEFAULT 0,
            `marketplace_id` VARCHAR(32) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`id_amazonmarketplacepro_product`),
            UNIQUE KEY `seller_sku` (`id_shop`, `marketplace_id`, `seller_sku`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        Db::getInstance()->execute($sql);
        AmzproShop::ensureTableShop('amazonmarketplacepro_product');

        // Older installs: add the variation-family columns if they're missing.
        $cols = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` LIKE \'parent_sku\''
        );
        if (empty($cols)) {
            Db::getInstance()->execute(
                'ALTER TABLE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                 ADD COLUMN `parent_sku` VARCHAR(255) NOT NULL DEFAULT \'\',
                 ADD COLUMN `is_parent` TINYINT(1) NOT NULL DEFAULT 0,
                 ADD COLUMN `variation_theme` VARCHAR(64) NOT NULL DEFAULT \'\',
                 ADD COLUMN `variation_attributes` TEXT NULL,
                 ADD KEY `parent_sku` (`parent_sku`)'
            );
        }

        // The condition, availability and sale-price columns the PrestaShop
        // side writes; without them every staging insert fails.
        $this->ensureStagedColumns();
    }

    /**
     * Direction 1 — PrestaShop → Amazon: snapshot the PS catalog into staging.
     * Now captures full product data: description, images, manufacturer, EAN, category.
     *
     * @return array Summary counts (also includes 'ps_scanned')
     */
    /**
     * Columns added to the staged product table after 1.0: condition and
     * availability date feed the condition mapping and preorder features.
     */
    private function ensureStagedColumns()
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $existing = [];
        $rows = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`'
        );
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $existing[$r['Field']] = true;
            }
        }
        $columns = [
            'ps_condition' => 'VARCHAR(32) NOT NULL DEFAULT \'\'',
            'ps_available_date' => 'DATE NULL',
            'ps_list_price' => 'DECIMAL(20,6) NOT NULL DEFAULT 0',
            'sale_price' => 'DECIMAL(20,6) NOT NULL DEFAULT 0',
            'sale_from' => 'DATE NULL',
            'sale_to' => 'DATE NULL',
        ];
        foreach ($columns as $name => $definition) {
            if (!isset($existing[$name])) {
                Db::getInstance()->execute(
                    'ALTER TABLE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                     ADD `' . bqSQL($name) . '` ' . $definition
                );
            }
        }
    }

    public function syncPrestashopSide()
    {
        $this->ensureTables();
        $this->notices = [];

        $now = date('Y-m-d H:i:s');

        $psRows = $this->collectPrestashopProducts();

        // Amazon's price means "VAT included": with "Prices sent to Amazon:
        // tax included" the product's tax rate is added (priceTaxFactor()).
        // The main marketplace gets the shop's currency as it always has; a
        // marketplace added under Multi-Account gets the same prices,
        // converted at PrestaShop's own rate when it sells in another
        // currency. Without that currency in the shop nothing is staged,
        // rather than listing every product at a number in the wrong currency.
        $rate = $this->marketplaceCurrencyRate();
        $exempt = [];
        if ($rate === null) {
            $this->notices[] = sprintf(
                AmazonI18n::get()->l('Prices for this marketplace are converted from %1$s to %2$s, and PrestaShop needs both currencies for that. Add the missing one under International > Localization > Currencies, then sync again.', 'amazonproductsync'),
                AmazonSpApiClient::currencyForMarketplace((string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $this->shopId())),
                AmazonSpApiClient::currencyForMarketplace($this->marketplaceId)
            );
            $psRows = [];
        } else {
            $overrides = AmazonProductOverride::all();
            foreach ($psRows as $i => $row) {
                $idProduct = isset($row['id_product']) ? (int) $row['id_product'] : 0;
                $idPa = isset($row['id_product_attribute']) ? (int) $row['id_product_attribute'] : 0;
                $ov = AmazonProductOverride::forCombination(isset($overrides[$idProduct]) ? $overrides[$idProduct] : null, $idPa);
                // Own-brand product under GTIN exemption: its EAN is the
                // manufacturer's, so it is neither sent nor used to match.
                if (!empty($ov['gtin_exempt'])) {
                    $psRows[$i]['ean13'] = '';
                    $exempt[] = '(`id_product` = ' . $idProduct . ' AND `id_product_attribute` = ' . $idPa . ')';
                }
                $tax = $this->priceTaxFactor($idProduct);
                foreach (['price', 'list_price', 'sale_price'] as $field) {
                    // A fixed Amazon price is sent as entered: no tax added.
                    $fixed = ($field === 'price' && $ov && (float) $ov['override_price'] > 0);
                    $factor = $rate * ($fixed ? 1.0 : $tax);
                    // Rounded here, once, after VAT: a net price of 16.764706
                    // is 19.95 with 19 %, but 19.94 if the net is rounded first.
                    if (isset($row[$field]) && (float) $row[$field] > 0) {
                        $psRows[$i][$field] = AmazonListingSettings::applyRounding((float) $row[$field] * $factor);
                    }
                }
                // The product's own price on an added marketplace: in that
                // marketplace's currency, sent as entered (1.6.32).
                if ($this->marketplaceKey() !== '') {
                    $own = AmazonProductOverride::marketplaceSetting(
                        isset($overrides[$idProduct]) ? $overrides[$idProduct] : null, $this->marketplaceId
                    );
                    if ($own['price'] > 0 && isset($row['price'])) {
                        $psRows[$i]['price'] = $own['price'];
                        $psRows[$i]['list_price'] = 0;
                        $psRows[$i]['sale_price'] = 0;
                    }
                }
            }
        }

        // An ASIN found earlier by EAN would attach the offer to the
        // manufacturer's product page.
        if ($exempt) {
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` SET `amazon_asin` = \'\'
                 WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere() . '
                   AND `amazon_exists` = 0 AND (' . implode(' OR ', $exempt) . ')'
            );
        }

        // A full scan is the whole truth about what this shop exports, so a
        // staged row it does not collect must stop counting as pending —
        // otherwise a product deleted, disabled or switched off after an
        // earlier scan would still be pushed. Clearing the flag first and
        // letting the upserts set it again marks exactly the rows this pass
        // collected, whatever the clock does. A delta scan only looks at
        // recent changes, so it may not judge the rest.
        $reconcile = ($this->lastScanWasFull && !empty($psRows));
        $presentBefore = 0;
        if ($reconcile) {
            $presentBefore = $this->countPresent();
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                 SET `ps_exists` = 0
                 WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere() . ' AND `ps_exists` = 1'
            );
        }

        foreach ($psRows as $row) {
            $this->upsertPsSide($row, $now);
        }

        if (empty($psRows) && $rate !== null) {
            $this->notices[] = AmazonI18n::get()->l('No PrestaShop products with a reference (SKU) were found.', 'amazonproductsync');
        }

        $dropped = 0;
        if ($reconcile) {
            $dropped = max(0, $presentBefore - $this->countPresent());
            // A row that exists on neither side is noise in the comparison.
            Db::getInstance()->execute(
                'DELETE FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                 WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere() . '
                   AND `ps_exists` = 0 AND `amazon_exists` = 0'
            );
        }

        $this->recomputeDirections();

        $summary = $this->buildSummary(0, 0);
        $summary['ps_scanned'] = count($psRows);
        $summary['ps_dropped'] = $dropped;
        if ($dropped > 0) {
            $this->notices[] = sprintf(
                AmazonI18n::get()->l('%d row(s) are no longer exported (product deleted, disabled, filtered out or switched off) and will not be pushed.', 'amazonproductsync'),
                $dropped
            );
        }

        return $summary;
    }

    /**
     * 1 + the product's tax rate when the shop sends prices tax included
     * ("Prices sent to Amazon"), else 1. The rate is PrestaShop's for the
     * shop's own country.
     *
     * @param int $idProduct
     *
     * @return float
     */
    private function priceTaxFactor($idProduct)
    {
        static $rates = [];
        if ((string) AmzproShop::get('AMZPRO_PRICE_TAX', $this->shopId()) !== 'incl' || (int) $idProduct <= 0) {
            return 1.0;
        }
        $key = $this->shopId() . '-' . (int) $idProduct;
        if (!isset($rates[$key])) {
            $rates[$key] = (float) Tax::getProductTaxRate((int) $idProduct, null, AmzproShop::context());
        }

        return 1.0 + $rates[$key] / 100;
    }

    /**
     * Send one product's current price and quantity to the listing it already
     * has on this marketplace - the real-time update after a stock or product
     * change. Uses the same price and stock rules as the scan, and only a
     * partial update (price and quantity), so nothing else on the listing
     * changes. A product the comparison does not show live on Amazon, or that
     * is switched off, is left alone: there is nothing to update.
     *
     * @param int $idProduct
     * @param array $sent signatures already sent in this request, so a save
     *                    that fires several hooks sends each change once
     *
     * @return array|null sku, price, quantity and Amazon's status; null when
     *                    nothing was sent
     */
    public function pushOfferForProduct($idProduct, array &$sent)
    {
        require_once dirname(__FILE__) . '/AmazonListingSettings.php';
        $this->ensureTables();
        $idProduct = (int) $idProduct;
        $idShop = (int) $this->shopId();
        if ($this->sellerId === '' || !AmazonListingSettings::isSyncEnabled($idProduct)) {
            return null;
        }

        $product = Db::getInstance()->getRow(
            'SELECT p.`id_product`, p.`reference`, p.`ean13`, p.`supplier_reference`, ps.`price`
             FROM `' . _DB_PREFIX_ . 'product` p
             INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                 ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ')
             WHERE p.`id_product` = ' . $idProduct
        );
        if (!$product) {
            return null;
        }
        $overrides = AmazonProductOverride::all();
        $sku = (string) AmazonProductOverride::effectiveSku($idProduct, AmazonListingSettings::buildSku($product), $overrides);
        if ($sku === '') {
            return null;
        }
        $row = Db::getInstance()->getRow(
            'SELECT `amazon_product_type` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE `id_shop` = ' . $idShop . $this->marketplaceWhere() . '
               AND `seller_sku` = \'' . pSQL($sku) . '\' AND `amazon_exists` = 1 AND `is_parent` = 0'
        );
        if (!$row) {
            return null;
        }

        $rate = $this->marketplaceCurrencyRate();
        if ($rate === null) {
            return null;
        }
        $fixed = isset($overrides[$idProduct]) && (float) $overrides[$idProduct]['override_price'] > 0;
        $price = $this->effectivePrice((float) $product['price'], $idProduct, 0, $overrides);
        $factor = $rate * ($fixed ? 1.0 : $this->priceTaxFactor($idProduct));
        $price = AmazonListingSettings::applyRounding($price * $factor);
        $managed = $this->repricedPrices();
        if (isset($managed[$sku])) {
            $price = $managed[$sku];
        }
        $quantity = $this->effectiveStock($this->getQuantity($idProduct, 0, $idShop), $idProduct, $overrides);

        $signature = $this->marketplaceId . '|' . $sku . '|' . $price . '|' . $quantity;
        if (isset($sent[$signature])) {
            return null;
        }
        $sent[$signature] = true;

        $ov = isset($overrides[$idProduct]) ? $overrides[$idProduct] : null;
        $staged = [
            'ps_price' => $price,
            'ps_quantity' => $quantity,
            'amazon_product_type' => $row['amazon_product_type'],
            'ov_stock_buffer' => $ov ? $ov['stock_buffer'] : null,
        ];
        $patches = [];
        if (!$ov || (int) $ov['sync_price']) {
            $body = $this->buildPatchBody($staged, 'price');
            $patches[] = $body['patches'][0];
        }
        if (!$ov || (int) $ov['sync_quantity']) {
            $body = $this->buildPatchBody($staged, 'quantity');
            $patches[] = $body['patches'][0];
        }
        if (!$patches) {
            return null;
        }

        $result = ['sku' => $sku, 'price' => $price, 'quantity' => $quantity, 'status' => 'unknown'];
        if ($this->useMock) {
            $result['status'] = 'ACCEPTED (mock)';

            return $result;
        }
        // "Delete listings when out of stock" behaves as in the push.
        $path = '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku);
        if (AmzproShop::get('AMZPRO_DELETE_WHEN_OOS', $idShop) && !AmzproShop::get('AMZPRO_FORCE_ZERO_QTY', $idShop)
            && AmazonSpApiClient::effectiveQuantity($quantity, null, self::rowStockBuffer($staged)) <= 0) {
            $result['deleted'] = true;
            $resp = $this->client->request('DELETE', $path, ['marketplaceIds' => $this->marketplaceId]);
        } else {
            $resp = $this->client->request(
                'PATCH',
                $path,
                ['marketplaceIds' => $this->marketplaceId],
                ['productType' => !empty($row['amazon_product_type']) ? $row['amazon_product_type'] : 'PRODUCT', 'patches' => $patches]
            );
        }
        if ($resp === false) {
            $result['status'] = 'ERROR: ' . (string) $this->client->getLastError();
        } elseif (is_array($resp['body']) && isset($resp['body']['status'])) {
            $result['status'] = $resp['body']['status'];
            if (!empty($resp['body']['issues'])) {
                $result['issues'] = json_encode($resp['body']['issues']);
            }
        } else {
            $result['status'] = 'HTTP ' . $resp['status'];
        }

        return $result;
    }

    /**
     * Rows whose Amazon price the repricer manages carry that price instead
     * of the shop's, and no sale price, so a sync does not undo the
     * repricing.
     */
    private function holdRepricedPrices(array $rows)
    {
        $managed = $this->repricedPrices();
        foreach ($rows as &$r) {
            if (isset($managed[$r['seller_sku']])) {
                $r['ps_price'] = $managed[$r['seller_sku']];
                $r['sale_price'] = 0;
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * The brand the listing carries: the brand set on the product's Amazon
     * tab, else its PrestaShop brand (manufacturer). Staged as such so the
     * sync summary shows what is sent.
     */
    private static function brandSent($overrides, $idProduct, $manufacturer)
    {
        if (isset($overrides[$idProduct]['brand']) && trim((string) $overrides[$idProduct]['brand']) !== '') {
            return trim((string) $overrides[$idProduct]['brand']);
        }

        return (string) $manufacturer;
    }

    /**
     * The product's (or combination's) own stock buffer, null when it
     * follows the global one.
     */
    private static function rowStockBuffer($r)
    {
        return (isset($r['ov_stock_buffer']) && $r['ov_stock_buffer'] !== '' && (int) $r['ov_stock_buffer'] >= 0)
            ? (int) $r['ov_stock_buffer'] : null;
    }

    /**
     * Push/feed rows of combinations take the settings they are listed with:
     * never their product's SKU or ASIN, and their own values where the
     * product lists its combinations as separate products.
     */
    private function withCombinationSettings(array $rows)
    {
        $overrides = AmazonProductOverride::all();
        $fields = [
            'asin', 'is_fba', 'lead_time', 'gift_option', 'transparency_code', 'shipping_template',
            'browse_node', 'bullet_points', 'condition_type', 'condition_note', 'sync_price',
            'sync_quantity', 'gtin_exempt', 'gpsr_contact', 'stock_buffer',
        ];
        foreach ($rows as &$r) {
            $idProduct = (int) $r['id_product'];
            if ((int) $r['id_product_attribute'] <= 0 || !isset($overrides[$idProduct])) {
                continue;
            }
            $ov = AmazonProductOverride::forCombination($overrides[$idProduct], (int) $r['id_product_attribute']);
            foreach ($fields as $c) {
                $r['ov_' . $c] = $ov[$c];
            }
        }
        unset($r);

        return $rows;
    }
    /**
     * sku => price the repricer manages; it works on the main marketplace only.
     */
    private function repricedPrices()
    {
        if ($this->marketplaceKey() !== '') {
            return [];
        }
        require_once dirname(__FILE__) . '/AmazonRepricingEngine.php';

        return AmazonRepricingEngine::managedPrices($this->shopId(), (string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $this->shopId()));
    }

    /**
     * The factor that turns a price sent to the main marketplace into one for
     * this marketplace, from PrestaShop's exchange rates.
     *
     * @return float|null 1.0 for the main marketplace and for one in the same
     *                    currency, null when either currency is not set up
     *                    in the shop
     */
    private function marketplaceCurrencyRate()
    {
        if ($this->marketplaceKey() === '') {
            return 1.0;
        }
        $idShop = $this->shopId();
        $from = AmazonSpApiClient::currencyForMarketplace((string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $idShop));
        $to = AmazonSpApiClient::currencyForMarketplace($this->marketplaceId);
        if ($from === $to) {
            return 1.0;
        }

        $rates = [];
        foreach ([$from, $to] as $iso) {
            $idCurrency = (int) Currency::getIdByIsoCode($iso, $idShop);
            $currency = $idCurrency ? new Currency($idCurrency) : null;
            if (!$currency || !Validate::isLoadedObject($currency) || $currency->deleted
                || (float) $currency->conversion_rate <= 0) {
                return null;
            }
            $rates[$iso] = (float) $currency->conversion_rate;
        }

        // conversion_rate is per unit of the shop's default currency.
        return $rates[$to] / $rates[$from];
    }

    /** Staged rows this shop still exports. */
    private function countPresent()
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere() . ' AND `ps_exists` = 1'
        );
    }

    /**
     * Direction 2 — Amazon → PrestaShop: pull the Amazon listing for each known SKU.
     *
     * @return array Summary counts (also includes 'amazon_checked' / 'amazon_found')
     */
    public function syncAmazonSide()
    {
        $this->ensureTables();
        $this->notices = [];

        $now = date('Y-m-d H:i:s');

        // Dev mock: populate the Amazon side from sample data.
        if ($this->useMock) {
            $mock = $this->buildMockListings();
            $checked = 0;
            $found = 0;
            foreach ($mock as $sku => $listing) {
                $this->upsertAmazonSide($sku, $listing, $now);
                ++$checked;
                ++$found;
            }
            $this->recomputeDirections();
            $this->notices[] = 'MOCK MODE: Amazon side filled with SAMPLE data — not real Amazon listings.';

            return $this->buildSummary($checked, $found);
        }

        if ($this->sellerId === '') {
            $this->notices[] = AmazonI18n::get()->l('Amazon side skipped: your seller ID is missing. Click "Connect to Amazon" in Settings > Connection to fill it in.', 'amazonproductsync');

            return $this->buildSummary(0, 0);
        }

        $skus = $this->stagedSkus();
        if (empty($skus)) {
            // Amazon-only listings would need the Reports API, not added yet.
            $this->notices[] = AmazonI18n::get()->l('No SKUs to check yet. Run "Sync PS to Amazon" first to collect your PrestaShop SKUs. Finding listings that exist only on Amazon is coming soon.', 'amazonproductsync');
        }

        $amazonChecked = 0;
        $amazonFound = 0;
        foreach ($skus as $sku) {
            $listing = $this->fetchAmazonListing($sku);
            ++$amazonChecked;
            if (is_array($listing)) {
                $this->updateAmazonSide($sku, $listing, $now);
                ++$amazonFound;
            } elseif ($listing === null) {
                $this->clearAmazonSide($sku, $now);
            }
        }

        $this->recomputeDirections();

        return $this->buildSummary($amazonChecked, $amazonFound);
    }

    /**
     * Recompute the two-way direction for every staged row in one pass.
     */
    private function recomputeDirections()
    {
        // The repricer sets these prices on Amazon; they differ from the shop's on purpose.
        $priceDiffers = '`ps_price` <> `amazon_price`';
        $managed = array_keys($this->repricedPrices());
        if ($managed) {
            $priceDiffers = '(' . $priceDiffers . ' AND `seller_sku` NOT IN (\'' . implode('\', \'', array_map('pSQL', $managed)) . '\'))';
        }
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` SET `sync_direction` = CASE
                WHEN `ps_exists` = 1 AND `amazon_exists` = 0 THEN \'ps_only\'
                WHEN `ps_exists` = 0 AND `amazon_exists` = 1 THEN \'amazon_only\'
                WHEN `is_parent` = 1 THEN \'in_sync\'
                WHEN ' . $priceDiffers . ' OR `ps_quantity` <> `amazon_quantity` THEN \'conflict\'
                ELSE \'in_sync\'
            END
            WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere()
        );
    }

    /**
     * Read-only: list the seller's products/listings directly from Amazon.
     * Does not touch the staging table.
     *
     * @param int $pageSize How many listings to request
     *
     * @return array List of normalized Amazon products
     */
    public function listAmazonProducts($pageSize = 20)
    {
        $this->notices = [];
        $this->lastError = null;

        if ($this->useMock) {
            $this->notices[] = 'MOCK MODE: showing SAMPLE data — not real Amazon listings.';

            return array_values($this->buildMockListings());
        }

        if ($this->sellerId === '') {
            $this->notices[] = AmazonI18n::get()->l('Cannot list Amazon products: your seller ID is missing. Click "Connect to Amazon" in Settings > Connection to fill it in.', 'amazonproductsync');

            return [];
        }

        $resp = $this->client->request(
            'GET',
            '/listings/2021-08-01/items/' . rawurlencode($this->sellerId),
            [
                'marketplaceIds' => $this->marketplaceId,
                'includedData' => 'summaries,offers,fulfillmentAvailability,attributes',
                'pageSize' => (int) $pageSize,
            ]
        );

        if ($resp === false) {
            $this->lastError = $this->client->getLastError();

            return [];
        }
        if ($resp['status'] >= 400 || !is_array($resp['body'])) {
            $body = is_array($resp['body']) ? json_encode($resp['body']) : $resp['body'];
            $this->lastError = 'searchListingsItems HTTP ' . $resp['status'] . ': ' . $body;

            return [];
        }

        $items = isset($resp['body']['items']) ? $resp['body']['items'] : [];

        $out = [];
        foreach ($items as $it) {
            $out[] = $this->normalizeListingItem($it);
        }

        if (empty($out)) {
            $this->notices[] = AmazonI18n::get()->l('Amazon returned no products for this seller/marketplace.', 'amazonproductsync');
        }

        return $out;
    }

    /**
     * Normalize an Amazon listing item into a flat array.
     */
    private function normalizeListingItem($it)
    {
        $sku = isset($it['sku']) ? $it['sku'] : '';

        $title = '';
        $asin = '';
        $status = '';
        $productType = '';
        $browseNode = '';
        if (isset($it['summaries'][0])) {
            $sum = $it['summaries'][0];
            $title = isset($sum['itemName']) ? $sum['itemName'] : '';
            $asin = isset($sum['asin']) ? $sum['asin'] : '';
            if (isset($sum['status'])) {
                $status = is_array($sum['status']) ? implode(',', $sum['status']) : (string) $sum['status'];
            }
            $productType = isset($sum['productType']) ? $sum['productType'] : '';
            $browseNode = isset($sum['displayGroupBrowseNode']) ? $sum['displayGroupBrowseNode'] : '';
        }

        $price = 0;
        if (isset($it['offers'][0]['price']['amount'])) {
            $price = (float) $it['offers'][0]['price']['amount'];
        }

        $quantity = 0;
        if (isset($it['fulfillmentAvailability'][0]['quantity'])) {
            $quantity = (int) $it['fulfillmentAvailability'][0]['quantity'];
        }

        // Extract rich attributes
        $description = '';
        $bulletPoints = '';
        $brand = '';
        $images = [];

        if (isset($it['attributes'])) {
            $attrs = $it['attributes'];

            if (isset($attrs['product_description'][0]['value'])) {
                $description = $attrs['product_description'][0]['value'];
            }

            if (isset($attrs['bullet_point']) && is_array($attrs['bullet_point'])) {
                $bps = [];
                foreach ($attrs['bullet_point'] as $bp) {
                    if (isset($bp['value'])) {
                        $bps[] = $bp['value'];
                    }
                }
                $bulletPoints = implode("\n", $bps);
            }

            if (isset($attrs['brand'][0]['value'])) {
                $brand = $attrs['brand'][0]['value'];
            }

            if (isset($attrs['main_product_image_locator'][0]['media_location'])) {
                $images[] = $attrs['main_product_image_locator'][0]['media_location'];
            }
            if (isset($attrs['other_product_image_locator_1'][0]['media_location'])) {
                $images[] = $attrs['other_product_image_locator_1'][0]['media_location'];
            }
            if (isset($attrs['other_product_image_locator_2'][0]['media_location'])) {
                $images[] = $attrs['other_product_image_locator_2'][0]['media_location'];
            }
        }

        return [
            'seller_sku' => $sku,
            'asin' => $asin,
            'title' => $title,
            'price' => $price,
            'quantity' => $quantity,
            'status' => $status,
            'description' => $description,
            'bullet_points' => $bulletPoints,
            'brand' => $brand,
            'images' => $images,
            'product_type' => $productType,
            'browse_node' => $browseNode,
        ];
    }

    /**
     * @return array all SKUs the shop has in the staging table
     */
    private function stagedSkus()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `seller_sku` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere()
        );

        $out = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $out[] = $r['seller_sku'];
            }
        }

        return $out;
    }

    /**
     * @return array staged rows (capped), newest activity first: the shop's,
     *               or every shop's in "All shops" (id_shop tells them apart)
     */
    public function listStaged($limit = 500)
    {
        $limit = (int) $limit;
        $sql = 'SELECT `id_shop`, `seller_sku`, `id_product`, `ps_exists`, `ps_name`, `ps_price`, `ps_quantity`,
                       `ps_manufacturer`, `ps_ean13`,
                       `amazon_exists`, `amazon_asin`, `amazon_title`, `amazon_price`, `amazon_quantity`,
                       `amazon_status`, `amazon_brand`, `amazon_product_type`,
                       `sync_direction`, `parent_sku`, `is_parent`, `variation_theme`
                FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                WHERE ' . AmzproShop::sqlWhere() . $this->marketplaceWhere() . '
                ORDER BY `sync_direction` ASC, `seller_sku` ASC
                LIMIT ' . $limit;
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** How many rows the comparison holds — listStaged() returns only the first ones. */
    public function countStaged()
    {
        $this->ensureTables();

        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE ' . AmzproShop::sqlWhere() . $this->marketplaceWhere()
        );
    }

    /**
     * Empty the comparison. The next "Sync PS to Amazon" rebuilds it from the
     * catalogue as it stands, which is how a shop gets rid of rows staged
     * before its export rules changed. Nothing on Amazon is touched.
     *
     * @return int rows removed
     */
    public function resetStaged()
    {
        $this->ensureTables();
        $db = Db::getInstance();
        $db->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE ' . AmzproShop::sqlWhere() . $this->marketplaceWhere()
        );

        return (int) $db->Affected_Rows();
    }

    /**
     * Collect PrestaShop products and combinations that carry a reference (SKU).
     * Now captures full product data: description, images, manufacturer, EAN, category.
     *
     * @return array
     */
    /**
     * Which PrestaShop language to use for listing content.
     *
     * AMZPRO_LISTING_LANG: '' = shop default, 'auto' = match the marketplace's
     * native language (falls back to default if the shop lacks it), or a
     * numeric id_lang for a fixed language.
     *
     * @return int id_lang
     */
    public function resolveListingLanguage()
    {
        $idShop = $this->shopId();
        $default = (int) Configuration::get('PS_LANG_DEFAULT', null, AmzproShop::groupId($idShop), $idShop);
        $mode = trim((string) AmzproShop::get('AMZPRO_LISTING_LANG', $idShop));

        if ($mode === '' || $mode === '0') {
            return $default;
        }

        if ($mode === 'auto') {
            if (isset(self::$marketplaceLanguages[$this->marketplaceId])) {
                $idLang = (int) Language::getIdByIso(self::$marketplaceLanguages[$this->marketplaceId]);
                if ($idLang) {
                    return $idLang;
                }
            }

            return $default;
        }

        $idLang = (int) $mode;
        if ($idLang && Language::getLanguage($idLang)) {
            return $idLang;
        }

        return $default;
    }

    /**
     * One pass reads at most self::$MAX_PRODUCTS rows. Saying so, with the
     * real total, is the difference between "my catalogue is all there" and a
     * comparison that was quietly cut short.
     *
     * @param int $read how many rows this pass returned
     * @param string $countSql counts everything the pass could have read
     * @param bool $isProducts products, or combinations
     */
    private function warnIfScanCapped($read, $countSql, $isProducts)
    {
        if ((int) $read < (int) self::$MAX_PRODUCTS) {
            return;
        }
        $total = (int) Db::getInstance()->getValue($countSql);
        if ($total <= (int) $read) {
            return;
        }
        $this->notices[] = sprintf(
            $isProducts
                ? AmazonI18n::get()->l('Only the first %1$d of %2$d active products were read into the comparison. Switch off what you do not sell on Amazon under Catalog rules, or ask support to raise this limit.', 'amazonproductsync')
                : AmazonI18n::get()->l('Only the first %1$d of %2$d active combinations were read into the comparison.', 'amazonproductsync'),
            (int) $read,
            $total
        );
    }

    private function collectPrestashopProducts()
    {
        $idLang = $this->resolveListingLanguage();
        $idShop = (int) $this->shopId();
        if (!$idShop) {
            $idShop = 1;
        }

        $shopUrl = $this->getShopBaseUrl($idShop);

        require_once dirname(__FILE__) . '/AmazonListingSettings.php';
        require_once dirname(__FILE__) . '/AmazonProductOverride.php';
        $overrides = AmazonProductOverride::all();

        // Export filters & delta-sync context.
        $priceMin = (float) AmzproShop::get('AMZPRO_PRICE_MIN', $idShop);
        $priceMax = (float) AmzproShop::get('AMZPRO_PRICE_MAX', $idShop);
        $qtyMin = (int) AmzproShop::get('AMZPRO_QTY_MIN', $idShop);
        $deltaHours = (int) AmzproShop::get('AMZPRO_DELTA_HOURS', $idShop);
        // "Send entire catalogue" wins over the delta window — the escape
        // hatch for a first push, or after a settings change that affects
        // every listing.
        if (AmzproShop::get('AMZPRO_FULL_CATALOG', $idShop)) {
            $deltaHours = 0;
        }
        $queuedIds = ($deltaHours > 0) ? AmazonListingSettings::getQueuedProductIds() : [];
        $deltaCutoff = ($deltaHours > 0) ? date('Y-m-d H:i:s', time() - $deltaHours * 3600) : null;
        $this->lastScanWasFull = ($deltaCutoff === null);
        $filteredOut = 0;

        $out = [];
        $seen = [];
        $baseRowIndex = [];   // id_product => index in $out (base product rows)
        $comboRowIndexes = []; // id_product => list of indexes in $out (combination rows)
        $familyAttrKeys = []; // id_product => array('color' => true, 'size' => true, ...)

        // Base products of this shop. The SKU is built from the configured
        // source field (reference / EAN / supplier reference) plus the
        // optional prefix, so rows are pre-filtered only on being active.
        // Price, status, default category, condition and availability are
        // the shop's own (product_shop); the later of the two update dates
        // drives the delta window.
        $sql = 'SELECT p.`id_product`, p.`reference`, p.`supplier_reference`, ps.`price`, p.`ean13`,
                       p.`weight`, GREATEST(p.`date_upd`, ps.`date_upd`) AS date_upd, ps.`id_category_default`,
                       ps.`condition` AS ps_condition, ps.`available_date`,
                       pl.`name`, pl.`description`, pl.`description_short`,
                       m.`name` AS manufacturer_name
                FROM `' . _DB_PREFIX_ . 'product` p
                INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                    ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ')
                INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . ' AND pl.`id_shop` = ' . $idShop . ')
                LEFT JOIN `' . _DB_PREFIX_ . 'manufacturer` m ON (m.`id_manufacturer` = p.`id_manufacturer`)
                WHERE ps.`active` = 1
                ORDER BY p.`id_product`
                LIMIT ' . (int) self::$MAX_PRODUCTS;
        $rows = Db::getInstance()->executeS($sql);
        $withCombinations = [];
        foreach ((array) Db::getInstance()->executeS(
            'SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'product_attribute`'
        ) as $c) {
            $withCombinations[(int) $c['id_product']] = true;
        }
        $this->warnIfScanCapped(
            is_array($rows) ? count($rows) : 0,
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_shop` ps
             WHERE ps.`id_shop` = ' . $idShop . ' AND ps.`active` = 1',
            true
        );
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $idProduct = (int) $r['id_product'];
                $sku = AmazonProductOverride::effectiveSku(
                    $idProduct, AmazonListingSettings::buildSku($r), $overrides
                );
                if ($sku === '' || isset($seen[$sku])) {
                    continue;
                }

                if (!AmazonListingSettings::isSyncEnabled($idProduct)) {
                    ++$filteredOut;
                    continue;
                }
                // Combinations listed as separate products: the product
                // itself is not something a buyer can order.
                if (!empty($overrides[$idProduct]['separate_combinations']) && isset($withCombinations[$idProduct])) {
                    continue;
                }
                if ($deltaCutoff !== null && !isset($queuedIds[$idProduct])
                    && $r['date_upd'] < $deltaCutoff) {
                    continue;
                }

                $price = $this->effectivePrice((float) $r['price'], $idProduct, 0, $overrides);
                $quantity = $this->effectiveStock(
                    $this->getQuantity($idProduct, 0, $idShop), $idProduct, $overrides
                );

                if (($priceMin > 0 && $price < $priceMin) || ($priceMax > 0 && $price > $priceMax)
                    || ($qtyMin > 0 && $quantity < $qtyMin)) {
                    ++$filteredOut;
                    continue;
                }

                $seen[$sku] = true;
                $images = $this->getProductImageUrls($idProduct, 0, $shopUrl, $idShop);

                $sale = AmazonListingSettings::resolveSaleSchedule($price, $idProduct, 0);

                $baseRowIndex[$idProduct] = count($out);
                $out[] = [
                    'sku' => $sku,
                    'id_product' => $idProduct,
                    'id_product_attribute' => 0,
                    'name' => $r['name'],
                    'price' => $price,
                    'quantity' => $quantity,
                    'condition' => (string) $r['ps_condition'],
                    'available_date' => $r['available_date'],
                    'list_price' => (float) $r['price'],
                    'sale_price' => $sale ? $sale['price'] : 0,
                    'sale_from' => $sale ? $sale['from'] : null,
                    'sale_to' => $sale ? $sale['to'] : null,
                    'description' => (string) $r['description'],
                    'description_short' => (string) $r['description_short'],
                    'manufacturer' => self::brandSent($overrides, $idProduct, $r['manufacturer_name']),
                    'ean13' => (string) $r['ean13'],
                    'id_category_default' => (int) $r['id_category_default'],
                    'images' => $images,
                ];
            }
        }

        // Combinations of this shop (their own reference / EAN / supplier
        // reference); the price impact is the shop's (product_attribute_shop).
        $sql = 'SELECT pa.`id_product`, pa.`id_product_attribute`, pa.`reference`,
                       pa.`supplier_reference`, pa.`ean13` AS combo_ean,
                       (ps.`price` + pas.`price`) AS price, pl.`name`,
                       pl.`description`, pl.`description_short`,
                       GREATEST(p.`date_upd`, ps.`date_upd`) AS date_upd,
                       ps.`condition` AS ps_condition, ps.`available_date`,
                       p.`ean13` AS product_ean, p.`supplier_reference` AS product_supplier_ref,
                       ps.`id_category_default`,
                       m.`name` AS manufacturer_name
                FROM `' . _DB_PREFIX_ . 'product_attribute` pa
                INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_shop` pas
                    ON (pas.`id_product_attribute` = pa.`id_product_attribute` AND pas.`id_shop` = ' . $idShop . ')
                INNER JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = pa.`id_product`)
                INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                    ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ')
                INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . ' AND pl.`id_shop` = ' . $idShop . ')
                LEFT JOIN `' . _DB_PREFIX_ . 'manufacturer` m ON (m.`id_manufacturer` = p.`id_manufacturer`)
                WHERE ps.`active` = 1
                ORDER BY pa.`id_product_attribute`
                LIMIT ' . (int) self::$MAX_PRODUCTS;
        $rows = Db::getInstance()->executeS($sql);
        $this->warnIfScanCapped(
            is_array($rows) ? count($rows) : 0,
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas
             INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                 ON (ps.`id_product` = (SELECT pa.`id_product` FROM `' . _DB_PREFIX_ . 'product_attribute` pa
                     WHERE pa.`id_product_attribute` = pas.`id_product_attribute`)
                     AND ps.`id_shop` = ' . $idShop . ')
             WHERE pas.`id_shop` = ' . $idShop . ' AND ps.`active` = 1',
            false
        );
        if (is_array($rows)) {
            foreach ($rows as $r) {
                // Combination falls back to the base product's identifiers.
                $skuRow = [
                    'id_product' => $r['id_product'],
                    'id_product_attribute' => $r['id_product_attribute'],
                    'reference' => $r['reference'],
                    'ean13' => (trim((string) $r['combo_ean']) !== '') ? $r['combo_ean'] : $r['product_ean'],
                    'supplier_reference' => (trim((string) $r['supplier_reference']) !== '')
                        ? $r['supplier_reference'] : $r['product_supplier_ref'],
                ];
                $idProduct = (int) $r['id_product'];
                $idPa = (int) $r['id_product_attribute'];
                // The settings this combination is listed with (its own
                // where the product lists combinations as separate products).
                $ov = AmazonProductOverride::forCombination(isset($overrides[$idProduct]) ? $overrides[$idProduct] : null, $idPa);
                $comboOverrides = $ov ? [$idProduct => $ov] : [];
                $separate = !empty($ov['separate_combinations']);
                $sku = AmazonProductOverride::effectiveSku($idProduct, AmazonListingSettings::buildSku($skuRow), $comboOverrides);
                if ($sku === '' || isset($seen[$sku])) {
                    continue;
                }

                if (!AmazonListingSettings::isSyncEnabled($idProduct)) {
                    ++$filteredOut;
                    continue;
                }
                // A combination unticked on the product page stays off Amazon.
                if (AmazonProductOverride::skipsCombination(isset($overrides[$idProduct]) ? $overrides[$idProduct] : null, $idPa)) {
                    ++$filteredOut;
                    continue;
                }
                if ($deltaCutoff !== null && !isset($queuedIds[$idProduct])
                    && $r['date_upd'] < $deltaCutoff) {
                    continue;
                }

                $price = $this->effectivePrice((float) $r['price'], $idProduct, $idPa, $comboOverrides);
                $quantity = $this->effectiveStock(
                    $this->getQuantity($idProduct, $idPa, $idShop), $idProduct, $comboOverrides
                );

                if (($priceMin > 0 && $price < $priceMin) || ($priceMax > 0 && $price > $priceMax)
                    || ($qtyMin > 0 && $quantity < $qtyMin)) {
                    ++$filteredOut;
                    continue;
                }

                $seen[$sku] = true;

                // Get variation-specific name (append attribute values)
                $comboName = $r['name'];
                $attrValues = $this->getCombinationAttributeValues($idPa, $idLang);
                if ($attrValues !== '') {
                    $comboName .= ' - ' . $attrValues;
                }

                // Use combination EAN if set, else base product EAN
                $ean = trim((string) $r['combo_ean']);
                if ($ean === '') {
                    $ean = trim((string) $r['product_ean']);
                }

                $images = $this->getProductImageUrls($idProduct, $idPa, $shopUrl, $idShop);

                // Amazon-mappable variation attributes (color / size) for this combination
                $amzAttrs = $this->getCombinationAmazonAttributes($idPa, $idLang);
                if (!empty($amzAttrs) && !$separate) {
                    if (!isset($familyAttrKeys[$idProduct])) {
                        $familyAttrKeys[$idProduct] = [];
                    }
                    foreach (array_keys($amzAttrs) as $k) {
                        $familyAttrKeys[$idProduct][$k] = true;
                    }
                    if (!isset($comboRowIndexes[$idProduct])) {
                        $comboRowIndexes[$idProduct] = [];
                    }
                    $comboRowIndexes[$idProduct][] = count($out);
                }

                $sale = AmazonListingSettings::resolveSaleSchedule($price, $idProduct, $idPa);

                $out[] = [
                    'sku' => $sku,
                    'id_product' => $idProduct,
                    'id_product_attribute' => $idPa,
                    'name' => $comboName,
                    'price' => $price,
                    'quantity' => $quantity,
                    'condition' => (string) $r['ps_condition'],
                    'available_date' => $r['available_date'],
                    'list_price' => (float) $r['price'],
                    'sale_price' => $sale ? $sale['price'] : 0,
                    'sale_from' => $sale ? $sale['from'] : null,
                    'sale_to' => $sale ? $sale['to'] : null,
                    'description' => (string) $r['description'],
                    'description_short' => (string) $r['description_short'],
                    'manufacturer' => self::brandSent($overrides, $idProduct, $r['manufacturer_name']),
                    'ean13' => $ean,
                    'id_category_default' => (int) $r['id_category_default'],
                    'images' => $images,
                    'variation_attributes' => $amzAttrs,
                ];
            }
        }

        // Link variation families: a base product with combinations that carry
        // mappable attributes becomes the Amazon parent; its combinations
        // become children pointing at the parent SKU.
        foreach ($comboRowIndexes as $idProduct => $indexes) {
            if (!isset($baseRowIndex[$idProduct])) {
                $this->notices[] = sprintf(
                    AmazonI18n::get()->l('Product #%d has variation combinations but no base reference (SKU) — pushed as standalone listings, not an Amazon variation family.', 'amazonproductsync'),
                    (int) $idProduct
                );
                continue;
            }

            $theme = $this->buildVariationTheme($familyAttrKeys[$idProduct]);
            if ($theme === '') {
                continue;
            }

            $parentIdx = $baseRowIndex[$idProduct];
            $parentSku = $out[$parentIdx]['sku'];

            $out[$parentIdx]['is_parent'] = 1;
            $out[$parentIdx]['variation_theme'] = $theme;

            foreach ($indexes as $i) {
                $out[$i]['parent_sku'] = $parentSku;
                $out[$i]['variation_theme'] = $theme;
            }
        }

        if ($filteredOut > 0) {
            $this->notices[] = sprintf(
                AmazonI18n::get()->l('%d product(s) excluded by export filters (price min/max, quantity min, or sync switched off).', 'amazonproductsync'),
                (int) $filteredOut
            );
        }
        if ($deltaCutoff !== null) {
            $this->notices[] = sprintf(
                AmazonI18n::get()->l('Delta export: only products updated in the last %d hour(s) or queued by rule changes were collected.', 'amazonproductsync'),
                (int) $deltaHours
            );
        }

        return $out;
    }

    /**
     * Export price for a product: a per-product override wins outright,
     * otherwise specific prices and the markup cascade apply.
     */
    private function effectivePrice($basePrice, $idProduct, $idProductAttribute, $overrides)
    {
        if (isset($overrides[$idProduct]) && (float) $overrides[$idProduct]['override_price'] > 0) {
            return AmazonListingSettings::applyRounding($overrides[$idProduct]['override_price']);
        }

        $price = AmazonListingSettings::applySpecificPrice($basePrice, $idProduct, $idProductAttribute);
        $price = AmazonListingSettings::applyMarkup($price, $idProduct, isset($overrides[$idProduct]) ? $overrides[$idProduct] : null);

        // Not rounded yet: the caller adds VAT and the currency rate first.
        return round((float) $price, 6);
    }

    /** Export quantity, honouring the per-product always-in/out-of-stock forcing. */
    private function effectiveStock($quantity, $idProduct, $overrides)
    {
        if (!isset($overrides[$idProduct])) {
            return $quantity;
        }
        if (!empty($overrides[$idProduct]['force_out_of_stock'])) {
            return 0;
        }
        if (!empty($overrides[$idProduct]['force_in_stock'])) {
            return 999;
        }

        return $quantity;
    }

    /**
     * Map a combination's PrestaShop attributes to Amazon variation attributes.
     *
     * Only attribute groups recognizable as color or size are returned —
     * those are the variation axes Amazon accepts across most product types.
     *
     * @return array e.g. array('color' => 'Red', 'size' => 'XL')
     */
    private function getCombinationAmazonAttributes($idProductAttribute, $idLang)
    {
        $sql = 'SELECT agl.`name` AS group_name, al.`name` AS attr_value
                FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
                INNER JOIN `' . _DB_PREFIX_ . 'attribute` a ON (a.`id_attribute` = pac.`id_attribute`)
                INNER JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl
                    ON (agl.`id_attribute_group` = a.`id_attribute_group` AND agl.`id_lang` = ' . (int) $idLang . ')
                INNER JOIN `' . _DB_PREFIX_ . 'attribute_lang` al
                    ON (al.`id_attribute` = pac.`id_attribute` AND al.`id_lang` = ' . (int) $idLang . ')
                WHERE pac.`id_product_attribute` = ' . (int) $idProductAttribute;
        $rows = Db::getInstance()->executeS($sql);

        $attrs = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $key = $this->mapAttributeGroupToAmazon($r['group_name']);
                if ($key !== null && !isset($attrs[$key])) {
                    $attrs[$key] = (string) $r['attr_value'];
                }
            }
        }

        return $attrs;
    }

    /**
     * Normalize a PrestaShop attribute group name to an Amazon variation
     * attribute ('color' or 'size'), or null if not mappable.
     */
    private function mapAttributeGroupToAmazon($groupName)
    {
        $g = Tools::strtolower(trim((string) $groupName));

        $colorNames = ['color', 'colour', 'couleur', 'farbe', 'colore', 'kolor', 'cor', 'renk'];
        $sizeNames = ['size', 'taille', 'talla', 'taglia', 'tamanho', 'rozmiar', 'maat', 'beden', 'größe', 'grösse', 'groesse'];

        foreach ($colorNames as $n) {
            if (strpos($g, $n) !== false) {
                return 'color';
            }
        }
        foreach ($sizeNames as $n) {
            if (strpos($g, $n) !== false) {
                return 'size';
            }
        }

        return null;
    }

    /**
     * Amazon variation theme from the set of mapped attribute keys.
     *
     * @param array $attrKeys e.g. array('color' => true, 'size' => true)
     *
     * @return string 'SIZE/COLOR', 'COLOR', 'SIZE', or '' if none
     */
    private function buildVariationTheme($attrKeys)
    {
        $hasColor = isset($attrKeys['color']);
        $hasSize = isset($attrKeys['size']);

        if ($hasColor && $hasSize) {
            return 'SIZE/COLOR';
        }
        if ($hasColor) {
            return 'COLOR';
        }
        if ($hasSize) {
            return 'SIZE';
        }

        return '';
    }

    /**
     * Get attribute values for a combination (e.g. "Red / XL").
     */
    private function getCombinationAttributeValues($idProductAttribute, $idLang)
    {
        $sql = 'SELECT al.`name`
                FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
                INNER JOIN `' . _DB_PREFIX_ . 'attribute_lang` al
                    ON (al.`id_attribute` = pac.`id_attribute` AND al.`id_lang` = ' . (int) $idLang . ')
                WHERE pac.`id_product_attribute` = ' . (int) $idProductAttribute;
        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows) || empty($rows)) {
            return '';
        }

        $vals = [];
        foreach ($rows as $r) {
            $vals[] = $r['name'];
        }

        return implode(' / ', $vals);
    }

    /**
     * Get public image URLs for a product (or specific combination), limited
     * to the images the shop shows (image_shop).
     *
     * @return array List of image URLs
     */
    private function getProductImageUrls($idProduct, $idProductAttribute, $shopBaseUrl, $idShop)
    {
        $urls = [];
        $idShop = (int) $idShop;

        if ($idProductAttribute > 0) {
            // Combination-specific images
            $sql = 'SELECT i.`id_image`
                    FROM `' . _DB_PREFIX_ . 'product_attribute_image` pai
                    INNER JOIN `' . _DB_PREFIX_ . 'image` i ON (i.`id_image` = pai.`id_image`)
                    INNER JOIN `' . _DB_PREFIX_ . 'image_shop` ims
                        ON (ims.`id_image` = i.`id_image` AND ims.`id_shop` = ' . $idShop . ')
                    WHERE pai.`id_product_attribute` = ' . (int) $idProductAttribute . '
                    ORDER BY i.`position` ASC
                    LIMIT 5';
            $rows = Db::getInstance()->executeS($sql);
            if (is_array($rows) && !empty($rows)) {
                foreach ($rows as $r) {
                    $urls[] = $shopBaseUrl . $this->imagePath($idProduct, $r['id_image']);
                }

                return $urls;
            }
        }

        // Base product images
        $sql = 'SELECT i.`id_image`
                FROM `' . _DB_PREFIX_ . 'image` i
                INNER JOIN `' . _DB_PREFIX_ . 'image_shop` ims
                    ON (ims.`id_image` = i.`id_image` AND ims.`id_shop` = ' . $idShop . ')
                WHERE i.`id_product` = ' . (int) $idProduct . '
                ORDER BY i.`position` ASC
                LIMIT 5';
        $rows = Db::getInstance()->executeS($sql);
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $urls[] = $shopBaseUrl . $this->imagePath($idProduct, $r['id_image']);
            }
        }

        return $urls;
    }

    /**
     * Path of a product image's large file below img/p/. PrestaShop keeps
     * images in one folder per digit ("1/2/3/123-large_default.jpg"); only
     * installs still on the legacy layout have "5-123-large_default.jpg",
     * which the original file in the img/p/ root gives away.
     */
    private function imagePath($idProduct, $idImage)
    {
        $idProduct = (int) $idProduct;
        $idImage = (int) $idImage;
        if (file_exists(_PS_IMG_DIR_ . 'p/' . $idProduct . '-' . $idImage . '.jpg')) {
            return $idProduct . '-' . $idImage . '-large_default.jpg';
        }

        return Image::getImgFolderStatic($idImage) . $idImage . '-large_default.jpg';
    }

    /**
     * Base URL of the shop's product images: the shop's own domain and the
     * folder PrestaShop is installed in. The shop's virtual URI is left out:
     * image files live under the physical folder for every shop.
     */
    private function getShopBaseUrl($idShop)
    {
        $idShop = (int) $idShop;
        $idGroup = AmzproShop::groupId($idShop);
        $ssl = (int) Configuration::get('PS_SSL_ENABLED', null, $idGroup, $idShop);

        $domain = '';
        $uri = '/';
        $shop = new Shop($idShop);
        if (Validate::isLoadedObject($shop)) {
            $domain = $ssl ? (string) $shop->domain_ssl : (string) $shop->domain;
            $uri = (string) $shop->physical_uri;
        }
        if (!$domain) {
            $domain = $ssl
                ? Configuration::get('PS_SHOP_DOMAIN_SSL', null, $idGroup, $idShop)
                : Configuration::get('PS_SHOP_DOMAIN', null, $idGroup, $idShop);
        }
        if (!$domain) {
            $domain = Tools::getHttpHost(false);
        }
        $uri = trim($uri, '/');
        $protocol = $ssl ? 'https://' : 'http://';

        return $protocol . $domain . '/' . ($uri !== '' ? $uri . '/' : '') . 'img/p/';
    }

    private function getQuantity($idProduct, $idProductAttribute, $idShop)
    {
        if (class_exists('StockAvailable')) {
            return (int) StockAvailable::getQuantityAvailableByProduct($idProduct, $idProductAttribute, $idShop);
        }

        return 0;
    }

    private function upsertPsSide($row, $now)
    {
        $imagesJson = json_encode(isset($row['images']) ? $row['images'] : []);

        $parentSku = isset($row['parent_sku']) ? $row['parent_sku'] : '';
        $isParent = !empty($row['is_parent']) ? 1 : 0;
        $variationTheme = isset($row['variation_theme']) ? $row['variation_theme'] : '';
        $variationAttrs = json_encode(
            (isset($row['variation_attributes']) && is_array($row['variation_attributes']))
                ? $row['variation_attributes']
                : []
        );

        $sql = 'INSERT INTO `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
            (`id_shop`, `marketplace_id`, `seller_sku`, `id_product`, `id_product_attribute`, `ps_exists`, `ps_name`, `ps_price`,
             `ps_quantity`, `ps_description`, `ps_description_short`, `ps_manufacturer`,
             `ps_ean13`, `ps_id_category_default`, `ps_images`,
             `parent_sku`, `is_parent`, `variation_theme`, `variation_attributes`,
             `ps_condition`, `ps_available_date`, `ps_list_price`,
             `sale_price`, `sale_from`, `sale_to`,
             `amazon_exists`, `sync_direction`, `date_add`, `date_upd`)
            VALUES (
                ' . (int) $this->shopId() . ',
                \'' . pSQL($this->marketplaceKey()) . '\',
                \'' . pSQL($row['sku']) . '\',
                ' . (int) $row['id_product'] . ',
                ' . (int) $row['id_product_attribute'] . ',
                1,
                \'' . pSQL($row['name']) . '\',
                ' . (float) $row['price'] . ',
                ' . (int) $row['quantity'] . ',
                \'' . pSQL($row['description'], true) . '\',
                \'' . pSQL($row['description_short'], true) . '\',
                \'' . pSQL($row['manufacturer']) . '\',
                \'' . pSQL($row['ean13']) . '\',
                ' . (int) $row['id_category_default'] . ',
                \'' . pSQL($imagesJson) . '\',
                \'' . pSQL($parentSku) . '\',
                ' . $isParent . ',
                \'' . pSQL($variationTheme) . '\',
                \'' . pSQL($variationAttrs) . '\',
                \'' . pSQL(isset($row['condition']) ? $row['condition'] : '') . '\',
                ' . (!empty($row['available_date']) ? '\'' . pSQL($row['available_date']) . '\'' : 'NULL') . ',
                ' . (float) (isset($row['list_price']) ? $row['list_price'] : 0) . ',
                ' . (float) (isset($row['sale_price']) ? $row['sale_price'] : 0) . ',
                ' . (!empty($row['sale_from']) ? '\'' . pSQL($row['sale_from']) . '\'' : 'NULL') . ',
                ' . (!empty($row['sale_to']) ? '\'' . pSQL($row['sale_to']) . '\'' : 'NULL') . ',
                0,
                \'\',
                \'' . pSQL($now) . '\',
                \'' . pSQL($now) . '\'
            )
            ON DUPLICATE KEY UPDATE
                `id_product` = VALUES(`id_product`),
                `id_product_attribute` = VALUES(`id_product_attribute`),
                `ps_exists` = 1,
                `ps_name` = VALUES(`ps_name`),
                `ps_price` = VALUES(`ps_price`),
                `ps_quantity` = VALUES(`ps_quantity`),
                `ps_description` = VALUES(`ps_description`),
                `ps_description_short` = VALUES(`ps_description_short`),
                `ps_manufacturer` = VALUES(`ps_manufacturer`),
                `ps_ean13` = VALUES(`ps_ean13`),
                `ps_id_category_default` = VALUES(`ps_id_category_default`),
                `ps_images` = VALUES(`ps_images`),
                `parent_sku` = VALUES(`parent_sku`),
                `is_parent` = VALUES(`is_parent`),
                `variation_theme` = VALUES(`variation_theme`),
                `variation_attributes` = VALUES(`variation_attributes`),
                `ps_condition` = VALUES(`ps_condition`),
                `ps_available_date` = VALUES(`ps_available_date`),
                `ps_list_price` = VALUES(`ps_list_price`),
                `sale_price` = VALUES(`sale_price`),
                `sale_from` = VALUES(`sale_from`),
                `sale_to` = VALUES(`sale_to`),
                `date_upd` = VALUES(`date_upd`)';
        Db::getInstance()->execute($sql);
    }

    /**
     * Look up a single Amazon listing by SKU (best-effort).
     * Now extracts full product attributes (description, bullets, brand, images).
     *
     * @return array|null|false Normalized listing fields, null when Amazon has
     *                          no listing for it on this marketplace, false
     *                          when the call failed
     */
    private function fetchAmazonListing($sku)
    {
        if ($this->useMock) {
            $mock = $this->buildMockListings();

            return isset($mock[$sku]) ? $mock[$sku] : null;
        }

        $resp = $this->client->request(
            'GET',
            '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
            [
                'marketplaceIds' => $this->marketplaceId,
                'includedData' => 'summaries,offers,fulfillmentAvailability,attributes',
            ]
        );

        if ($resp !== false && (int) $resp['status'] === 404) {
            return null;
        }
        if ($resp === false || $resp['status'] >= 400 || !is_array($resp['body'])) {
            return false;
        }

        $body = $resp['body'];
        // Amazon also answers for a SKU the seller has only on other
        // marketplaces, with no summary for this one: not a listing here.
        if (empty($body['summaries'])) {
            return null;
        }

        $title = '';
        $asin = '';
        $status = '';
        $productType = '';
        $browseNode = '';
        if (isset($body['summaries'][0])) {
            $sum = $body['summaries'][0];
            $title = isset($sum['itemName']) ? $sum['itemName'] : '';
            $asin = isset($sum['asin']) ? $sum['asin'] : '';
            if (isset($sum['status'])) {
                $status = is_array($sum['status']) ? implode(',', $sum['status']) : (string) $sum['status'];
            }
            $productType = isset($sum['productType']) ? $sum['productType'] : '';
            $browseNode = isset($sum['displayGroupBrowseNode']) ? $sum['displayGroupBrowseNode'] : '';
        }

        $price = 0;
        if (isset($body['offers'][0]['price']['amount'])) {
            $price = (float) $body['offers'][0]['price']['amount'];
        }

        $quantity = 0;
        if (isset($body['fulfillmentAvailability'][0]['quantity'])) {
            $quantity = (int) $body['fulfillmentAvailability'][0]['quantity'];
        }

        // Extract rich attributes
        $description = '';
        $bulletPoints = '';
        $brand = '';
        $images = [];

        if (isset($body['attributes'])) {
            $attrs = $body['attributes'];

            if (isset($attrs['product_description'][0]['value'])) {
                $description = $attrs['product_description'][0]['value'];
            }

            if (isset($attrs['bullet_point']) && is_array($attrs['bullet_point'])) {
                $bps = [];
                foreach ($attrs['bullet_point'] as $bp) {
                    if (isset($bp['value'])) {
                        $bps[] = $bp['value'];
                    }
                }
                $bulletPoints = implode("\n", $bps);
            }

            if (isset($attrs['brand'][0]['value'])) {
                $brand = $attrs['brand'][0]['value'];
            }

            if (isset($attrs['main_product_image_locator'][0]['media_location'])) {
                $images[] = $attrs['main_product_image_locator'][0]['media_location'];
            }
        }

        return [
            'asin' => $asin,
            'title' => $title,
            'status' => $status,
            'price' => $price,
            'quantity' => $quantity,
            'description' => $description,
            'bullet_points' => $bulletPoints,
            'brand' => $brand,
            'images' => $images,
            'product_type' => $productType,
            'browse_node' => $browseNode,
            'raw' => json_encode($body),
        ];
    }

    /**
     * Forget what an earlier scan saw on Amazon for a SKU that has no
     * listing there now. An ASIN found by EAN matching stays: it is where a
     * new offer goes.
     */
    private function clearAmazonSide($sku, $now)
    {
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` SET
                `amazon_exists` = 0, `amazon_price` = 0, `amazon_quantity` = 0, `amazon_status` = \'\',
                `amazon_product_type` = \'\', `date_upd` = \'' . pSQL($now) . '\'
             WHERE `seller_sku` = \'' . pSQL($sku) . '\' AND `amazon_exists` = 1
               AND `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere()
        );
    }

    private function updateAmazonSide($sku, $listing, $now)
    {
        $imagesJson = json_encode(isset($listing['images']) ? $listing['images'] : []);

        $sql = 'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` SET
                    `amazon_exists` = 1,
                    `amazon_asin` = \'' . pSQL($listing['asin']) . '\',
                    `amazon_title` = \'' . pSQL($listing['title']) . '\',
                    `amazon_price` = ' . (float) $listing['price'] . ',
                    `amazon_quantity` = ' . (int) $listing['quantity'] . ',
                    `amazon_status` = \'' . pSQL($listing['status']) . '\',
                    `amazon_description` = \'' . pSQL(isset($listing['description']) ? $listing['description'] : '', true) . '\',
                    `amazon_bullet_points` = \'' . pSQL(isset($listing['bullet_points']) ? $listing['bullet_points'] : '', true) . '\',
                    `amazon_brand` = \'' . pSQL(isset($listing['brand']) ? $listing['brand'] : '') . '\',
                    `amazon_images` = \'' . pSQL($imagesJson) . '\',
                    `amazon_product_type` = \'' . pSQL(isset($listing['product_type']) ? $listing['product_type'] : '') . '\',
                    `amazon_browse_node` = \'' . pSQL(isset($listing['browse_node']) ? $listing['browse_node'] : '') . '\',
                    `raw_amazon_json` = \'' . pSQL(isset($listing['raw']) ? $listing['raw'] : '', true) . '\',
                    `date_upd` = \'' . pSQL($now) . '\'
                WHERE `seller_sku` = \'' . pSQL($sku) . '\'
                  AND `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere();
        Db::getInstance()->execute($sql);
    }

    /**
     * Insert or update the Amazon side of a row.
     */
    private function upsertAmazonSide($sku, $listing, $now)
    {
        $raw = isset($listing['raw']) ? $listing['raw'] : json_encode($listing);
        $imagesJson = json_encode(isset($listing['images']) ? $listing['images'] : []);

        $sql = 'INSERT INTO `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
            (`id_shop`, `marketplace_id`, `seller_sku`, `ps_exists`, `amazon_exists`, `amazon_asin`, `amazon_title`,
             `amazon_price`, `amazon_quantity`, `amazon_status`,
             `amazon_description`, `amazon_bullet_points`, `amazon_brand`, `amazon_images`,
             `amazon_product_type`, `amazon_browse_node`,
             `raw_amazon_json`, `sync_direction`, `date_add`, `date_upd`)
            VALUES (
                ' . (int) $this->shopId() . ',
                \'' . pSQL($this->marketplaceKey()) . '\',
                \'' . pSQL($sku) . '\', 0, 1,
                \'' . pSQL($listing['asin']) . '\',
                \'' . pSQL($listing['title']) . '\',
                ' . (float) $listing['price'] . ',
                ' . (int) $listing['quantity'] . ',
                \'' . pSQL($listing['status']) . '\',
                \'' . pSQL(isset($listing['description']) ? $listing['description'] : '', true) . '\',
                \'' . pSQL(isset($listing['bullet_points']) ? $listing['bullet_points'] : '', true) . '\',
                \'' . pSQL(isset($listing['brand']) ? $listing['brand'] : '') . '\',
                \'' . pSQL($imagesJson) . '\',
                \'' . pSQL(isset($listing['product_type']) ? $listing['product_type'] : '') . '\',
                \'' . pSQL(isset($listing['browse_node']) ? $listing['browse_node'] : '') . '\',
                \'' . pSQL($raw, true) . '\',
                \'\',
                \'' . pSQL($now) . '\',
                \'' . pSQL($now) . '\'
            )
            ON DUPLICATE KEY UPDATE
                `amazon_exists` = 1,
                `amazon_asin` = VALUES(`amazon_asin`),
                `amazon_title` = VALUES(`amazon_title`),
                `amazon_price` = VALUES(`amazon_price`),
                `amazon_quantity` = VALUES(`amazon_quantity`),
                `amazon_status` = VALUES(`amazon_status`),
                `amazon_description` = VALUES(`amazon_description`),
                `amazon_bullet_points` = VALUES(`amazon_bullet_points`),
                `amazon_brand` = VALUES(`amazon_brand`),
                `amazon_images` = VALUES(`amazon_images`),
                `amazon_product_type` = VALUES(`amazon_product_type`),
                `amazon_browse_node` = VALUES(`amazon_browse_node`),
                `raw_amazon_json` = VALUES(`raw_amazon_json`),
                `date_upd` = VALUES(`date_upd`)';
        Db::getInstance()->execute($sql);
    }

    /**
     * Build labeled SAMPLE Amazon listings for dev/testing.
     */
    private function buildMockListings()
    {
        $mock = [];

        $rows = Db::getInstance()->executeS(
            'SELECT `seller_sku`, `ps_name`, `ps_price`, `ps_quantity`
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE `ps_exists` = 1 AND `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere() . '
             ORDER BY `seller_sku` ASC
             LIMIT 3'
        );

        $i = 0;
        if (is_array($rows)) {
            foreach ($rows as $r) {
                ++$i;
                $sku = $r['seller_sku'];
                $conflict = ($i === 1);
                $price = $conflict ? ((float) $r['ps_price'] + 5) : (float) $r['ps_price'];
                $qty = $conflict ? ((int) $r['ps_quantity'] + 10) : (int) $r['ps_quantity'];

                $entry = [
                    'seller_sku' => $sku,
                    'asin' => 'B0MOCK' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'title' => '[MOCK] ' . $r['ps_name'],
                    'price' => $price,
                    'quantity' => $qty,
                    'status' => 'MOCK_ACTIVE',
                    'description' => '[MOCK] Sample product description for ' . $r['ps_name'],
                    'bullet_points' => "High quality product\nFast shipping\nGreat value",
                    'brand' => 'MockBrand',
                    'images' => ['https://example.com/mock-image-' . $i . '.jpg'],
                    'product_type' => 'PRODUCT',
                    'browse_node' => '12345',
                ];
                $entry['raw'] = json_encode($entry);
                $mock[$sku] = $entry;
            }
        }

        // Two Amazon-only SKUs
        $amazonOnly = [
            ['AMZ-ONLY-001', '[MOCK] Amazon-only widget', 19.99, 7],
            ['AMZ-ONLY-002', '[MOCK] Amazon-only gadget', 29.50, 3],
        ];
        foreach ($amazonOnly as $idx => $o) {
            $entry = [
                'seller_sku' => $o[0],
                'asin' => 'B0MOCKONLY' . ($idx + 1),
                'title' => $o[1],
                'price' => $o[2],
                'quantity' => $o[3],
                'status' => 'MOCK_ACTIVE',
                'description' => '[MOCK] Description for ' . $o[1],
                'bullet_points' => "Sample bullet point 1\nSample bullet point 2",
                'brand' => 'MockBrand',
                'images' => [],
                'product_type' => 'PRODUCT',
                'browse_node' => '12345',
            ];
            $entry['raw'] = json_encode($entry);
            $mock[$o[0]] = $entry;
        }

        return $mock;
    }

    /**
     * Push PrestaShop products to Amazon with full listing data.
     *
     * Uses category mapping (if configured) to send complete listings with
     * title, description, bullet points, brand, images. Falls back to
     * offer-only when no category mapping exists.
     *
     * @return array Summary + per-SKU results
     */
    /**
     * How many SKUs the next send would pick up. Same selection as
     * pushToAmazon() and collectFeedMessages(), so the caller can choose
     * between them by size without either path disagreeing about the set.
     */
    public function countPending()
    {
        $this->ensureTables();

        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` p'
            . $this->listingJoins('p') . '
             WHERE p.`id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere('p') . '
               AND p.`ps_exists` = 1 AND p.`sync_direction` IN (\'ps_only\', \'conflict\')'
            . $this->syncSwitchWhere() . $this->sendableWhere()
        );
    }

    public function pushToAmazon($limit = 25)
    {
        require_once dirname(__FILE__) . '/AmazonListingSettings.php';
        $this->ensureTables();
        $this->notices = [];

        $limit = (int) $limit;
        // A configured export line limit caps every push batch.
        $exportLimit = (int) AmzproShop::get('AMZPRO_EXPORT_LIMIT', $this->shopId());
        if ($exportLimit > 0 && $exportLimit < $limit) {
            $limit = $exportLimit;
        }

        $onlyWithAsin = (bool) AmzproShop::get('AMZPRO_ONLY_WITH_ASIN', $this->shopId());

        $rows = Db::getInstance()->executeS(
            'SELECT p.`seller_sku`, p.`id_product`, p.`id_product_attribute`, p.`ps_name`, p.`ps_price`, p.`ps_quantity`,
                    p.`ps_description`, p.`ps_description_short`, p.`ps_manufacturer`,
                    p.`ps_ean13`, p.`ps_id_category_default`, p.`ps_images`, p.`amazon_asin`,
                    p.`parent_sku`, p.`is_parent`, p.`variation_theme`, p.`variation_attributes`,
                    p.`ps_condition`, p.`ps_available_date`, p.`ps_list_price`,
                    p.`sale_price`, p.`sale_from`, p.`sale_to`,
                    p.`amazon_exists`, p.`amazon_product_type` AS listing_product_type,
                    cm.`amazon_product_type`, cm.`amazon_browse_node`, cm.`attributes_json`,
                    pr.`id_amazonmarketplacepro_profile` AS profile_id,
                    pr.`product_type` AS profile_product_type,
                    pr.`browse_nodes` AS profile_browse_nodes,
                    pr.`attributes_json` AS profile_attributes_json,
                    pr.`raw_attributes_json` AS profile_raw_attributes_json,
                    pr.`latency` AS profile_latency,
                    pr.`shipping_template` AS profile_shipping_template,
                    pr.`gtin_exemption` AS profile_gtin_exemption,
                    ov.`asin` AS ov_asin, ov.`is_fba` AS ov_is_fba,
                    ov.`lead_time` AS ov_lead_time, ov.`gift_option` AS ov_gift_option,
                    ov.`transparency_code` AS ov_transparency_code,
                    ov.`shipping_template` AS ov_shipping_template,
                    ov.`browse_node` AS ov_browse_node, ov.`brand` AS ov_brand,
                    ov.`amazon_title` AS ov_title, ov.`amazon_description` AS ov_description,
                    ov.`manufacturer` AS ov_manufacturer,
                    ov.`amazon_size` AS ov_size, ov.`model_name` AS ov_model_name,
                    ov.`gpsr_contact` AS ov_gpsr_contact, ov.`gpsr_safe` AS ov_gpsr_safe,
                    ov.`marketplace_settings` AS ov_marketplace_settings,
                    ov.`bullet_points` AS ov_bullet_points,
                    ov.`condition_type` AS ov_condition_type,
                    ov.`condition_note` AS ov_condition_note,
                    ov.`sync_price` AS ov_sync_price, ov.`sync_quantity` AS ov_sync_quantity,
                    ov.`gtin_exempt` AS ov_gtin_exempt, ov.`stock_buffer` AS ov_stock_buffer
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` p'
             . $this->listingJoins('p') . '
             WHERE p.`id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere('p') . '
               AND p.`ps_exists` = 1 AND p.`sync_direction` IN (\'ps_only\', \'conflict\')'
             . $this->syncSwitchWhere() . $this->sendableWhere() . '
             ORDER BY p.`is_parent` DESC, p.`seller_sku` ASC
             LIMIT ' . $limit
        );
        if (!is_array($rows)) {
            $rows = [];
        }
        $rows = $this->holdRepricedPrices($this->adaptRowsForMarketplace($this->withCombinationSettings($rows)));

        if (empty($rows)) {
            $notice = AmazonI18n::get()->l('Nothing to push. Run "Sync PS to Amazon" first, and make sure some rows are marked PS only or Conflict.', 'amazonproductsync');
            if ($onlyWithAsin) {
                $notice .= ' ' . AmazonI18n::get()->l('Note: "Export only products with ASIN" is enabled.', 'amazonproductsync');
            }
            $this->notices[] = $notice;
        }

        $results = [];
        $pushed = 0;
        $failed = 0;
        $skipped = 0;
        $pushedProductIds = [];
        foreach ($rows as $r) {
            $res = $this->pushOne($r);
            $results[] = $res;
            if ($res['status'] === 'ACCEPTED') {
                ++$pushed;
                if (!empty($r['id_product'])) {
                    $pushedProductIds[] = (int) $r['id_product'];
                }
            } elseif ($res['status'] === 'SKIPPED') {
                ++$skipped;
            } else {
                ++$failed;
            }
        }

        // Synced products leave the change queue (they're no longer "modified").
        AmazonListingSettings::deactivateQueued($pushedProductIds);

        if ($this->useMock) {
            $this->notices[] = 'MOCK MODE: submissions are simulated — no real Amazon call was made.';
        }

        return [
            'candidates' => count($rows),
            'pushed' => $pushed,
            'failed' => $failed,
            'skipped' => $skipped,
            'results' => $results,
        ];
    }

    /**
     * Submit a single product to Amazon with full listing data.
     *
     * @return array array('sku' => string, 'status' => string, 'issues' => string)
     */
    private function pushOne($r)
    {
        $sku = $r['seller_sku'];

        if ($this->useMock) {
            return ['sku' => $sku, 'status' => 'ACCEPTED', 'issues' => '(mock) submission accepted'];
        }
        if ($this->sellerId === '') {
            return [
                'sku' => $sku,
                'status' => 'SKIPPED',
                'issues' => AmazonI18n::get()->l('Your seller ID is missing. Click "Connect to Amazon" in Settings > Connection to fill it in.', 'amazonproductsync'),
            ];
        }

        // Price-only / quantity-only modes send a partial PATCH instead of a
        // full listing replace.
        $syncMode = (string) AmzproShop::get('AMZPRO_SYNC_MODE', $this->shopId());
        if (($syncMode === 'price' || $syncMode === 'quantity') && empty($r['is_parent'])) {
            $body = $this->buildPatchBody($r, $syncMode);
            $resp = $this->client->request(
                'PATCH',
                '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
                ['marketplaceIds' => $this->marketplaceId],
                $body
            );
            if ($resp === false) {
                return ['sku' => $sku, 'status' => 'ERROR', 'issues' => (string) $this->client->getLastError()];
            }
            $status = (is_array($resp['body']) && isset($resp['body']['status']))
                ? $resp['body']['status'] : ('HTTP ' . $resp['status']);
            $issues = (is_array($resp['body']) && isset($resp['body']['issues']))
                ? json_encode($resp['body']['issues']) : '';

            return ['sku' => $sku, 'status' => $status, 'issues' => $issues];
        }

        // Optional: delete the listing entirely when it runs out of stock
        // (instead of publishing quantity 0). Parents are never deleted.
        // Skipped while "force all quantities to zero" is on — that mode means
        // "publish 0 everywhere", not "delist the whole catalog".
        if (AmzproShop::get('AMZPRO_DELETE_WHEN_OOS', $this->shopId())
            && !AmzproShop::get('AMZPRO_FORCE_ZERO_QTY', $this->shopId())
            && empty($r['is_parent'])
            && AmazonSpApiClient::effectiveQuantity($r['ps_quantity'], null, self::rowStockBuffer($r)) <= 0) {
            $resp = $this->client->request(
                'DELETE',
                '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
                ['marketplaceIds' => $this->marketplaceId]
            );
            if ($resp === false) {
                return ['sku' => $sku, 'status' => 'ERROR', 'issues' => (string) $this->client->getLastError()];
            }
            $status = (is_array($resp['body']) && isset($resp['body']['status']))
                ? $resp['body']['status'] : ('HTTP ' . $resp['status']);

            return [
                'sku' => $sku,
                'status' => $status,
                'issues' => AmazonI18n::get()->l('Out of stock: listing deletion requested.', 'amazonproductsync'),
            ];
        }

        // A listing already live on Amazon gets its price and stock only,
        // as a partial update: a full replace would drop what the seller set
        // up in Seller Central (shipping template, handling time, ...) and,
        // with a product type, overwrite the Amazon page with the shop's
        // texts. Full data goes to an existing listing only with a product
        // type and "Existing Amazon listings: full data" (1.6.29).
        if ($this->updatesOfferOnly($r)) {
            return $this->patchExistingOffer($r);
        }

        $body = $this->buildListingRequestBody($r);
        if (isset($body['_skip'])) {
            return ['sku' => $sku, 'status' => 'SKIPPED', 'issues' => $body['_skip']];
        }

        $resp = $this->client->request(
            'PUT',
            '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
            ['marketplaceIds' => $this->marketplaceId],
            $body
        );

        if ($resp === false) {
            return ['sku' => $sku, 'status' => 'ERROR', 'issues' => (string) $this->client->getLastError()];
        }
        if (!is_array($resp['body'])) {
            return ['sku' => $sku, 'status' => 'HTTP ' . $resp['status'], 'issues' => (string) $resp['body']];
        }

        $status = isset($resp['body']['status']) ? $resp['body']['status'] : ('HTTP ' . $resp['status']);
        $issues = isset($resp['body']['issues']) ? json_encode($resp['body']['issues']) : '';

        return ['sku' => $sku, 'status' => $status, 'issues' => $issues];
    }

    /**
     * Price and stock of a listing that is already on Amazon, as a partial
     * update (the same one the real-time stock hook sends). The product's
     * "sync price" / "sync quantity" switches are honoured.
     *
     * @return array array('sku' => string, 'status' => string, 'issues' => string)
     */
    private function patchExistingOffer($r)
    {
        $sku = $r['seller_sku'];
        $body = $this->existingOfferBody($r);
        if ($body === null) {
            return ['sku' => $sku, 'status' => 'SKIPPED', 'issues' => $this->bothSwitchedOff()];
        }
        $resp = $this->client->request(
            'PATCH',
            '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
            ['marketplaceIds' => $this->marketplaceId],
            $body
        );
        if ($resp === false) {
            return ['sku' => $sku, 'status' => 'ERROR', 'issues' => (string) $this->client->getLastError()];
        }
        $status = (is_array($resp['body']) && isset($resp['body']['status']))
            ? $resp['body']['status'] : ('HTTP ' . $resp['status']);
        $issues = (is_array($resp['body']) && isset($resp['body']['issues']))
            ? json_encode($resp['body']['issues']) : '';

        return ['sku' => $sku, 'status' => $status, 'issues' => $issues];
    }

    /**
     * Whether a row is a live listing that gets its price and stock only.
     * On a marketplace added under Multi-Account that is always so: its page
     * is in another language than the shop's texts.
     */
    private function updatesOfferOnly($r)
    {
        if (empty($r['amazon_exists']) || !empty($r['is_parent'])) {
            return false;
        }
        if ($this->marketplaceKey() !== '') {
            return true;
        }
        $prepared = $this->applyProfile($r);

        return empty($prepared['amazon_product_type'])
            || (string) AmzproShop::get('AMZPRO_EXISTING_LISTINGS', $this->shopId()) !== 'full';
    }

    private function bothSwitchedOff()
    {
        return AmazonI18n::get()->l('Price and quantity sync are both switched off for this product.', 'amazonproductsync');
    }

    /**
     * Product type and patches updating a live listing's price and stock,
     * for the direct call and the feed alike.
     *
     * @return array|null null when both are switched off for the product
     */
    private function existingOfferBody($r)
    {
        $patches = [];
        if (!isset($r['ov_sync_price']) || (int) $r['ov_sync_price']) {
            $body = $this->buildPatchBody($r, 'price');
            $patches[] = $body['patches'][0];
        }
        if (empty($r['ov_is_fba']) && (!isset($r['ov_sync_quantity']) || (int) $r['ov_sync_quantity'])) {
            $body = $this->buildPatchBody($r, 'quantity');
            $patches[] = $body['patches'][0];
        }
        $priceOrStock = (bool) $patches;
        // GPSR data the live listing does not have yet goes with it.
        $options = $this->gpsrAttributes($r) ? $this->offerOptions() : null;
        if ($options && !empty($options['gpsr'])) {
            foreach ($this->gpsrAttributes($r, $options['gpsr']) as $name => $value) {
                $patches[] = ['op' => 'replace', 'path' => '/attributes/' . $name, 'value' => $value];
            }
        }
        if (!$priceOrStock && !$patches) {
            return null;
        }
        $type = !empty($r['listing_product_type']) ? $r['listing_product_type']
            : (!empty($r['amazon_product_type']) ? $r['amazon_product_type'] : 'PRODUCT');

        return ['productType' => $type, 'patches' => $patches];
    }

    /**
     * SKUs that would be removed from Amazon by deleteFromAmazon(), so the
     * merchant can review the list before anything is sent.
     *
     * @return array Rows with seller_sku, amazon_asin, ps_name and a reason
     */
    public function listDeletionCandidates($limit = 500)
    {
        $this->ensureTables();

        // Each row is judged in its own shop: a product that is not in the
        // shop, or is disabled there, has nothing to sell on that account.
        $rows = Db::getInstance()->executeS(
            'SELECT ap.`id_shop`, ap.`seller_sku`, ap.`amazon_asin`, ap.`ps_name`, ap.`id_product`,
                    ap.`ps_exists`, ap.`ps_quantity`, p.`active`,
                    ov.`sync` AS ov_sync
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` ap
             LEFT JOIN `' . _DB_PREFIX_ . 'product_shop` p
                 ON (p.`id_product` = ap.`id_product` AND p.`id_shop` = ap.`id_shop`)
             LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_product_setting` ov
                 ON (' . self::preferShopJoin(
                'amazonmarketplacepro_product_setting', 'ov',
                ['id_product' => 'ap.`id_product`'],
                'ap.`id_shop`'
            ) . ')
             WHERE ' . AmzproShop::sqlWhere('ap') . $this->marketplaceWhere('ap') . '
               AND ap.`amazon_exists` = 1
               AND (ap.`ps_exists` = 0
                    OR p.`id_product` IS NULL
                    OR p.`active` = 0
                    OR ov.`sync` = 0)
             ORDER BY ap.`seller_sku` ASC
             LIMIT ' . (int) $limit
        );
        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as &$r) {
            if ((int) $r['id_product'] === 0 || $r['active'] === null) {
                $r['reason'] = AmazonI18n::get()->l('No PrestaShop product with this SKU', 'amazonproductsync');
            } elseif (!(int) $r['active']) {
                $r['reason'] = AmazonI18n::get()->l('PrestaShop product is disabled', 'amazonproductsync');
            } else {
                $r['reason'] = AmazonI18n::get()->l('Excluded from Amazon sync on the product', 'amazonproductsync');
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Remove listings from Amazon.
     *
     * Deletion is destructive on Amazon's side (the offer goes, and with it
     * its history), so it never runs implicitly — the caller passes the exact
     * SKUs, which the UI takes from listDeletionCandidates().
     *
     * @param array $skus
     *
     * @return array array('requested' => int, 'deleted' => int, 'failed' => int, 'results' => array)
     */
    public function deleteFromAmazon($skus)
    {
        $this->ensureTables();
        $this->notices = [];

        $summary = ['requested' => 0, 'deleted' => 0, 'failed' => 0, 'results' => []];
        if (!is_array($skus) || empty($skus)) {
            return $summary;
        }
        if ($this->sellerId === '' && !$this->useMock) {
            $this->lastError = 'No seller id configured.';

            return $summary;
        }

        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            ++$summary['requested'];

            if ($this->useMock) {
                ++$summary['deleted'];
                $summary['results'][] = ['sku' => $sku, 'status' => 'ACCEPTED', 'issues' => '(mock) deletion simulated'];
                continue;
            }

            $resp = $this->client->request(
                'DELETE',
                '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
                ['marketplaceIds' => $this->marketplaceId]
            );
            if ($resp === false) {
                ++$summary['failed'];
                $summary['results'][] = ['sku' => $sku, 'status' => 'ERROR', 'issues' => (string) $this->client->getLastError()];
                continue;
            }

            $status = (is_array($resp['body']) && isset($resp['body']['status']))
                ? $resp['body']['status'] : ('HTTP ' . $resp['status']);
            if ($resp['status'] < 300) {
                ++$summary['deleted'];
                // The listing is gone: stop treating it as present on Amazon.
                Db::getInstance()->execute(
                    'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
                     SET `amazon_exists` = 0, `sync_direction` = \'\',
                         `date_upd` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'
                     WHERE `seller_sku` = \'' . pSQL($sku) . '\'
                       AND `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere()
                );
            } else {
                ++$summary['failed'];
            }
            $summary['results'][] = [
                'sku' => $sku,
                'status' => $status,
                'issues' => (is_array($resp['body']) && isset($resp['body']['issues']))
                    ? json_encode($resp['body']['issues']) : '',
            ];
        }

        return $summary;
    }

    /**
     * Collect feed messages for every pending (ps_only / conflict) staged row.
     *
     * Reuses the exact same body building as the per-SKU push, so feed and
     * direct pushes always agree. Parents come first.
     *
     * @param int $limit
     *
     * @return array array('messages' => array, 'skipped' => array of array(sku, reason))
     */
    public function collectFeedMessages($limit = 500)
    {
        require_once dirname(__FILE__) . '/AmazonListingSettings.php';
        $this->ensureTables();

        $idShop = (int) $this->shopId();
        $exportLimit = (int) AmzproShop::get('AMZPRO_EXPORT_LIMIT', $idShop);
        if ($exportLimit > 0 && $exportLimit < (int) $limit) {
            $limit = $exportLimit;
        }
        $syncMode = (string) AmzproShop::get('AMZPRO_SYNC_MODE', $idShop);

        $rows = Db::getInstance()->executeS(
            'SELECT p.`seller_sku`, p.`id_product`, p.`id_product_attribute`, p.`ps_name`, p.`ps_price`, p.`ps_quantity`,
                    p.`ps_description`, p.`ps_description_short`, p.`ps_manufacturer`,
                    p.`ps_ean13`, p.`ps_id_category_default`, p.`ps_images`, p.`amazon_asin`,
                    p.`parent_sku`, p.`is_parent`, p.`variation_theme`, p.`variation_attributes`,
                    p.`ps_condition`, p.`ps_available_date`, p.`ps_list_price`,
                    p.`sale_price`, p.`sale_from`, p.`sale_to`,
                    p.`amazon_exists`, p.`amazon_product_type` AS listing_product_type,
                    cm.`amazon_product_type`, cm.`amazon_browse_node`, cm.`attributes_json`,
                    pr.`id_amazonmarketplacepro_profile` AS profile_id,
                    pr.`product_type` AS profile_product_type,
                    pr.`browse_nodes` AS profile_browse_nodes,
                    pr.`attributes_json` AS profile_attributes_json,
                    pr.`raw_attributes_json` AS profile_raw_attributes_json,
                    pr.`latency` AS profile_latency,
                    pr.`shipping_template` AS profile_shipping_template,
                    pr.`gtin_exemption` AS profile_gtin_exemption,
                    ov.`asin` AS ov_asin, ov.`is_fba` AS ov_is_fba,
                    ov.`lead_time` AS ov_lead_time, ov.`gift_option` AS ov_gift_option,
                    ov.`transparency_code` AS ov_transparency_code,
                    ov.`shipping_template` AS ov_shipping_template,
                    ov.`browse_node` AS ov_browse_node, ov.`brand` AS ov_brand,
                    ov.`amazon_title` AS ov_title, ov.`amazon_description` AS ov_description,
                    ov.`manufacturer` AS ov_manufacturer,
                    ov.`amazon_size` AS ov_size, ov.`model_name` AS ov_model_name,
                    ov.`gpsr_contact` AS ov_gpsr_contact, ov.`gpsr_safe` AS ov_gpsr_safe,
                    ov.`marketplace_settings` AS ov_marketplace_settings,
                    ov.`bullet_points` AS ov_bullet_points,
                    ov.`condition_type` AS ov_condition_type,
                    ov.`condition_note` AS ov_condition_note,
                    ov.`sync_price` AS ov_sync_price, ov.`sync_quantity` AS ov_sync_quantity,
                    ov.`gtin_exempt` AS ov_gtin_exempt, ov.`stock_buffer` AS ov_stock_buffer
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` p'
             . $this->listingJoins('p') . '
             WHERE p.`id_shop` = ' . $idShop . $this->marketplaceWhere('p') . '
               AND p.`ps_exists` = 1 AND p.`sync_direction` IN (\'ps_only\', \'conflict\')'
             . $this->syncSwitchWhere() . $this->sendableWhere() . '
             ORDER BY p.`is_parent` DESC, p.`seller_sku` ASC
             LIMIT ' . (int) $limit
        );
        if (!is_array($rows)) {
            $rows = [];
        }

        $rows = $this->holdRepricedPrices($this->adaptRowsForMarketplace($this->withCombinationSettings($rows)));

        $messages = [];
        $skipped = [];
        $idProducts = [];
        $messageId = 1;

        foreach ($rows as $r) {
            $sku = $r['seller_sku'];

            // Price-only / quantity-only modes patch the offer instead of
            // replacing the whole listing. Parents carry no offer — skip them.
            if ($syncMode === 'price' || $syncMode === 'quantity') {
                if (!empty($r['is_parent'])) {
                    continue;
                }
                $messages[] = array_merge(
                    [
                        'messageId' => $messageId++,
                        'sku' => $sku,
                        'operationType' => 'PATCH',
                    ],
                    $this->buildPatchBody($r, $syncMode)
                );
                $idProducts[] = (int) $r['id_product'];
                continue;
            }

            if (AmzproShop::get('AMZPRO_DELETE_WHEN_OOS', $idShop)
                && !AmzproShop::get('AMZPRO_FORCE_ZERO_QTY', $idShop)
                && empty($r['is_parent'])
                && AmazonSpApiClient::effectiveQuantity($r['ps_quantity'], null, self::rowStockBuffer($r)) <= 0) {
                $messages[] = [
                    'messageId' => $messageId++,
                    'sku' => $sku,
                    'operationType' => 'DELETE',
                    'productType' => 'PRODUCT',
                ];
                $idProducts[] = (int) $r['id_product'];
                continue;
            }

            // A live listing: price and stock only, as in pushOne().
            if ($this->updatesOfferOnly($r)) {
                $body = $this->existingOfferBody($r);
                if ($body === null) {
                    $skipped[] = ['sku' => $sku, 'reason' => $this->bothSwitchedOff()];
                    continue;
                }
                $messages[] = array_merge(
                    ['messageId' => $messageId++, 'sku' => $sku, 'operationType' => 'PATCH'],
                    $body
                );
                $idProducts[] = (int) $r['id_product'];
                continue;
            }

            $body = $this->buildListingRequestBody($r);
            if (isset($body['_skip'])) {
                $skipped[] = ['sku' => $sku, 'reason' => $body['_skip']];
                continue;
            }

            $messages[] = array_merge(
                [
                    'messageId' => $messageId++,
                    'sku' => $sku,
                    'operationType' => 'UPDATE',
                ],
                $body
            );
            $idProducts[] = (int) $r['id_product'];
        }

        return ['messages' => $messages, 'skipped' => $skipped, 'id_products' => $idProducts];
    }

    /**
     * Partial update body (price-only or quantity-only sync mode) for both the
     * Listings Items PATCH call and JSON_LISTINGS_FEED PATCH messages.
     *
     * @param array $r Staged row
     * @param string $mode 'price' | 'quantity'
     *
     * @return array array('productType' => ..., 'patches' => array(...))
     */
    private function buildPatchBody($r, $mode)
    {
        if ($mode === 'quantity') {
            $patch = [
                'op' => 'replace',
                'path' => '/attributes/fulfillment_availability',
                'value' => [[
                    'fulfillment_channel_code' => 'DEFAULT',
                    'quantity' => AmazonSpApiClient::effectiveQuantity($r['ps_quantity'], null, self::rowStockBuffer($r)),
                    'marketplace_id' => $this->marketplaceId,
                ]],
            ];
        } else {
            $offer = [
                'currency' => AmazonSpApiClient::currencyForMarketplace($this->marketplaceId),
                'marketplace_id' => $this->marketplaceId,
                'our_price' => [[
                    'schedule' => [['value_with_tax' => (float) $r['ps_price']]],
                ]],
            ];
            $patch = [
                'op' => 'replace',
                'path' => '/attributes/purchasable_offer',
                'value' => [$offer],
            ];
        }

        return [
            'productType' => !empty($r['amazon_product_type']) ? $r['amazon_product_type'] : 'PRODUCT',
            'patches' => [$patch],
        ];
    }

    /**
     * Build the Listings Items API request body for a staged row.
     *
     * Handles the four listing shapes: variation parent, variation child,
     * standalone full listing, and offer-only fallback.
     *
     * @param array $r Staged product row
     *
     * @return array Request body; contains a '_skip' key with a reason when
     *               the row cannot be pushed at all
     */
    private function buildListingRequestBody($r)
    {
        // A profile bound to the product's category wins over the simpler
        // category mapping; both feed the same builders below.
        $r = $this->applyProfile($r);

        // Determine if we can do a full listing or offer-only
        $hasProductType = !empty($r['amazon_product_type']);

        // Parse images from JSON
        $images = [];
        if (!empty($r['ps_images'])) {
            $decoded = json_decode($r['ps_images'], true);
            if (is_array($decoded)) {
                $images = $decoded;
            }
        }

        // Build bullet points: the per-product list wins, else derive them
        // from the short description.
        $bulletPoints = [];
        if (!empty($r['ov_bullet_points'])) {
            foreach (preg_split('/[\r\n]+/', (string) $r['ov_bullet_points']) as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $bulletPoints[] = $line;
                }
            }
        }
        $shortDesc = isset($r['ps_description_short']) ? strip_tags(trim((string) $r['ps_description_short'])) : '';
        if (empty($bulletPoints) && $shortDesc !== '') {
            // Split by periods or newlines into bullet points
            $parts = preg_split('/[\r\n]+|(?<=\.)\s+/', $shortDesc);
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part !== '' && $part !== '.') {
                    $bulletPoints[] = $part;
                }
            }
        }
        // Cap at 5 bullet points (Amazon limit)
        $bulletPoints = array_slice($bulletPoints, 0, 5);

        $isParent = !empty($r['is_parent']);
        $parentSku = isset($r['parent_sku']) ? trim((string) $r['parent_sku']) : '';
        $variationTheme = isset($r['variation_theme']) ? trim((string) $r['variation_theme']) : '';

        // Another marketplace and an ASIN: the page exists there already, in
        // its own language. Only the offer is added; the shop's texts would
        // be in the wrong language (1.6.31).
        if (!$isParent && $this->marketplaceKey() !== '' && !empty($r['amazon_asin'])) {
            return $this->buildOfferOnlyBody($r);
        }

        // Build the listing body
        if ($isParent) {
            // Variation parent: a non-sellable listing that groups the children.
            // Amazon requires full product data for parents — offer-only is impossible.
            if (!$hasProductType) {
                return ['_skip' => sprintf(
                    AmazonI18n::get()->l('Variation parent needs a category mapping (Amazon product type). Map category #%d first.', 'amazonproductsync'),
                    (int) $r['ps_id_category_default']
                )];
            }
            $body = $this->buildFullListingBody($r, $bulletPoints, $images);
            // Parents carry no offer or stock.
            unset($body['attributes']['purchasable_offer']);
            unset($body['attributes']['fulfillment_availability']);
            $body['attributes']['parentage_level'] = [[
                'value' => 'parent',
                'marketplace_id' => $this->marketplaceId,
            ]];
            $body['attributes']['variation_theme'] = [[
                'name' => $variationTheme,
                'marketplace_id' => $this->marketplaceId,
            ]];
        } elseif ($parentSku !== '' && $hasProductType) {
            // Variation child: full listing linked to its parent.
            $body = $this->buildFullListingBody($r, $bulletPoints, $images);
            $body['attributes']['parentage_level'] = [[
                'value' => 'child',
                'marketplace_id' => $this->marketplaceId,
            ]];
            $body['attributes']['child_parent_sku_relationship'] = [[
                'child_relationship_type' => 'variation',
                'parent_sku' => $parentSku,
                'marketplace_id' => $this->marketplaceId,
            ]];
            $body['attributes']['variation_theme'] = [[
                'name' => $variationTheme,
                'marketplace_id' => $this->marketplaceId,
            ]];
            // Variation axes (color / size values from the PS combination)
            $varAttrs = [];
            if (!empty($r['variation_attributes'])) {
                $decoded = json_decode($r['variation_attributes'], true);
                if (is_array($decoded)) {
                    $varAttrs = $decoded;
                }
            }
            foreach ($varAttrs as $attrKey => $attrValue) {
                $body['attributes'][$attrKey] = [[
                    'value' => $attrValue,
                    'marketplace_id' => $this->marketplaceId,
                ]];
            }
        } elseif ($hasProductType && AmzproShop::get('AMZPRO_EXTENDED_DATA', $this->shopId()) !== '0') {
            // Standalone full listing with all attributes
            $body = $this->buildFullListingBody($r, $bulletPoints, $images);
        } else {
            // Offer-only (price + stock). For variation children without a
            // category mapping this updates price/stock but cannot create the
            // parent/child relationship.
            $body = $this->buildOfferOnlyBody($r);
        }

        return $body;
    }

    /**
     * Build a full listing body with title, description, bullets, brand, images, category.
     */
    private function buildFullListingBody($r, $bulletPoints, $images)
    {
        require_once dirname(__FILE__) . '/AmazonListingSettings.php';
        $idProduct = isset($r['id_product']) ? (int) $r['id_product'] : 0;

        // Products marked Fulfilled-by-Amazon carry no merchant quantity:
        // Amazon owns the stock for that channel.
        $availability = !empty($r['ov_is_fba'])
            ? ['fulfillment_channel_code' => AmazonSpApiClient::fbaChannelCode($this->marketplaceId)]
            : [
                'fulfillment_channel_code' => 'DEFAULT',
                'quantity' => AmazonSpApiClient::effectiveQuantity($r['ps_quantity'], null, self::rowStockBuffer($r)),
            ];
        // Handling time: profile default first, then the
        // category/manufacturer/supplier cascade and the module default.
        $delay = (isset($r['profile_latency']) && (int) $r['profile_latency'] >= 0)
            ? (int) $r['profile_latency']
            : AmazonListingSettings::resolveDelay($idProduct);
        if ($delay > 0 && empty($r['ov_is_fba'])) {
            $availability['lead_time_to_ship_max_days'] = $delay;
        }

        // Condition precedence: the product's own override, then the mapping
        // of its PrestaShop condition, then the global default.
        $condition = '';
        if (!empty($r['ov_condition_type'])) {
            $condition = (string) $r['ov_condition_type'];
        } elseif (!empty($r['ps_condition'])) {
            $condition = AmazonListingSettings::mapCondition($r['ps_condition']);
        }
        if ($condition === '') {
            $condition = AmazonSpApiClient::listingCondition();
        }

        $attributes = [
            'condition_type' => [['value' => $condition]],
            'item_name' => [[
                'value' => $this->composeTitle($r),
                'marketplace_id' => $this->marketplaceId,
            ]],
            'purchasable_offer' => [[
                'currency' => AmazonSpApiClient::currencyForMarketplace($this->marketplaceId),
                'marketplace_id' => $this->marketplaceId,
                'our_price' => [[
                    'schedule' => [['value_with_tax' => (float) $r['ps_price']]],
                ]],
            ]],
            'fulfillment_availability' => [$availability],
        ];

        // Condition note: per-product text wins over the global one.
        $condNote = !empty($r['ov_condition_note'])
            ? trim((string) $r['ov_condition_note'])
            : $this->conditionNote($condition);
        if ($condNote !== '') {
            $attributes['condition_note'] = [[
                'value' => $condNote,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        $attributes += $this->gpsrAttributes($r);

        // Country of origin (from the manufacturer rule)
        $coo = AmazonListingSettings::resolveCountryOfOrigin($idProduct);
        if ($coo !== '') {
            $attributes['country_of_origin'] = [[
                'value' => $coo,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Description
        $desc = isset($r['ps_description']) ? strip_tags(trim((string) $r['ps_description'])) : '';
        if ($desc !== '') {
            // Amazon limit: 2000 chars for most categories
            $desc = Tools::substr($desc, 0, 2000);
            $attributes['product_description'] = [[
                'value' => $desc,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Bullet points
        if (!empty($bulletPoints)) {
            $bpArr = [];
            foreach ($bulletPoints as $bp) {
                $bpArr[] = [
                    'value' => Tools::substr($bp, 0, 500),
                    'marketplace_id' => $this->marketplaceId,
                ];
            }
            $attributes['bullet_point'] = $bpArr;
        }

        // Brand / manufacturer
        $brand = isset($r['ps_manufacturer']) ? trim((string) $r['ps_manufacturer']) : '';
        if ($brand !== '') {
            $attributes['brand'] = [[
                'value' => $brand,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Manufacturer, when the product names one of its own for Amazon.
        if (!empty($r['ov_manufacturer'])) {
            $attributes['manufacturer'] = [[
                'value' => trim((string) $r['ov_manufacturer']),
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // EAN / UPC / GTIN, by the barcode's length (AmazonListingSettings::barcode()).
        $barcode = AmazonListingSettings::barcode(isset($r['ps_ean13']) ? $r['ps_ean13'] : '');
        if ($barcode !== null) {
            $attributes['externally_assigned_product_identifier'] = [[
                // The listing schema's values are lower case (ean, upc, gtin).
                'type' => strtolower($barcode['type']),
                'value' => $barcode['value'],
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Images are optional: hosting them costs Amazon a fetch per SKU, so
        // large catalogues often push them once and then sync offers only.
        if (AmzproShop::get('AMZPRO_SEND_IMAGES', $this->shopId()) !== '0') {
            if (!empty($images) && isset($images[0])) {
                $attributes['main_product_image_locator'] = [[
                    'media_location' => $images[0],
                    'marketplace_id' => $this->marketplaceId,
                ]];
            }
            for ($i = 1; $i < min(count($images), 6); ++$i) {
                $key = 'other_product_image_locator_' . $i;
                $attributes[$key] = [[
                    'media_location' => $images[$i],
                    'marketplace_id' => $this->marketplaceId,
                ]];
            }
        }

        // Sale price with its window: Amazon stores the schedule and applies
        // the discount only while it is open.
        $this->applyPricingExtras($attributes, $r);

        // A product Amazon does not have yet must come with a list price
        // without VAT (1.6.30); without a pre-discount price it is the price
        // itself. A list price in the profile's attributes still wins.
        if (!isset($attributes['list_price']) && empty($r['amazon_asin']) && empty($r['amazon_exists'])
            && (float) $r['ps_price'] > 0) {
            $attributes['list_price'] = $this->listPriceAttribute((float) $r['ps_price'], $idProduct);
        }

        // Preorder: a future availability date becomes Amazon's restock date.
        if (AmzproShop::get('AMZPRO_PREORDER', $this->shopId()) && !empty($r['ps_available_date'])
            && isset($attributes['fulfillment_availability'][0])
            && strtotime($r['ps_available_date']) > time()) {
            $attributes['fulfillment_availability'][0]['restock_date'] =
                date('Y-m-d', strtotime($r['ps_available_date']));
        }

        // Gift wrap / gift message availability
        if (!empty($r['ov_gift_option'])) {
            $attributes['is_gift_wrap_available'] = [[
                'value' => true, 'marketplace_id' => $this->marketplaceId,
            ]];
            $attributes['is_gift_message_available'] = [[
                'value' => true, 'marketplace_id' => $this->marketplaceId,
            ]];
        }
        // Amazon Transparency programme code
        if (!empty($r['ov_transparency_code'])) {
            $attributes['transparency_code'] = [[
                'value' => (string) $r['ov_transparency_code'],
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Per-product opt-outs: leave price and/or stock untouched on Amazon.
        if (isset($r['ov_sync_price']) && !(int) $r['ov_sync_price']) {
            unset($attributes['purchasable_offer']);
        }
        if (isset($r['ov_sync_quantity']) && !(int) $r['ov_sync_quantity']) {
            unset($attributes['fulfillment_availability']);
        }

        // Amazon browse nodes (profile or category mapping). Amazon accepts
        // several; the merchant separates them with a comma or semicolon.
        $nodes = isset($r['amazon_browse_node']) ? trim((string) $r['amazon_browse_node']) : '';
        if ($nodes !== '') {
            $nodeValues = [];
            foreach (preg_split('/[;,]/', $nodes) as $node) {
                $node = trim($node);
                if ($node !== '') {
                    $nodeValues[] = ['value' => $node, 'marketplace_id' => $this->marketplaceId];
                }
            }
            if (!empty($nodeValues)) {
                $attributes['recommended_browse_nodes'] = $nodeValues;
            }
        }

        // Brand-registered sellers can list without an EAN/UPC when Amazon
        // granted them a GTIN exemption: for a profile's product type, or
        // for one product (own brand).
        if (!empty($r['profile_gtin_exemption']) || !empty($r['ov_gtin_exempt'])) {
            unset($attributes['externally_assigned_product_identifier']);
            $attributes['supplier_declared_has_product_identifier_exemption'] = [[
                'value' => true,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Profile attribute map (schema-driven: PrestaShop field, Amazon
        // allowed value, or a fixed literal per attribute).
        if (!empty($r['profile_attributes_json'])) {
            require_once dirname(__FILE__) . '/AmazonProfile.php';
            $profileAttrs = json_decode($r['profile_attributes_json'], true);
            $sync = $this;
            $resolved = AmazonProfile::resolveAttributes(
                $profileAttrs,
                $r,
                $this->marketplaceId,
                function ($idProduct, $featureName) use ($sync) {
                    return $sync->featureValue($idProduct, $featureName);
                }
            );
            foreach ($resolved as $attrName => $attrValue) {
                if (!isset($attributes[$attrName])) {
                    $attributes[$attrName] = $attrValue;
                }
            }
        }

        // Merge the category's attribute template (product-type specific
        // required fields, GPSR/compliance data, etc.)
        $attributes = $this->applyAttributeTemplate($attributes, $r);

        // The product's own size and model name, ahead of the profile's: they
        // differ between products that share everything else (1.6.31). A
        // combination's size is its own.
        foreach (['ov_size' => 'size', 'ov_model_name' => 'model_name'] as $field => $attrName) {
            if (isset($r[$field]) && trim((string) $r[$field]) !== '' && empty($r['id_product_attribute'])) {
                $attributes[$attrName] = [[
                    'value' => trim((string) $r[$field]),
                    'marketplace_id' => $this->marketplaceId,
                ]];
            }
        }

        // Shipping template: the profile's own template wins, then the
        // price/weight ranges, then the single configured template.
        $template = (!empty($r['profile_shipping_template']))
            ? (string) $r['profile_shipping_template']
            : AmazonListingSettings::resolveShippingTemplate(
                (float) $r['ps_price'], $this->productWeight($r)
            );
        $attributes = AmazonSpApiClient::enrichOfferAttributes(
            $attributes, $this->marketplaceId, (float) $r['ps_price'], $template
        );
        AmazonListingSettings::applyBusinessPricing(
            $attributes, $this->marketplaceId, (float) $r['ps_price'],
            $idProduct, isset($r['id_product_attribute']) ? (int) $r['id_product_attribute'] : 0
        );

        return [
            'productType' => $r['amazon_product_type'],
            'requirements' => 'LISTING',
            'attributes' => $this->applyShippingTemplate($attributes, $r),
        ];
    }

    /**
     * Fold a matched listing profile into a staged row.
     *
     * The profile's product type, browse nodes, latency and shipping template
     * take precedence over the category mapping's; its attribute map is kept
     * separately so buildFullListingBody can resolve it per product.
     */
    private function applyProfile($r)
    {
        if (!empty($r['profile_id'])) {
            if (!empty($r['profile_product_type'])) {
                $r['amazon_product_type'] = $r['profile_product_type'];
            }
            if (!empty($r['profile_browse_nodes'])) {
                $r['amazon_browse_node'] = $r['profile_browse_nodes'];
            }
            // The profile's raw JSON escape hatch replaces the category one.
            if (!empty($r['profile_raw_attributes_json'])) {
                $r['attributes_json'] = $r['profile_raw_attributes_json'];
            }
        }

        // Per-product overrides sit above everything else.
        if (!empty($r['ov_browse_node'])) {
            $r['amazon_browse_node'] = $r['ov_browse_node'];
        }
        if (!empty($r['ov_brand'])) {
            $r['ps_manufacturer'] = $r['ov_brand'];
        }
        // Amazon's own title and description (1.6.29). The title is the
        // product's, so a combination keeps its own name with its values.
        if (!empty($r['ov_title']) && empty($r['id_product_attribute']) && empty($r['parent_sku'])) {
            $r['ps_name'] = $r['ov_title'];
            $r['title_fixed'] = 1;
        }
        if (isset($r['ov_description']) && trim((string) $r['ov_description']) !== '') {
            $r['ps_description'] = $r['ov_description'];
        }
        if (!empty($r['ov_asin'])) {
            $r['amazon_asin'] = $r['ov_asin'];
        }
        if (isset($r['ov_lead_time']) && (int) $r['ov_lead_time'] >= 0) {
            $r['profile_latency'] = (int) $r['ov_lead_time'];
        }
        if (!empty($r['ov_shipping_template'])) {
            $r['profile_shipping_template'] = $r['ov_shipping_template'];
        }

        return $r;
    }

    /**
     * Listing title, composed per the configured format.
     *
     * Amazon's own guideline is "Brand - Product name - Attributes"; shops
     * whose product names are already optimised keep them untouched.
     */
    private function composeTitle($r)
    {
        $name = trim((string) $r['ps_name']);
        if (!empty($r['title_fixed'])
            || AmzproShop::get('AMZPRO_TITLE_FORMAT', $this->shopId()) !== 'brand_name_attrs') {
            return Tools::substr($name, 0, 200);
        }

        $brand = isset($r['ps_manufacturer']) ? trim((string) $r['ps_manufacturer']) : '';
        // The staged name already carries the combination's attribute values.
        $title = ($brand !== '' && stripos($name, $brand) !== 0)
            ? $brand . ' - ' . $name
            : $name;

        return Tools::substr($title, 0, 200);
    }

    /**
     * Add the sale schedule and the strikethrough list price to a body that
     * already carries a purchasable_offer.
     *
     * @param array $attributes by reference
     * @param array $r staged row
     */
    private function applyPricingExtras(&$attributes, $r)
    {
        if (!isset($attributes['purchasable_offer'][0])) {
            return;
        }

        if ((float) $r['sale_price'] > 0 && !empty($r['sale_from']) && !empty($r['sale_to'])) {
            $attributes['purchasable_offer'][0]['discounted_price'] = [[
                'schedule' => [[
                    'value_with_tax' => (float) $r['sale_price'],
                    'start_at' => date('c', strtotime($r['sale_from'] . ' 00:00:00')),
                    'end_at' => date('c', strtotime($r['sale_to'] . ' 23:59:59')),
                ]],
            ]];
        }

        // The pre-discount shop price becomes Amazon's crossed-out list price.
        if (AmzproShop::get('AMZPRO_SEND_LIST_PRICE', $this->shopId()) && (float) $r['ps_list_price'] > 0
            && (float) $r['ps_list_price'] > (float) $r['ps_price']) {
            $attributes['list_price'] = $this->listPriceAttribute(
                AmazonListingSettings::applyRounding($r['ps_list_price']),
                isset($r['id_product']) ? (int) $r['id_product'] : 0
            );
        }
    }

    /**
     * Amazon's list price: the price with VAT and the same without it, as
     * the listing schema asks for both (1.6.30).
     *
     * @param float $gross the price as sent to Amazon (VAT included)
     * @param int $idProduct for the product's tax rate
     */
    private function listPriceAttribute($gross, $idProduct)
    {
        $rate = $idProduct > 0 ? (float) Tax::getProductTaxRate((int) $idProduct, null, AmzproShop::context()) : 0.0;

        return [[
            'value' => round((float) $gross / (1 + $rate / 100), 2),
            'value_with_tax' => round((float) $gross, 2),
            'currency' => AmazonSpApiClient::currencyForMarketplace($this->marketplaceId),
            'marketplace_id' => $this->marketplaceId,
        ]];
    }

    /** Condition note for a non-new listing condition, or ''. */
    private function conditionNote($condition = null)
    {
        if ($condition === null) {
            $condition = AmazonSpApiClient::listingCondition();
        }
        if (strpos($condition, 'used') === 0 || strpos($condition, 'collectible') === 0) {
            return trim((string) AmzproShop::get('AMZPRO_COND_NOTE_USED', $this->shopId()));
        }
        if (strpos($condition, 'refurbished') === 0) {
            return trim((string) AmzproShop::get('AMZPRO_COND_NOTE_REFURB', $this->shopId()));
        }

        return '';
    }

    /** Product (+combination impact) weight for shipping-template ranges. */
    private function productWeight($r)
    {
        $idProduct = isset($r['id_product']) ? (int) $r['id_product'] : 0;
        if (!$idProduct) {
            return 0.0;
        }
        $idPa = isset($r['id_product_attribute']) ? (int) $r['id_product_attribute'] : 0;

        $weight = (float) Db::getInstance()->getValue(
            'SELECT `weight` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . $idProduct
        );
        if ($idPa) {
            // The combination's weight impact as the shop has it.
            $weight += (float) Db::getInstance()->getValue(
                'SELECT IFNULL(pas.`weight`, pa.`weight`)
                 FROM `' . _DB_PREFIX_ . 'product_attribute` pa
                 LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute_shop` pas
                     ON (pas.`id_product_attribute` = pa.`id_product_attribute`
                         AND pas.`id_shop` = ' . (int) $this->shopId() . ')
                 WHERE pa.`id_product_attribute` = ' . $idPa
            );
        }

        return $weight;
    }

    /**
     * Merge the category mapping's attribute template into a listing body.
     *
     * Template format (JSON object on the category mapping):
     *   "attribute_name": "static value"          -> wrapped Amazon-style
     *   "attribute_name": "feature:Material"      -> value of that PS product feature
     *   "attribute_name": [ ...raw structure... ] -> passed through unchanged
     *
     * Values resolving to '' are skipped. Existing attributes are not
     * overwritten by scalar/feature entries; raw structures win.
     *
     * @param array $attributes Already-built listing attributes
     * @param array $r Staged row (needs attributes_json, id_product)
     *
     * @return array
     */
    private function applyAttributeTemplate($attributes, $r)
    {
        if (empty($r['attributes_json'])) {
            return $attributes;
        }
        $template = json_decode($r['attributes_json'], true);
        if (!is_array($template)) {
            return $attributes;
        }

        $idProduct = isset($r['id_product']) ? (int) $r['id_product'] : 0;

        foreach ($template as $attrName => $spec) {
            if (is_array($spec)) {
                // Raw Amazon structure — expert escape hatch, takes precedence.
                $attributes[$attrName] = $spec;
                continue;
            }

            if (isset($attributes[$attrName])) {
                continue; // don't overwrite computed attributes with simple values
            }

            $value = (string) $spec;
            if (strpos($value, 'feature:') === 0) {
                $value = $this->resolveFeatureValue($idProduct, trim(Tools::substr($value, 8)));
            }
            if ($value === '') {
                continue;
            }

            $attributes[$attrName] = [[
                'value' => $value,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        return $attributes;
    }

    /**
     * Value of a PrestaShop product feature (e.g. "Material") for a product.
     *
     * @return string '' when the product doesn't have the feature
     */
    /** Public wrapper so profile attribute resolution can read PS features. */
    public function featureValue($idProduct, $featureName)
    {
        return $this->resolveFeatureValue($idProduct, $featureName);
    }

    private function resolveFeatureValue($idProduct, $featureName)
    {
        if (!$idProduct || $featureName === '') {
            return '';
        }
        $idLang = $this->resolveListingLanguage();

        $value = Db::getInstance()->getValue(
            'SELECT fvl.`value`
             FROM `' . _DB_PREFIX_ . 'feature_product` fp
             INNER JOIN `' . _DB_PREFIX_ . 'feature_lang` fl
                 ON (fl.`id_feature` = fp.`id_feature` AND fl.`id_lang` = ' . $idLang . ')
             INNER JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl
                 ON (fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = ' . $idLang . ')
             WHERE fp.`id_product` = ' . (int) $idProduct . '
               AND fl.`name` = \'' . pSQL($featureName) . '\''
        );

        return (string) $value;
    }

    /**
     * Build an offer-only listing body (price + stock only).
     */
    private function buildOfferOnlyBody($r)
    {
        require_once dirname(__FILE__) . '/AmazonListingSettings.php';
        $idProduct = isset($r['id_product']) ? (int) $r['id_product'] : 0;

        $availability = !empty($r['ov_is_fba'])
            ? ['fulfillment_channel_code' => AmazonSpApiClient::fbaChannelCode($this->marketplaceId)]
            : [
                'fulfillment_channel_code' => 'DEFAULT',
                'quantity' => AmazonSpApiClient::effectiveQuantity($r['ps_quantity'], null, self::rowStockBuffer($r)),
            ];
        $delay = (isset($r['profile_latency']) && (int) $r['profile_latency'] >= 0)
            ? (int) $r['profile_latency']
            : AmazonListingSettings::resolveDelay($idProduct);
        if ($delay > 0 && empty($r['ov_is_fba'])) {
            $availability['lead_time_to_ship_max_days'] = $delay;
        }

        // Condition precedence: the product's own override, then the mapping
        // of its PrestaShop condition, then the global default.
        $condition = '';
        if (!empty($r['ov_condition_type'])) {
            $condition = (string) $r['ov_condition_type'];
        } elseif (!empty($r['ps_condition'])) {
            $condition = AmazonListingSettings::mapCondition($r['ps_condition']);
        }
        if ($condition === '') {
            $condition = AmazonSpApiClient::listingCondition();
        }

        $attributes = [
            'condition_type' => [['value' => $condition]],
            'purchasable_offer' => [[
                'currency' => AmazonSpApiClient::currencyForMarketplace($this->marketplaceId),
                'marketplace_id' => $this->marketplaceId,
                'our_price' => [[
                    'schedule' => [['value_with_tax' => (float) $r['ps_price']]],
                ]],
            ]],
            'fulfillment_availability' => [$availability],
        ];

        if (isset($r['ov_sync_price']) && !(int) $r['ov_sync_price']) {
            unset($attributes['purchasable_offer']);
        }
        if (isset($r['ov_sync_quantity']) && !(int) $r['ov_sync_quantity']) {
            unset($attributes['fulfillment_availability']);
        }

        $condNote = !empty($r['ov_condition_note'])
            ? trim((string) $r['ov_condition_note'])
            : $this->conditionNote($condition);
        if ($condNote !== '') {
            $attributes['condition_note'] = [[
                'value' => $condNote,
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        $this->applyPricingExtras($attributes, $r);

        // A known ASIN lets Amazon match the offer to the right catalog page.
        if (!empty($r['amazon_asin'])) {
            $attributes['merchant_suggested_asin'] = [[
                'value' => $r['amazon_asin'],
                'marketplace_id' => $this->marketplaceId,
            ]];
        }

        // Shipping template (price/weight ranges when enabled) + B2B offer
        $attributes = AmazonSpApiClient::enrichOfferAttributes(
            $attributes, $this->marketplaceId, (float) $r['ps_price'],
            AmazonListingSettings::resolveShippingTemplate(
                (float) $r['ps_price'], $this->productWeight($r)
            )
        );
        AmazonListingSettings::applyBusinessPricing(
            $attributes, $this->marketplaceId, (float) $r['ps_price'],
            $idProduct, isset($r['id_product_attribute']) ? (int) $r['id_product_attribute'] : 0
        );

        // Only what Amazon lists for offers: this body has no product data.
        $options = $this->gpsrAttributes($r) ? $this->offerOptions() : null;
        if ($options && !empty($options['gpsr'])) {
            $attributes += $this->gpsrAttributes($r, $options['gpsr']);
        }

        return [
            'productType' => 'PRODUCT',
            'requirements' => 'LISTING_OFFER_ONLY',
            'attributes' => $this->applyShippingTemplate($attributes, $r),
        ];
    }

    /**
     * Get category mappings for admin UI: the mappings for all shops, with
     * the shop's own mapping replacing the shared one for the same category
     * and marketplace. Each row carries id_shop (0 = applies to all shops).
     */
    public function getCategoryMappings()
    {
        $idShop = (int) AmzproShop::actingId();
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, AmzproShop::groupId($idShop), $idShop);
        $sql = 'SELECT cm.*, cl.`name` AS category_name
                FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_category_map` cm
                LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON (cl.`id_category` = cm.`id_category`
                        AND cl.`id_lang` = ' . $idLang . '
                        AND cl.`id_shop` = ' . $idShop . ')
                WHERE ' . AmzproShop::sqlShared('cm') . '
                ORDER BY cl.`name` ASC, cm.`id_shop` ASC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? AmzproShop::preferShopRows($rows, ['id_category', 'marketplace_id']) : [];
    }

    /**
     * Save a category mapping.
     */
    /**
     * Product type, browse nodes and attributes of a listing the seller
     * already has on Amazon, to start a category mapping for similar
     * products from (1.6.29). What belongs to that one item - its title,
     * texts, identifiers, pictures, offer and variation links - is left out;
     * the products sent with the mapping bring their own.
     *
     * @param string $sku
     *
     * @return array|false array('product_type', 'browse_nodes', 'attributes'); false with getLastError()
     */
    public function listingTemplate($sku)
    {
        $this->notices = [];
        $sku = trim((string) $sku);
        if ($sku === '' || $this->sellerId === '') {
            $this->lastError = AmazonI18n::get()->l('Enter the SKU of one of your Amazon listings.', 'amazonproductsync');

            return false;
        }
        $resp = $this->client->request(
            'GET',
            '/listings/2021-08-01/items/' . rawurlencode($this->sellerId) . '/' . rawurlencode($sku),
            ['marketplaceIds' => $this->marketplaceId, 'includedData' => 'summaries,attributes']
        );
        if ($resp === false || $resp['status'] >= 400 || !is_array($resp['body'])) {
            $this->lastError = sprintf(
                AmazonI18n::get()->l('Amazon has no listing with the SKU %s.', 'amazonproductsync'),
                $sku
            );

            return false;
        }
        $body = $resp['body'];
        $type = isset($body['summaries'][0]['productType']) ? (string) $body['summaries'][0]['productType'] : '';
        $asin = isset($body['summaries'][0]['asin']) ? (string) $body['summaries'][0]['asin'] : '';
        $attrs = (isset($body['attributes']) && is_array($body['attributes'])) ? $body['attributes'] : [];

        $out = $this->familyAttributes($attrs);
        $nodes = $this->browseNodesOf($attrs);

        // A listing matched to an existing ASIN, or made in Seller Central,
        // often carries only its offer; the catalogue page of the same ASIN
        // has the product's attributes and its browse classification.
        if ((!$out || !$nodes) && $asin !== '') {
            $cat = $this->client->request(
                'GET',
                '/catalog/2022-04-01/items/' . rawurlencode($asin),
                ['marketplaceIds' => $this->marketplaceId, 'includedData' => 'attributes,classifications,productTypes']
            );
            if ($cat !== false && $cat['status'] < 400 && is_array($cat['body'])) {
                $catAttrs = (isset($cat['body']['attributes']) && is_array($cat['body']['attributes'])) ? $cat['body']['attributes'] : [];
                $out += $this->familyAttributes($catAttrs);
                if (!$nodes) {
                    $nodes = $this->browseNodesOf($catAttrs);
                }
                if (!$nodes && !empty($cat['body']['classifications'])) {
                    foreach ($cat['body']['classifications'] as $group) {
                        if (isset($group['marketplaceId']) && $group['marketplaceId'] !== $this->marketplaceId) {
                            continue;
                        }
                        foreach ((array) (isset($group['classifications']) ? $group['classifications'] : []) as $c) {
                            if (!empty($c['classificationId'])) {
                                $nodes[] = (string) $c['classificationId'];
                            }
                        }
                    }
                }
                if ($type === '' && isset($cat['body']['productTypes'][0]['productType'])) {
                    $type = (string) $cat['body']['productTypes'][0]['productType'];
                }
            } elseif (!$out) {
                $this->notices[] = sprintf(
                    AmazonI18n::get()->l('Amazon sent no attributes for this listing, and its catalogue page could not be read (%s).', 'amazonproductsync'),
                    $cat === false ? (string) $this->client->getLastError() : 'HTTP ' . $cat['status']
                );
            }
        }
        if (!$out) {
            $this->notices[] = AmazonI18n::get()->l('Amazon sent no attributes for this listing. Fill in the product type\'s attributes yourself, or try another SKU.', 'amazonproductsync');
        }
        ksort($out);

        return ['product_type' => $type, 'browse_nodes' => implode(';', array_unique($nodes)), 'attributes' => $out];
    }

    /** Browse node ids in a listing's or catalogue item's attributes. */
    private function browseNodesOf(array $attrs)
    {
        $nodes = [];
        if (isset($attrs['recommended_browse_nodes']) && is_array($attrs['recommended_browse_nodes'])) {
            foreach ($attrs['recommended_browse_nodes'] as $n) {
                if (isset($n['value']) && $n['value'] !== '') {
                    $nodes[] = (string) $n['value'];
                }
            }
        }

        return $nodes;
    }

    /**
     * The attributes that describe a product family (material, colour, ...),
     * for this marketplace: what belongs to one item - title, texts,
     * identifiers, pictures, offer, variation links - is left out.
     */
    private function familyAttributes(array $attrs)
    {
        $perItem = ['item_name', 'product_description', 'bullet_point', 'brand', 'manufacturer',
            'externally_assigned_product_identifier', 'merchant_suggested_asin', 'part_number', 'model_number',
            'model_name', 'generic_keyword', 'recommended_browse_nodes', 'purchasable_offer', 'list_price',
            'fulfillment_availability', 'condition_type', 'condition_note', 'merchant_shipping_group',
            'merchant_release_date', 'skip_offer', 'child_parent_sku_relationship', 'parentage_level',
            'variation_theme', 'supplier_declared_has_product_identifier_exemption', 'gpsr_manufacturer_reference',
            'gpsr_manufacturer_email_address', 'gpsr_safety_attestation', 'dsa_responsible_party_address',
            'max_order_quantity', 'product_site_launch_date', ];
        $out = [];
        foreach ($attrs as $name => $value) {
            if (in_array($name, $perItem, true) || strpos($name, '_image_locator') !== false) {
                continue;
            }
            $kept = [];
            foreach ((array) $value as $entry) {
                if (is_array($entry) && isset($entry['marketplace_id']) && $entry['marketplace_id'] !== $this->marketplaceId) {
                    continue;
                }
                $kept[] = $entry;
            }
            if ($kept) {
                $out[$name] = $kept;
            }
        }

        return $out;
    }

    public function saveCategoryMapping($idCategory, $amazonProductType, $amazonBrowseNode, $marketplaceId, $attributesJson = '')
    {
        $attributesJson = trim((string) $attributesJson);
        if ($attributesJson !== '' && json_decode($attributesJson, true) === null) {
            $this->lastError = AmazonI18n::get()->l('Extra attributes must be a valid JSON object.', 'amazonproductsync');

            return false;
        }

        // In a shop this saves the shop's own mapping (created on first save,
        // leaving the mapping for all shops untouched); in "All shops" the
        // shared one.
        $now = date('Y-m-d H:i:s');
        $sql = 'INSERT INTO `' . _DB_PREFIX_ . 'amazonmarketplacepro_category_map`
                (`id_shop`, `id_category`, `amazon_product_type`, `amazon_browse_node`, `marketplace_id`, `attributes_json`, `date_add`, `date_upd`)
                VALUES (
                    ' . (int) AmzproShop::sharedWriteId() . ',
                    ' . (int) $idCategory . ',
                    \'' . pSQL($amazonProductType) . '\',
                    \'' . pSQL($amazonBrowseNode) . '\',
                    \'' . pSQL($marketplaceId) . '\',
                    \'' . pSQL($attributesJson, true) . '\',
                    \'' . pSQL($now) . '\',
                    \'' . pSQL($now) . '\'
                )
                ON DUPLICATE KEY UPDATE
                    `amazon_product_type` = VALUES(`amazon_product_type`),
                    `amazon_browse_node` = VALUES(`amazon_browse_node`),
                    `attributes_json` = VALUES(`attributes_json`),
                    `date_upd` = VALUES(`date_upd`)';

        return Db::getInstance()->execute($sql);
    }

    /**
     * Delete a category mapping. A shop deletes only its own mapping, after
     * which the mapping for all shops applies again; the shared mapping is
     * deleted from "All shops". Returns false with getLastError() set when
     * the mapping belongs to another scope.
     */
    public function deleteCategoryMapping($idCategoryMap)
    {
        $this->lastError = null;
        $owner = Db::getInstance()->getValue(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_category_map`
             WHERE `id_amazonmarketplacepro_category_map` = ' . (int) $idCategoryMap
        );
        if ($owner === false) {
            return true;
        }
        if ((int) $owner !== (int) AmzproShop::sharedWriteId()) {
            $this->lastError = ((int) $owner === 0)
                ? AmazonI18n::get()->l('This mapping applies to all shops. Select "All shops" at the top of the page to delete it.', 'amazonproductsync')
                : AmazonI18n::get()->l('This mapping belongs to another shop. Select that shop at the top of the page to delete it.', 'amazonproductsync');

            return false;
        }

        return Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_category_map`
             WHERE `id_amazonmarketplacepro_category_map` = ' . (int) $idCategoryMap . '
               AND `id_shop` = ' . (int) AmzproShop::sharedWriteId()
        );
    }

    private function buildSummary($amazonChecked, $amazonFound)
    {
        $summary = [
            'total' => 0,
            'ps_only' => 0,
            'amazon_only' => 0,
            'conflict' => 0,
            'in_sync' => 0,
            'amazon_checked' => (int) $amazonChecked,
            'amazon_found' => (int) $amazonFound,
        ];

        $rows = Db::getInstance()->executeS(
            'SELECT `sync_direction`, COUNT(*) AS c
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_product`
             WHERE `id_shop` = ' . (int) $this->shopId() . $this->marketplaceWhere() . '
             GROUP BY `sync_direction`'
        );
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $summary['total'] += (int) $r['c'];
                $dir = $r['sync_direction'];
                if (isset($summary[$dir])) {
                    $summary[$dir] = (int) $r['c'];
                }
            }
        }

        return $summary;
    }
}
