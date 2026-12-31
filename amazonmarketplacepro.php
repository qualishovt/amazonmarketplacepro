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
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/AmzproShop.php';

// The module's other classes load when they are first used, so a hook that
// runs with only this file loaded never misses one.
spl_autoload_register(function ($class) {
    if (preg_match('/^(Amazon|Amzpro)[A-Za-z0-9]+$/D', $class)
        && is_file(dirname(__FILE__) . '/classes/' . $class . '.php')) {
        require_once dirname(__FILE__) . '/classes/' . $class . '.php';
    }
});

class AmazonMarketplacePro extends Module
{
    /** Amazon marketplace directory (id => label). */
    private static $marketplaces = [
        'ATVPDKIKX0DER' => 'Amazon.com (US)',
        'A2EUQ1WTGCTBG2' => 'Amazon.ca (Canada)',
        'A1AM78C64UM0Y8' => 'Amazon.com.mx (Mexico)',
        'A2Q3Y263D00KMC' => 'Amazon.com.br (Brazil)',
        'A1F83G8C2ARO7P' => 'Amazon.co.uk (UK)',
        'A1PA6795UKMFR9' => 'Amazon.de (Germany)',
        'A13V1IB3VIYZZH' => 'Amazon.fr (France)',
        'APJ6JRA9NG5V4' => 'Amazon.it (Italy)',
        'A1RKKUPIHCS9HS' => 'Amazon.es (Spain)',
        'A1805IZSGTT6HS' => 'Amazon.nl (Netherlands)',
        'A1C3SOZRARQ6R3' => 'Amazon.pl (Poland)',
        'A2NODRKZP88ZB9' => 'Amazon.se (Sweden)',
        'AMEN7PMS3EDWL' => 'Amazon.com.be (Belgium)',
        'A28R8C7NBKEWEA' => 'Amazon.ie (Ireland)',
        'ARBP9OOSHTCHU' => 'Amazon.eg (Egypt)',
        'AE08WJ6YKNBMC' => 'Amazon.co.za (South Africa)',
        'A33AVAJ2PDY3EV' => 'Amazon.com.tr (Turkey)',
        'A21TJRUUN4KGV' => 'Amazon.in (India)',
        'A2VIGQ35RCS4UG' => 'Amazon.ae (UAE)',
        'A17E79C6D8DWNP' => 'Amazon.sa (Saudi Arabia)',
        'A19VAU5U5O7RUS' => 'Amazon.sg (Singapore)',
        'A39IBJ37TRP1C6' => 'Amazon.com.au (Australia)',
        'A1VC38T7YXB528' => 'Amazon.co.jp (Japan)',
    ];

    /** Seller Central domain per marketplace (for the OAuth consent page). */
    private static $sellerCentralDomains = [
        'ATVPDKIKX0DER' => 'sellercentral.amazon.com',
        'A2EUQ1WTGCTBG2' => 'sellercentral.amazon.ca',
        'A1AM78C64UM0Y8' => 'sellercentral.amazon.com.mx',
        'A2Q3Y263D00KMC' => 'sellercentral.amazon.com.br',
        'A1F83G8C2ARO7P' => 'sellercentral-europe.amazon.com',
        'A1PA6795UKMFR9' => 'sellercentral-europe.amazon.com',
        'A13V1IB3VIYZZH' => 'sellercentral-europe.amazon.com',
        'APJ6JRA9NG5V4' => 'sellercentral-europe.amazon.com',
        'A1RKKUPIHCS9HS' => 'sellercentral-europe.amazon.com',
        'A1805IZSGTT6HS' => 'sellercentral.amazon.nl',
        'A1C3SOZRARQ6R3' => 'sellercentral.amazon.pl',
        'A2NODRKZP88ZB9' => 'sellercentral.amazon.se',
        'AMEN7PMS3EDWL' => 'sellercentral.amazon.com.be',
        'A28R8C7NBKEWEA' => 'sellercentral-europe.amazon.com',
        'ARBP9OOSHTCHU' => 'sellercentral.amazon.eg',
        'AE08WJ6YKNBMC' => 'sellercentral.amazon.co.za',
        'A33AVAJ2PDY3EV' => 'sellercentral.amazon.com.tr',
        'A21TJRUUN4KGV' => 'sellercentral.amazon.in',
        'A2VIGQ35RCS4UG' => 'sellercentral.amazon.ae',
        'A17E79C6D8DWNP' => 'sellercentral.amazon.sa',
        'A19VAU5U5O7RUS' => 'sellercentral.amazon.sg',
        'A39IBJ37TRP1C6' => 'sellercentral.amazon.com.au',
        'A1VC38T7YXB528' => 'sellercentral.amazon.co.jp',
    ];

    /** Map marketplace to SP-API regional endpoint. */
    private static $marketplaceEndpoints = [
        'ATVPDKIKX0DER' => 'NA', 'A2EUQ1WTGCTBG2' => 'NA', 'A1AM78C64UM0Y8' => 'NA',
        'A2Q3Y263D00KMC' => 'NA',
        'A1F83G8C2ARO7P' => 'EU', 'A1PA6795UKMFR9' => 'EU', 'A13V1IB3VIYZZH' => 'EU',
        'APJ6JRA9NG5V4' => 'EU', 'A1RKKUPIHCS9HS' => 'EU', 'A1805IZSGTT6HS' => 'EU',
        'A1C3SOZRARQ6R3' => 'EU', 'A2NODRKZP88ZB9' => 'EU', 'AMEN7PMS3EDWL' => 'EU',
        'A33AVAJ2PDY3EV' => 'EU', 'A21TJRUUN4KGV' => 'EU', 'A2VIGQ35RCS4UG' => 'EU',
        'A17E79C6D8DWNP' => 'EU', 'A28R8C7NBKEWEA' => 'EU', 'ARBP9OOSHTCHU' => 'EU',
        'AE08WJ6YKNBMC' => 'EU', 'A19VAU5U5O7RUS' => 'FE',
        'A39IBJ37TRP1C6' => 'FE', 'A1VC38T7YXB528' => 'FE',
    ];

    /** @var string feedback from the schedule screen, shown on the next render */
    protected $scheduleNotice = '';

    /**
     * AJAX actions that also work with "All shops" selected: they edit the
     * rules shared by every shop, or only read. Every other action works on
     * one shop's connection or data and is refused there.
     */
    private static $allShopsAjax = [
        'runSaveCategoryMap', 'runDeleteCategoryMap',
        'runSavePricingRule', 'runDeletePricingRule',
        'runSaveShippingTemplate', 'runDeleteShippingTemplate',
        'runSaveProfile', 'runGetProfile', 'runDeleteProfile',
        'runSaveEntitySettings', 'runSaveProductRules',
        'runRefreshOrphans', 'runAuditCatalogue', 'runImportReferences',
    ];

    /** Settings saved with the Amazon connection: one shop at a time. */
    private static $connectionKeys = [
        'AMZPRO_CLIENT_ID', 'AMZPRO_CLIENT_SECRET', 'AMZPRO_REFRESH_TOKEN',
        'AMZPRO_REFRESH_TOKEN_SANDBOX', 'AMZPRO_SELLER_ID', 'AMZPRO_AUTH_MODE',
    ];

    /** @var string[] shop names by id, for the lists and notices of one request */
    private $shopNames = [];

    public function __construct()
    {
        $this->name = 'amazonmarketplacepro';
        $this->tab = 'market_place';
        $this->version = '1.7.3';
        $this->author = 'IntelliPresta';
        $this->need_instance = 1;
        $this->module_key = '90cd26f4540f01bccf36d740e046dea1';
        $this->bootstrap = true;

        parent::__construct();
        AmzproShop::setContext($this->context);

        $this->displayName = $this->l('Amazon Marketplace Pro');
        $this->description = $this->l('Full Amazon integration: sync products, import orders, update stock & prices, push shipments, handle returns — all automated.');
        $this->confirmUninstall = $this->l('Are you sure? All Amazon sync data will be removed.');
        // The upper bound is the running version, so the module never refuses
        // to install on a PrestaShop newer than the one this was written
        // against. A literal ceiling gets this wrong in a way that is easy to
        // miss: since PrestaShop 8, Module::__construct only pads a max whose
        // first number is below 8, so 9.0 stays 9.0, and checkCompliancy then
        // asks version_compare('9.0.0', '9.0', '>') - which is true. The
        // module was blocked from installing on the very version it named.
        // Padding would not save us either, because this property is assigned
        // after parent::__construct() and so is compared exactly as written.
        $this->ps_versions_compliancy = ['min' => '1.6', 'max' => _PS_VERSION_];
    }

    /* ───────────────────── Install / Uninstall ───────────────────── */

    public function install()
    {
        // Installed for every shop at once, with the defaults saved for all
        // shops, as PrestaShop's own modules do.
        if (Shop::isFeatureActive()) {
            Shop::setContext(Shop::CONTEXT_ALL);
        }

        include dirname(__FILE__) . '/sql/install.php';
        require_once dirname(__FILE__) . '/classes/AmzproShop.php';
        AmzproShop::ensureSchema();

        // Set default configuration values
        Configuration::updateValue('AMZPRO_CLIENT_ID', '');
        Configuration::updateValue('AMZPRO_CLIENT_SECRET', '');
        Configuration::updateValue('AMZPRO_REFRESH_TOKEN', '');
        Configuration::updateValue('AMZPRO_REFRESH_TOKEN_SANDBOX', '');
        Configuration::updateValue('AMZPRO_SELLER_ID', '');
        Configuration::updateValue('AMZPRO_MARKETPLACE_ID', 'A1PA6795UKMFR9');
        // Customer installs run live; sandbox/mock are developer-mode tools.
        Configuration::updateGlobalValue('AMZPRO_ENVIRONMENT', 'production');
        Configuration::updateValue('AMZPRO_USE_MOCK', '0');
        Configuration::updateValue('AMZPRO_DEFAULT_CARRIER', (string) Configuration::get('PS_CARRIER_DEFAULT'));
        Configuration::updateValue('AMZPRO_DEFAULT_ORDER_STATE', (string) Configuration::get('PS_OS_PAYMENT'));
        AmzproShop::set('AMZPRO_CRON_TOKEN', self::newCronToken());
        Configuration::updateValue('AMZPRO_SYNC_STOCK_HOOK', '0');
        Configuration::updateValue('AMZPRO_SYNC_ORDER_STATUS_HOOK', '0');
        Configuration::updateValue('AMZPRO_SYNC_CANCEL_HOOK', '0');

        Configuration::updateValue('AMZPRO_AUTO_REVIEW_REQUEST', '0');
        Configuration::updateValue('AMZPRO_STOCK_BUFFER', '0');
        Configuration::updateValue('AMZPRO_DELETE_WHEN_OOS', '0');
        Configuration::updateValue('AMZPRO_CONDITION_TYPE', 'new_new');
        Configuration::updateValue('AMZPRO_TAX_MODE', 'amazon');
        Configuration::updateValue('AMZPRO_LISTING_LANG', '');
        Configuration::updateValue('AMZPRO_CARRIER_MAP', '');
        Configuration::updateValue('AMZPRO_SHIPPING_TEMPLATE', '');
        Configuration::updateValue('AMZPRO_B2B_DISCOUNT', '0');
        Configuration::updateValue('AMZPRO_VCS_ENABLED', '0');
        // Developer-only controls (environment/mock/beta selectors) stay
        // hidden for customers; IntelliPresta enables this flag on dev shops.
        Configuration::updateValue('AMZPRO_DEV_MODE', '0');

        // SKU & export filters
        Configuration::updateValue('AMZPRO_SKU_PREFIX', '');
        Configuration::updateValue('AMZPRO_SKU_SOURCE', 'reference');
        Configuration::updateValue('AMZPRO_PRICE_MIN', '0');
        Configuration::updateValue('AMZPRO_PRICE_MAX', '0');
        Configuration::updateValue('AMZPRO_QTY_MIN', '0');
        Configuration::updateValue('AMZPRO_USE_SPECIFIC_PRICES', '0');
        Configuration::updateValue('AMZPRO_SPECIFIC_PRICE_GROUP', '0');
        Configuration::updateValue('AMZPRO_REPORT_EMAIL', '');
        // Markup / handling delay cascades
        Configuration::updateValue('AMZPRO_DEFAULT_MARKUP', '');
        Configuration::updateValue('AMZPRO_MARKUP_SOURCES', 'category,manufacturer,supplier');
        Configuration::updateValue('AMZPRO_DEFAULT_DELAY', '0');
        Configuration::updateValue('AMZPRO_DELAY_SOURCES', 'category,manufacturer,supplier');
        Configuration::updateValue('AMZPRO_GPSR_PRIORITY', 'manufacturer');
        // Sync modes & options
        Configuration::updateValue('AMZPRO_SYNC_MODE', 'normal');
        // 1.6.29: listings already on Amazon get price and stock only.
        Configuration::updateValue('AMZPRO_EXISTING_LISTINGS', 'offer');
        Configuration::updateValue('AMZPRO_FORCE_ZERO_QTY', '0');
        Configuration::updateValue('AMZPRO_ONLY_WITH_ASIN', '0');
        Configuration::updateValue('AMZPRO_EXPORT_LIMIT', '0');
        Configuration::updateValue('AMZPRO_EAN_AS', 'EAN');
        Configuration::updateValue('AMZPRO_DELTA_HOURS', '0');
        Configuration::updateValue('AMZPRO_COND_NOTE_USED', '');
        Configuration::updateValue('AMZPRO_COND_NOTE_REFURB', '');
        Configuration::updateValue('AMZPRO_QUEUE_TTL_DAYS', '7');
        Configuration::updateValue('AMZPRO_TITLE_FORMAT', 'name');
        Configuration::updateValue('AMZPRO_ORDER_MATCH', 'reference');
        Configuration::updateValue('AMZPRO_ROUNDING', 'cents');
        Configuration::updateValue('AMZPRO_SEND_IMAGES', '1');
        Configuration::updateValue('AMZPRO_EXTENDED_DATA', '1');
        Configuration::updateValue('AMZPRO_FULL_CATALOG', '0');
        Configuration::updateValue('AMZPRO_BUSINESS_GROUP', '0');
        Configuration::updateValue('AMZPRO_FBA_CHANNEL_CODE', '');
        Configuration::updateValue('AMZPRO_IMAP_ENABLED', '0');
        Configuration::updateValue('AMZPRO_IMAP_HOST', '');
        Configuration::updateValue('AMZPRO_IMAP_PORT', '993');
        Configuration::updateValue('AMZPRO_IMAP_USER', '');
        Configuration::updateValue('AMZPRO_IMAP_PASSWORD', '');
        Configuration::updateValue('AMZPRO_IMAP_FOLDER', 'INBOX');
        Configuration::updateValue('AMZPRO_IMAP_SSL', '1');
        Configuration::updateValue('AMZPRO_CARRIER_MAP_IN', '');
        Configuration::updateValue('AMZPRO_REMOTE_CART', '0');
        Configuration::updateValue('AMZPRO_REMOTE_CART_TTL', '4');
        Configuration::updateValue('AMZPRO_STATUS_RULES', '');
        Configuration::updateValue('AMZPRO_INVOICE_EMAIL', '0');
        Configuration::updateValue('AMZPRO_INVOICE_EMAIL_STATE', '0');
        Configuration::updateValue('AMZPRO_INVOICE_ATTACHMENT', '');
        Configuration::updateValue('AMZPRO_SEND_SALE_PRICE', '0');
        Configuration::updateValue('AMZPRO_SEND_LIST_PRICE', '0');
        // Amazon's price means "including VAT"; installs before 1.6.4 keep tax
        // excluded (upgrade-1.6.4.php) so no live price changes on update.
        Configuration::updateValue('AMZPRO_PRICE_TAX', 'incl');
        Configuration::updateValue('AMZPRO_PREORDER', '0');
        Configuration::updateValue('AMZPRO_CONDITION_MAP', json_encode([
            'new' => 'new_new',
            'used' => 'used_good',
            'refurbished' => 'refurbished_refurbished',
        ]));
        // Shipping template ranges
        Configuration::updateValue('AMZPRO_SHIP_TPL_ENABLED', '0');
        Configuration::updateValue('AMZPRO_SHIP_TPL_BASIS', 'price');
        // Extended order import
        Configuration::updateValue('AMZPRO_ORDER_LOOKBACK_VALUE', '7');
        Configuration::updateValue('AMZPRO_ORDER_LOOKBACK_UNIT', 'days');
        Configuration::updateValue('AMZPRO_IMPORT_FBA_ORDERS', '1');
        Configuration::updateValue('AMZPRO_FBA_ORDER_STATE', '0');
        Configuration::updateValue('AMZPRO_ORDER_STATE_SHIPPED', '0');
        Configuration::updateValue('AMZPRO_ORDER_UNSHIPPED_ONLY', '1');
        Configuration::updateValue('AMZPRO_PRIORITIZE_ASIN', '0');
        Configuration::updateValue('AMZPRO_FAKE_EMAIL', '0');
        Configuration::updateValue('AMZPRO_CUSTOMER_GROUP', '0');
        Configuration::updateValue('AMZPRO_GROUP_BUSINESS', '0');
        Configuration::updateValue('AMZPRO_GROUP_ABROAD', '0');
        Configuration::updateValue('AMZPRO_GROUP_BUSINESS_ABROAD', '0');
        Configuration::updateValue('AMZPRO_SKIP_NO_STOCK', '0');

        // Buyer data retention. On by default at Amazon's own limit: the
        // compliant setting is the one a merchant should have to opt out of,
        // not the one they have to discover. The PrestaShop-side pass stays
        // off, because it rewrites addresses that invoices are rendered from.
        Configuration::updateValue('AMZPRO_PII_PURGE', '1');
        Configuration::updateValue('AMZPRO_PII_RETENTION_DAYS', '30');
        Configuration::updateValue('AMZPRO_PII_PURGE_PS', '0');

        // "Connect with Amazon" (IntelliPresta relay) settings
        Configuration::updateValue('AMZPRO_AUTH_MODE', 'connect');
        // Left empty on purpose: the app ids are baked into AmazonSpApiClient
        // and chosen per environment. Storing one here would pin both
        // environments to the same app.
        Configuration::updateValue('AMZPRO_LWA_APP_ID', '');
        Configuration::updateValue('AMZPRO_LWA_APP_ID_SANDBOX', '');
        // Deliberately not seeded: AmazonSpApiClient::$PRODUCTION_APP_PUBLISHED
        // decides this, and a stored value would only shadow it.
        Configuration::updateValue('AMZPRO_OAUTH_NONCE', '');
        Configuration::updateValue('AMZPRO_OAUTH_RETURN_URL', '');
        Configuration::updateValue('AMZPRO_SELLING_PARTNER_ID', '');

        $installed = parent::install()
            && $this->registerHook('actionProductSave')
            && $this->registerHook('actionProductUpdate')
            && $this->registerHook('actionUpdateQuantity')
            && $this->registerHook('actionOrderStatusUpdate')
            && $this->registerHook('actionAdminOrdersTrackingNumberUpdate')
            && $this->registerHook('actionSetInvoice')
            && $this->registerHook('displayAdminProductsExtra')
            && $this->registerHook('actionShopDataDuplication')
            && $this->registerOrderPageHooks()
            && $this->installOrderTab();

        if ($installed) {
            // The schedule exists from the first minute, so Automation is
            // never an empty screen. Every task is seeded switched off.
            require_once dirname(__FILE__) . '/classes/AmazonScheduler.php';
            require_once dirname(__FILE__) . '/classes/AmazonRelaySchedule.php';
            foreach (AmzproShop::shopIds() as $idShop) {
                AmazonScheduler::seedDefaults($idShop);
                // The default shop uses the token saved above for all shops.
                if ($idShop !== AmzproShop::defaultShopId()) {
                    AmzproShop::set('AMZPRO_CRON_TOKEN', self::newCronToken(), $idShop);
                }
            }

            // The merchant's own cron is the default. It is the only mode
            // with nothing between the shop and its schedule, so it is what
            // we recommend; the relay is there for hosting that has no
            // crontab to put a line in.
            Configuration::updateValue('AMZPRO_CRON_MODE', 'cron');
        }

        return $installed;
    }

    /**
     * The Amazon box on the order page and the Amazon order number in the
     * order list. 1.7.7+ has its own order page hooks; 1.6 / older 1.7 use
     * displayAdminOrder and the legacy list hook.
     *
     * @return bool
     */
    public function registerOrderPageHooks()
    {
        $ok = true;
        foreach (['displayAdminOrder', 'displayAdminOrderMain', 'actionOrderGridDefinitionModifier',
            'actionOrderGridQueryBuilderModifier', 'actionAdminOrdersListingFieldsModifier'] as $hook) {
            $ok = $this->registerHook($hook) && $ok;
        }

        return $ok;
    }

    /** The hidden admin page the order box sends refunds to. */
    public function installOrderTab()
    {
        if ((int) Tab::getIdFromClassName('AdminAmzproOrder')) {
            return true;
        }
        $tab = new Tab();
        $tab->class_name = 'AdminAmzproOrder';
        $tab->module = $this->name;
        $tab->id_parent = -1;
        $tab->active = 1;
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Amazon order';
        }

        return (bool) $tab->add();
    }

    public function uninstall()
    {
        $idTab = (int) Tab::getIdFromClassName('AdminAmzproOrder');
        if ($idTab) {
            (new Tab($idTab))->delete();
        }
        require_once dirname(__FILE__) . '/classes/AmazonReportManager.php';
        AmazonReportManager::deleteAllFiles();
        include dirname(__FILE__) . '/sql/uninstall.php';

        $keys = [
            'AMZPRO_CLIENT_ID', 'AMZPRO_CLIENT_SECRET', 'AMZPRO_REFRESH_TOKEN',
            'AMZPRO_REFRESH_TOKEN_SANDBOX',
            'AMZPRO_SELLER_ID', 'AMZPRO_MARKETPLACE_ID', 'AMZPRO_ENVIRONMENT',
            'AMZPRO_USE_MOCK', 'AMZPRO_DEFAULT_CARRIER', 'AMZPRO_DEFAULT_ORDER_STATE',
            'AMZPRO_CRON_TOKEN', 'AMZPRO_SYNC_STOCK_HOOK', 'AMZPRO_SYNC_ORDER_STATUS_HOOK',
            'AMZPRO_SYNC_CANCEL_HOOK',
            'AMZPRO_AUTH_MODE', 'AMZPRO_LWA_APP_ID', 'AMZPRO_LWA_APP_ID_SANDBOX', 'AMZPRO_RELAY_URL',
            'AMZPRO_OAUTH_BETA', 'AMZPRO_OAUTH_NONCE', 'AMZPRO_OAUTH_RETURN_URL',
            'AMZPRO_SELLING_PARTNER_ID', 'AMZPRO_AUTO_REVIEW_REQUEST',
            'AMZPRO_STOCK_BUFFER', 'AMZPRO_DELETE_WHEN_OOS', 'AMZPRO_CONDITION_TYPE',
            'AMZPRO_TAX_MODE', 'AMZPRO_LISTING_LANG', 'AMZPRO_EXPORT_CATEGORIES', 'AMZPRO_CARRIER_METHOD', 'AMZPRO_CARRIER_UNTRACKED',
            'AMZPRO_CARRIER_MAP', 'AMZPRO_SHIPPING_TEMPLATE', 'AMZPRO_B2B_DISCOUNT',
            'AMZPRO_VCS_ENABLED', 'AMZPRO_DEV_MODE',
            'AMZPRO_SKU_PREFIX', 'AMZPRO_SKU_SOURCE', 'AMZPRO_PRICE_MIN', 'AMZPRO_PRICE_MAX',
            'AMZPRO_QTY_MIN', 'AMZPRO_USE_SPECIFIC_PRICES', 'AMZPRO_SPECIFIC_PRICE_GROUP',
            'AMZPRO_REPORT_EMAIL', 'AMZPRO_DEFAULT_MARKUP', 'AMZPRO_MARKUP_SOURCES',
            'AMZPRO_DEFAULT_DELAY', 'AMZPRO_DELAY_SOURCES', 'AMZPRO_GPSR_PRIORITY', 'AMZPRO_GPSR_RESPONSIBLE',
            'AMZPRO_SYNC_MODE', 'AMZPRO_EXISTING_LISTINGS', 'AMZPRO_FORCE_ZERO_QTY', 'AMZPRO_ONLY_WITH_ASIN',
            'AMZPRO_EXPORT_LIMIT', 'AMZPRO_EAN_AS', 'AMZPRO_DELTA_HOURS',
            'AMZPRO_COND_NOTE_USED', 'AMZPRO_COND_NOTE_REFURB', 'AMZPRO_QUEUE_TTL_DAYS',
            'AMZPRO_SHIP_TPL_ENABLED', 'AMZPRO_SHIP_TPL_BASIS',
            'AMZPRO_ORDER_LOOKBACK_VALUE', 'AMZPRO_ORDER_LOOKBACK_UNIT',
            'AMZPRO_IMPORT_FBA_ORDERS', 'AMZPRO_FBA_ORDER_STATE', 'AMZPRO_ORDER_STATE_SHIPPED',
            'AMZPRO_ORDER_UNSHIPPED_ONLY', 'AMZPRO_ORDER_CREATE_FROM',
            'AMZPRO_PRIORITIZE_ASIN', 'AMZPRO_FAKE_EMAIL', 'AMZPRO_CUSTOMER_GROUP',
            'AMZPRO_GROUP_BUSINESS', 'AMZPRO_GROUP_ABROAD', 'AMZPRO_GROUP_BUSINESS_ABROAD',
            'AMZPRO_SKIP_NO_STOCK', 'AMZPRO_TITLE_FORMAT', 'AMZPRO_ORDER_MATCH',
            'AMZPRO_PII_PURGE', 'AMZPRO_PII_RETENTION_DAYS', 'AMZPRO_PII_PURGE_PS',
            'AMZPRO_ROUNDING', 'AMZPRO_SEND_SALE_PRICE', 'AMZPRO_SEND_LIST_PRICE', 'AMZPRO_PRICE_TAX',
            'AMZPRO_PREORDER', 'AMZPRO_CONDITION_MAP',
            'AMZPRO_CARRIER_MAP_IN', 'AMZPRO_STATUS_RULES', 'AMZPRO_INVOICE_EMAIL',
            'AMZPRO_INVOICE_EMAIL_STATE', 'AMZPRO_INVOICE_ATTACHMENT',
            'AMZPRO_REMOTE_CART', 'AMZPRO_REMOTE_CART_TTL',
            'AMZPRO_SEND_IMAGES', 'AMZPRO_EXTENDED_DATA', 'AMZPRO_FULL_CATALOG',
            'AMZPRO_BUSINESS_GROUP', 'AMZPRO_FBA_CHANNEL_CODE',
            'AMZPRO_IMAP_ENABLED', 'AMZPRO_IMAP_HOST', 'AMZPRO_IMAP_PORT',
            'AMZPRO_IMAP_USER', 'AMZPRO_IMAP_PASSWORD', 'AMZPRO_IMAP_FOLDER', 'AMZPRO_IMAP_SSL',
            'AMZPRO_CRON_MODE', 'AMZPRO_CRON_LOCK', 'AMZPRO_RELAY_REGISTERED', 'AMZPRO_RELAY_SINCE', 'AMZPRO_ORDER_MARKETPLACES', 'AMZPRO_OFFER_OPTIONS',
            'AMZPRO_RELAY_ERROR', 'AMZPRO_RELAY_CRON_URL', 'AMZPRO_SHOP_SCHEMA',
            'AMZPRO_RELAY_KEY', 'AMZPRO_RELAY_KEY_SANDBOX', 'AMZPRO_ACCESS_CACHE', 'AMZPRO_CRON_ADDRESS_SEEN',
        ];
        // deleteByName() removes the value for all shops and every shop's own.
        foreach ($keys as $k) {
            Configuration::deleteByName($k);
        }

        return parent::uninstall();
    }

    /** A fresh cron token: 24 hex characters. */
    public static function newCronToken()
    {
        return bin2hex(AmzproCrypto::randomBytes(12));
    }

    /**
     * A shop was added in Shop Parameters. Give it its schedule, switched off,
     * and its own cron token, as install does for the shops that existed then.
     */
    public function hookActionShopDataDuplication($params)
    {
        $idShop = isset($params['new_id_shop']) ? (int) $params['new_id_shop'] : 0;
        if ($idShop <= 0) {
            return;
        }
        require_once dirname(__FILE__) . '/classes/AmzproShop.php';
        require_once dirname(__FILE__) . '/classes/AmazonScheduler.php';
        AmazonScheduler::seedDefaults($idShop);
        if ((string) AmzproShop::get('AMZPRO_CRON_TOKEN', $idShop) === '') {
            AmzproShop::set('AMZPRO_CRON_TOKEN', self::newCronToken(), $idShop);
        }
    }

    /* ─────────────────── Configuration page (getContent) ─────────────────── */

    public function getContent()
    {
        // PrestaShop opens this page for every employee who may view modules.
        // Doing anything on it needs the right to configure this module.
        $readOnly = !$this->mayConfigure();
        if ($readOnly && self::isActionRequest()) {
            return $this->refuseAction();
        }

        AmzproShop::ensureSchema();
        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';

        // Messages from the shop checks below, shown at the top of the page.
        $shopErrors = [];
        if (!AmzproShop::isAllShops() && AmzproShop::hasUnreadableSecret()) {
            $shopErrors[] = $this->l('The stored Amazon connection can no longer be read, because this shop\'s security key has changed. Connect to Amazon again. Enter the mailbox password again too, if you use one, and check the cron address.');
        }
        // Connected before 1.7.0: the relay gave no key, so token requests
        // are unsigned. The relay refuses those from 1 February 2027.
        if (!AmzproShop::isAllShops() && !AmazonSpApiClient::isSandboxEnv()
            && AmazonSpApiClient::authMode() !== 'manual'
            && (string) AmzproShop::get('AMZPRO_REFRESH_TOKEN') !== ''
            && (string) AmzproShop::get('AMZPRO_RELAY_KEY') === '') {
            $shopErrors[] = $this->l('This shop was connected to Amazon with an older version of the module. Press Disconnect, then Connect to Amazon again, before 31 January 2027. After that date the connection stops working until you do.');
        }
        // A cron line from before 1.7.0 puts the token in the address.
        if (!AmzproShop::isAllShops() && (int) AmzproShop::get('AMZPRO_CRON_ADDRESS_SEEN') > time() - 7 * 86400) {
            $shopErrors[] = $this->l('Your cron line still puts the cron token in the address, where server logs record it. Replace it with the line under "My own server cron" on the System > Automation tab. From 1 April 2027 the old line stops working.');
        }
        // A form sent from a page that was opened for another shop is not
        // applied: it would save or run for the shop selected since.
        $formShopChanged = $this->formShopChanged();

        // ----------- Schedule -----------
        $scheduleSubmit = Tools::isSubmit('mkproScheduleSave')
            || Tools::isSubmit('mkproScheduleToggle')
            || Tools::isSubmit('mkproScheduleDelete')
            || Tools::isSubmit('mkproScheduleRunNow')
            || Tools::isSubmit('mkproScheduleMode')
            || Tools::isSubmit('mkproRelayRegister')
            || Tools::isSubmit('mkproRelayUnregister');
        $scheduleRefusal = null;
        if ($scheduleSubmit) {
            require_once dirname(__FILE__) . '/classes/AmazonScheduler.php';
            require_once dirname(__FILE__) . '/classes/AmazonRelaySchedule.php';
            // The schedule, its cron address and the relay belong to one shop.
            $scheduleRefusal = $this->oneShopRefusal($formShopChanged);
            if ($scheduleRefusal !== null) {
                $shopErrors[] = $scheduleRefusal;
            }
        }

        if ($scheduleSubmit && $scheduleRefusal === null) {
            if (Tools::isSubmit('mkproScheduleSave')) {
                $saved = AmazonScheduler::save([
                    'id_task' => (int) Tools::getValue('id_task'),
                    'task_key' => Tools::getValue('task_key'),
                    'interval_minutes' => (int) Tools::getValue('interval_minutes'),
                    'active' => (int) Tools::getValue('active'),
                ]);
                $this->scheduleNotice = $saved
                    ? $this->l('Task saved.')
                    : $this->l('That task could not be saved: unknown task type.');
            }

            if (Tools::isSubmit('mkproScheduleToggle')) {
                $state = AmazonScheduler::toggle((int) Tools::getValue('id_task'));
                $this->scheduleNotice = ($state === 1)
                    ? $this->l('Task switched on.')
                    : $this->l('Task switched off.');
            }

            if (Tools::isSubmit('mkproScheduleDelete')) {
                AmazonScheduler::delete((int) Tools::getValue('id_task'));
                $this->scheduleNotice = $this->l('Task removed.');
            }

            if (Tools::isSubmit('mkproScheduleRunNow')) {
                $result = AmazonScheduler::runNow((int) Tools::getValue('id_task'));
                $this->scheduleNotice = !empty($result['success'])
                    ? $this->l('Task ran.')
                    : $this->l('Task failed: ') . (isset($result['error']) ? $result['error'] : '');
            }

            if (Tools::isSubmit('mkproScheduleMode')) {
                $this->scheduleNotice = $this->setScheduleMode(Tools::getValue('mode'));
            }

            if (Tools::isSubmit('mkproRelayRegister')) {
                $r = AmazonRelaySchedule::register();
                $this->scheduleNotice = !empty($r['success'])
                    ? $this->l('This shop is registered with the IntelliPresta scheduler.')
                    : $this->l('Could not register: ') . (!empty($r['error']) ? $r['error'] : $this->l('Unknown error'));
                if (!empty($r['success'])) {
                    AmazonRelaySchedule::setMode('relay');
                }
            }

            if (Tools::isSubmit('mkproRelayUnregister')) {
                AmazonRelaySchedule::unregister();
                AmazonRelaySchedule::setMode('cron');
                $this->scheduleNotice = $this->l('Removed from the IntelliPresta scheduler. Your own cron now drives the schedule.');
            }
        }

        // ── "Connect with Amazon" OAuth flow ──
        if (Tools::isSubmit('mkproConnectAmazon')) {
            $refusal = $this->oneShopRefusal($formShopChanged);
            if ($refusal !== null) {
                $shopErrors[] = $refusal;
            } else {
                // Persist the marketplace choice etc. before leaving.
                $saveError = $this->saveSettings();
                if ($saveError !== '') {
                    $shopErrors[] = $saveError;
                } else {
                    $this->redirectToAmazonConsent();
                    // (redirectToAmazonConsent exits; if it returns, config is incomplete)
                }
            }
        }
        if (Tools::isSubmit('mkproDisconnectAmazon')) {
            $refusal = $this->oneShopRefusal($formShopChanged);
            if ($refusal !== null) {
                $shopErrors[] = $refusal;
            } else {
                // Only the active environment's token — the other stays
                // connected. The selected shop's own connection, which is
                // where the oauth controller stores it.
                AmzproShop::set(AmazonSpApiClient::refreshTokenKey(), '');
                AmzproShop::set(AmazonSpApiClient::relayKeyKey(), '');
                AmzproShop::set('AMZPRO_ACCESS_CACHE', '');
                AmzproShop::set('AMZPRO_SELLING_PARTNER_ID', '');
                AmzproShop::set('AMZPRO_OAUTH_NONCE', '');
            }
        }

        // ── File downloads (CSV / feed payload): plain output, not JSON ──
        if (Tools::isSubmit('mkproExportReferences')) {
            require_once dirname(__FILE__) . '/classes/AmazonReferenceTool.php';
            $csv = AmazonReferenceTool::exportCsv();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="amazon-references-' . date('Ymd-His') . '.csv"');
            header('Content-Length: ' . strlen($csv));
            echo $csv;
            exit;
        }
        if (Tools::isSubmit('mkproDownloadFeed')) {
            require_once dirname(__FILE__) . '/classes/AmazonFeedManager.php';
            $feedId = trim((string) Tools::getValue('feed_id'));
            $feeds = new AmazonFeedManager($this->buildAmazonClient(), $this->getMarketplaceId(),
                AmzproShop::get('AMZPRO_SELLER_ID'));
            $payload = $feeds->getFeedPayload($feedId);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="feed-' . preg_replace('/[^A-Za-z0-9_.-]/', '', $feedId) . '.json"');
            echo ($payload !== '') ? $payload : '{"error":"This feed was submitted before payload retention was added."}';
            exit;
        }
        if (Tools::isSubmit('mkproDownloadReport')) {
            require_once dirname(__FILE__) . '/classes/AmazonReportManager.php';
            $file = AmazonReportManager::reportFile((string) Tools::getValue('report_id'));
            if ($file === null) {
                header('HTTP/1.1 404 Not Found');
                header('Content-Type: text/plain; charset=utf-8');
                echo $this->l('This report has no file yet. Check its status with "Poll Pending Reports".');
                exit;
            }
            header('Content-Type: text/tab-separated-values; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $file['name'] . '"');
            header('Content-Length: ' . strlen($file['content']));
            echo $file['content'];
            exit;
        }

        // ── AJAX handlers (exit early with JSON) ──
        $ajaxActions = [
            'ajaxTestAmazon' => 'runAmazonConnectionTest',
            'ajaxImportAmazonOrders' => 'runAmazonOrderImport',
            'ajaxCreatePsOrders' => 'runCreatePsOrders',
            'ajaxSyncProductsPs' => 'runProductSync',
            'ajaxSyncProductsAmazon' => 'runProductSync',
            'ajaxListAmazonProducts' => 'runListAmazonProducts',
            'ajaxPushProducts' => 'runPushProducts',
            'ajaxSendPending' => 'runSendPending',
            'ajaxImportReturns' => 'runImportReturns',
            'ajaxProcessReturns' => 'runProcessReturns',
            'ajaxSaveCategoryMap' => 'runSaveCategoryMap',
            'ajaxListingTemplate' => 'runListingTemplate',
            'ajaxDeleteCategoryMap' => 'runDeleteCategoryMap',
            'ajaxSyncFbaInventory' => 'runSyncFbaInventory',
            'ajaxCreateMcfOrder' => 'runCreateMcfOrder',
            'ajaxSyncFbaStockToPs' => 'runSyncFbaStockToPs',
            'ajaxFetchPricing' => 'runFetchPricing',
            'ajaxApplyPricingRules' => 'runApplyPricingRules',
            'ajaxPushPrices' => 'runPushPrices',
            'ajaxSavePricingRule' => 'runSavePricingRule',
            'ajaxDeletePricingRule' => 'runDeletePricingRule',
            'ajaxFetchFees' => 'runFetchFees',
            'ajaxRequestReport' => 'runRequestReport',
            'ajaxPollReports' => 'runPollReports',
            'ajaxSaveMarketplace' => 'runSaveMarketplace',
            'ajaxDeleteMarketplace' => 'runDeleteMarketplace',
            'ajaxToggleMarketplace' => 'runToggleMarketplace',
            'ajaxSaveMarketplaceTemplate' => 'runSaveMarketplaceTemplate',
            'ajaxLoadShippingTemplates' => 'runLoadShippingTemplates',
            'ajaxImportPromotions' => 'runImportPromotions',
            'ajaxExportPromotions' => 'runExportPromotions',
            'ajaxCreatePromoCartRules' => 'runCreatePromoCartRules',
            'ajaxGetMessagingActions' => 'runGetMessagingActions',
            'ajaxSendBuyerMessage' => 'runSendBuyerMessage',
            'ajaxRequestReview' => 'runRequestReview',
            'ajaxMatchCatalog' => 'runMatchCatalog',
            'ajaxImportCatalog' => 'runImportCatalog',
            'ajaxSubmitFeed' => 'runSubmitFeed',
            'ajaxPollFeeds' => 'runPollFeeds',
            'ajaxSaveEntitySettings' => 'runSaveEntitySettings',
            'ajaxSaveProductRules' => 'runSaveProductRules',
            'ajaxQueueAction' => 'runQueueAction',
            'ajaxRefreshOrphans' => 'runRefreshOrphans',
            'ajaxPendingOrderAction' => 'runPendingOrderAction',
            'ajaxSaveShippingTemplate' => 'runSaveShippingTemplate',
            'ajaxDeleteShippingTemplate' => 'runDeleteShippingTemplate',
            'ajaxSearchProductTypes' => 'runSearchProductTypes',
            'ajaxLoadProductTypeSchema' => 'runLoadProductTypeSchema',
            'ajaxSaveProfile' => 'runSaveProfile',
            'ajaxGetProfile' => 'runGetProfile',
            'ajaxDeleteProfile' => 'runDeleteProfile',
            'ajaxUpdateFromAmazon' => 'runUpdateFromAmazon',
            'ajaxFetchBuyerMessages' => 'runFetchBuyerMessages',
            'ajaxAuditCatalogue' => 'runAuditCatalogue',
            'ajaxImportReferences' => 'runImportReferences',
            'ajaxImportOrderAddresses' => 'runImportOrderAddresses',
            'ajaxListDeletions' => 'runListDeletions',
            'ajaxDeleteListings' => 'runDeleteListings',
            'ajaxResetComparison' => 'runResetComparison',
            'ajaxMultiSyncProducts' => 'runMultiSyncProducts',
        ];
        foreach ($ajaxActions as $submit => $method) {
            if (Tools::isSubmit($submit)) {
                header('Content-Type: application/json');
                $refusal = $this->ajaxShopRefusal($method);
                if ($refusal !== null) {
                    echo json_encode(['success' => false, 'error' => $refusal]);
                } elseif ($submit === 'ajaxSyncProductsPs') {
                    echo json_encode($this->runProductSync('ps'));
                } elseif ($submit === 'ajaxSyncProductsAmazon') {
                    echo json_encode($this->runProductSync('amazon'));
                } else {
                    echo json_encode($this->$method());
                }
                exit;
            }
        }

        // ── Save settings ──
        // Shown above the page. Plain text: the template escapes it.
        $messages = [];
        if (Tools::isSubmit('submitMkproSettings')) {
            if ($formShopChanged) {
                $shopErrors[] = $this->shopChangedMessage();
            } else {
                $saveError = $this->saveSettings();
                $messages[] = ['type' => 'success', 'text' => $this->l('Settings saved.')];
                if ($saveError !== '') {
                    $messages[] = ['type' => 'error', 'text' => $saveError];
                }

                // Runs after the save so it uses the window just entered.
                if (Tools::getValue('submitMkproSettings') === 'purge_pii') {
                    require_once dirname(__FILE__) . '/classes/AmazonPiiPurger.php';
                    $purger = new AmazonPiiPurger();
                    // The button clears what is due for the page's shop (or
                    // every shop with "All shops"), whether or not the
                    // automatic purge is switched on.
                    $done = $purger->purge(AmazonPiiPurger::$DEFAULT_BATCH, AmzproShop::id());
                    if ($done === false) {
                        $messages[] = ['type' => 'error', 'text' => $purger->getLastError()];
                    } else {
                        $messages[] = ['type' => 'success', 'text' => sprintf(
                            $this->l('Buyer data cleared from %1$d order(s). %2$d still waiting.'),
                            (int) $done['orders'],
                            (int) $done['remaining']
                        )];
                    }
                }
            }
        }
        if (Tools::getValue('mkpro_connected')) {
            $messages[] = ['type' => 'success', 'text' => $this->l('Your shop is now connected to Amazon. You can start syncing.')];
        }
        foreach (array_unique($shopErrors) as $shopError) {
            $messages[] = ['type' => 'error', 'text' => $shopError];
        }

        // ── Which shop the page is for ──
        $idShop = AmzproShop::id();
        $allShops = AmzproShop::isAllShops();
        $groupName = '';
        if ($allShops && Shop::getContext() == Shop::CONTEXT_GROUP) {
            $group = new ShopGroup((int) Shop::getContextShopGroupID());
            $groupName = Validate::isLoadedObject($group) ? (string) $group->name : '';
        }
        list($overrideNotes, $overrideShops) = $this->overrideNotes();

        // ── Build AJAX URLs ──
        $baseUrl = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');

        // Each shop has its own cron address and token.
        $cronBase = ($allShops || $readOnly) ? '' : $this->getCronBaseUrl($idShop);

        // ── Get carriers and order states for settings form ──
        // Every carrier, including those a carrier module created (Colissimo,
        // Chronopost, Mondial Relay, DPD...): getCarriers() leaves them out by default.
        require_once dirname(__FILE__) . '/classes/AmazonOrderCreator.php';
        $carriers = Carrier::getCarriers($this->context->language->id, true, false, false, null, Carrier::ALL_CARRIERS);
        $orderStates = OrderState::getOrderStates($this->context->language->id);

        // ── Get PS categories for category mapping ──
        $categories = $this->getPsCategories();

        // ── Get existing category mappings ──
        $categoryMappings = $this->getCategoryMappings();

        // ── Get staged returns ──
        $returns = $this->getRecentReturns(50);

        // ── Get FBA inventory ──
        $fbaInventory = $this->getFbaInventory();

        // ── Get competitive pricing data ──
        $competitivePrices = $this->getCompetitivePrices();
        $pricingRules = $this->getPricingRules();

        // ── Get fee summary ──
        $feeSummary = $this->getFeeSummary();

        // ── Get reports ──
        $reports = $this->getReports();

        // ── Get marketplace configs ──
        $marketplaceConfigs = $this->getMarketplaceConfigs();

        // ── Get promotions ──
        $promotions = $this->getPromotions();
        $promotionStats = $this->getPromotionStats();

        // ── Markup / rules / queue / orphans / pending data ──
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';
        $entityCategories = $this->getEntityRows('category');
        $entityManufacturers = $this->getEntityRows('manufacturer');
        $entitySuppliers = $this->getEntityRows('supplier');
        $productRules = $this->getProductRules(500);
        $queueRows = $this->withShopNames(AmazonListingSettings::getQueue(200));
        $orphanRows = $this->withShopNames(AmazonListingSettings::getOrphanedProducts(200));
        $pendingOrders = $this->getPendingStockOrders();
        require_once dirname(__FILE__) . '/classes/AmazonRemoteCart.php';
        $reservations = $this->withShopNames(AmazonRemoteCart::listActive(200));
        $shippingTemplates = AmazonListingSettings::getShippingTemplates();
        $customerGroups = Group::getGroups($this->context->language->id);

        // ── Buyer data retention ──
        require_once dirname(__FILE__) . '/classes/AmazonPiiPurger.php';
        $piiPurger = new AmazonPiiPurger();
        $piiDueCount = $piiPurger->dueCount();
        $piiPurgedCount = (int) $piiPurger->purgedCount();

        // ── Listing profiles ──
        require_once dirname(__FILE__) . '/classes/AmazonProfile.php';
        $profiles = AmazonProfile::getAll($this->getMarketplaceId());
        $attributeGroups = Db::getInstance()->executeS(
            'SELECT DISTINCT agl.`name`
             FROM `' . _DB_PREFIX_ . 'attribute_group_lang` agl
             WHERE agl.`id_lang` = ' . (int) $this->context->language->id . '
             ORDER BY agl.`name` ASC'
        );

        require_once dirname(__FILE__) . '/classes/AmazonScheduler.php';
        require_once dirname(__FILE__) . '/classes/AmazonRelaySchedule.php';
        require_once dirname(__FILE__) . '/classes/AmazonBuyerInbox.php';
        $this->context->smarty->assign([
            'module_dir' => $this->_path,
            // PrestaShop 1.6 returns translations HTML-escaped.
            'mkpro_messages' => array_map(function ($m) {
                $m['text'] = html_entity_decode((string) $m['text'], ENT_QUOTES, 'UTF-8');

                return $m;
            }, $messages),

            // The shop the page is for. 0 = "All shops" or a shop group,
            // where settings are the defaults and one-shop actions are off.
            'mkpro_multistore' => AmzproShop::isMultistore(),
            'mkpro_all_shops' => $allShops,
            'mkpro_shop_id' => $idShop,
            'mkpro_shop_name' => $idShop ? $this->shopName($idShop) : '',
            'mkpro_group_name' => $groupName,
            'mkpro_override_notes_json' => json_encode((object) $overrideNotes),
            'mkpro_override_shops' => $overrideShops,

            // Current settings
            'mkpro_client_id' => AmzproShop::get('AMZPRO_CLIENT_ID'),
            // Only whether one is stored: the secrets themselves never reach the page.
            'mkpro_client_secret' => (string) AmzproShop::get('AMZPRO_CLIENT_SECRET') !== '',
            // Per environment, without the sandbox's fallback to the production
            // token: the credentials panel follows the Environment select.
            'mkpro_token_stored' => [
                'production' => (string) AmzproShop::get('AMZPRO_REFRESH_TOKEN') !== '',
                'sandbox' => (string) AmzproShop::get('AMZPRO_REFRESH_TOKEN_SANDBOX') !== '',
            ],
            'mkpro_seller_id' => AmzproShop::get('AMZPRO_SELLER_ID'),
            'mkpro_marketplace_id' => AmzproShop::get('AMZPRO_MARKETPLACE_ID'),
            'mkpro_environment' => AmazonSpApiClient::environment(),
            'mkpro_use_mock' => AmzproShop::get('AMZPRO_USE_MOCK'),
            'mkpro_default_carrier' => AmazonOrderCreator::currentCarrier((int) AmzproShop::get('AMZPRO_DEFAULT_CARRIER')),
            'mkpro_default_order_state' => AmzproShop::get('AMZPRO_DEFAULT_ORDER_STATE'),
            'mkpro_sync_stock_hook' => AmzproShop::get('AMZPRO_SYNC_STOCK_HOOK'),
            'mkpro_sync_order_hook' => AmzproShop::get('AMZPRO_SYNC_ORDER_STATUS_HOOK'),
            'mkpro_sync_cancel_hook' => AmzproShop::get('AMZPRO_SYNC_CANCEL_HOOK'),
            'mkpro_read_only' => $readOnly,
            'mkpro_cron_token' => ($allShops || $readOnly) ? '' : AmzproShop::get('AMZPRO_CRON_TOKEN'),
            'mkpro_auto_review_request' => AmzproShop::get('AMZPRO_AUTO_REVIEW_REQUEST'),
            'mkpro_stock_buffer' => (int) AmzproShop::get('AMZPRO_STOCK_BUFFER'),
            'mkpro_delete_when_oos' => AmzproShop::get('AMZPRO_DELETE_WHEN_OOS'),
            'mkpro_condition_type' => AmzproShop::get('AMZPRO_CONDITION_TYPE'),
            'mkpro_tax_mode' => AmzproShop::get('AMZPRO_TAX_MODE'),
            'mkpro_listing_lang' => AmzproShop::get('AMZPRO_LISTING_LANG'),
            'ps_languages' => Language::getLanguages(true),
            'mkpro_shipping_template' => AmzproShop::get('AMZPRO_SHIPPING_TEMPLATE'),
            'mkpro_b2b_discount' => (float) AmzproShop::get('AMZPRO_B2B_DISCOUNT'),
            'mkpro_vcs_enabled' => AmzproShop::get('AMZPRO_VCS_ENABLED'),
            'mkpro_dev_mode' => (bool) AmzproShop::get('AMZPRO_DEV_MODE'),
            'mkpro_ps17' => version_compare(_PS_VERSION_, '1.7', '>='),

            'mkpro_carrier_map' => self::currentCarrierKeys((array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_MAP'), true)),
            'mkpro_carrier_untracked' => self::currentCarrierKeys((array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_UNTRACKED'), true)),
            'mkpro_carrier_method' => self::currentCarrierKeys((array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_METHOD'), true)),
            'amazon_carrier_codes' => self::$amazonCarrierCodes,

            // Connect with Amazon
            'mkpro_auth_mode' => AmazonSpApiClient::authMode(),
            // What the select shows: the stored choice, not the sandbox override.
            'mkpro_auth_mode_stored' => AmzproShop::get('AMZPRO_AUTH_MODE'),
            'mkpro_lwa_app_ids' => [
                'production' => AmazonSpApiClient::lwaAppId(false),
                'sandbox' => AmazonSpApiClient::lwaAppId(true),
            ],
            'mkpro_relay_url' => AmazonSpApiClient::relayUrl(),
            'mkpro_oauth_beta' => AmazonSpApiClient::oauthBeta(),
            'mkpro_connected' => (AmazonSpApiClient::storedRefreshToken() != ''),
            // Manual mode is "connected" as soon as a token is stored for the
            // active environment — the OAuth Connect flow is never used there.
            // The sandbox counts only its own token: the production token it
            // would fall back to needs the relay, which manual mode never uses.
            'mkpro_manual_connected' => (AmazonSpApiClient::authMode() === 'manual'
                && (AmazonSpApiClient::isSandboxEnv()
                    ? (string) AmzproShop::get('AMZPRO_REFRESH_TOKEN_SANDBOX') !== ''
                    : AmazonSpApiClient::storedRefreshToken() != '')),
            // Sandbox and production hold separate tokens; knowing the inactive
            // one is connected lets the UI promise that switching back is free.
            // Its own slot only: the sandbox is always manual, where the
            // fallback to the production token does not connect it.
            'mkpro_other_env_connected' => (string) AmzproShop::get(
                AmazonSpApiClient::refreshTokenKey(!AmazonSpApiClient::isSandboxEnv())
            ) !== '',
            'mkpro_selling_partner_id' => AmzproShop::get('AMZPRO_SELLING_PARTNER_ID'),
            'mkpro_oauth_error' => Tools::getValue('mkpro_oauth_error', ''),

            // Select options
            'marketplaces' => $this->translatedMarketplaces(),
            'carriers' => $carriers,
            'order_states' => $orderStates,
            'ps_categories' => $categories,

            // Category mappings
            'category_mappings' => $categoryMappings,

            // Returns
            'returns' => $returns,

            // FBA
            'fba_inventory' => $fbaInventory,

            // Repricing
            'competitive_prices' => $competitivePrices,
            'pricing_rules' => $pricingRules,

            // Fees
            'fee_summary' => $feeSummary,

            // Reports
            'reports' => $reports,

            // Multi-marketplace
            'marketplace_configs' => $this->translateMarketplaceNames($marketplaceConfigs),

            // Promotions
            'promotions' => $promotions,
            'promotion_stats' => $promotionStats,

            // SKU & export filters
            'mkpro_sku_prefix' => AmzproShop::get('AMZPRO_SKU_PREFIX'),
            'mkpro_sku_source' => AmzproShop::get('AMZPRO_SKU_SOURCE'),
            'mkpro_price_min' => (float) AmzproShop::get('AMZPRO_PRICE_MIN'),
            'mkpro_price_max' => (float) AmzproShop::get('AMZPRO_PRICE_MAX'),
            'mkpro_qty_min' => (int) AmzproShop::get('AMZPRO_QTY_MIN'),
            'mkpro_export_categories' => array_values(array_filter(array_map('intval',
                explode(',', (string) AmzproShop::get('AMZPRO_EXPORT_CATEGORIES'))))),
            'mkpro_export_category_tree' => $this->exportCategoryTree(),
            'mkpro_use_specific_prices' => AmzproShop::get('AMZPRO_USE_SPECIFIC_PRICES'),
            'mkpro_specific_price_group' => (int) AmzproShop::get('AMZPRO_SPECIFIC_PRICE_GROUP'),
            'mkpro_report_email' => AmzproShop::get('AMZPRO_REPORT_EMAIL'),

            // Markup / delay / GPSR
            'mkpro_default_markup' => AmzproShop::get('AMZPRO_DEFAULT_MARKUP'),
            'mkpro_default_delay' => (int) AmzproShop::get('AMZPRO_DEFAULT_DELAY'),
            'mkpro_markup_sources' => explode(',', (string) AmzproShop::get('AMZPRO_MARKUP_SOURCES')),
            'mkpro_delay_sources' => explode(',', (string) AmzproShop::get('AMZPRO_DELAY_SOURCES')),
            'mkpro_gpsr_priority' => AmzproShop::get('AMZPRO_GPSR_PRIORITY'),
            'mkpro_gpsr_responsible' => (string) AmzproShop::get('AMZPRO_GPSR_RESPONSIBLE'),

            // Sync options
            'mkpro_sync_mode' => AmzproShop::get('AMZPRO_SYNC_MODE'),
            'mkpro_existing_listings' => (string) AmzproShop::get('AMZPRO_EXISTING_LISTINGS'),
            'mkpro_force_zero_qty' => AmzproShop::get('AMZPRO_FORCE_ZERO_QTY'),
            'mkpro_only_with_asin' => AmzproShop::get('AMZPRO_ONLY_WITH_ASIN'),
            'mkpro_export_limit' => (int) AmzproShop::get('AMZPRO_EXPORT_LIMIT'),
            'mkpro_ean_as' => AmzproShop::get('AMZPRO_EAN_AS'),
            'mkpro_delta_hours' => (int) AmzproShop::get('AMZPRO_DELTA_HOURS'),
            'mkpro_cond_note_used' => AmzproShop::get('AMZPRO_COND_NOTE_USED'),
            'mkpro_cond_note_refurb' => AmzproShop::get('AMZPRO_COND_NOTE_REFURB'),
            'mkpro_queue_ttl_days' => (int) AmzproShop::get('AMZPRO_QUEUE_TTL_DAYS'),
            'mkpro_title_format' => AmzproShop::get('AMZPRO_TITLE_FORMAT'),

            // Shipping template ranges
            'mkpro_ship_tpl_enabled' => AmzproShop::get('AMZPRO_SHIP_TPL_ENABLED'),
            'mkpro_ship_tpl_basis' => AmzproShop::get('AMZPRO_SHIP_TPL_BASIS'),
            'shipping_templates' => $shippingTemplates,

            // Extended order import
            'mkpro_order_lookback_value' => (int) AmzproShop::get('AMZPRO_ORDER_LOOKBACK_VALUE'),
            'mkpro_order_lookback_unit' => AmzproShop::get('AMZPRO_ORDER_LOOKBACK_UNIT'),
            'mkpro_import_fba_orders' => AmzproShop::get('AMZPRO_IMPORT_FBA_ORDERS'),
            'mkpro_fba_order_state' => (int) AmzproShop::get('AMZPRO_FBA_ORDER_STATE'),
            'mkpro_order_state_shipped' => (int) AmzproShop::get('AMZPRO_ORDER_STATE_SHIPPED'),
            'mkpro_order_unshipped_only' => (int) AmzproShop::get('AMZPRO_ORDER_UNSHIPPED_ONLY'),
            'mkpro_order_create_from' => (string) AmzproShop::get('AMZPRO_ORDER_CREATE_FROM'),
            'mkpro_prioritize_asin' => AmzproShop::get('AMZPRO_PRIORITIZE_ASIN'),
            'mkpro_fake_email' => AmzproShop::get('AMZPRO_FAKE_EMAIL'),
            'mkpro_customer_group' => (int) AmzproShop::get('AMZPRO_CUSTOMER_GROUP'),
            'mkpro_group_business' => (int) AmzproShop::get('AMZPRO_GROUP_BUSINESS'),
            'mkpro_group_abroad' => (int) AmzproShop::get('AMZPRO_GROUP_ABROAD'),
            'mkpro_group_business_abroad' => (int) AmzproShop::get('AMZPRO_GROUP_BUSINESS_ABROAD'),
            'mkpro_skip_no_stock' => AmzproShop::get('AMZPRO_SKIP_NO_STOCK'),
            'mkpro_pii_purge' => AmazonPiiPurger::isEnabled(),
            'mkpro_pii_retention_days' => AmazonPiiPurger::retentionDays(),
            'mkpro_pii_purge_ps' => AmzproShop::get('AMZPRO_PII_PURGE_PS'),
            'pii_due_count' => $piiDueCount,
            'pii_purged_count' => $piiPurgedCount,
            'mkpro_order_match' => AmzproShop::get('AMZPRO_ORDER_MATCH'),
            'mkpro_rounding' => AmzproShop::get('AMZPRO_ROUNDING'),
            'mkpro_send_images' => AmzproShop::get('AMZPRO_SEND_IMAGES'),
            'mkpro_extended_data' => AmzproShop::get('AMZPRO_EXTENDED_DATA'),
            'mkpro_full_catalog' => AmzproShop::get('AMZPRO_FULL_CATALOG'),
            'mkpro_business_group' => (int) AmzproShop::get('AMZPRO_BUSINESS_GROUP'),
            'mkpro_imap_enabled' => AmzproShop::get('AMZPRO_IMAP_ENABLED'),
            'mkpro_imap_host' => AmzproShop::get('AMZPRO_IMAP_HOST'),
            'mkpro_imap_port' => (int) AmzproShop::get('AMZPRO_IMAP_PORT'),
            'mkpro_imap_user' => AmzproShop::get('AMZPRO_IMAP_USER'),
            'mkpro_imap_password_set' => (AmzproShop::get('AMZPRO_IMAP_PASSWORD') != ''),
            'mkpro_imap_folder' => AmzproShop::get('AMZPRO_IMAP_FOLDER'),
            'mkpro_imap_ssl' => AmzproShop::get('AMZPRO_IMAP_SSL'),
            'mkpro_imap_available' => AmazonBuyerInbox::isAvailable(),
            'mkpro_carrier_map_in' => array_map(['AmazonOrderCreator', 'currentCarrier'], (array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_MAP_IN'), true)),
            'amazon_ship_levels' => ['Standard', 'Expedited', 'NextDay', 'SecondDay', 'Priority', 'SameDay', 'Scheduled'],
            'mkpro_status_rules' => (array) json_decode((string) AmzproShop::get('AMZPRO_STATUS_RULES'), true),
            'mkpro_invoice_email' => AmzproShop::get('AMZPRO_INVOICE_EMAIL'),
            'mkpro_invoice_email_state' => (int) AmzproShop::get('AMZPRO_INVOICE_EMAIL_STATE'),
            'mkpro_invoice_attachment' => AmzproShop::get('AMZPRO_INVOICE_ATTACHMENT'),
            'mkpro_send_sale_price' => AmzproShop::get('AMZPRO_SEND_SALE_PRICE'),
            'mkpro_send_list_price' => AmzproShop::get('AMZPRO_SEND_LIST_PRICE'),
            'mkpro_price_tax' => AmzproShop::get('AMZPRO_PRICE_TAX') === 'incl' ? 'incl' : 'excl',
            'mkpro_preorder' => AmzproShop::get('AMZPRO_PREORDER'),
            'mkpro_condition_map' => array_merge(
                ['new' => 'new_new', 'used' => 'used_good', 'refurbished' => 'refurbished_refurbished'],
                (array) json_decode((string) AmzproShop::get('AMZPRO_CONDITION_MAP'), true)
            ),
            'amazon_conditions' => [
                'new_new' => $this->l('New'),
                'used_like_new' => $this->l('Used - Like New'),
                'used_very_good' => $this->l('Used - Very Good'),
                'used_good' => $this->l('Used - Good'),
                'used_acceptable' => $this->l('Used - Acceptable'),
                'collectible_like_new' => $this->l('Collectible - Like New'),
                'refurbished_refurbished' => $this->l('Refurbished'),
            ],
            'customer_groups' => $customerGroups,

            // Listing profiles
            'profiles' => $profiles,
            'profile_ps_fields_json' => json_encode(AmazonProfile::getPsFields()),
            'attribute_groups' => is_array($attributeGroups) ? $attributeGroups : [],

            // Rules / queue / orphans / pending
            'entity_categories' => $entityCategories,
            'entity_manufacturers' => $entityManufacturers,
            'entity_suppliers' => $entitySuppliers,
            'product_rules' => $productRules,
            'queue_rows' => $queueRows,
            'orphan_rows' => $orphanRows,
            'pending_orders' => $pendingOrders,
            'reservations' => $reservations,
            'mkpro_remote_cart' => AmzproShop::get('AMZPRO_REMOTE_CART'),
            'mkpro_remote_cart_ttl' => (int) AmzproShop::get('AMZPRO_REMOTE_CART_TTL'),

            // AJAX URLs
            'ajax_test_amazon_url' => $baseUrl . '&ajaxTestAmazon=1',
            'ajax_import_orders_url' => $baseUrl . '&ajaxImportAmazonOrders=1',
            'ajax_create_ps_orders_url' => $baseUrl . '&ajaxCreatePsOrders=1',
            'ajax_reset_comparison_url' => $baseUrl . '&ajaxResetComparison=1',
            'ajax_sync_products_ps_url' => $baseUrl . '&ajaxSyncProductsPs=1',
            'ajax_sync_products_amazon_url' => $baseUrl . '&ajaxSyncProductsAmazon=1',
            'ajax_list_amazon_products_url' => $baseUrl . '&ajaxListAmazonProducts=1',
            'ajax_push_products_url' => $baseUrl . '&ajaxPushProducts=1',
            'ajax_send_pending_url' => $baseUrl . '&ajaxSendPending=1',
            'ajax_import_returns_url' => $baseUrl . '&ajaxImportReturns=1',
            'ajax_process_returns_url' => $baseUrl . '&ajaxProcessReturns=1',
            'ajax_save_category_map_url' => $baseUrl . '&ajaxSaveCategoryMap=1',
            'ajax_listing_template_url' => $baseUrl . '&ajaxListingTemplate=1',
            'ajax_delete_category_map_url' => $baseUrl . '&ajaxDeleteCategoryMap=1',
            'ajax_sync_fba_inventory_url' => $baseUrl . '&ajaxSyncFbaInventory=1',
            'ajax_create_mcf_order_url' => $baseUrl . '&ajaxCreateMcfOrder=1',
            'ajax_sync_fba_stock_ps_url' => $baseUrl . '&ajaxSyncFbaStockToPs=1',
            'ajax_fetch_pricing_url' => $baseUrl . '&ajaxFetchPricing=1',
            'ajax_apply_pricing_rules_url' => $baseUrl . '&ajaxApplyPricingRules=1',
            'ajax_push_prices_url' => $baseUrl . '&ajaxPushPrices=1',
            'ajax_save_pricing_rule_url' => $baseUrl . '&ajaxSavePricingRule=1',
            'ajax_delete_pricing_rule_url' => $baseUrl . '&ajaxDeletePricingRule=1',
            'ajax_fetch_fees_url' => $baseUrl . '&ajaxFetchFees=1',
            'ajax_request_report_url' => $baseUrl . '&ajaxRequestReport=1',
            'ajax_poll_reports_url' => $baseUrl . '&ajaxPollReports=1',
            'ajax_save_marketplace_url' => $baseUrl . '&ajaxSaveMarketplace=1',
            'ajax_multi_sync_products_url' => $baseUrl . '&ajaxMultiSyncProducts=1',
            'ajax_delete_marketplace_url' => $baseUrl . '&ajaxDeleteMarketplace=1',
            'ajax_toggle_marketplace_url' => $baseUrl . '&ajaxToggleMarketplace=1',
            'ajax_save_mp_template_url' => $baseUrl . '&ajaxSaveMarketplaceTemplate=1',
            'ajax_load_templates_url' => $baseUrl . '&ajaxLoadShippingTemplates=1',
            'mkpro_mp_templates' => $this->knownShippingTemplates($marketplaceConfigs),
            'ajax_import_promotions_url' => $baseUrl . '&ajaxImportPromotions=1',
            'ajax_export_promotions_url' => $baseUrl . '&ajaxExportPromotions=1',
            'ajax_create_promo_cart_rules_url' => $baseUrl . '&ajaxCreatePromoCartRules=1',
            'ajax_get_messaging_actions_url' => $baseUrl . '&ajaxGetMessagingActions=1',
            'ajax_send_buyer_message_url' => $baseUrl . '&ajaxSendBuyerMessage=1',
            'ajax_request_review_url' => $baseUrl . '&ajaxRequestReview=1',
            'ajax_match_catalog_url' => $baseUrl . '&ajaxMatchCatalog=1',
            'ajax_import_catalog_url' => $baseUrl . '&ajaxImportCatalog=1',
            'ajax_submit_feed_url' => $baseUrl . '&ajaxSubmitFeed=1',
            'ajax_poll_feeds_url' => $baseUrl . '&ajaxPollFeeds=1',
            'ajax_save_entity_settings_url' => $baseUrl . '&ajaxSaveEntitySettings=1',
            'ajax_save_product_rules_url' => $baseUrl . '&ajaxSaveProductRules=1',
            'ajax_queue_action_url' => $baseUrl . '&ajaxQueueAction=1',
            'ajax_refresh_orphans_url' => $baseUrl . '&ajaxRefreshOrphans=1',
            'ajax_pending_order_action_url' => $baseUrl . '&ajaxPendingOrderAction=1',
            'ajax_save_shipping_template_url' => $baseUrl . '&ajaxSaveShippingTemplate=1',
            'ajax_delete_shipping_template_url' => $baseUrl . '&ajaxDeleteShippingTemplate=1',
            'ajax_search_product_types_url' => $baseUrl . '&ajaxSearchProductTypes=1',
            'ajax_load_pt_schema_url' => $baseUrl . '&ajaxLoadProductTypeSchema=1',
            'ajax_save_profile_url' => $baseUrl . '&ajaxSaveProfile=1',
            'ajax_get_profile_url' => $baseUrl . '&ajaxGetProfile=1',
            'ajax_delete_profile_url' => $baseUrl . '&ajaxDeleteProfile=1',
            'ajax_update_from_amazon_url' => $baseUrl . '&ajaxUpdateFromAmazon=1',
            'ajax_fetch_buyer_messages_url' => $baseUrl . '&ajaxFetchBuyerMessages=1',
            'ajax_audit_catalogue_url' => $baseUrl . '&ajaxAuditCatalogue=1',
            'ajax_import_references_url' => $baseUrl . '&ajaxImportReferences=1',
            'ajax_import_order_addresses_url' => $baseUrl . '&ajaxImportOrderAddresses=1',
            'ajax_list_deletions_url' => $baseUrl . '&ajaxListDeletions=1',
            'ajax_delete_listings_url' => $baseUrl . '&ajaxDeleteListings=1',
            'export_references_url' => $baseUrl . '&mkproExportReferences=1',
            'download_feed_url' => $baseUrl . '&mkproDownloadFeed=1',
            'download_report_url' => $baseUrl . '&mkproDownloadReport=1',

            'cron_run_due_url' => $cronBase . (strpos($cronBase, '?') === false ? '?' : '&') . 'action=run_due',
            'schedule_tasks' => $allShops ? [] : $this->scheduleTasksForDisplay(),
            'schedule_catalogue' => $this->translatedScheduleCatalogue(),
            'schedule_mode' => AmazonRelaySchedule::mode(),
            'schedule_relay' => AmazonRelaySchedule::status(),
            'schedule_notice' => $this->scheduleNotice,

            // Log entries
            'log_entries' => $this->getRecentLogs(50),
        ]);

        return $this->context->smarty->fetch($this->local_path . 'views/templates/admin/configure.tpl');
    }

    /* ─────────────────── Settings persistence ─────────────────── */

    /**
     * Setting => form field, for the single-value settings the forms save.
     *
     * @param string $tokenKey the refresh token slot the form shows
     *
     * @return array
     */
    protected function settingsFields($tokenKey)
    {
        return [
            'AMZPRO_CLIENT_ID' => 'mkpro_client_id',
            'AMZPRO_CLIENT_SECRET' => 'mkpro_client_secret',
            $tokenKey => 'mkpro_refresh_token',
            'AMZPRO_SELLER_ID' => 'mkpro_seller_id',
            'AMZPRO_MARKETPLACE_ID' => 'mkpro_marketplace_id',
            'AMZPRO_ENVIRONMENT' => 'mkpro_environment',
            'AMZPRO_USE_MOCK' => 'mkpro_use_mock',
            'AMZPRO_DEFAULT_CARRIER' => 'mkpro_default_carrier',
            'AMZPRO_DEFAULT_ORDER_STATE' => 'mkpro_default_order_state',
            'AMZPRO_SYNC_STOCK_HOOK' => 'mkpro_sync_stock_hook',
            'AMZPRO_SYNC_ORDER_STATUS_HOOK' => 'mkpro_sync_order_hook',
            'AMZPRO_SYNC_CANCEL_HOOK' => 'mkpro_sync_cancel_hook',
            'AMZPRO_AUTH_MODE' => 'mkpro_auth_mode',
            'AMZPRO_OAUTH_BETA' => 'mkpro_oauth_beta',
            'AMZPRO_AUTO_REVIEW_REQUEST' => 'mkpro_auto_review_request',
            'AMZPRO_STOCK_BUFFER' => 'mkpro_stock_buffer',
            'AMZPRO_DELETE_WHEN_OOS' => 'mkpro_delete_when_oos',
            'AMZPRO_CONDITION_TYPE' => 'mkpro_condition_type',
            'AMZPRO_TAX_MODE' => 'mkpro_tax_mode',
            'AMZPRO_LISTING_LANG' => 'mkpro_listing_lang',
            'AMZPRO_SHIPPING_TEMPLATE' => 'mkpro_shipping_template',
            'AMZPRO_B2B_DISCOUNT' => 'mkpro_b2b_discount',
            'AMZPRO_VCS_ENABLED' => 'mkpro_vcs_enabled',
            'AMZPRO_SKU_PREFIX' => 'mkpro_sku_prefix',
            'AMZPRO_SKU_SOURCE' => 'mkpro_sku_source',
            'AMZPRO_PRICE_MIN' => 'mkpro_price_min',
            'AMZPRO_PRICE_MAX' => 'mkpro_price_max',
            'AMZPRO_QTY_MIN' => 'mkpro_qty_min',
            'AMZPRO_USE_SPECIFIC_PRICES' => 'mkpro_use_specific_prices',
            'AMZPRO_SPECIFIC_PRICE_GROUP' => 'mkpro_specific_price_group',
            'AMZPRO_REPORT_EMAIL' => 'mkpro_report_email',
            'AMZPRO_DEFAULT_MARKUP' => 'mkpro_default_markup',
            'AMZPRO_DEFAULT_DELAY' => 'mkpro_default_delay',
            'AMZPRO_GPSR_PRIORITY' => 'mkpro_gpsr_priority',
            'AMZPRO_GPSR_RESPONSIBLE' => 'mkpro_gpsr_responsible',
            'AMZPRO_SYNC_MODE' => 'mkpro_sync_mode',
            'AMZPRO_EXISTING_LISTINGS' => 'mkpro_existing_listings',
            'AMZPRO_FORCE_ZERO_QTY' => 'mkpro_force_zero_qty',
            'AMZPRO_ONLY_WITH_ASIN' => 'mkpro_only_with_asin',
            'AMZPRO_EXPORT_LIMIT' => 'mkpro_export_limit',
            'AMZPRO_EAN_AS' => 'mkpro_ean_as',
            'AMZPRO_DELTA_HOURS' => 'mkpro_delta_hours',
            'AMZPRO_COND_NOTE_USED' => 'mkpro_cond_note_used',
            'AMZPRO_COND_NOTE_REFURB' => 'mkpro_cond_note_refurb',
            'AMZPRO_QUEUE_TTL_DAYS' => 'mkpro_queue_ttl_days',
            'AMZPRO_TITLE_FORMAT' => 'mkpro_title_format',
            'AMZPRO_SHIP_TPL_ENABLED' => 'mkpro_ship_tpl_enabled',
            'AMZPRO_SHIP_TPL_BASIS' => 'mkpro_ship_tpl_basis',
            'AMZPRO_ORDER_LOOKBACK_VALUE' => 'mkpro_order_lookback_value',
            'AMZPRO_ORDER_LOOKBACK_UNIT' => 'mkpro_order_lookback_unit',
            'AMZPRO_IMPORT_FBA_ORDERS' => 'mkpro_import_fba_orders',
            'AMZPRO_FBA_ORDER_STATE' => 'mkpro_fba_order_state',
            'AMZPRO_ORDER_STATE_SHIPPED' => 'mkpro_order_state_shipped',
            'AMZPRO_ORDER_UNSHIPPED_ONLY' => 'mkpro_order_unshipped_only',
            'AMZPRO_ORDER_CREATE_FROM' => 'mkpro_order_create_from',
            'AMZPRO_PRIORITIZE_ASIN' => 'mkpro_prioritize_asin',
            'AMZPRO_FAKE_EMAIL' => 'mkpro_fake_email',
            'AMZPRO_CUSTOMER_GROUP' => 'mkpro_customer_group',
            'AMZPRO_GROUP_BUSINESS' => 'mkpro_group_business',
            'AMZPRO_GROUP_ABROAD' => 'mkpro_group_abroad',
            'AMZPRO_GROUP_BUSINESS_ABROAD' => 'mkpro_group_business_abroad',
            'AMZPRO_SKIP_NO_STOCK' => 'mkpro_skip_no_stock',
            'AMZPRO_PII_PURGE' => 'mkpro_pii_purge',
            'AMZPRO_PII_RETENTION_DAYS' => 'mkpro_pii_retention_days',
            'AMZPRO_PII_PURGE_PS' => 'mkpro_pii_purge_ps',
            'AMZPRO_ORDER_MATCH' => 'mkpro_order_match',
            'AMZPRO_ROUNDING' => 'mkpro_rounding',
            'AMZPRO_SEND_IMAGES' => 'mkpro_send_images',
            'AMZPRO_EXTENDED_DATA' => 'mkpro_extended_data',
            'AMZPRO_FULL_CATALOG' => 'mkpro_full_catalog',
            'AMZPRO_BUSINESS_GROUP' => 'mkpro_business_group',
            'AMZPRO_IMAP_ENABLED' => 'mkpro_imap_enabled',
            'AMZPRO_IMAP_HOST' => 'mkpro_imap_host',
            'AMZPRO_IMAP_PORT' => 'mkpro_imap_port',
            'AMZPRO_IMAP_USER' => 'mkpro_imap_user',
            'AMZPRO_IMAP_FOLDER' => 'mkpro_imap_folder',
            'AMZPRO_IMAP_SSL' => 'mkpro_imap_ssl',
            'AMZPRO_IMAP_PASSWORD' => 'mkpro_imap_password',
            'AMZPRO_SEND_SALE_PRICE' => 'mkpro_send_sale_price',
            'AMZPRO_SEND_LIST_PRICE' => 'mkpro_send_list_price',
            'AMZPRO_PRICE_TAX' => 'mkpro_price_tax',
            'AMZPRO_PREORDER' => 'mkpro_preorder',
            'AMZPRO_INVOICE_EMAIL' => 'mkpro_invoice_email',
            'AMZPRO_INVOICE_EMAIL_STATE' => 'mkpro_invoice_email_state',
            'AMZPRO_INVOICE_ATTACHMENT' => 'mkpro_invoice_attachment',
            'AMZPRO_REMOTE_CART' => 'mkpro_remote_cart',
            'AMZPRO_REMOTE_CART_TTL' => 'mkpro_remote_cart_ttl',
        ];
    }

    /** Settings saved as arrays or lists, with the form field each comes from. */
    protected function settingsArrayFields()
    {
        return [
            'AMZPRO_CARRIER_MAP' => 'mkpro_carrier_map',
            'AMZPRO_CARRIER_MAP_IN' => 'mkpro_carrier_map_in',
            'AMZPRO_STATUS_RULES' => 'mkpro_rule_state',
            'AMZPRO_CONDITION_MAP' => 'mkpro_cond_map_new',
            'AMZPRO_MARKUP_SOURCES' => 'mkpro_markup_sources',
            'AMZPRO_DELAY_SOURCES' => 'mkpro_delay_sources',
        ];
    }

    /**
     * Save what the submitted settings form contains.
     *
     * With a shop selected the values are that shop's own; with "All shops"
     * or a group they become the defaults, which every shop without a value
     * of its own follows. The Amazon connection belongs to one shop, so it
     * is not saved there.
     *
     * @return string a message for what was not saved, or ''
     */
    private function saveSettings()
    {
        // The slot of the environment the form was showing. The credentials
        // panel follows the Environment select before a save, so a sandbox
        // token entered while switching to Sandbox belongs to the sandbox
        // slot, never over the production connection.
        $tokenKey = Tools::getIsset('mkpro_environment')
            ? AmazonSpApiClient::refreshTokenKey(Tools::getValue('mkpro_environment') === 'sandbox')
            : AmazonSpApiClient::refreshTokenKey();
        $fields = $this->settingsFields($tokenKey);
        $errors = [];
        $needShop = AmzproShop::requireShop();

        // Developer-only fields are hidden from the customer form; without
        // this, their absent POST values would wipe the stored settings. The
        // environment (production or sandbox) is open to every merchant.
        if (!AmzproShop::get('AMZPRO_DEV_MODE')) {
            unset(
                $fields['AMZPRO_USE_MOCK'],
                $fields['AMZPRO_OAUTH_BETA'],
                $fields['AMZPRO_AUTH_MODE']
            );
        }

        // Each shop connects its own seller account, and one seller account
        // on one marketplace belongs to one shop only.
        $duplicate = $this->duplicateSellerShop($tokenKey);
        if ($duplicate) {
            unset($fields['AMZPRO_SELLER_ID'], $fields['AMZPRO_MARKETPLACE_ID'], $fields[$tokenKey]);
            $errors[] = sprintf(
                $this->l('The shop %s is already connected to this Amazon seller account on this marketplace. Each shop needs its own seller account or marketplace, so the seller ID and marketplace were not saved.'),
                $this->shopName($duplicate)
            );
        }

        // Several forms on the page post the same submit name, so only write
        // back what the submitted form actually contained — otherwise saving
        // one panel blanks the settings that live in another.
        $connectionSkipped = false;
        foreach ($fields as $configKey => $formName) {
            if (!Tools::getIsset($formName)) {
                continue;
            }
            $value = Tools::getValue($formName, '');

            // Secrets are never echoed back into the form (and browser
            // autofill loves to blank or overwrite password fields), so an
            // empty submit means "keep the stored value" — clearing a token
            // is what the Disconnect button is for.
            if (($configKey === $tokenKey
                    || $configKey === 'AMZPRO_CLIENT_SECRET'
                    || $configKey === 'AMZPRO_IMAP_PASSWORD')
                && trim($value) === '') {
                continue;
            }

            // The connection is saved for the selected shop only.
            if ($needShop !== null && in_array($configKey, self::$connectionKeys, true)) {
                $connectionSkipped = true;
                continue;
            }

            // AmzproShop knows each key's scope: the environment is the same
            // for every shop, the connection is the shop's own, and the rest
            // follows PrestaShop's shop / all shops inheritance.
            AmzproShop::set($configKey, $value);
        }
        if ($connectionSkipped) {
            $errors[] = $needShop;
        }

        // Carrier map arrives as an array: mkpro_carrier_map[id_carrier] = code
        $carrierMap = Tools::getValue('mkpro_carrier_map');
        if (is_array($carrierMap)) {
            $clean = [];
            foreach ($carrierMap as $idCarrier => $code) {
                $code = trim((string) $code);
                if ($code !== '' && in_array($code, self::$amazonCarrierCodes)) {
                    $clean[(int) $idCarrier] = $code;
                }
            }
            AmzproShop::set('AMZPRO_CARRIER_MAP', json_encode($clean));
        }
        // Shipping method per carrier (e.g. DHL Paket), sent with the confirmation.
        $carrierMethod = Tools::getValue('mkpro_carrier_method');
        if (is_array($carrierMethod)) {
            $clean = [];
            foreach ($carrierMethod as $idCarrier => $method) {
                $method = trim((string) $method);
                if ($method !== '') {
                    $clean[(int) $idCarrier] = Tools::substr($method, 0, 64);
                }
            }
            AmzproShop::set('AMZPRO_CARRIER_METHOD', json_encode($clean));

            // Carriers that give no tracking number (letters). Unticked boxes
            // are not posted, so this is read with the row's text field.
            $clean = [];
            foreach ((array) Tools::getValue('mkpro_carrier_untracked', []) as $idCarrier => $on) {
                if ($on && (int) $idCarrier > 0) {
                    $clean[(int) $idCarrier] = 1;
                }
            }
            AmzproShop::set('AMZPRO_CARRIER_UNTRACKED', json_encode($clean));
        }

        // Incoming carrier map: Amazon shipping speed -> PrestaShop carrier.
        $carrierMapIn = Tools::getValue('mkpro_carrier_map_in');
        if (is_array($carrierMapIn)) {
            $clean = [];
            foreach ($carrierMapIn as $level => $idCarrier) {
                if ((int) $idCarrier > 0) {
                    $clean[(string) $level] = (int) $idCarrier;
                }
            }
            AmzproShop::set('AMZPRO_CARRIER_MAP_IN', json_encode($clean));
        }

        // Advanced status rules: parallel arrays of conditions + target state.
        $ruleStates = Tools::getValue('mkpro_rule_state');
        if (is_array($ruleStates)) {
            $rules = [];
            $primes = (array) Tools::getValue('mkpro_rule_prime');
            $fbas = (array) Tools::getValue('mkpro_rule_fba');
            $businesses = (array) Tools::getValue('mkpro_rule_business');
            foreach ($ruleStates as $i => $state) {
                if ((int) $state <= 0) {
                    continue; // a rule with no target state is not a rule
                }
                $rules[] = [
                    'prime' => isset($primes[$i]) ? (int) $primes[$i] : -1,
                    'fba' => isset($fbas[$i]) ? (int) $fbas[$i] : -1,
                    'business' => isset($businesses[$i]) ? (int) $businesses[$i] : -1,
                    'state' => (int) $state,
                ];
            }
            AmzproShop::set('AMZPRO_STATUS_RULES', json_encode($rules));
        }

        // PrestaShop condition -> Amazon condition map (three selects).
        if (Tools::getIsset('mkpro_cond_map_new')) {
            AmzproShop::set('AMZPRO_CONDITION_MAP', json_encode([
                'new' => (string) Tools::getValue('mkpro_cond_map_new'),
                'used' => (string) Tools::getValue('mkpro_cond_map_used'),
                'refurbished' => (string) Tools::getValue('mkpro_cond_map_refurbished'),
            ]));
        }

        // Products sent to Amazon: all, or only those in the chosen categories.
        if (Tools::getIsset('mkpro_export_scope')) {
            $chosen = [];
            if (Tools::getValue('mkpro_export_scope') === 'categories') {
                $chosen = array_values(array_unique(array_filter(array_map('intval',
                    (array) Tools::getValue('mkpro_export_categories', [])))));
                if (!$chosen) {
                    $errors[] = $this->l('Choose at least one category to send only the products in it. Until then every active product is sent.');
                }
            }
            AmzproShop::set('AMZPRO_EXPORT_CATEGORIES', implode(',', $chosen));
        }

        // Markup / delay cascade sources arrive as checkbox arrays.
        foreach (['AMZPRO_MARKUP_SOURCES' => 'mkpro_markup_sources',
            'AMZPRO_DELAY_SOURCES' => 'mkpro_delay_sources'] as $configKey => $formName) {
            if (!Tools::getIsset($formName . '_present')) {
                continue; // form section not on the submitted page
            }
            $sources = Tools::getValue($formName);
            $clean = [];
            if (is_array($sources)) {
                foreach ($sources as $s) {
                    if (in_array($s, ['category', 'manufacturer', 'supplier'])) {
                        $clean[] = $s;
                    }
                }
            }
            AmzproShop::set($configKey, implode(',', $clean));
        }

        // Allow regenerating cron token: each shop has its own.
        if (Tools::isSubmit('mkpro_regenerate_cron_token')) {
            if ($needShop !== null) {
                $errors[] = $needShop;
            } else {
                AmzproShop::set('AMZPRO_CRON_TOKEN', self::newCronToken());
                // The IntelliPresta scheduler has to learn the new one.
                require_once dirname(__FILE__) . '/classes/AmazonRelaySchedule.php';
                $status = AmazonRelaySchedule::status();
                if (!empty($status['registered'])) {
                    AmazonRelaySchedule::register();
                }
            }
        }

        return implode(' ', array_unique($errors));
    }

    /**
     * The other shop already connected to the seller account and marketplace
     * this save would give the selected shop, or 0.
     *
     * @param string $tokenKey the refresh token slot the form shows
     *
     * @return int
     */
    private function duplicateSellerShop($tokenKey)
    {
        $idShop = AmzproShop::id();
        if (!$idShop || !AmzproShop::isMultistore()) {
            return 0;
        }
        $sellerId = Tools::getIsset('mkpro_seller_id')
            ? trim((string) Tools::getValue('mkpro_seller_id'))
            : (string) AmzproShop::get('AMZPRO_SELLER_ID', $idShop);
        $marketplaceId = Tools::getIsset('mkpro_marketplace_id')
            ? (string) Tools::getValue('mkpro_marketplace_id')
            : (string) AmzproShop::get('AMZPRO_MARKETPLACE_ID', $idShop);
        // Only a shop that is, or is about to be, connected can clash.
        $connected = AmazonSpApiClient::storedRefreshToken(null, $idShop) != ''
            || trim((string) Tools::getValue('mkpro_refresh_token', '')) !== '';
        if ($sellerId === '' || !$connected) {
            return 0;
        }

        return (int) AmzproShop::shopUsingSeller($sellerId, $marketplaceId, $idShop);
    }

    /* ─────────────────── Shop checks ─────────────────── */

    /** @return string */
    protected function shopChangedMessage()
    {
        return $this->l('The shop selection changed since this page was opened. Reload the page.');
    }

    /**
     * A settings or schedule form was sent from a page that was opened for
     * another shop than the one selected now (changed in another tab).
     *
     * @return bool
     */
    protected function formShopChanged()
    {
        if (!AmzproShop::isMultistore() || !Tools::getIsset('mkpro_id_shop')) {
            return false;
        }

        return (int) Tools::getValue('mkpro_id_shop') !== AmzproShop::id();
    }

    /**
     * Whether the request asks the settings page to do something rather than
     * only show itself. Every form on the page is a POST, and every button,
     * AJAX address and download is named ajaxXxx, mkproXxx or submitMkproXxx,
     * so a new action is covered without being listed here.
     *
     * @return bool
     */
    public static function isActionRequest()
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? Tools::strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return true;
        }
        foreach (array_keys($_GET + $_POST) as $key) {
            if (preg_match('/^(ajax|mkpro|submitMkpro)[A-Z]/', (string) $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the logged in employee may configure this module (Team >
     * Permissions, "Configure" in the list of modules).
     *
     * @return bool
     */
    protected function mayConfigure()
    {
        try {
            return (bool) $this->getPermission('configure');
        } catch (Exception $e) {
            // PrestaShop 1.6 throws when a profile has no row for the module.
            return false;
        }
    }

    /**
     * Answers an action from an employee who may only view the module. AJAX
     * requests get JSON, everything else the message in place of the page.
     *
     * @return string
     */
    protected function refuseAction()
    {
        $message = $this->l('You do not have permission to change or run anything in this module.');
        foreach (array_keys($_GET + $_POST) as $key) {
            if (preg_match('/^ajax[A-Z]/', (string) $key)) {
                header('HTTP/1.1 403 Forbidden');
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => html_entity_decode($message, ENT_QUOTES, 'UTF-8')]);
                exit;
            }
        }

        return $this->displayError($message);
    }

    /**
     * Why an action that works on one shop cannot run now, or null.
     *
     * @param bool $shopChanged the form came from a page opened for another shop
     *
     * @return string|null
     */
    protected function oneShopRefusal($shopChanged)
    {
        if ($shopChanged) {
            return $this->shopChangedMessage();
        }

        return AmzproShop::requireShop();
    }

    /**
     * Why an AJAX action cannot run now, or null. The page sends the shop it
     * was opened for with every request.
     *
     * @param string $method the handler
     *
     * @return string|null
     */
    protected function ajaxShopRefusal($method)
    {
        if (AmzproShop::isMultistore()
            && (!Tools::getIsset('mkpro_id_shop') || (int) Tools::getValue('mkpro_id_shop') !== AmzproShop::id())) {
            return $this->shopChangedMessage();
        }
        if (in_array($method, self::$allShopsAjax, true)) {
            return null;
        }

        return AmzproShop::requireShop();
    }

    /** @return string */
    protected function shopName($idShop)
    {
        $idShop = (int) $idShop;
        if (!isset($this->shopNames[$idShop])) {
            $this->shopNames[$idShop] = AmzproShop::name($idShop);
        }

        return $this->shopNames[$idShop];
    }

    /**
     * Give each row the name of its shop, for the Shop column the lists show
     * with "All shops" selected. Rows of a shop list are left alone.
     *
     * @param array $rows rows with id_shop
     *
     * @return array
     */
    protected function withShopNames($rows)
    {
        if (!is_array($rows) || !AmzproShop::isAllShops()) {
            return $rows;
        }
        foreach ($rows as $i => $row) {
            if (is_array($row) && array_key_exists('id_shop', $row)) {
                $rows[$i]['shop_name'] = (int) $row['id_shop'] > 0
                    ? $this->shopName((int) $row['id_shop'])
                    : $this->l('All shops');
            }
        }

        return $rows;
    }

    /**
     * For the "All shops" (or group) page: which shops keep their own value
     * of each setting.
     *
     * @return array [form field => shop names, shop name => number of settings]
     */
    protected function overrideNotes()
    {
        $notes = [];
        $perShop = [];
        if (!AmzproShop::isAllShops()) {
            return [$notes, $perShop];
        }
        $onlyGroup = (Shop::getContext() == Shop::CONTEXT_GROUP) ? (int) Shop::getContextShopGroupID() : 0;
        $fields = array_merge(
            $this->settingsFields('AMZPRO_REFRESH_TOKEN'),
            $this->settingsArrayFields()
        );
        foreach ($fields as $key => $formName) {
            if (in_array($key, AmzproShop::$globalKeys, true) || in_array($key, AmzproShop::$ownKeys, true)) {
                continue;
            }
            $names = [];
            foreach (AmzproShop::overridingShops($key) as $idShop) {
                if ($onlyGroup && AmzproShop::groupId($idShop) !== $onlyGroup) {
                    continue;
                }
                $name = $this->shopName($idShop);
                $names[] = $name;
                $perShop[$name] = isset($perShop[$name]) ? $perShop[$name] + 1 : 1;
            }
            if ($names) {
                $notes[$formName] = implode(', ', $names);
            }
        }

        return [$notes, $perShop];
    }

    /**
     * Switch between the merchant's own cron and our scheduler.
     *
     * Choosing the relay in the dropdown does not register the shop. That is a
     * separate, deliberate button, because registering sends this shop's cron
     * token to a second party and should never happen as a side effect of
     * changing a select box.
     *
     * Choosing cron does deregister, because leaving our scheduler calling a
     * shop that has stopped expecting it serves nobody.
     */
    private function setScheduleMode($mode)
    {
        $mode = ($mode === 'relay') ? 'relay' : 'cron';
        AmazonRelaySchedule::setMode($mode);
        $status = AmazonRelaySchedule::status();

        if ($mode === 'cron' && !empty($status['registered'])) {
            AmazonRelaySchedule::unregister();

            return $this->l('Your own cron now drives the schedule, and this shop has been removed from the IntelliPresta scheduler.');
        }

        if ($mode === 'relay' && empty($status['registered'])) {
            // The notice is escaped by the template, so undo PrestaShop's own escaping of the quotes.
            return html_entity_decode($this->l('Saved. Now press "Register this shop" to start the scheduler.'), ENT_QUOTES, 'UTF-8');
        }

        return $this->l('Automation mode updated.');
    }

    /* ─────────────────── "Connect with Amazon" OAuth ─────────────────── */

    /**
     * Send the merchant to the relay (intellipresta.com), which asks them to
     * confirm this shop and opens the Seller Central consent page for our app.
     * The relay then exchanges Amazon's code and posts the token to this
     * shop's oauth front controller. It signs the request for the merchant's
     * browser, so the consent page is never linked to from here.
     *
     * The connection belongs to the selected shop: the nonce names it, and
     * the relay is told to return to that shop's own address.
     */
    private function redirectToAmazonConsent()
    {
        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';

        $idShop = AmzproShop::id();
        if (!$idShop) {
            return; // "All shops": getContent refuses before this
        }

        $appId = AmazonSpApiClient::lwaAppId();
        $relayUrl = AmazonSpApiClient::relayUrl();

        // One-time nonce so only this connect attempt can store a token. It
        // starts with the shop, which the oauth controller checks against
        // the shop the relay returns to.
        $nonce = $idShop . '.' . self::randomHex(32);
        AmzproShop::set('AMZPRO_OAUTH_NONCE', $nonce, $idShop);

        // Remember the admin page the merchant clicked Connect on, so the
        // oauth controller can send them straight back after success. Stored
        // locally only — never sent to Amazon or the relay.
        // Built here rather than taken from the request.
        $back = $this->context->link->getAdminLink('AdminModules') . '&configure=' . $this->name;
        if (!preg_match('#^https?://#i', $back)) {
            $back = Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_) . '/' . $back;
        }
        AmzproShop::set('AMZPRO_OAUTH_RETURN_URL', $back, $idShop);

        // Where the relay should send the merchant (and token) back to: the
        // oauth controller of this shop.
        $returnUrl = $this->context->link->getModuleLink($this->name, 'oauth', [], true, null, $idShop);

        // 's' tells the relay which app client's secret to exchange the code with.
        $state = rtrim(strtr(base64_encode(json_encode([
            'r' => $returnUrl,
            'n' => $nonce,
            's' => AmazonSpApiClient::isSandboxEnv() ? 1 : 0,
        ])), '+/', '-_'), '=');

        $mp = AmzproShop::get('AMZPRO_MARKETPLACE_ID', $idShop);
        $domain = isset(self::$sellerCentralDomains[$mp])
            ? self::$sellerCentralDomains[$mp]
            : 'sellercentral-europe.amazon.com';

        $params = [
            'app' => $appId,
            'state' => $state,
            'sc' => $domain,
        ];
        // Draft (unpublished) apps can only be authorized with version=beta.
        // Decided by the shipped constant rather than a per-shop setting, so
        // publishing the app is a release rather than a support request to
        // every merchant. See AmazonSpApiClient::oauthBeta().
        if (AmazonSpApiClient::oauthBeta()) {
            $params['beta'] = 1;
        }

        Tools::redirect($relayUrl . '/start.php?' . http_build_query($params));
    }

    /**
     * Random lower-case hex characters.
     *
     * @param int $length even number of characters
     *
     * @return string
     */
    /**
     * A product's markup as typed: "10%", "-5 %", "2,50" or "2.50". Anything
     * else is dropped, so a typo never changes a price.
     *
     * @param string $markup
     *
     * @return string "10%" / "2.50" style, or ''
     */
    private static function normalizeMarkup($markup)
    {
        $markup = str_replace([' ', ','], ['', '.'], trim((string) $markup));

        return preg_match('/^[+-]?\d+(\.\d+)?%?$/', $markup) ? ltrim($markup, '+') : '';
    }

    private static function randomHex($length)
    {
        $bytes = (int) ceil($length / 2);
        $hex = '';
        if (function_exists('random_bytes')) {
            try {
                $hex = bin2hex(random_bytes($bytes));
            } catch (Exception $e) {
                $hex = '';
            }
        }
        if ($hex === '' && function_exists('openssl_random_pseudo_bytes')) {
            $hex = bin2hex(openssl_random_pseudo_bytes($bytes));
        }
        while (Tools::strlen($hex) < $length) {
            $hex .= md5(uniqid((string) mt_rand(), true));
        }

        return Tools::substr($hex, 0, $length);
    }

    /* ─────────────────── Config helpers ─────────────────── */

    protected function isProduction()
    {
        return AmazonSpApiClient::environment() === 'production';
    }

    protected function useMock()
    {
        return AmzproShop::get('AMZPRO_USE_MOCK') && !$this->isProduction();
    }

    protected function getMarketplaceId()
    {
        if ($this->isProduction()) {
            $mp = AmzproShop::get('AMZPRO_MARKETPLACE_ID');

            return $mp ? $mp : 'A1PA6795UKMFR9';
        }

        return 'ATVPDKIKX0DER'; // US sandbox
    }

    /**
     * Build a configured SP-API client from the stored connection of the
     * shop the request acts for.
     *
     * @return AmazonSpApiClient
     */
    protected function buildAmazonClient()
    {
        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';

        $idShop = AmzproShop::actingId();
        $clientId = AmzproShop::get('AMZPRO_CLIENT_ID', $idShop);
        $clientSecret = AmzproShop::get('AMZPRO_CLIENT_SECRET', $idShop);
        $refreshToken = AmazonSpApiClient::storedRefreshToken(null, $idShop);

        $endpoint = $this->resolveEndpoint();

        $client = new AmazonSpApiClient($clientId, $clientSecret, $refreshToken, $endpoint, null, $idShop);

        // "Connect with Amazon" mode: access tokens come from the IntelliPresta
        // relay instead of local LWA credentials.
        if (AmazonSpApiClient::authMode($idShop) !== 'manual') {
            $client->setTokenRelay(AmazonSpApiClient::relayUrl());
        }

        return $client;
    }

    /**
     * Determine the correct SP-API endpoint from environment + marketplace.
     */
    private function resolveEndpoint()
    {
        if (!$this->isProduction()) {
            return AmazonSpApiClient::$ENDPOINT_NA_SANDBOX;
        }

        $mp = AmzproShop::get('AMZPRO_MARKETPLACE_ID');
        $region = isset(self::$marketplaceEndpoints[$mp]) ? self::$marketplaceEndpoints[$mp] : 'EU';

        switch ($region) {
            case 'NA':
                return AmazonSpApiClient::$ENDPOINT_NA;
            case 'FE':
                return AmazonSpApiClient::$ENDPOINT_FE;
            default:
                return AmazonSpApiClient::$ENDPOINT_EU;
        }
    }

    /**
     * The cron address of a shop. Its token goes in a request header.
     *
     * @param int $idShop
     *
     * @return string
     */
    private function getCronBaseUrl($idShop)
    {
        require_once dirname(__FILE__) . '/classes/AmazonRelaySchedule.php';

        return AmazonRelaySchedule::cronUrl($idShop);
    }

    /**
     * Get PS categories for the category mapping dropdown: the selected
     * shop's categories with their names there. With "All shops", every
     * category, named as in the shop it was created in.
     */
    private function getPsCategories()
    {
        $idLang = (int) $this->context->language->id;
        $idShop = AmzproShop::id();

        $sql = 'SELECT c.`id_category`, cl.`name`
                FROM `' . _DB_PREFIX_ . 'category` c
                ' . $this->categoryShopJoin('c', $idShop) . '
                INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON (cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
                        AND cl.`id_shop` = ' . ($idShop ? $idShop : 'c.`id_shop_default`') . ')
                WHERE c.`id_category` > 1 AND c.`active` = 1
                ORDER BY cl.`name` ASC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Every category of the shop in tree order, with its depth, for "Products
     * sent to Amazon". Hidden ones are included: a category kept only to
     * group the products for Amazon is usually hidden from customers.
     *
     * @return array
     */
    private function exportCategoryTree()
    {
        $idLang = (int) $this->context->language->id;
        $idShop = AmzproShop::id();
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_category`, c.`level_depth`, c.`active`, cl.`name`
             FROM `' . _DB_PREFIX_ . 'category` c
             ' . $this->categoryShopJoin('c', $idShop) . '
             INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                 ON (cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
                     AND cl.`id_shop` = ' . ($idShop ? $idShop : 'c.`id_shop_default`') . ')
             WHERE c.`id_parent` > 0 AND c.`is_root_category` = 0
             ORDER BY c.`nleft` ASC, cl.`name` ASC'
        );
        $out = [];
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $out[] = [
                'id' => (int) $r['id_category'],
                'depth' => max(0, (int) $r['level_depth'] - 2),
                'name' => (string) $r['name'],
                'active' => (int) $r['active'],
            ];
        }

        return $out;
    }

    /**
     * Restricts a category query to the categories of a shop; nothing with
     * "All shops".
     *
     * @param string $alias alias of the category table
     * @param int $idShop 0 = all shops
     *
     * @return string
     */
    private function categoryShopJoin($alias, $idShop)
    {
        if (!$idShop) {
            return '';
        }

        return 'INNER JOIN `' . _DB_PREFIX_ . 'category_shop` cs
                    ON (cs.`id_category` = `' . bqSQL($alias) . '`.`id_category` AND cs.`id_shop` = ' . (int) $idShop . ')';
    }

    /**
     * Get category mappings for admin UI: the mappings for all shops, with
     * the selected shop's own in place of the shared one for a category.
     */
    private function getCategoryMappings()
    {
        $idLang = (int) $this->context->language->id;
        $idShop = AmzproShop::id();

        $sql = 'SELECT cm.*, cl.`name` AS category_name
                FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_category_map` cm
                LEFT JOIN `' . _DB_PREFIX_ . 'category` c ON (c.`id_category` = cm.`id_category`)
                LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON (cl.`id_category` = cm.`id_category` AND cl.`id_lang` = ' . $idLang . '
                        AND cl.`id_shop` = ' . ($idShop ? $idShop : 'c.`id_shop_default`') . ')
                WHERE ' . AmzproShop::sqlShared('cm') . '
                ORDER BY cl.`name` ASC, cm.`id_shop` DESC';
        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows)) {
            return [];
        }

        return AmzproShop::preferShopRows($rows, ['id_category', 'marketplace_id']);
    }

    /**
     * Get recent returns for admin UI.
     */
    private function getRecentReturns($limit = 50)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_return`
                WHERE ' . AmzproShop::sqlWhere() . '
                ORDER BY `date_add` DESC
                LIMIT ' . (int) $limit;
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    /* ─────────────────── Markup / rules / queue helpers ─────────────────── */

    /**
     * Categories, manufacturers or suppliers joined with their module rules
     * (markup, delay, GPSR contact, country of origin, sync switch). With a
     * shop selected, only those of that shop.
     */
    private function getEntityRows($type)
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $idLang = (int) $this->context->language->id;
        $idShop = AmzproShop::id();

        if ($type === 'category') {
            $sql = 'SELECT c.`id_category` AS id_entity, cl.`name`
                    FROM `' . _DB_PREFIX_ . 'category` c
                    ' . $this->categoryShopJoin('c', $idShop) . '
                    INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                        ON (cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
                            AND cl.`id_shop` = ' . ($idShop ? $idShop : 'c.`id_shop_default`') . ')
                    WHERE c.`id_category` > 1 AND c.`active` = 1
                    ORDER BY cl.`name` ASC';
        } elseif ($type === 'manufacturer') {
            $sql = 'SELECT m.`id_manufacturer` AS id_entity, m.`name`
                    FROM `' . _DB_PREFIX_ . 'manufacturer` m'
                    . ($idShop ? ' INNER JOIN `' . _DB_PREFIX_ . 'manufacturer_shop` ms
                        ON (ms.`id_manufacturer` = m.`id_manufacturer` AND ms.`id_shop` = ' . $idShop . ')' : '') . '
                    ORDER BY m.`name` ASC';
        } else {
            $sql = 'SELECT s.`id_supplier` AS id_entity, s.`name`
                    FROM `' . _DB_PREFIX_ . 'supplier` s'
                    . ($idShop ? ' INNER JOIN `' . _DB_PREFIX_ . 'supplier_shop` ss
                        ON (ss.`id_supplier` = s.`id_supplier` AND ss.`id_shop` = ' . $idShop . ')' : '') . '
                    ORDER BY s.`name` ASC';
        }

        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows)) {
            $rows = [];
        }

        $settings = AmazonListingSettings::getEntitySettings($type);
        foreach ($rows as &$row) {
            $id = (int) $row['id_entity'];
            $s = isset($settings[$id]) ? $settings[$id] : null;
            $row['price_markup'] = $s ? $s['price_markup'] : '';
            $row['shipping_delay'] = ($s && (int) $s['shipping_delay'] >= 0) ? (int) $s['shipping_delay'] : '';
            $row['gpsr_contact'] = $s ? $s['gpsr_contact'] : '';
            $row['country_of_origin'] = $s ? $s['country_of_origin'] : '';
            $row['sync'] = $s ? (int) $s['sync'] : 1;
        }
        unset($row);

        return $rows;
    }

    /**
     * Products joined with their per-product module rules (sync, GPSR). With
     * a shop selected, the products active in that shop and their names
     * there; with "All shops", active products named as in their default shop.
     */
    private function getProductRules($limit = 500)
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $idLang = (int) $this->context->language->id;
        $idShop = AmzproShop::id();
        if ($idShop) {
            $sql = 'SELECT p.`id_product`, p.`reference`, pl.`name`
                    FROM `' . _DB_PREFIX_ . 'product` p
                    INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                        ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ')
                    INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                        ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . '
                            AND pl.`id_shop` = ' . $idShop . ')
                    WHERE ps.`active` = 1';
        } else {
            $sql = 'SELECT p.`id_product`, p.`reference`, pl.`name`
                    FROM `' . _DB_PREFIX_ . 'product` p
                    INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                        ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . '
                            AND pl.`id_shop` = p.`id_shop_default`)
                    WHERE p.`active` = 1';
        }
        $rows = Db::getInstance()->executeS(
            $sql . '
             GROUP BY p.`id_product`
             ORDER BY p.`id_product` ASC
             LIMIT ' . (int) $limit
        );
        if (!is_array($rows)) {
            $rows = [];
        }

        $settings = AmazonListingSettings::getProductSettings();
        foreach ($rows as &$row) {
            $id = (int) $row['id_product'];
            $s = isset($settings[$id]) ? $settings[$id] : null;
            $row['sync'] = $s ? (int) $s['sync'] : 1;
            $row['gpsr_contact'] = $s ? $s['gpsr_contact'] : '';
            $row['price_markup'] = ($s && isset($s['price_markup'])) ? $s['price_markup'] : '';
        }
        unset($row);

        return $rows;
    }

    /** Staged orders parked because of insufficient stock. */
    private function getPendingStockOrders()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT o.`id_amazonmarketplacepro_order`, o.`id_shop`, o.`amazon_order_id`, o.`purchase_date`,
                    o.`order_total`, o.`currency`, o.`date_upd`,
                    GROUP_CONCAT(CONCAT(i.`seller_sku`, \' x\', i.`quantity`) SEPARATOR \', \') AS item_list
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order` o
             LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_order_item` i
                 ON (i.`id_amazonmarketplacepro_order` = o.`id_amazonmarketplacepro_order`)
             WHERE o.`import_status` = \'pending_stock\' AND ' . AmzproShop::sqlWhere('o') . '
             GROUP BY o.`id_amazonmarketplacepro_order`
             ORDER BY o.`purchase_date` ASC'
        );

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    /**
     * Save a batch of entity rules. Rows whose values changed queue their
     * products for the next delta sync.
     */
    protected function runSaveEntitySettings()
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $type = trim((string) Tools::getValue('entity_type'));
        if (!in_array($type, ['category', 'manufacturer', 'supplier'])) {
            return ['success' => false, 'error' => $this->l('Unknown entity type.')];
        }
        $rows = json_decode((string) Tools::getValue('rows'), true);
        if (!is_array($rows)) {
            return ['success' => false, 'error' => $this->l('Invalid rows payload.')];
        }

        $before = AmazonListingSettings::getEntitySettings($type);
        $saved = 0;
        $queued = 0;
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if (!$id) {
                continue;
            }
            $markup = isset($row['markup']) ? trim((string) $row['markup']) : '';
            $delay = (isset($row['delay']) && $row['delay'] !== '') ? (int) $row['delay'] : -1;
            $gpsr = isset($row['gpsr']) ? trim((string) $row['gpsr']) : '';
            $coo = isset($row['coo']) ? trim((string) $row['coo']) : '';
            $sync = isset($row['sync']) ? (int) $row['sync'] : 1;

            $old = isset($before[$id]) ? $before[$id] : null;
            $changed = !$old
                || $old['price_markup'] !== $markup
                || (int) $old['shipping_delay'] !== $delay
                || $old['gpsr_contact'] !== $gpsr
                || $old['country_of_origin'] !== Tools::strtoupper($coo)
                || (int) $old['sync'] !== $sync;
            // Untouched rows with no stored setting and no values don't need a row.
            if (!$old && $markup === '' && $delay < 0 && $gpsr === '' && $coo === '' && $sync == 1) {
                continue;
            }

            AmazonListingSettings::saveEntitySetting($type, $id, $markup, $delay, $gpsr, $coo, $sync);
            ++$saved;
            if ($changed) {
                $queued += AmazonListingSettings::enqueueEntityProducts(
                    $type, $id, $type . ' rules changed'
                );
            }
        }

        $this->logActivity('info', 'rules', 'Saved ' . $saved . ' ' . $type . ' rule(s), queued ' . $queued . ' product(s).');

        return ['success' => true, 'saved' => $saved, 'queued' => $queued];
    }

    protected function runSaveProductRules()
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $rows = json_decode((string) Tools::getValue('rows'), true);
        if (!is_array($rows)) {
            return ['success' => false, 'error' => $this->l('Invalid rows payload.')];
        }

        $before = AmazonListingSettings::getProductSettings();
        $saved = 0;
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if (!$id) {
                continue;
            }
            $sync = isset($row['sync']) ? (int) $row['sync'] : 1;
            $gpsr = isset($row['gpsr']) ? trim((string) $row['gpsr']) : '';
            $markup = self::normalizeMarkup(isset($row['markup']) ? $row['markup'] : '');

            $old = isset($before[$id]) ? $before[$id] : null;
            if (!$old && $sync == 1 && $gpsr === '' && $markup === '') {
                continue;
            }
            $changed = !$old || (int) $old['sync'] !== $sync || $old['gpsr_contact'] !== $gpsr
                || (string) $old['price_markup'] !== $markup;

            AmazonListingSettings::saveProductSetting($id, $sync, $gpsr, $markup);
            ++$saved;
            if ($changed) {
                AmazonListingSettings::enqueueProduct($id, 'product rules changed');
            }
        }

        return ['success' => true, 'saved' => $saved];
    }

    protected function runQueueAction()
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $op = trim((string) Tools::getValue('queue_op'));
        if ($op === 'purge') {
            AmazonListingSettings::purgeQueue();
        } elseif (in_array($op, ['enable', 'disable', 'clear'])) {
            AmazonListingSettings::queueAction($op);
        } else {
            return ['success' => false, 'error' => $this->l('Unknown queue action.')];
        }

        return ['success' => true, 'queue' => $this->withShopNames(AmazonListingSettings::getQueue(200))];
    }

    protected function runRefreshOrphans()
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $orphans = AmazonListingSettings::getOrphanedProducts(500);

        return [
            'success' => true,
            'orphans' => $this->withShopNames($orphans),
            'all_shops' => AmzproShop::isAllShops(),
            'notice' => $this->l('Orphans are computed from the last Amazon-side sync. Run the Amazon to PrestaShop sync on the Products tab first for an up-to-date list.'),
        ];
    }

    /**
     * The task catalogue with its names and groups in the back-office language.
     *
     * AmazonScheduler keeps the English names: the cron endpoint and the logs
     * use them. Only the screen shows them to a merchant, so the swap happens
     * here.
     *
     * @return array
     */
    protected function translatedScheduleCatalogue()
    {
        $names = [
            'import_orders' => $this->l('Import orders'),
            'create_orders' => $this->l('Create PrestaShop orders'),
            'sync_stock' => $this->l('Sync stock'),
            'sync_products' => $this->l('Full product sync'),
            'import_returns' => $this->l('Import returns'),
            'process_returns' => $this->l('Process returns'),
            'sync_fba' => $this->l('FBA inventory sync'),
            'reprice' => $this->l('Repricing cycle'),
            'fetch_fees' => $this->l('Fetch fees'),
            'poll_reports' => $this->l('Poll reports'),
            'sync_promotions' => $this->l('Sync promotions'),
            'multi_import_orders' => $this->l('Import orders, all marketplaces'),
            'multi_sync_products' => $this->l('Product sync, all marketplaces'),
            'request_reviews' => $this->l('Request reviews'),
            'process_feeds' => $this->l('Process feed queue'),
            'remote_cart' => $this->l('Settle remote carts'),
            'fetch_messages' => $this->l('Fetch buyer messages'),
            'upload_invoices' => $this->l('Upload invoices'),
            'purge_pii' => $this->l('Purge buyer data past retention'),
        ];
        $groups = [
            'Orders' => $this->l('Orders'),
            'Catalogue' => $this->l('Catalogue'),
            'Fulfilment' => $this->l('Fulfilment'),
            'Pricing' => $this->l('Pricing'),
            'Money' => $this->l('Money'),
            'System' => $this->l('System'),
        ];

        $catalogue = AmazonScheduler::catalogue();
        foreach ($catalogue as $key => $meta) {
            if (isset($names[$key])) {
                $catalogue[$key][0] = $names[$key];
            }
            if (isset($groups[$meta[2]])) {
                $catalogue[$key][2] = $groups[$meta[2]];
            }
        }

        return $catalogue;
    }

    /**
     * The scheduled tasks as the Result column shows them.
     *
     * A run stores "OK" or "Failed" when it has nothing more to say. The badge
     * next to it already says that in the merchant's language, so the stored
     * English word is not repeated under it.
     *
     * @return array
     */
    protected function scheduleTasksForDisplay()
    {
        $tasks = AmazonScheduler::all();
        foreach ($tasks as $i => $task) {
            if (isset($task['last_message']) && in_array($task['last_message'], ['OK', 'Failed'], true)) {
                $tasks[$i]['last_message'] = '';
            }
        }

        return $tasks;
    }

    /**
     * The marketplace directory with each label in the back-office language.
     *
     * @return array marketplace id => label
     */
    protected function translatedMarketplaces()
    {
        $labels = [
            'ATVPDKIKX0DER' => $this->l('Amazon.com (US)'),
            'A2EUQ1WTGCTBG2' => $this->l('Amazon.ca (Canada)'),
            'A1AM78C64UM0Y8' => $this->l('Amazon.com.mx (Mexico)'),
            'A2Q3Y263D00KMC' => $this->l('Amazon.com.br (Brazil)'),
            'A1F83G8C2ARO7P' => $this->l('Amazon.co.uk (UK)'),
            'A1PA6795UKMFR9' => $this->l('Amazon.de (Germany)'),
            'A13V1IB3VIYZZH' => $this->l('Amazon.fr (France)'),
            'APJ6JRA9NG5V4' => $this->l('Amazon.it (Italy)'),
            'A1RKKUPIHCS9HS' => $this->l('Amazon.es (Spain)'),
            'A1805IZSGTT6HS' => $this->l('Amazon.nl (Netherlands)'),
            'A1C3SOZRARQ6R3' => $this->l('Amazon.pl (Poland)'),
            'A2NODRKZP88ZB9' => $this->l('Amazon.se (Sweden)'),
            'AMEN7PMS3EDWL' => $this->l('Amazon.com.be (Belgium)'),
            'A28R8C7NBKEWEA' => $this->l('Amazon.ie (Ireland)'),
            'ARBP9OOSHTCHU' => $this->l('Amazon.eg (Egypt)'),
            'AE08WJ6YKNBMC' => $this->l('Amazon.co.za (South Africa)'),
            'A33AVAJ2PDY3EV' => $this->l('Amazon.com.tr (Turkey)'),
            'A21TJRUUN4KGV' => $this->l('Amazon.in (India)'),
            'A2VIGQ35RCS4UG' => $this->l('Amazon.ae (UAE)'),
            'A17E79C6D8DWNP' => $this->l('Amazon.sa (Saudi Arabia)'),
            'A19VAU5U5O7RUS' => $this->l('Amazon.sg (Singapore)'),
            'A39IBJ37TRP1C6' => $this->l('Amazon.com.au (Australia)'),
            'A1VC38T7YXB528' => $this->l('Amazon.co.jp (Japan)'),
        ];
        $out = [];
        foreach (self::$marketplaces as $id => $label) {
            $out[$id] = isset($labels[$id]) ? $labels[$id] : $label;
        }

        return $out;
    }

    /**
     * Swap the English name stored with each marketplace account for the
     * translated label. An id the directory does not know keeps its stored name.
     *
     * @param array $rows marketplace account rows
     *
     * @return array
     */
    protected function translateMarketplaceNames($rows)
    {
        if (!is_array($rows)) {
            return $rows;
        }
        $labels = $this->translatedMarketplaces();
        foreach ($rows as $i => $row) {
            if (isset($row['marketplace_id'], $labels[$row['marketplace_id']])) {
                $rows[$i]['marketplace_name'] = $labels[$row['marketplace_id']];
            }
        }

        return $rows;
    }

    protected function runPendingOrderAction()
    {
        require_once dirname(__FILE__) . '/classes/AmazonOrderCreator.php';

        $idStaged = (int) Tools::getValue('id_staged');
        $op = trim((string) Tools::getValue('pending_op'));

        // The staged order must belong to the selected shop.
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
             WHERE `id_amazonmarketplacepro_order` = ' . $idStaged . '
               AND `import_status` = \'pending_stock\'
               AND ' . AmzproShop::sqlWhere()
        );
        if (!$row) {
            return ['success' => false, 'error' => $this->l('Pending order not found.')];
        }
        $idRowShop = (int) $row['id_shop'];

        if ($op === 'delete') {
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
                 SET `import_status` = \'cancelled\', `date_upd` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'
                 WHERE `id_amazonmarketplacepro_order` = ' . $idStaged . '
                   AND `id_shop` = ' . $idRowShop
            );
            $this->logActivity('info', 'pending_orders', $row['amazon_order_id'] . ' removed from pending orders.');

            return ['success' => true, 'message' => $this->l('Pending order removed.')];
        }

        if ($op === 'create') {
            $idCarrier = (int) AmzproShop::get('AMZPRO_DEFAULT_CARRIER', $idRowShop);
            $idOrderState = (int) AmzproShop::get('AMZPRO_DEFAULT_ORDER_STATE', $idRowShop);
            if (!$idOrderState) {
                $idOrderState = (int) Configuration::get('PS_OS_PAYMENT', null, AmzproShop::groupId($idRowShop), $idRowShop);
            }
            $creator = new AmazonOrderCreator($idCarrier, $idOrderState);
            $result = $creator->createOneOrder($row, true);
            if (!is_int($result)) {
                return ['success' => false, 'error' => (string) $creator->getLastError()];
            }
            $this->logActivity('info', 'pending_orders',
                $row['amazon_order_id'] . ' force-created as PS order #' . (int) $result . ' despite missing stock.');

            return ['success' => true, 'message' => sprintf($this->l('PrestaShop order #%d created.'), (int) $result), 'id_order' => (int) $result];
        }

        return ['success' => false, 'error' => $this->l('Unknown pending order action.')];
    }

    protected function runSaveShippingTemplate()
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $name = trim((string) Tools::getValue('template_name'));
        if ($name === '') {
            return ['success' => false, 'error' => $this->l('Template name is required.')];
        }
        $saved = AmazonListingSettings::saveShippingTemplate(
            Tools::getValue('basis'),
            (float) Tools::getValue('min_value'),
            (float) Tools::getValue('max_value'),
            $name,
            (int) Tools::getValue('id_template')
        );
        if ($saved === false && AmazonListingSettings::getLastError()) {
            return ['success' => false, 'error' => AmazonListingSettings::getLastError()];
        }

        return ['success' => true, 'templates' => AmazonListingSettings::getShippingTemplates()];
    }

    protected function runDeleteShippingTemplate()
    {
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $deleted = AmazonListingSettings::deleteShippingTemplate((int) Tools::getValue('id_template'));
        if ($deleted === false && AmazonListingSettings::getLastError()) {
            return ['success' => false, 'error' => AmazonListingSettings::getLastError(),
                'templates' => AmazonListingSettings::getShippingTemplates()];
        }

        return ['success' => true, 'templates' => AmazonListingSettings::getShippingTemplates()];
    }

    /* ─────────────────── Listing profiles (product type schemas) ─────────────────── */

    protected function runSearchProductTypes()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductTypeDefinitions.php';

        $defs = new AmazonProductTypeDefinitions($this->buildAmazonClient(), $this->getMarketplaceId());
        $types = $defs->searchProductTypes(Tools::getValue('keywords', ''));
        if ($types === false) {
            return ['success' => false, 'error' => $defs->getLastError()];
        }

        return ['success' => true, 'product_types' => $types];
    }

    protected function runLoadProductTypeSchema()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductTypeDefinitions.php';
        require_once dirname(__FILE__) . '/classes/AmazonProfile.php';

        $productType = trim((string) Tools::getValue('product_type'));
        $defs = new AmazonProductTypeDefinitions($this->buildAmazonClient(), $this->getMarketplaceId());
        $definition = $defs->getDefinition($productType, (bool) Tools::getValue('refresh'));
        if ($definition === false) {
            return ['success' => false, 'error' => $defs->getLastError()];
        }

        $required = 0;
        foreach ($definition['attributes'] as $attr) {
            if (!empty($attr['required'])) {
                ++$required;
            }
        }

        return [
            'success' => true,
            'product_type' => $productType,
            'display_name' => $definition['display_name'],
            'attributes' => $definition['attributes'],
            'required_count' => $required,
            'ps_fields' => AmazonProfile::getPsFields(),
        ];
    }

    protected function runSaveProfile()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProfile.php';
        require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';

        $name = trim((string) Tools::getValue('name'));
        $productType = trim((string) Tools::getValue('product_type'));
        if ($name === '' || $productType === '') {
            return ['success' => false, 'error' => $this->l('A profile needs a name and an Amazon product type.')];
        }

        $attributes = json_decode((string) Tools::getValue('attributes'), true);
        if (!is_array($attributes)) {
            $attributes = [];
        }
        $categories = json_decode((string) Tools::getValue('categories'), true);
        if (!is_array($categories)) {
            $categories = [];
        }

        $raw = trim((string) Tools::getValue('raw_attributes_json'));
        if ($raw !== '') {
            json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return ['success' => false, 'error' => $this->l('Extra attributes must be valid JSON.')];
            }
        }

        $id = AmazonProfile::save([
            'id' => (int) Tools::getValue('id_profile'),
            'name' => $name,
            'product_type' => $productType,
            'marketplace_id' => $this->getMarketplaceId(),
            'browse_nodes' => trim((string) Tools::getValue('browse_nodes')),
            'is_variation' => (int) Tools::getValue('is_variation'),
            'variation_attributes' => trim((string) Tools::getValue('variation_attributes')),
            'attributes' => $attributes,
            'raw_attributes_json' => $raw,
            'latency' => Tools::getValue('latency'),
            'shipping_template' => trim((string) Tools::getValue('shipping_template')),
            'price_markup' => trim((string) Tools::getValue('price_markup')),
            'gtin_exemption' => (int) Tools::getValue('gtin_exemption'),
            'categories' => $categories,
        ]);
        if (!$id) {
            return ['success' => false, 'error' => AmazonProfile::getLastError()
                ? AmazonProfile::getLastError() : $this->l('Could not save the profile.')];
        }

        // Products in the bound categories need resending with the new shape.
        $queued = 0;
        foreach ($categories as $idCategory) {
            $queued += AmazonListingSettings::enqueueEntityProducts(
                AmazonListingSettings::$ENTITY_CATEGORY, (int) $idCategory, 'profile changed'
            );
        }

        $this->logActivity('info', 'profiles', 'Saved profile "' . $name . '" (' . $productType . '), queued ' . $queued . ' product(s).');

        return [
            'success' => true,
            'id_profile' => $id,
            'queued' => $queued,
            'profiles' => AmazonProfile::getAll($this->getMarketplaceId()),
        ];
    }

    protected function runGetProfile()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProfile.php';

        $profile = AmazonProfile::get((int) Tools::getValue('id_profile'));
        if ($profile === false) {
            return ['success' => false, 'error' => $this->l('Profile not found.')];
        }

        return ['success' => true, 'profile' => $profile];
    }

    protected function runDeleteProfile()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProfile.php';

        if (AmazonProfile::delete((int) Tools::getValue('id_profile')) === false && AmazonProfile::getLastError()) {
            return ['success' => false, 'error' => AmazonProfile::getLastError()];
        }

        return ['success' => true, 'profiles' => AmazonProfile::getAll($this->getMarketplaceId())];
    }

    /* ─────────────────── Tools: references, deletions ─────────────────── */

    protected function runFetchBuyerMessages()
    {
        require_once dirname(__FILE__) . '/classes/AmazonBuyerInbox.php';

        $inbox = new AmazonBuyerInbox();
        $summary = $inbox->fetchNewMessages(50);
        if ($summary === false) {
            return ['success' => false, 'error' => $inbox->getLastError()];
        }

        $this->logActivity('info', 'buyer_inbox',
            $summary['scanned'] . ' message(s) scanned, ' . $summary['filed'] . ' filed into Customer Service.');

        return ['success' => true, 'summary' => $summary, 'notices' => $inbox->getNotices()];
    }

    protected function runUpdateFromAmazon()
    {
        require_once dirname(__FILE__) . '/classes/AmazonCatalogImporter.php';

        $operations = json_decode((string) Tools::getValue('operations'), true);
        if (!is_array($operations) || empty($operations)) {
            return ['success' => false, 'error' => $this->l('Pick at least one thing to update.')];
        }

        $importer = new AmazonCatalogImporter();
        $summary = $importer->updateFromAmazon($operations, 500);
        if ($importer->getLastError()) {
            return ['success' => false, 'error' => $importer->getLastError()];
        }

        $this->logActivity('info', 'catalog_update',
            'Updated from Amazon: ' . $summary['content'] . ' content, ' . $summary['price'] . ' price, '
            . $summary['quantity'] . ' stock, ' . $summary['hidden'] . ' hidden, '
            . $summary['features'] . ' feature(s).');

        return ['success' => true, 'summary' => $summary, 'notices' => $importer->getNotices()];
    }

    protected function runAuditCatalogue()
    {
        require_once dirname(__FILE__) . '/classes/AmazonReferenceTool.php';

        return ['success' => true, 'audit' => AmazonReferenceTool::auditCatalogue()];
    }

    protected function runImportReferences()
    {
        require_once dirname(__FILE__) . '/classes/AmazonReferenceTool.php';

        if (!isset($_FILES['reference_file']) || !is_uploaded_file($_FILES['reference_file']['tmp_name'])) {
            return ['success' => false, 'error' => $this->l('No file was uploaded.')];
        }
        if ($_FILES['reference_file']['size'] > 10485760) {
            return ['success' => false, 'error' => $this->l('The file is larger than 10 MB.')];
        }

        $content = file_get_contents($_FILES['reference_file']['tmp_name']);
        if ($content === false) {
            return ['success' => false, 'error' => $this->l('The uploaded file could not be read.')];
        }

        $summary = AmazonReferenceTool::importCsv($content);
        $this->logActivity('info', 'reference_tool',
            'Reference import: ' . $summary['updated'] . ' updated, ' . $summary['skipped'] . ' skipped, '
            . count($summary['errors']) . ' error(s).');

        return ['success' => true, 'summary' => $summary];
    }

    /**
     * Fill buyer names and addresses in from an uploaded Amazon order report.
     *
     * The fallback while the app lacks Amazon's personal-data role: see
     * AmazonOrderReportImporter. The file is read here and never stored, and
     * the log gets counts only.
     */
    protected function runImportOrderAddresses()
    {
        require_once dirname(__FILE__) . '/classes/AmazonOrderReportImporter.php';

        if (!isset($_FILES['order_report']) || !is_uploaded_file($_FILES['order_report']['tmp_name'])) {
            return ['success' => false, 'error' => $this->l('No file was uploaded.')];
        }
        if ($_FILES['order_report']['size'] > AmazonOrderReportImporter::$MAX_BYTES) {
            return ['success' => false, 'error' => $this->l('The file is larger than 10 MB.')];
        }

        $content = file_get_contents($_FILES['order_report']['tmp_name']);
        if ($content === false) {
            return ['success' => false, 'error' => $this->l('The uploaded file could not be read.')];
        }

        $importer = new AmazonOrderReportImporter();
        $parsed = $importer->parse($content);
        unset($content);

        if ($parsed['error'] === 'no_order_id') {
            return ['success' => false,
                'error' => $this->l('This file is not an Amazon order report: it has no order-id column.')];
        }
        if ($parsed['error'] === 'no_address') {
            return ['success' => false,
                'error' => $this->l('This report has no shipping address columns. Download the Unshipped Orders or New Orders report instead.')];
        }
        if (!$parsed['orders']) {
            return ['success' => false, 'error' => $this->l('The report contains no orders.')];
        }

        $s = $importer->apply($parsed['orders'], AmzproShop::actingId());

        $messages = [sprintf($this->l('%d order(s) filled in from the report.'), $s['updated'])];
        if ($s['already'] > 0) {
            $messages[] = sprintf($this->l('%d order(s) already had a full address.'), $s['already']);
        }
        if ($s['kept'] > 0) {
            $messages[] = sprintf(
                $this->l('%d PrestaShop address(es) left unchanged because they had already been filled in or edited.'),
                $s['kept']
            );
        }
        if ($s['not_imported'] > 0) {
            $messages[] = sprintf(
                $this->l('%d order(s) are not imported yet. Import them first, then upload the report again.'),
                $s['not_imported']
            );
        }
        if ($s['purged'] > 0) {
            $messages[] = sprintf(
                $this->l('%d order(s) skipped: their buyer data was already removed under the retention policy.'),
                $s['purged']
            );
        }
        if (!empty($s['other_shop'])) {
            $messages[] = sprintf(
                $this->l('Orders that belong to another shop, not changed (upload the report in that shop): %d'),
                (int) $s['other_shop']
            );
        }

        $this->logActivity('info', 'order_addresses', sprintf(
            'Order report: %d order(s) in the file, %d filled in (%d address(es), %d customer(s)), '
            . '%d already complete, %d address(es) kept as edited, %d not imported, %d purged, %d in another shop.',
            $s['in_report'], $s['updated'], $s['addresses'], $s['customers'],
            $s['already'], $s['kept'], $s['not_imported'], $s['purged'],
            isset($s['other_shop']) ? $s['other_shop'] : 0
        ));

        return ['success' => true, 'summary' => $s, 'messages' => $messages];
    }

    protected function runListDeletions()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $sync = new AmazonProductSync(
            $this->buildAmazonClient(), $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID')
        );

        return ['success' => true, 'candidates' => $sync->listDeletionCandidates(500)];
    }

    protected function runDeleteListings()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $skus = json_decode((string) Tools::getValue('skus'), true);
        if (!is_array($skus) || empty($skus)) {
            return ['success' => false, 'error' => $this->l('Select at least one listing to delete.')];
        }

        $sync = new AmazonProductSync(
            $this->buildAmazonClient(), $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $sync->setMock($this->useMock());
        $summary = $sync->deleteFromAmazon($skus);

        $this->logActivity(
            $summary['failed'] > 0 ? 'warning' : 'info',
            'listing_deletion',
            $summary['deleted'] . ' listing(s) deleted from Amazon, ' . $summary['failed'] . ' failed.'
        );

        return ['success' => true, 'summary' => $summary, 'error' => $sync->getLastError()];
    }

    /* ─────────────────── Feature: Connection Test ─────────────────── */

    /**
     * "Test connection" in the Connected banner. The banner only says a
     * token is stored; this gets an access token and reads the last week's
     * orders, which proves the stored connection still works.
     *
     * Messages are plain and translated. The raw Amazon error goes to the
     * activity log, where support can read it.
     */
    protected function runAmazonConnectionTest()
    {
        $result = [
            'success' => false,
            'lines' => [],
            'error' => null,
        ];

        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';

        // What counts as "configured" depends on the mode. In Connect mode
        // the LWA client ID and secret live on the relay and the shop holds
        // only the refresh token, so asking for a local client ID there
        // refused every connected shop. Manual mode is the reverse.
        $manual = AmazonSpApiClient::authMode() === 'manual';
        $configured = $manual
            ? (bool) AmzproShop::get('AMZPRO_CLIENT_ID')
            : (AmazonSpApiClient::storedRefreshToken() != '');
        if (!$configured) {
            $result['error'] = $manual
                ? $this->l('The Amazon credentials are not filled in. Enter them in the Manual SP-API Credentials panel.')
                : $this->l('This shop is not connected to Amazon yet. Press Connect to Amazon.');

            return $result;
        }

        $client = $this->buildAmazonClient();

        $result['lines'][] = $this->l('Connecting to Amazon...');
        if (!$client->authenticate()) {
            return $this->amazonTestError($result, $client->getLastError(), 'token', $manual);
        }
        $result['lines'][] = $this->l('Connected.');

        $result['lines'][] = $this->l('Reading your recent orders...');
        $createdAfter = $this->isProduction()
            ? gmdate('Y-m-d\TH:i:s\Z', strtotime('-7 days'))
            : 'TEST_CASE_200';

        $resp = $client->request('GET', '/orders/v0/orders', [
            'MarketplaceIds' => $this->getMarketplaceId(),
            'CreatedAfter' => $createdAfter,
        ]);

        if ($resp === false) {
            return $this->amazonTestError($result, $client->getLastError(), 'orders', $manual);
        }
        if ($resp['status'] >= 400) {
            $body = is_array($resp['body']) ? json_encode($resp['body']) : $resp['body'];

            return $this->amazonTestError($result, 'HTTP ' . $resp['status'] . ': ' . $body, 'orders', $manual);
        }

        $orders = [];
        if (is_array($resp['body']) && isset($resp['body']['payload']['Orders'])) {
            $orders = $resp['body']['payload']['Orders'];
        }

        $result['lines'][] = sprintf($this->l('Orders found: %d.'), count($orders));
        $result['lines'][] = $this->l('Everything works: the module can reach your Amazon account.');
        $result['success'] = true;

        $this->logActivity('info', 'connection_test', 'Connection test passed.');

        return $result;
    }

    /**
     * Turns a failed step into plain advice for the merchant. The raw message
     * (HTTP status, Amazon's JSON, cURL's wording) is logged, not shown.
     *
     * @param array $result
     * @param string $message raw error from the client
     * @param string $step 'token' or 'orders': which call failed
     * @param bool $manual manual credentials rather than Connect
     *
     * @return array
     */
    private function amazonTestError($result, $message, $step, $manual)
    {
        $message = (string) $message;
        $result['success'] = false;

        if (strpos($message, 'invalid_grant') !== false) {
            $explain = $manual
                ? $this->l('Amazon rejected the refresh token: it is wrong, expired, or belongs to a different app.')
                : $this->l('Amazon no longer accepts this connection, usually because it was removed in Seller Central. Press Disconnect, then Connect to Amazon again.');
        } elseif ($manual && strpos($message, 'invalid_client') !== false) {
            $explain = $this->l('Amazon rejected the client ID or the client secret.');
        } elseif (strpos($message, '403') !== false || stripos($message, 'Unauthorized') !== false) {
            // A 403 on EVERY endpoint (rather than one) usually means the
            // seller account itself cannot serve API data - that outranks
            // app roles as an explanation, and is the easiest thing to check.
            $explain = $manual
                ? $this->l('Amazon refused access. Check that the seller account is active and on the Professional selling plan, and that the client ID, client secret and refresh token all come from the same app.')
                : $this->l('Amazon refused access to your seller account. Check in Seller Central that the account is active and on the Professional selling plan. If it is, press Disconnect, then Connect to Amazon again.');
        } elseif (stripos($message, 'SSL') !== false || stripos($message, 'certificate') !== false) {
            $explain = $this->l('This server cannot open a secure connection to Amazon because the certificate check failed. Ask your hosting provider to update the CA certificates on the server.');
        } elseif ($step === 'token') {
            // Also covers invalid_client in Connect mode: the client ID and
            // secret belong to the relay, so the merchant cannot fix them.
            $explain = $this->l('Amazon or the IntelliPresta connection service could not be reached. Try again in a few minutes; if it keeps happening, contact support.');
        } else {
            $explain = $this->l('Amazon returned an error.');
        }

        $result['error'] = $explain . "\n" . $this->l('The technical details are in the Logs tab.');

        $this->logActivity('error', 'connection_test', $message);

        return $result;
    }

    /* ─────────────────── Feature: Order Import ─────────────────── */

    protected function runAmazonOrderImport()
    {
        $result = [
            'success' => false,
            'error' => null,
            'summary' => null,
            'orders' => [],
        ];

        require_once dirname(__FILE__) . '/classes/AmazonOrderImporter.php';

        $client = $this->buildAmazonClient();
        $importer = new AmazonOrderImporter($client, $this->getMarketplaceId(), AmzproShop::actingId());

        $createdAfter = $this->isProduction()
            ? AmazonOrderImporter::configuredCreatedAfter(AmzproShop::actingId())
            : 'TEST_CASE_200';
        $summary = $importer->importNewOrders($createdAfter);

        if ($summary === false) {
            $result['error'] = $importer->getLastError();
            $this->logActivity('error', 'order_import', $result['error']);
        } else {
            $result['success'] = true;
            $result['summary'] = $summary;
            $this->logActivity('info', 'order_import',
                'Fetched ' . $summary['fetched'] . ', imported ' . $summary['imported_new'] . ' new.'
            );
        }

        $result['notices'] = $importer->getNotices();
        if ($summary !== false && !empty($summary['other_shop'])) {
            $result['notices'][] = sprintf(
                $this->l('Orders that belong to another shop, left there: %d'),
                (int) $summary['other_shop']
            );
        }
        $result['orders'] = $importer->listStagedOrders();

        return $result;
    }

    /* ─────────────────── Feature: Create PS Orders ─────────────────── */

    protected function runCreatePsOrders()
    {
        $result = [
            'success' => false,
            'error' => null,
            'summary' => null,
            'notices' => [],
        ];

        require_once dirname(__FILE__) . '/classes/AmazonOrderCreator.php';

        $idShop = AmzproShop::actingId();
        $idCarrier = (int) AmzproShop::get('AMZPRO_DEFAULT_CARRIER', $idShop);
        $idOrderState = (int) AmzproShop::get('AMZPRO_DEFAULT_ORDER_STATE', $idShop);
        if (!$idOrderState) {
            $idOrderState = (int) Configuration::get('PS_OS_PAYMENT', null, AmzproShop::groupId($idShop), $idShop);
        }

        $creator = new AmazonOrderCreator($idCarrier, $idOrderState);
        $summary = $creator->createAllPending();

        $result['success'] = true;
        $result['summary'] = $summary;
        $result['notices'] = $creator->getNotices();

        if ($summary['created'] > 0) {
            $this->logActivity('info', 'create_orders',
                'Created ' . $summary['created'] . ' PS order(s).'
            );
        }
        if ($summary['failed'] > 0) {
            $this->logActivity('error', 'create_orders',
                $summary['failed'] . ' order(s) failed: ' . implode('; ', $summary['errors'])
            );
        }

        return $result;
    }

    /* ─────────────────── Feature: Buyer Messaging ─────────────────── */

    protected function runGetMessagingActions()
    {
        $result = ['success' => false, 'error' => null, 'actions' => []];

        $orderId = trim((string) Tools::getValue('amazon_order_id'));
        if ($orderId === '') {
            $result['error'] = $this->l('Amazon order id is required.');

            return $result;
        }

        require_once dirname(__FILE__) . '/classes/AmazonBuyerMessaging.php';

        $messaging = new AmazonBuyerMessaging($this->buildAmazonClient(), $this->getMarketplaceId());
        $messaging->setMock($this->useMock());

        $actions = $messaging->getAllowedActions($orderId);
        if ($actions === false) {
            $result['error'] = $messaging->getLastError();

            return $result;
        }

        $result['success'] = true;
        $result['actions'] = $actions;
        if ($this->useMock()) {
            $result['notice'] = 'MOCK MODE: sample message types — no real Amazon call was made.';
        }

        return $result;
    }

    protected function runSendBuyerMessage()
    {
        $result = ['success' => false, 'error' => null];

        $orderId = trim((string) Tools::getValue('amazon_order_id'));
        $actionName = trim((string) Tools::getValue('action_name'));
        $text = trim((string) Tools::getValue('message_text'));

        require_once dirname(__FILE__) . '/classes/AmazonBuyerMessaging.php';

        $messaging = new AmazonBuyerMessaging($this->buildAmazonClient(), $this->getMarketplaceId());
        $messaging->setMock($this->useMock());

        if (!$messaging->sendMessage($orderId, $actionName, $text)) {
            $result['error'] = $messaging->getLastError();

            return $result;
        }

        $result['success'] = true;
        if ($this->useMock()) {
            $result['notice'] = 'MOCK MODE: message simulated — no real Amazon call was made.';
        }

        return $result;
    }

    protected function runRequestReview()
    {
        $result = ['success' => false, 'error' => null];

        $orderId = trim((string) Tools::getValue('amazon_order_id'));

        require_once dirname(__FILE__) . '/classes/AmazonReviewRequester.php';

        $requester = new AmazonReviewRequester($this->buildAmazonClient(), $this->getMarketplaceId());
        $requester->setMock($this->useMock());

        if (!$requester->requestReview($orderId)) {
            $result['error'] = $requester->getLastError();

            return $result;
        }

        $result['success'] = true;
        if ($this->useMock()) {
            $result['notice'] = 'MOCK MODE: review request simulated — no real Amazon call was made.';
        }

        return $result;
    }

    /* ─────────────────── Feature: Catalog (ASIN) Matching ─────────────────── */

    protected function runMatchCatalog()
    {
        $result = ['success' => false, 'error' => null, 'summary' => null];

        require_once dirname(__FILE__) . '/classes/AmazonCatalogMatcher.php';

        $matcher = new AmazonCatalogMatcher($this->buildAmazonClient(), $this->getMarketplaceId());
        $matcher->setMock($this->useMock());

        $summary = $matcher->matchStagedProducts(100);
        if ($summary === false) {
            $result['error'] = $matcher->getLastError();
            $this->logActivity('error', 'catalog_match', $result['error']);

            return $result;
        }

        $result['success'] = true;
        $result['summary'] = $summary;
        $this->logActivity('info', 'catalog_match',
            'Checked ' . $summary['candidates'] . ' product(s), matched ' . $summary['matched'] . ' ASIN(s).'
        );
        if ($this->useMock()) {
            $result['notice'] = 'MOCK MODE: sample ASINs — no real Amazon call was made.';
        }

        return $result;
    }

    /* ─────────────────── Feature: Catalog Import (Amazon -> PS) ─────────────────── */

    protected function runImportCatalog()
    {
        $result = ['success' => false, 'error' => null, 'summary' => null, 'notices' => []];

        require_once dirname(__FILE__) . '/classes/AmazonCatalogImporter.php';

        $importer = new AmazonCatalogImporter();
        $summary = $importer->importAmazonOnlyProducts((int) Tools::getValue('id_category', 0), 25);

        $result['success'] = true;
        $result['summary'] = $summary;
        $result['notices'] = $importer->getNotices();

        $this->logActivity('info', 'catalog_import',
            'Created ' . $summary['created'] . ' PS product(s) from ' . $summary['candidates'] . ' Amazon-only listing(s).'
        );

        return $result;
    }

    /* ─────────────────── Feature: Bulk Feeds ─────────────────── */

    protected function runSubmitFeed()
    {
        $result = ['success' => false, 'error' => null];

        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';
        require_once dirname(__FILE__) . '/classes/AmazonFeedManager.php';

        $client = $this->buildAmazonClient();
        $sellerId = AmzproShop::get('AMZPRO_SELLER_ID');

        $sync = new AmazonProductSync($client, $this->getMarketplaceId(), $sellerId);
        $sync->setMock($this->useMock());

        $feeds = new AmazonFeedManager($client, $this->getMarketplaceId(), $sellerId);
        $feeds->setMock($this->useMock());

        $collected = $feeds->collectAndSubmit($sync);
        if ($collected === false) {
            return ['success' => false, 'error' => AmzproLock::busyMessage()];
        }
        $feedId = $collected['feed_id'];
        if ($feedId === false) {
            $result['error'] = $feeds->getLastError();
            $result['skipped'] = $collected['skipped'];

            return $result;
        }

        $this->logActivity('info', 'feed_submit',
            'Feed ' . $feedId . ' submitted with ' . count($collected['messages']) . ' message(s).'
        );

        // Products included in the feed leave the change queue.
        if (!empty($collected['id_products'])) {
            require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';
            AmazonListingSettings::deactivateQueued($collected['id_products']);
        }

        $result['success'] = true;
        $result['feed_id'] = $feedId;
        $result['messages'] = count($collected['messages']);
        $result['skipped'] = $collected['skipped'];
        $result['feeds'] = $feeds->listFeeds();
        if ($this->useMock()) {
            $result['notice'] = 'MOCK MODE: feed simulated — no real Amazon call was made.';
        }

        return $result;
    }

    protected function runPollFeeds()
    {
        $result = ['success' => false, 'error' => null];

        require_once dirname(__FILE__) . '/classes/AmazonFeedManager.php';

        $feeds = new AmazonFeedManager(
            $this->buildAmazonClient(),
            $this->getMarketplaceId(),
            AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $feeds->setMock($this->useMock());

        $result['success'] = true;
        $result['summary'] = $feeds->pollPendingFeeds();
        $result['feeds'] = $feeds->listFeeds();

        return $result;
    }
    /* ─────────────────── Feature: Product Sync ─────────────────── */

    protected function runProductSync($direction)
    {
        $result = [
            'success' => false,
            'error' => null,
            'summary' => null,
            'notices' => [],
            'products' => [],
        ];

        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $client = $this->buildAmazonClient();
        $sync = new AmazonProductSync(
            $client,
            $this->getMarketplaceId(),
            AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $sync->setMock($this->useMock());

        if ($direction === 'amazon') {
            $summary = $sync->syncAmazonSide();
        } else {
            $summary = $sync->syncPrestashopSide();
        }

        $result['success'] = true;
        $result['summary'] = $summary;
        $result['notices'] = $sync->getNotices();
        $result['products'] = $sync->listStaged();
        // The table below the summary is only the head of the comparison.
        $result['products_total'] = $sync->countStaged();

        $this->logActivity('info', 'product_sync_' . $direction,
            'Total: ' . (isset($summary['total']) ? $summary['total'] : 0)
        );

        return $result;
    }

    /* ─────────────────── Feature: Reset the comparison ─────────────────── */

    /**
     * Empty the staged comparison. Rows collected by an earlier scan outlive
     * the rules that produced them, so a shop that narrows what it exports
     * needs a way to start the comparison over. No listing is touched.
     */
    protected function runResetComparison()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $sync = new AmazonProductSync(
            $this->buildAmazonClient(),
            $this->getMarketplaceId(),
            AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $removed = $sync->resetStaged();

        $this->logActivity('info', 'reset_comparison', 'Removed ' . $removed . ' staged row(s)');

        return [
            'success' => true,
            'removed' => $removed,
            'notices' => [],
        ];
    }

    /* ─────────────────── Feature: List Amazon Products ─────────────────── */

    protected function runListAmazonProducts()
    {
        $result = [
            'success' => false,
            'error' => null,
            'notices' => [],
            'products' => [],
        ];

        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $client = $this->buildAmazonClient();
        $sync = new AmazonProductSync(
            $client,
            $this->getMarketplaceId(),
            AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $sync->setMock($this->useMock());

        $products = $sync->listAmazonProducts(20);
        $error = $sync->getLastError();

        $result['success'] = ($error === null);
        $result['error'] = $error;
        $result['notices'] = $sync->getNotices();
        $result['products'] = $products;

        return $result;
    }

    /* ─────────────────── Feature: Push to Amazon ─────────────────── */

    protected function runPushProducts()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $client = $this->buildAmazonClient();
        $sync = new AmazonProductSync(
            $client,
            $this->getMarketplaceId(),
            AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $sync->setMock($this->useMock());

        $summary = $sync->pushToAmazon(25);

        $this->logActivity('info', 'push_products',
            'Pushed ' . $summary['pushed'] . ', failed ' . $summary['failed']
        );

        return [
            'success' => true,
            'summary' => $summary,
            'notices' => $sync->getNotices(),
        ];
    }

    /** Above this many pending SKUs a send goes as one feed document. */
    public static $SEND_AS_FEED_ABOVE = 25;

    /**
     * The one Send button. Small batches go SKU by SKU through the Listings
     * API, which answers at once; anything larger goes as a feed, which
     * Amazon processes in the background. The merchant used to choose
     * between two buttons, and the only right answer was the size of the
     * batch, which the module knows and the merchant had to guess.
     */
    protected function runSendPending()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $sync = new AmazonProductSync(
            $this->buildAmazonClient(),
            $this->getMarketplaceId(),
            AmzproShop::get('AMZPRO_SELLER_ID')
        );
        $pending = $sync->countPending();

        if ($pending === 0) {
            return [
                'success' => true,
                'method' => 'none',
                'pending' => 0,
                'notices' => [html_entity_decode(
                    $this->l('Nothing to send. Press "Sync PS to Amazon" first: it marks what differs from Amazon.'),
                    ENT_QUOTES,
                    'UTF-8'
                )],
            ];
        }

        if ($pending > self::$SEND_AS_FEED_ABOVE) {
            $result = $this->runSubmitFeed();
            $result['method'] = 'feed';
        } else {
            $result = $this->runPushProducts();
            $result['method'] = 'listings';
        }
        $result['pending'] = $pending;

        return $result;
    }

    /* ─────────────────── Feature: Returns/Refunds ─────────────────── */

    protected function runImportReturns()
    {
        $result = [
            'success' => false,
            'error' => null,
            'summary' => null,
            'notices' => [],
            'returns' => [],
        ];

        require_once dirname(__FILE__) . '/classes/AmazonReturnManager.php';

        $client = $this->buildAmazonClient();
        $manager = new AmazonReturnManager($client, $this->getMarketplaceId(), AmzproShop::actingId());

        $createdAfter = $this->isProduction()
            ? gmdate('Y-m-d\TH:i:s\Z', strtotime('-30 days'))
            : 'TEST_CASE_200';

        $summary = $manager->importReturns($createdAfter);

        $result['success'] = ($manager->getLastError() === null);
        $result['error'] = $manager->getLastError();
        $result['summary'] = $summary;
        $result['notices'] = $manager->getNotices();
        $result['returns'] = $manager->listReturns(50);

        if ($summary['new_returns'] > 0 || $summary['new_cancellations'] > 0) {
            $this->logActivity('info', 'import_returns',
                'Returns: ' . $summary['new_returns'] . ', cancellations: ' . $summary['new_cancellations']
            );
        }

        return $result;
    }

    protected function runProcessReturns()
    {
        $result = [
            'success' => false,
            'error' => null,
            'summary' => null,
            'notices' => [],
        ];

        require_once dirname(__FILE__) . '/classes/AmazonReturnManager.php';

        $client = $this->buildAmazonClient();
        $manager = new AmazonReturnManager($client, $this->getMarketplaceId(), AmzproShop::actingId());

        $summary = $manager->processReturns();

        $result['success'] = true;
        $result['summary'] = $summary;
        $result['notices'] = $manager->getNotices();

        if ($summary['processed'] > 0) {
            $this->logActivity('info', 'process_returns',
                'Processed ' . $summary['processed'] . ' return(s).'
            );
        }

        return $result;
    }

    /* ─────────────────── Feature: Category Mapping ─────────────────── */

    protected function runSaveCategoryMap()
    {
        $idCategory = (int) Tools::getValue('id_category');
        $productType = Tools::getValue('amazon_product_type', '');
        $browseNode = Tools::getValue('amazon_browse_node', '');
        $marketplaceId = $this->getMarketplaceId();

        if (!$idCategory || !$productType) {
            return ['success' => false, 'error' => $this->l('Category and Amazon Product Type are required.')];
        }

        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $client = $this->buildAmazonClient();
        $sync = new AmazonProductSync($client, $marketplaceId, AmzproShop::get('AMZPRO_SELLER_ID'));
        $attributesJson = trim((string) Tools::getValue('attributes_json', ''));

        if (!$sync->saveCategoryMapping($idCategory, $productType, $browseNode, $marketplaceId, $attributesJson)) {
            return ['success' => false, 'error' => $sync->getLastError()
                ? $sync->getLastError() : $this->l('The category mapping could not be saved.')];
        }

        return [
            'success' => true,
            'mappings' => $sync->getCategoryMappings(),
        ];
    }

    /**
     * A live listing's product type, browse nodes and attributes, to fill the
     * category mapping form from (1.6.29). Reads only.
     */
    protected function runListingTemplate()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $sync = new AmazonProductSync($this->buildAmazonClient(), $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        $template = $sync->listingTemplate(Tools::getValue('sku', ''));
        if ($template === false) {
            return ['success' => false, 'error' => $sync->getLastError()];
        }

        return ['success' => true, 'template' => $template, 'notices' => $sync->getNotices()];
    }

    protected function runDeleteCategoryMap()
    {
        $idMap = (int) Tools::getValue('id_category_map');
        if (!$idMap) {
            return ['success' => false, 'error' => $this->l('No mapping ID provided.')];
        }

        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $client = $this->buildAmazonClient();
        $sync = new AmazonProductSync($client, $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        if ($sync->deleteCategoryMapping($idMap) === false) {
            return [
                'success' => false,
                'error' => $sync->getLastError() ? $sync->getLastError() : $this->l('The category mapping could not be deleted.'),
                'mappings' => $sync->getCategoryMappings(),
            ];
        }

        return [
            'success' => true,
            'mappings' => $sync->getCategoryMappings(),
        ];
    }

    /* ─────────────────── Feature: FBA ─────────────────── */

    protected function runSyncFbaInventory()
    {
        require_once dirname(__FILE__) . '/classes/AmazonFbaManager.php';
        $client = $this->buildAmazonClient();
        $fba = new AmazonFbaManager($client, $this->getMarketplaceId());
        $summary = $fba->syncFbaInventory();
        $this->logActivity('info', 'fba_inventory_sync',
            'Fetched: ' . $summary['fetched'] . ', updated: ' . $summary['updated'] . ', new: ' . $summary['new']
        );

        return ['success' => ($fba->getLastError() === null), 'summary' => $summary,
            'error' => $fba->getLastError(), 'notices' => $fba->getNotices(),
            'inventory' => $fba->listFbaInventory()];
    }

    protected function runCreateMcfOrder()
    {
        require_once dirname(__FILE__) . '/classes/AmazonFbaManager.php';
        $client = $this->buildAmazonClient();
        $fba = new AmazonFbaManager($client, $this->getMarketplaceId());
        $idOrder = (int) Tools::getValue('id_order');
        $result = $fba->createMcfOrder($idOrder);
        $this->logActivity($result['success'] ? 'info' : 'error', 'mcf_order',
            'PS order #' . $idOrder . ': ' . ($result['success'] ? 'MCF created' : $result['error'])
        );

        return $result;
    }

    protected function runSyncFbaStockToPs()
    {
        require_once dirname(__FILE__) . '/classes/AmazonFbaManager.php';
        $client = $this->buildAmazonClient();
        $fba = new AmazonFbaManager($client, $this->getMarketplaceId());
        $summary = $fba->syncFbaStockToPs();
        $this->logActivity('info', 'fba_stock_to_ps', 'Updated: ' . $summary['updated']);

        return ['success' => true, 'summary' => $summary];
    }

    /* ─────────────────── Feature: Repricing ─────────────────── */

    protected function runFetchPricing()
    {
        require_once dirname(__FILE__) . '/classes/AmazonRepricingEngine.php';
        $client = $this->buildAmazonClient();
        $engine = new AmazonRepricingEngine($client, $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        $summary = $engine->fetchCompetitivePricing();
        $this->logActivity('info', 'fetch_pricing',
            'Checked: ' . $summary['checked'] . ', BuyBox wins: ' . $summary['buybox_wins']
        );

        return ['success' => ($engine->getLastError() === null), 'summary' => $summary,
            'error' => $engine->getLastError(), 'notices' => $engine->getNotices(),
            'prices' => $engine->listCompetitivePrices()];
    }

    protected function runApplyPricingRules()
    {
        require_once dirname(__FILE__) . '/classes/AmazonRepricingEngine.php';
        $client = $this->buildAmazonClient();
        $engine = new AmazonRepricingEngine($client, $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        $summary = $engine->applyPricingRules();

        return ['success' => true, 'summary' => $summary, 'notices' => $engine->getNotices(),
            'prices' => $engine->listCompetitivePrices()];
    }

    protected function runPushPrices()
    {
        require_once dirname(__FILE__) . '/classes/AmazonRepricingEngine.php';
        $client = $this->buildAmazonClient();
        $engine = new AmazonRepricingEngine($client, $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        $summary = $engine->pushSuggestedPrices(25);
        $this->logActivity('info', 'push_prices', 'Pushed: ' . $summary['pushed'] . ', failed: ' . $summary['failed']);

        return ['success' => true, 'summary' => $summary, 'notices' => $engine->getNotices()];
    }

    protected function runSavePricingRule()
    {
        require_once dirname(__FILE__) . '/classes/AmazonRepricingEngine.php';
        $client = $this->buildAmazonClient();
        $engine = new AmazonRepricingEngine($client, $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        $data = [
            'id' => (int) Tools::getValue('rule_id', 0),
            'name' => Tools::getValue('rule_name', ''),
            'rule_type' => Tools::getValue('rule_type', 'match_lowest'),
            'price_adjustment' => (float) Tools::getValue('price_adjustment', 0),
            'adjustment_type' => Tools::getValue('adjustment_type', 'percentage'),
            'min_price' => (float) Tools::getValue('min_price', 0),
            'max_price' => (float) Tools::getValue('max_price', 0),
            'target_buybox' => (int) Tools::getValue('target_buybox', 0),
            'id_category' => (int) Tools::getValue('rule_category', 0),
            'marketplace_id' => $this->getMarketplaceId(),
            'active' => (int) Tools::getValue('rule_active', 1),
        ];
        if (!$data['name']) {
            return ['success' => false, 'error' => $this->l('Rule name is required.')];
        }
        if ($engine->savePricingRule($data) === false && $engine->getLastError()) {
            return ['success' => false, 'error' => $engine->getLastError()];
        }

        return ['success' => true, 'rules' => $engine->listPricingRules()];
    }

    protected function runDeletePricingRule()
    {
        require_once dirname(__FILE__) . '/classes/AmazonRepricingEngine.php';
        $client = $this->buildAmazonClient();
        $engine = new AmazonRepricingEngine($client, $this->getMarketplaceId(), AmzproShop::get('AMZPRO_SELLER_ID'));
        // The page has always posted id_pricing_rule; rule_id is kept for callers that send it.
        $id = (int) Tools::getValue('rule_id', Tools::getValue('id_pricing_rule'));
        if ($engine->deletePricingRule($id) === false && $engine->getLastError()) {
            return ['success' => false, 'error' => $engine->getLastError()];
        }

        return ['success' => true, 'rules' => $engine->listPricingRules()];
    }

    /* ─────────────────── Feature: Fees ─────────────────── */

    protected function runFetchFees()
    {
        require_once dirname(__FILE__) . '/classes/AmazonFeesTracker.php';
        $client = $this->buildAmazonClient();
        $tracker = new AmazonFeesTracker($client, AmzproShop::actingId());
        $summary = $tracker->fetchOrderFees(50);
        $this->logActivity('info', 'fetch_fees',
            'Checked: ' . $summary['checked'] . ', updated: ' . $summary['updated']
        );

        return ['success' => ($tracker->getLastError() === null), 'summary' => $summary,
            'error' => $tracker->getLastError(), 'notices' => $tracker->getNotices(),
            'fee_summary' => $tracker->getFeeSummary()];
    }

    /* ─────────────────── Feature: Reports ─────────────────── */

    protected function runRequestReport()
    {
        require_once dirname(__FILE__) . '/classes/AmazonReportManager.php';
        $client = $this->buildAmazonClient();
        $manager = new AmazonReportManager($client, $this->getMarketplaceId());
        $reportType = Tools::getValue('report_type', 'GET_MERCHANT_LISTINGS_ALL_DATA');
        $result = $manager->requestReport($reportType);
        $this->logActivity('info', 'request_report', 'Type: ' . $reportType . ', ID: '
            . (isset($result['report_id']) ? $result['report_id'] : 'n/a'));
        $result['reports'] = $manager->listReports();

        return $result;
    }

    protected function runPollReports()
    {
        require_once dirname(__FILE__) . '/classes/AmazonReportManager.php';
        $client = $this->buildAmazonClient();
        $manager = new AmazonReportManager($client, $this->getMarketplaceId());
        $summary = $manager->pollPendingReports();

        return ['success' => true, 'summary' => $summary, 'notices' => $manager->getNotices(),
            'reports' => $manager->listReports()];
    }

    /* ─────────────────── Feature: Multi-Marketplace ─────────────────── */

    protected function runSaveMarketplace()
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        $mm = new AmazonMultiMarketplace();
        $data = [
            'marketplace_id' => Tools::getValue('mp_marketplace_id', ''),
            'client_id' => Tools::getValue('mp_client_id', ''),
            'client_secret' => Tools::getValue('mp_client_secret', ''),
            'refresh_token' => Tools::getValue('mp_refresh_token', ''),
            'seller_id' => Tools::getValue('mp_seller_id', ''),
            'active' => (int) Tools::getValue('mp_active', 1),
            'default_carrier' => (int) Tools::getValue('mp_carrier', 0),
            'default_order_state' => (int) Tools::getValue('mp_order_state', 0),
            'sync_orders' => (int) Tools::getValue('mp_sync_orders', 1),
            'sync_products' => (int) Tools::getValue('mp_sync_products', 1),
            'sync_stock' => (int) Tools::getValue('mp_sync_stock', 1),
        ];
        $success = $mm->saveMarketplaceConfig($data);

        return ['success' => $success, 'error' => $mm->getLastError(),
            'configs' => $this->withoutCredentials($this->translateMarketplaceNames($mm->getMarketplaceConfigs()))];
    }

    /**
     * Compare and send the catalogue to every marketplace added under
     * Multi-Account with Products on - what the "Product sync, all
     * marketplaces" cron task does, on demand.
     */
    protected function runMultiSyncProducts()
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        $mm = new AmazonMultiMarketplace();
        $results = $mm->syncProductsAllMarketplaces();

        $labels = $this->translatedMarketplaces();
        $lines = [];
        foreach ((array) $results as $r) {
            $sent = isset($r['sent']) ? $r['sent'] : ['method' => 'none', 'pending' => 0, 'sent' => 0];
            $lines[] = [
                'marketplace' => isset($labels[$r['marketplace_id']]) ? $labels[$r['marketplace_id']] : $r['marketplace_name'],
                'staged' => isset($r['ps_summary']['ps_scanned']) ? (int) $r['ps_summary']['ps_scanned'] : 0,
                'pending' => (int) $sent['pending'],
                'sent' => (int) $sent['sent'],
                'method' => $sent['method'],
                'feed_id' => isset($sent['feed_id']) ? $sent['feed_id'] : null,
            ];
        }
        $this->logActivity('info', 'multi_sync_products', count($lines) . ' marketplace(s) synced');

        return [
            'success' => true,
            'marketplaces' => $lines,
            'notices' => $mm->getNotices(),
        ];
    }

    /**
     * Switch Orders, Products, Stock or Active on a marketplace in the
     * Active Marketplaces table.
     */
    protected function runToggleMarketplace()
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        $mm = new AmazonMultiMarketplace();
        $ok = $mm->setMarketplaceFlag(
            (string) Tools::getValue('mp_marketplace_id', ''),
            (string) Tools::getValue('mp_field', ''),
            (int) Tools::getValue('mp_value', 0)
        );

        return ['success' => (bool) $ok, 'error' => $mm->getLastError()];
    }

    /** Save the shipping template of new offers on an added marketplace. */
    protected function runSaveMarketplaceTemplate()
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        $mm = new AmazonMultiMarketplace();
        $ok = $mm->setShippingTemplate(
            (string) Tools::getValue('mp_marketplace_id', ''),
            (string) Tools::getValue('mp_template', '')
        );

        return ['success' => (bool) $ok, 'error' => $mm->getLastError()];
    }

    /**
     * Ask Amazon for the shipping templates of the main and every added
     * marketplace. Reads only.
     */
    protected function runLoadShippingTemplates()
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        require_once dirname(__FILE__) . '/classes/AmazonProductTypeDefinitions.php';
        $mm = new AmazonMultiMarketplace();
        $ids = [$this->getMarketplaceId()];
        foreach ($mm->getMarketplaceConfigs(true, AmzproShop::actingId()) as $config) {
            $ids[] = $config['marketplace_id'];
        }
        $out = [];
        $error = null;
        foreach (array_unique($ids) as $id) {
            $definitions = new AmazonProductTypeDefinitions($mm->buildClientForMarketplace($id), $id);
            $options = $definitions->offerOptions(true, $mm->getSellerIdForMarketplace($id));
            if ($options === null || $definitions->getLastError()) {
                $error = $definitions->getLastError();
            }
            $out[$id] = $options ? array_values($options['templates']) : [];
        }

        return ['success' => $error === null, 'error' => $error, 'templates' => $out];
    }

    /** Template names already known per marketplace, for the suggestions. */
    private function knownShippingTemplates($configs)
    {
        require_once dirname(__FILE__) . '/classes/AmazonProductTypeDefinitions.php';
        $out = [];
        foreach (is_array($configs) ? $configs : [] as $config) {
            $out[$config['marketplace_id']] = AmazonProductTypeDefinitions::knownTemplates($config['marketplace_id']);
        }

        return $out;
    }

    /** The added marketplaces with this product's own choices, for its page. */
    private function productTabMarketplaces($overrides)
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        require_once dirname(__FILE__) . '/classes/AmazonProductTypeDefinitions.php';
        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';
        $out = [];
        $mm = new AmazonMultiMarketplace();
        foreach ($this->translateMarketplaceNames($mm->getMarketplaceConfigs(true)) as $config) {
            $id = $config['marketplace_id'];
            if (isset($out[$id])) {
                continue;
            }
            $out[$id] = AmazonProductOverride::marketplaceSetting($overrides, $id) + [
                'id' => $id,
                'name' => $config['marketplace_name'],
                'currency' => AmazonSpApiClient::currencyForMarketplace($id),
                'default_template' => isset($config['shipping_template']) ? $config['shipping_template'] : '',
                'new_offers_chosen' => !empty($config['new_offers_chosen']),
                'templates' => AmazonProductTypeDefinitions::knownTemplates($id),
            ];
        }

        return $out;
    }

    protected function runDeleteMarketplace()
    {
        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        $mm = new AmazonMultiMarketplace();
        $mpId = Tools::getValue('mp_marketplace_id', '');
        $deleted = $mm->deleteMarketplaceConfig($mpId);
        if ($deleted === false) {
            return ['success' => false, 'error' => $mm->getLastError(),
                'configs' => $this->withoutCredentials($this->translateMarketplaceNames($mm->getMarketplaceConfigs()))];
        }

        return ['success' => true, 'configs' => $this->withoutCredentials($this->translateMarketplaceNames($mm->getMarketplaceConfigs()))];
    }

    /* ─────────────────── Feature: Promotions ─────────────────── */

    protected function runImportPromotions()
    {
        require_once dirname(__FILE__) . '/classes/AmazonPromotionSync.php';
        $client = $this->buildAmazonClient();
        $sync = new AmazonPromotionSync($client, $this->getMarketplaceId());
        $summary = $sync->importPromotionsFromOrders();
        $this->logActivity('info', 'import_promotions',
            'Found: ' . $summary['promotions_found'] . ', new: ' . $summary['promotions_new']
        );

        return ['success' => true, 'summary' => $summary, 'notices' => $sync->getNotices(),
            'promotions' => $sync->listPromotions(), 'stats' => $sync->getPromotionStats()];
    }

    protected function runExportPromotions()
    {
        require_once dirname(__FILE__) . '/classes/AmazonPromotionSync.php';
        $client = $this->buildAmazonClient();
        $sync = new AmazonPromotionSync($client, $this->getMarketplaceId());
        $summary = $sync->exportPsCartRules();

        return ['success' => true, 'summary' => $summary, 'notices' => $sync->getNotices(),
            'promotions' => $sync->listPromotions(), 'stats' => $sync->getPromotionStats()];
    }

    protected function runCreatePromoCartRules()
    {
        require_once dirname(__FILE__) . '/classes/AmazonPromotionSync.php';
        $client = $this->buildAmazonClient();
        $sync = new AmazonPromotionSync($client, $this->getMarketplaceId());
        $summary = $sync->createPsCartRules();

        return ['success' => true, 'summary' => $summary, 'notices' => $sync->getNotices(),
            'promotions' => $sync->listPromotions()];
    }

    /* ─────────────────── Data getters for template ─────────────────── */

    /*
     * Each list is the selected shop's rows. With "All shops" selected it is
     * every shop's rows, each with its shop's name for the Shop column.
     */

    private function getFbaInventory()
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_fba_inventory`
                WHERE ' . AmzproShop::sqlWhere() . '
                ORDER BY `seller_sku` ASC LIMIT 100';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    private function getCompetitivePrices()
    {
        $sql = 'SELECT cp.*, p.`ps_name`
                FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_competitive_price` cp
                LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_product` p
                    ON (p.`seller_sku` = cp.`seller_sku` AND p.`id_shop` = cp.`id_shop` AND p.`marketplace_id` = \'\')
                WHERE ' . AmzproShop::sqlWhere('cp') . '
                ORDER BY cp.`is_buybox_winner` ASC, cp.`seller_sku` ASC LIMIT 100';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    /** Pricing rules for all shops, plus the selected shop's own. */
    private function getPricingRules()
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_pricing_rule`
                WHERE ' . AmzproShop::sqlShared() . '
                ORDER BY `name` ASC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    private function getFeeSummary()
    {
        // With "All shops", one line per shop: shops sell in different currencies.
        $byShop = AmzproShop::isAllShops() ? '`id_shop`, ' : '';
        $sql = 'SELECT ' . $byShop . '`fee_type`, SUM(ABS(`fee_amount`)) AS total_amount, COUNT(*) AS count, `currency`
                FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order_fee`
                WHERE ' . AmzproShop::sqlWhere() . '
                GROUP BY ' . $byShop . '`fee_type`, `currency` ORDER BY total_amount DESC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    private function getReports()
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_report`
                WHERE ' . AmzproShop::sqlWhere() . '
                ORDER BY `date_add` DESC LIMIT 50';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    private function getMarketplaceConfigs()
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_marketplace_config`
                WHERE ' . AmzproShop::sqlWhere() . '
                ORDER BY `marketplace_name` ASC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withoutCredentials($this->withShopNames($rows)) : [];
    }

    /** Marketplace rows for the page: their credentials never leave the server. */
    private function withoutCredentials(array $configs)
    {
        foreach ($configs as $i => $config) {
            unset($configs[$i]['client_secret'], $configs[$i]['refresh_token']);
        }

        return $configs;
    }

    private function getPromotions()
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_promotion`
                WHERE ' . AmzproShop::sqlWhere() . '
                ORDER BY `date_add` DESC LIMIT 100';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }

    private function getPromotionStats()
    {
        $row = Db::getInstance()->getRow(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN `sync_direction` = \'amazon_to_ps\' THEN 1 ELSE 0 END) AS from_amazon,
                    SUM(CASE WHEN `sync_direction` = \'ps_to_amazon\' THEN 1 ELSE 0 END) AS from_ps,
                    SUM(`discount_value`) AS total_discount,
                    SUM(CASE WHEN `id_cart_rule` > 0 THEN 1 ELSE 0 END) AS with_cart_rule
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_promotion`
             WHERE ' . AmzproShop::sqlWhere()
        );
        if (!$row) {
            return ['total' => 0, 'from_amazon' => 0, 'from_ps' => 0, 'total_discount' => 0, 'with_cart_rule' => 0];
        }

        return $row;
    }

    /* ─────────────────── Hooks ─────────────────── */

    /*
     * There is deliberately no displayBackOfficeHeader hook.
     *
     * It used to add views/css/back.css and views/js/back.js, neither of
     * which has ever existed, and it could not have loaded them anyway: it
     * gated on Tools::getValue('configure'), which only exists on 1.6. From
     * 1.7 the module name is a path segment - .../action/configure/<module> -
     * so the condition was false on every back office after 1.6.
     *
     * The configuration page keeps its CSS in configure.tpl instead, which is
     * not merely convenient. That stylesheet has to win against the host
     * theme, and a template that ships its own styles cannot be defeated by a
     * hook that never fires, a stale Media cache, or a version that routes
     * differently. If assets are ever moved to files, the loading has to be
     * verified on 1.6 AND 1.7+, because those two disagree about how this
     * page is even addressed.
     */

    /**
     * Amazon panel on the PrestaShop product page (1.6 and 1.7+).
     *
     * The overrides follow the shop selected in the back office: with a shop
     * selected they are that shop's own, with "All shops" they are the ones
     * every shop without its own uses. The panel says which.
     */
    public function hookDisplayAdminProductsExtra($params)
    {
        AmzproShop::ensureSchema();
        require_once dirname(__FILE__) . '/classes/AmazonProductOverride.php';

        $idProduct = 0;
        if (isset($params['id_product'])) {
            $idProduct = (int) $params['id_product'];
        } elseif (isset($params['product']) && isset($params['product']->id)) {
            $idProduct = (int) $params['product']->id;
        }
        if (!$idProduct) {
            $idProduct = (int) Tools::getValue('id_product');
        }
        if (!$idProduct) {
            return '';
        }

        $overrides = AmazonProductOverride::get($idProduct);
        $multistore = AmzproShop::isMultistore();
        $idShop = AmzproShop::id();

        // The product's combinations, each ticked unless kept off Amazon.
        $combinations = [];
        $resume = Db::getInstance()->executeS(
            'SELECT pa.`id_product_attribute`, pa.`reference`,
                    GROUP_CONCAT(al.`name` ORDER BY pac.`id_attribute` SEPARATOR \' / \') AS attribute_designation
             FROM `' . _DB_PREFIX_ . 'product_attribute` pa
             LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute_combination` pac
                 ON (pac.`id_product_attribute` = pa.`id_product_attribute`)
             LEFT JOIN `' . _DB_PREFIX_ . 'attribute_lang` al
                 ON (al.`id_attribute` = pac.`id_attribute` AND al.`id_lang` = ' . (int) $this->context->language->id . ')
             WHERE pa.`id_product` = ' . (int) $idProduct . '
             GROUP BY pa.`id_product_attribute`
             ORDER BY pa.`id_product_attribute` ASC'
        );
        foreach ((is_array($resume) ? $resume : []) as $c) {
            $own = AmazonProductOverride::combinationSettings($overrides, $c['id_product_attribute']);
            $combinations[] = [
                'id' => (int) $c['id_product_attribute'],
                'name' => (string) $c['attribute_designation'],
                'reference' => isset($c['reference']) ? (string) $c['reference'] : '',
                'send' => !AmazonProductOverride::skipsCombination($overrides, $c['id_product_attribute']),
                // Its own settings, and how many (stock forcing is one setting).
                'own' => $own,
                'own_count' => count($own) - (isset($own['force_in_stock'], $own['force_out_of_stock']) ? 1 : 0),
            ];
        }

        $this->context->smarty->assign([
            'amzpro' => $overrides,
            'amzpro_profiles' => $this->productTabProfiles(),
            'amzpro_marketplaces' => $this->productTabMarketplaces($overrides),
            'amzpro_propagatable' => AmazonProductOverride::$propagatable,
            'amzpro_combinations' => $combinations,
            'amzpro_condition_types' => ['new_new', 'used_like_new', 'used_very_good', 'used_good',
                'used_acceptable', 'collectible_like_new', 'refurbished_refurbished', ],
            'mkpro_ps17' => version_compare(_PS_VERSION_, '1.7', '>='),
            'amzpro_multistore' => $multistore,
            'amzpro_id_shop' => $idShop,
            'amzpro_scope_all' => $multistore && !$idShop,
            'amzpro_scope_shop' => ($multistore && $idShop) ? $this->shopName($idShop) : '',
            // The shop already saved its own settings for this product.
            'amzpro_scope_own' => $multistore && $idShop
                && isset($overrides['id_shop']) && (int) $overrides['id_shop'] === $idShop,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/product_tab.tpl');
    }

    /**
     * Persist the Amazon panel's fields when the product is saved.
     *
     * Guarded by a marker input so programmatic product saves (imports, other
     * modules) never blank the overrides.
     */
    /** Active profiles of the main marketplace, for the product tab's choice. */
    private function productTabProfiles()
    {
        require_once dirname(__FILE__) . '/classes/AmazonProfile.php';
        $out = [];
        foreach (AmazonProfile::getAll((string) AmzproShop::get('AMZPRO_MARKETPLACE_ID')) as $pr) {
            if (!empty($pr['active'])) {
                $out[] = ['id' => (int) $pr['id_amazonmarketplacepro_profile'], 'name' => $pr['name'] . ' (' . $pr['product_type'] . ')'];
            }
        }

        return $out;
    }

    private function saveProductOverrides($idProduct)
    {
        if (!Tools::getIsset('amzpro_tab_present')) {
            return;
        }
        // Saved for the shop the panel was shown for. If the shop selection
        // changed in another tab since, the values would land in another
        // shop's settings, so they are not saved.
        if (AmzproShop::isMultistore() && Tools::getIsset('amzpro_id_shop')
            && (int) Tools::getValue('amzpro_id_shop') !== AmzproShop::id()) {
            $this->logActivity('warning', 'product_overrides',
                'Amazon settings of product #' . (int) $idProduct . ' not saved: the shop selection changed since the product page was opened.');

            return;
        }
        require_once dirname(__FILE__) . '/classes/AmazonProductOverride.php';

        $stockForce = Tools::getValue('amzpro_stock_force', '');
        $data = [
            'sync' => (int) Tools::getValue('amzpro_sync', 1),
            'sync_price' => Tools::getIsset('amzpro_sync_price') ? 1 : 0,
            'sync_quantity' => Tools::getIsset('amzpro_sync_quantity') ? 1 : 0,
            'force_in_stock' => ($stockForce === 'in') ? 1 : 0,
            'force_out_of_stock' => ($stockForce === 'out') ? 1 : 0,
            'stock_buffer' => trim((string) Tools::getValue('amzpro_stock_buffer', '')),
            'override_price' => (float) Tools::getValue('amzpro_override_price', 0),
            'price_markup' => self::normalizeMarkup(Tools::getValue('amzpro_price_markup', '')),
            'override_sku' => trim((string) Tools::getValue('amzpro_override_sku', '')),
            'asin' => trim((string) Tools::getValue('amzpro_asin', '')),
            'is_fba' => (int) Tools::getValue('amzpro_is_fba', 0),
            'lead_time' => Tools::getValue('amzpro_lead_time', ''),
            'shipping_template' => trim((string) Tools::getValue('amzpro_shipping_template', '')),
            'browse_node' => trim((string) Tools::getValue('amzpro_browse_node', '')),
            'brand' => trim((string) Tools::getValue('amzpro_brand', '')),
            'manufacturer' => trim((string) Tools::getValue('amzpro_manufacturer', '')),
            'amazon_title' => trim((string) Tools::getValue('amzpro_amazon_title', '')),
            'id_profile' => (int) Tools::getValue('amzpro_id_profile', 0),
            'amazon_size' => trim((string) Tools::getValue('amzpro_amazon_size', '')),
            'model_name' => trim((string) Tools::getValue('amzpro_model_name', '')),
            'amazon_description' => trim((string) Tools::getValue('amzpro_amazon_description', '')),
            'condition_type' => trim((string) Tools::getValue('amzpro_condition_type', '')),
            'condition_note' => trim((string) Tools::getValue('amzpro_condition_note', '')),
            'bullet_points' => trim((string) Tools::getValue('amzpro_bullet_points', '')),
            'gpsr_contact' => trim((string) Tools::getValue('amzpro_gpsr_contact', '')),
            'gift_option' => Tools::getIsset('amzpro_gift_option') ? 1 : 0,
            'gtin_exempt' => Tools::getIsset('amzpro_gtin_exempt') ? 1 : 0,
            'gpsr_safe' => Tools::getIsset('amzpro_gpsr_safe') ? 1 : 0,
            'transparency_code' => trim((string) Tools::getValue('amzpro_transparency_code', '')),
        ];
        if (Tools::getIsset('amzpro_mp_present')) {
            $data['marketplace_settings'] = AmazonProductOverride::marketplaceSettingsJson(Tools::getValue('amzpro_mp'));
        }
        // Combinations left unticked are kept off Amazon.
        if (Tools::getIsset('amzpro_combos_present')) {
            $send = array_map('intval', (array) Tools::getValue('amzpro_combo_send', []));
            $skip = [];
            foreach ((array) Db::getInstance()->executeS(
                'SELECT `id_product_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product` = ' . (int) $idProduct
            ) as $c) {
                if (!in_array((int) $c['id_product_attribute'], $send, true)) {
                    $skip[] = (int) $c['id_product_attribute'];
                }
            }
            $data['skip_combinations'] = implode(',', $skip);

            // Combinations as separate products, each with its own settings.
            // Kept while listed as options too, so switching back and forth
            // loses nothing.
            $data['separate_combinations'] = (int) Tools::getValue('amzpro_separate_combinations', 0) ? 1 : 0;
            $posted = Tools::getValue('amzpro_combo');
            $own = [];
            foreach ((array) Db::getInstance()->executeS(
                'SELECT `id_product_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product` = ' . (int) $idProduct
            ) as $c) {
                $idPa = (int) $c['id_product_attribute'];
                if (is_array($posted) && isset($posted[$idPa]) && is_array($posted[$idPa])) {
                    $values = AmazonProductOverride::normalizeCombinationValues($posted[$idPa]);
                    if ($values) {
                        $own[$idPa] = $values;
                    }
                }
            }
            $data['combination_settings'] = $own ? json_encode($own) : '';
        }

        AmazonProductOverride::save($idProduct, $data);

        $scope = trim((string) Tools::getValue('amzpro_propagate_scope', ''));
        if ($scope !== '') {
            $fields = Tools::getValue('amzpro_propagate_fields');
            $count = AmazonProductOverride::propagate($idProduct, $scope, is_array($fields) ? $fields : []);
            $this->logActivity('info', 'product_overrides',
                'Propagated Amazon settings from product #' . (int) $idProduct . ' to ' . $count . ' product(s) (' . $scope . ').');
        }
    }

    /**
     * When a product is saved in PrestaShop, push updated price/stock to Amazon.
     */
    public function hookActionProductSave($params)
    {
        $idProduct = isset($params['id_product']) ? (int) $params['id_product'] : 0;
        if (!$idProduct) {
            return;
        }
        AmzproShop::ensureSchema();

        $this->saveProductOverrides($idProduct);
        $this->enqueueForDeltaSync($idProduct, 'product saved');
        $this->pushProductStockToShops($idProduct, $params);
    }

    public function hookActionProductUpdate($params)
    {
        $idProduct = isset($params['id_product']) ? (int) $params['id_product'] : 0;
        if (!$idProduct) {
            return;
        }
        AmzproShop::ensureSchema();

        $this->enqueueForDeltaSync($idProduct, 'product updated');
        $this->pushProductStockToShops($idProduct, $params);
    }

    /**
     * E-mail the PrestaShop invoice PDF to the buyer of an Amazon order.
     *
     * Amazon expects sellers to make an invoice available; this is the
     * "invoice by e-mail" route (VCS upload is the other, see the settings).
     * Runs in the order's shop (see hookActionOrderStatusUpdate).
     */
    private function sendBuyerInvoice($order)
    {
        $idShop = (int) $order->id_shop;
        if (!AmzproShop::get('AMZPRO_INVOICE_EMAIL', $idShop)) {
            return;
        }
        $amazonId = Db::getInstance()->getValue(
            'SELECT `amazon_order_id` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
             WHERE `id_order` = ' . (int) $order->id . ' AND ' . AmzproShop::sqlWhere('', $idShop)
        );
        if (!$amazonId) {
            return; // not one of ours
        }

        $customer = new Customer((int) $order->id_customer);
        if (!Validate::isLoadedObject($customer) || !Validate::isEmail($customer->email)) {
            return;
        }
        // Skip only the placeholder addresses this module invents itself.
        // Amazon's own relay addresses (something@marketplace.amazon.co.uk
        // and friends) look similar but ARE deliverable — Amazon forwards
        // them to the buyer — so match the domain exactly, not as a substring.
        $domain = Tools::strtolower(substr(strrchr($customer->email, '@'), 1));
        if ($domain === 'marketplace.amazon' || $domain === 'marketplace.local') {
            $this->logActivity('warning', 'invoice_email',
                $amazonId . ': invoice not e-mailed — this buyer has a placeholder address '
                . '(the "anonymised e-mail" setting is on, or Amazon supplied no address).');

            return;
        }

        $invoices = $order->getInvoicesCollection();
        if (!count($invoices)) {
            $order->setInvoice(true);
            $invoices = $order->getInvoicesCollection();
        }
        if (!count($invoices)) {
            return;
        }

        try {
            $pdf = new PDF($invoices, PDF::TEMPLATE_INVOICE, $this->context->smarty);
            $content = $pdf->render(false);

            $attachments = [[
                'content' => $content,
                'name' => 'invoice-' . $order->reference . '.pdf',
                'mime' => 'application/pdf',
            ]];

            // Optional extra document (terms, returns policy) shipped by the merchant.
            $extra = trim((string) AmzproShop::get('AMZPRO_INVOICE_ATTACHMENT', $idShop));
            if ($extra !== '') {
                $path = _PS_MODULE_DIR_ . $this->name . '/docs/' . basename($extra);
                if (file_exists($path)) {
                    $attachments[] = [
                        'content' => file_get_contents($path),
                        'name' => basename($extra),
                        'mime' => 'application/pdf',
                    ];
                }
            }

            // Sent as the order's shop: its name, address and mail settings.
            Mail::send(
                (int) $order->id_lang,
                'contact',
                $this->l('Your invoice for order') . ' ' . $amazonId,
                [
                    '{message}' => $this->l('Please find your invoice attached.') . "\n"
                        . $this->l('Amazon order') . ': ' . $amazonId,
                    '{email}' => (string) Configuration::get('PS_SHOP_EMAIL', null, AmzproShop::groupId($idShop), $idShop),
                    '{attached_file}' => '',
                ],
                $customer->email,
                null, null, null,
                $attachments,
                null,
                _PS_MAIL_DIR_,
                false,
                $idShop
            );
            $this->logActivity('info', 'invoice_email', $amazonId . ': invoice e-mailed to the buyer.');
        } catch (Exception $e) {
            $this->logActivity('error', 'invoice_email', $amazonId . ': ' . $e->getMessage());
        }
    }

    /**
     * Track a modified product in the change queue so delta exports
     * ("only products updated in the last N hours") pick it up. Each shop
     * that sells the product has its own queue and its own delta setting.
     */
    private function enqueueForDeltaSync($idProduct, $reason)
    {
        try {
            require_once dirname(__FILE__) . '/classes/AmazonListingSettings.php';
            foreach ($this->productShopIds($idProduct) as $idShop) {
                // Only worth tracking when delta exports are in use.
                if ((int) AmzproShop::get('AMZPRO_DELTA_HOURS', $idShop) <= 0) {
                    continue;
                }
                AmzproShop::runInShop($idShop, function () use ($idProduct, $reason) {
                    AmazonListingSettings::enqueueProduct($idProduct, $reason);
                });
            }
        } catch (Exception $e) {
            // Queueing must never break product saves.
        }
    }

    /**
     * The shops a product belongs to.
     *
     * @return int[]
     */
    private function productShopIds($idProduct)
    {
        if (!AmzproShop::isMultistore()) {
            return [AmzproShop::actingId()];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'product_shop`
             WHERE `id_product` = ' . (int) $idProduct
        );
        $ids = [];
        foreach ((array) $rows as $row) {
            $ids[] = (int) $row['id_shop'];
        }

        return $ids;
    }

    /**
     * The shops whose Amazon offer a stock or product change affects.
     *
     * PrestaShop 9 names the shop in actionUpdateQuantity; 1.6 does not, so
     * the change is taken to concern the shops of the back office (or front
     * office) context that sell the product. A shop group that shares its
     * stock changes the quantity of every shop in it at once.
     *
     * @param int $idProduct
     * @param array $params the hook's parameters
     *
     * @return int[]
     */
    private function stockPushShopIds($idProduct, $params)
    {
        if (!AmzproShop::isMultistore()) {
            return [AmzproShop::actingId()];
        }
        $productShops = $this->productShopIds($idProduct);
        if (isset($params['id_shop']) && (int) $params['id_shop'] > 0) {
            $seed = [(int) $params['id_shop']];
        } else {
            $seed = array_values(array_intersect(
                $productShops,
                array_map('intval', (array) Shop::getContextListShopID())
            ));
        }

        $ids = [];
        foreach ($seed as $idShop) {
            foreach (Shop::getSharedShops((int) $idShop, Shop::SHARE_STOCK) as $idSibling) {
                if (in_array((int) $idSibling, $productShops, true)) {
                    $ids[(int) $idSibling] = (int) $idSibling;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * When stock quantity is updated (BO, import, or other module), push to Amazon.
     */
    public function hookActionUpdateQuantity($params)
    {
        $idProduct = isset($params['id_product']) ? (int) $params['id_product'] : 0;
        if (!$idProduct) {
            return;
        }
        AmzproShop::ensureSchema();

        $this->enqueueForDeltaSync($idProduct, 'quantity changed');
        $this->pushProductStockToShops($idProduct, $params);
    }

    /**
     * When an order status changes:
     * - "Shipped" → send shipment confirmation to Amazon
     * - "Cancelled" → notify Amazon of cancellation
     *
     * Everything runs as the order's shop: its states, its settings and its
     * Amazon connection.
     */
    /**
     * A new invoice takes its shipping VAT lines from the carrier's tax rule,
     * which an Amazon carrier often has none of. For an order this module
     * created, fill in what the invoice needs from the order's own amounts.
     */
    /**
     * Send a refund for an Amazon order, inside the order's shop (its seller
     * connection). Called by AdminAmzproOrderController.
     *
     * @return array success, feed_id | error
     */
    public function refundOnAmazon($idOrder, array $input, $idEmployee = 0)
    {
        require_once dirname(__FILE__) . '/classes/AmazonRefundManager.php';
        $order = new Order((int) $idOrder);
        if (!Validate::isLoadedObject($order)) {
            return ['success' => false, 'error' => $this->l('Order not found.')];
        }
        // With multistore an employee may work for some shops only.
        $employee = $this->context->employee;
        if (AmzproShop::isMultistore() && (!Validate::isLoadedObject($employee) || !$employee->hasAuthOnShop((int) $order->id_shop))) {
            return ['success' => false, 'error' => $this->l('You do not have access to the shop of this order.')];
        }
        $module = $this;

        return AmzproShop::runInShop((int) $order->id_shop, function () use ($module, $order, $input, $idEmployee) {
            $result = AmazonRefundManager::submit($module->amazonClient(), (int) $order->id, $input, $idEmployee);
            $module->logActivity($result['success'] ? 'info' : 'warning', 'refund', 'Order #' . (int) $order->id . ': '
                . ($result['success'] ? 'refund ' . $result['amount'] . ' sent, feed ' . $result['feed_id'] : $result['error']));

            return $result;
        });
    }

    /** buildAmazonClient() for the classes and controllers outside the module. */
    public function amazonClient()
    {
        return $this->buildAmazonClient();
    }

    /** Seller Central's order page for an Amazon order. */
    public static function sellerCentralOrderUrl($marketplaceId, $amazonOrderId)
    {
        $hosts = [
            'A1PA6795UKMFR9' => 'sellercentral.amazon.de', 'A13V1IB3VIYZZH' => 'sellercentral.amazon.fr',
            'APJ6JRA9NG5V4' => 'sellercentral.amazon.it', 'A1RKKUPIHCS9HS' => 'sellercentral.amazon.es',
            'A1F83G8C2ARO7P' => 'sellercentral.amazon.co.uk', 'A1805IZSGTT6HS' => 'sellercentral.amazon.nl',
            'A1C3SOZRARQ6R3' => 'sellercentral.amazon.pl', 'A2NODRKZP88ZB9' => 'sellercentral.amazon.se',
            'AMEN7PMS3EDWL' => 'sellercentral.amazon.com.be',
        ];
        $host = isset($hosts[$marketplaceId]) ? $hosts[$marketplaceId]
            : (isset(self::$sellerCentralDomains[$marketplaceId]) ? self::$sellerCentralDomains[$marketplaceId] : 'sellercentral.amazon.de');

        return 'https://' . $host . '/orders-v3/order/' . rawurlencode($amazonOrderId);
    }

    /** PS 1.7.7+: the Amazon box in the order page's main column. */
    public function hookDisplayAdminOrderMain($params)
    {
        return $this->renderOrderPanel(isset($params['id_order']) ? (int) $params['id_order'] : 0);
    }

    /** PS 1.6 / 1.7 before 1.7.7 (1.7.7+ shows the box through Main). */
    public function hookDisplayAdminOrder($params)
    {
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            return '';
        }

        return $this->renderOrderPanel(isset($params['id_order']) ? (int) $params['id_order'] : (int) Tools::getValue('id_order'));
    }

    private function renderOrderPanel($idOrder)
    {
        if ($idOrder <= 0) {
            return '';
        }
        require_once dirname(__FILE__) . '/classes/AmazonRefundManager.php';
        $data = AmazonRefundManager::orderData($idOrder);
        if ($data === null) {
            return '';
        }
        if ($data['sales_channel'] === '') {
            $data['sales_channel'] = isset(self::$marketplaces[$data['marketplace_id']])
                ? preg_replace('/\s*\(.*\)$/', '', self::$marketplaces[$data['marketplace_id']]) : 'Amazon';
        }
        $this->context->smarty->assign([
            'amzpro_order' => $data,
            'amzpro_id_order' => $idOrder,
            'amzpro_sc_url' => self::sellerCentralOrderUrl($data['marketplace_id'], $data['amazon_order_id']),
            'amzpro_refund_url' => $this->context->link->getAdminLink('AdminAmzproOrder') . '&ajax=1&action=refund',
            'amzpro_reasons' => array_keys(AmazonRefundManager::reasons()),
            'amzpro_logo' => $this->_path . 'logo.png',
            'amzpro_ps17' => version_compare(_PS_VERSION_, '1.7.7.0', '>='),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/order_panel.tpl');
    }

    /** PS 1.7.7+ order list: an "Amazon order" column with its own filter. */
    public function hookActionOrderGridDefinitionModifier($params)
    {
        if (!isset($params['definition'])) {
            return;
        }
        $definition = $params['definition'];
        $column = new PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn('amazon_order_id');
        $column->setName($this->l('Amazon order'))->setOptions(['field' => 'amazon_order_id']);
        $columns = $definition->getColumns();
        try {
            $columns->addAfter('reference', $column);
        } catch (Exception $e) {
            $columns->add($column);
        }
        $filter = new PrestaShop\PrestaShop\Core\Grid\Filter\Filter('amazon_order_id', 'Symfony\Component\Form\Extension\Core\Type\TextType');
        $filter->setTypeOptions(['required' => false, 'attr' => ['placeholder' => $this->l('Amazon order')]])
            ->setAssociatedColumn('amazon_order_id');
        $definition->getFilters()->add($filter);
    }

    public function hookActionOrderGridQueryBuilderModifier($params)
    {
        foreach (['search_query_builder', 'count_query_builder'] as $key) {
            if (!isset($params[$key])) {
                continue;
            }
            $qb = $params[$key];
            $qb->leftJoin('o', _DB_PREFIX_ . 'amazonmarketplacepro_order', 'amzpro', 'amzpro.id_order = o.id_order');
            if ($key === 'search_query_builder') {
                $qb->addSelect('amzpro.amazon_order_id');
            }
            if (isset($params['search_criteria'])) {
                $filters = $params['search_criteria']->getFilters();
                if (isset($filters['amazon_order_id']) && trim((string) $filters['amazon_order_id']) !== '') {
                    $qb->andWhere('amzpro.amazon_order_id LIKE :amzpro_order_id')
                        ->setParameter('amzpro_order_id', '%' . trim((string) $filters['amazon_order_id']) . '%');
                }
            }
        }
    }

    /** PS 1.6 / older 1.7 order list: the same column and filter. */
    public function hookActionAdminOrdersListingFieldsModifier($params)
    {
        if (isset($params['select'])) {
            $params['select'] .= ', amzpro.`amazon_order_id`';
        }
        if (isset($params['join'])) {
            $params['join'] .= ' LEFT JOIN `' . _DB_PREFIX_ . 'amazonmarketplacepro_order` amzpro ON (amzpro.`id_order` = a.`id_order`)';
        }
        if (isset($params['fields'])) {
            $params['fields']['amazon_order_id'] = [
                'title' => $this->l('Amazon order'),
                'filter_key' => 'amzpro!amazon_order_id',
                'havingFilter' => false,
            ];
        }
    }

    public function hookActionSetInvoice($params)
    {
        $order = isset($params['Order']) ? $params['Order'] : null;
        if (!$order || !Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return;
        }
        require_once dirname(__FILE__) . '/classes/AmazonOrderCreator.php';
        AmazonOrderCreator::repairOrderTaxes((int) $order->id);
        // setInvoice() saves this object right after the hook: keep the rate.
        $order->carrier_tax_rate = (float) Db::getInstance()->getValue('SELECT `carrier_tax_rate` FROM `'
            . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int) $order->id);
    }

    public function hookActionOrderStatusUpdate($params)
    {
        $newState = isset($params['newOrderStatus']) ? $params['newOrderStatus'] : null;
        $idOrder = isset($params['id_order']) ? (int) $params['id_order'] : 0;

        if (!$newState || !$idOrder) {
            return;
        }

        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            return;
        }
        $module = $this;
        $this->withoutStoppingTheOrder($order, function ($idShop) use ($module, $order, $newState) {
            $module->onOrderStatusUpdate($order, $newState, $idShop);
        });
    }

    /**
     * Run $callable in the order's shop. PrestaShop calls these hooks while
     * it saves the order: an error here is logged, it must not keep the
     * merchant from changing the status or the tracking number.
     *
     * @param Order $order
     * @param callable $callable receives the shop ID
     */
    private function withoutStoppingTheOrder($order, $callable)
    {
        $error = '';
        try {
            AmzproShop::ensureSchema();
            AmzproShop::runInShop((int) $order->id_shop ? (int) $order->id_shop : AmzproShop::actingId(), $callable);
        } catch (Exception $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        if ($error !== '') {
            $this->logActivity('error', 'hook_order', 'Order #' . (int) $order->id . ': Amazon was not told about the change: ' . $error);
        }
    }

    /**
     * A tracking number entered on an Amazon order that is already shipped:
     * its shipment is confirmed now, since Amazon needs the number.
     */
    public function hookActionAdminOrdersTrackingNumberUpdate($params)
    {
        $order = isset($params['order']) ? $params['order'] : null;
        if (!$order || !Validate::isLoadedObject($order) || !$order->hasBeenShipped()) {
            return;
        }
        $module = $this;
        $this->withoutStoppingTheOrder($order, function ($idShop) use ($module, $order) {
            if (AmzproShop::get('AMZPRO_SYNC_ORDER_STATUS_HOOK', $idShop) && $module->isProduction()) {
                $module->confirmShipmentOnAmazon($order);
            }
        });
    }

    /**
     * hookActionOrderStatusUpdate, inside the order's shop.
     *
     * Public only so the closure that switches shop can call it.
     *
     * @param Order $order
     * @param OrderState $newState
     * @param int $idShop the order's shop
     */
    public function onOrderStatusUpdate($order, $newState, $idShop)
    {
        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';
        $idShop = (int) $idShop;

        // Only act on orders this module imported. The staged table is the
        // authority: checking $order->module would also catch orders created
        // by the all-in-one Marketplaces Pro module on the same shop.
        $isOurs = (bool) Db::getInstance()->getValue(
            'SELECT `id_amazonmarketplacepro_order` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
             WHERE `id_order` = ' . (int) $order->id . ' AND ' . AmzproShop::sqlWhere('', $idShop)
        );
        if (!$isOurs) {
            return;
        }

        $idGroup = AmzproShop::groupId($idShop);
        $shippedStateId = (int) Configuration::get('PS_OS_SHIPPING', null, $idGroup, $idShop);
        $cancelledStateId = (int) Configuration::get('PS_OS_CANCELED', null, $idGroup, $idShop);

        // Shipment confirmation
        if ((int) $newState->id === $shippedStateId && AmzproShop::get('AMZPRO_SYNC_ORDER_STATUS_HOOK', $idShop)) {
            if ($this->isProduction()) {
                $this->confirmShipmentOnAmazon($order);
            }
        }

        // Cancellation
        if ((int) $newState->id === $cancelledStateId && AmzproShop::get('AMZPRO_SYNC_CANCEL_HOOK', $idShop)
            && $this->isProduction()) {
            $this->cancelOrderOnAmazon($order);
        }

        // Buyer invoice e-mail on the configured status
        $invoiceState = (int) AmzproShop::get('AMZPRO_INVOICE_EMAIL_STATE', $idShop);
        if ($invoiceState > 0 && (int) $newState->id === $invoiceState) {
            $this->sendBuyerInvoice($order);
        }
    }

    /* ─────────────────── Hook helpers ─────────────────── */

    /**
     * Offers sent to Amazon in this request, so a save that fires several
     * hooks (product, quantity, combination) sends each change once.
     */
    private static $offersSent = [];

    /**
     * Push a product's stock and price to every shop's Amazon listing the
     * change affects. Two shops can list the same SKU with the same seller
     * account on the same marketplace only through a shared marketplace
     * account; the offer is then sent once.
     *
     * @param int $idProduct
     * @param array $params the hook's parameters
     */
    private function pushProductStockToShops($idProduct, $params)
    {
        foreach ($this->stockPushShopIds($idProduct, $params) as $idShop) {
            if (!AmzproShop::get('AMZPRO_SYNC_STOCK_HOOK', $idShop)) {
                continue;
            }
            // The environment is the same for every shop.
            require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';
            if (!$this->isProduction()) {
                return;
            }
            $module = $this;
            try {
                AmzproShop::runInShop($idShop, function ($idShop) use ($module, $idProduct) {
                    $module->pushProductStockToAmazon($idProduct, $idShop);
                });
            } catch (Exception $e) {
                // A failed push must never break the product or stock save.
                $this->logActivity('error', 'hook_stock_push', 'Product #' . (int) $idProduct . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * Push a single product's current stock/price to one shop's Amazon
     * listing. Runs inside that shop (see pushProductStockToShops).
     *
     * Only a product the comparison shows live on Amazon is updated, with
     * the scan's own price and stock rules and a partial update of price and
     * quantity (AmazonProductSync::pushOfferForProduct()). Products that are
     * switched off or not listed are left alone; the push sends new ones.
     *
     * Public only so the closure that switches shop can call it.
     *
     * @param int $idProduct
     * @param int $idShop
     */
    public function pushProductStockToAmazon($idProduct, $idShop)
    {
        require_once dirname(__FILE__) . '/classes/AmazonSpApiClient.php';
        require_once dirname(__FILE__) . '/classes/AmazonProductSync.php';

        $idShop = (int) $idShop;

        // Only a shop connected to Amazon has a listing to update.
        if (AmazonSpApiClient::storedRefreshToken(null, $idShop) == '') {
            return;
        }
        $sellerId = (string) AmzproShop::get('AMZPRO_SELLER_ID', $idShop);
        if ($sellerId === '') {
            return;
        }

        $sync = new AmazonProductSync($this->buildAmazonClient(), $this->getMarketplaceId(), $sellerId);
        $result = $sync->pushOfferForProduct($idProduct, self::$offersSent);
        if ($result === null) {
            return;
        }

        $this->logActivity('info', 'hook_stock_push',
            'SKU ' . $result['sku'] . ': qty=' . $result['quantity'] . ', price=' . $result['price']
            . (!empty($result['deleted']) ? ', out of stock, deletion requested' : '')
            . ', status=' . $result['status']
            . (!empty($result['issues']) ? ', issues=' . $result['issues'] : '')
        );
    }

    /**
     * Send shipment confirmation to Amazon for an order. Runs in the order's shop.
     */
    public function confirmShipmentOnAmazon($order)
    {
        $built = $this->shipmentConfirmation($order);
        if (isset($built['skip'])) {
            if ($built['skip'] !== '') {
                $this->logActivity('info', 'hook_shipment', 'Order #' . (int) $order->id . ': ' . $built['skip']);
            }

            return;
        }

        require_once dirname(__FILE__) . '/classes/AmazonMultiMarketplace.php';
        $multi = new AmazonMultiMarketplace();
        $client = $multi->buildClientForMarketplace($built['marketplace_id'], (int) $order->id_shop);
        $package = $built['body']['packageDetail'];
        $why = '';
        if ($package['trackingNumber'] === '') {
            // Amazon answers a feed later; the order import reads the answer.
            require_once dirname(__FILE__) . '/classes/AmazonFeedManager.php';
            $sellerId = (string) AmzproShop::get('AMZPRO_SELLER_ID', (int) $order->id_shop);
            $feeds = new AmazonFeedManager($client, $built['marketplace_id'], $sellerId);
            $ok = $feeds->submitFeed('POST_ORDER_FULFILLMENT_DATA', 'text/xml; charset=UTF-8',
                AmazonFeedManager::shipmentXml($sellerId, $built['amazon_order_id'], $package), 1) !== false;
            if (!$ok) {
                $why = ' - ' . $feeds->getLastError();
            }
        } else {
            $resp = $client->request(
                'POST',
                '/orders/v0/orders/' . rawurlencode($built['amazon_order_id']) . '/shipmentConfirmation',
                [],
                $built['body']
            );
            $ok = ($resp !== false && $resp['status'] < 400);
            if (!$ok && $resp !== false) {
                $data = is_array($resp['body']) ? $resp['body'] : json_decode((string) $resp['body'], true);
                $why = isset($data['errors'][0]['message']) ? ' - ' . $data['errors'][0]['message'] : ' - HTTP ' . (int) $resp['status'];
            }
        }
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
             SET `shipment_confirmed` = ' . ($ok ? 1 : 0) . '
             WHERE `id_amazonmarketplacepro_order` = ' . (int) $built['id_staged']
        );
        $this->logActivity($ok ? 'info' : 'warning', 'hook_shipment',
            'Order #' . (int) $order->id . ' (Amazon: ' . $built['amazon_order_id'] . '): '
            . ($ok ? ($package['trackingNumber'] === '' ? 'shipment sent to Amazon' : 'shipment confirmed') : 'shipment confirmation failed' . $why)
            . ' (' . $package['carrierCode'] . ', ' . ($package['trackingNumber'] === '' ? 'no tracking number' : $package['trackingNumber']) . ')'
        );
    }

    /**
     * The shipment confirmation Amazon gets for a shipped order, or why there
     * is none: array('skip' => reason) - '' when it is simply not an order to
     * confirm (not ours, Amazon ships it, already confirmed).
     *
     * @param Order $order
     *
     * @return array
     */
    public function shipmentConfirmation($order)
    {
        $staged = Db::getInstance()->getRow(
            'SELECT `id_amazonmarketplacepro_order`, `amazon_order_id`, `marketplace_id`, `fulfillment_channel`, `shipment_confirmed`
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
             WHERE `id_order` = ' . (int) $order->id . ' AND ' . AmzproShop::sqlWhere('', (int) $order->id_shop)
        );
        if (!$staged || $staged['fulfillment_channel'] === 'AFN' || (int) $staged['shipment_confirmed']) {
            return ['skip' => ''];
        }

        $carrier = Db::getInstance()->getRow(
            'SELECT oc.`tracking_number`, oc.`id_carrier`, c.`name` AS carrier_name
             FROM `' . _DB_PREFIX_ . 'order_carrier` oc
             LEFT JOIN `' . _DB_PREFIX_ . 'carrier` c ON (c.`id_carrier` = oc.`id_carrier`)
             WHERE oc.`id_order` = ' . (int) $order->id . '
             ORDER BY oc.`id_order_carrier` DESC'
        );
        $tracking = $carrier ? trim((string) $carrier['tracking_number']) : '';
        $idCarrier = $carrier ? (int) $carrier['id_carrier'] : 0;
        $current = AmazonOrderCreator::currentCarrier($idCarrier);
        if ($tracking === '') {
            // Letters have none: the merchant says so per carrier.
            $untracked = self::currentCarrierKeys((array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_UNTRACKED', (int) $order->id_shop), true));
            if (!$idCarrier || (empty($untracked[$idCarrier]) && empty($untracked[$current]))) {
                return ['skip' => 'shipped without a tracking number; Amazon is told as soon as one is entered on the order. For letters, tick "No tracking number" for the carrier in the module settings.'];
            }
        }
        $carrierName = (string) $carrier['carrier_name'];

        $items = [];
        foreach ((array) Db::getInstance()->executeS(
            'SELECT `order_item_id`, `quantity` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order_item`
             WHERE `id_amazonmarketplacepro_order` = ' . (int) $staged['id_amazonmarketplacepro_order'] . '
               AND `order_item_id` <> \'\''
        ) as $it) {
            $items[] = ['orderItemId' => (string) $it['order_item_id'], 'quantity' => max(1, (int) $it['quantity'])];
        }
        if (!$items) {
            return ['skip' => 'no Amazon order items stored for this order; the shipment cannot be confirmed.'];
        }

        $code = $this->mapCarrierToAmazon($carrierName, $idCarrier);
        $package = [
            'packageReferenceId' => '1',
            'carrierCode' => $code,
            'trackingNumber' => $tracking,
            'shipDate' => gmdate('Y-m-d\TH:i:s\Z'),
            'orderItems' => $items,
        ];
        // Amazon shows the carrier's own name when the code is "Other".
        if ($code === 'Other' && $carrierName !== '') {
            $package['carrierName'] = $carrierName;
        }
        $methods = self::currentCarrierKeys((array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_METHOD', (int) $order->id_shop), true));
        foreach ([$idCarrier, $current] as $id) {
            if ($id && !empty($methods[$id])) {
                $package['shippingMethod'] = (string) $methods[$id];
                break;
            }
        }

        $marketplaceId = (string) $staged['marketplace_id'] !== '' ? (string) $staged['marketplace_id'] : $this->getMarketplaceId();

        return [
            'id_staged' => (int) $staged['id_amazonmarketplacepro_order'],
            'amazon_order_id' => (string) $staged['amazon_order_id'],
            'marketplace_id' => $marketplaceId,
            'body' => ['marketplaceId' => $marketplaceId, 'packageDetail' => $package],
        ];
    }

    /**
     * Cancel an Amazon order when PS order is cancelled. Runs in the order's shop.
     */
    private function cancelOrderOnAmazon($order)
    {
        $idShop = (int) $order->id_shop;
        $amazonOrderId = Db::getInstance()->getValue(
            'SELECT `amazon_order_id` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
             WHERE `id_order` = ' . (int) $order->id . ' AND ' . AmzproShop::sqlWhere('', $idShop)
        );

        if (!$amazonOrderId) {
            return;
        }

        require_once dirname(__FILE__) . '/classes/AmazonReturnManager.php';

        $client = $this->buildAmazonClient();
        $manager = new AmazonReturnManager($client, $this->getMarketplaceId(), $idShop);

        $success = $manager->cancelOrderOnAmazon($amazonOrderId);

        $status = $success ? 'OK' : 'FAILED';
        $error = $manager->getLastError();

        $this->logActivity($success ? 'info' : 'warning', 'hook_cancel',
            'Order #' . $order->id . ' (Amazon: ' . $amazonOrderId . '): ' . $status
            . ($error ? ' — ' . $error : '')
        );

        // Update staging table
        $now = date('Y-m-d H:i:s');
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_order` SET
                `order_status` = \'Canceled\',
                `import_status` = \'cancelled\',
                `date_upd` = \'' . pSQL($now) . '\'
             WHERE `id_order` = ' . (int) $order->id . ' AND ' . AmzproShop::sqlWhere('', $idShop)
        );
    }

    /** Amazon carrier codes offered in the mapping UI. */
    public static $amazonCarrierCodes = [
        'DHL', 'DPD', 'GLS', 'Hermes', 'UPS', 'USPS', 'FedEx', 'Royal Mail',
        'TNT', 'Chronopost', 'Colissimo', 'La Poste', 'Colis Prive',
        'Mondial Relay', 'Deutsche Post', 'PostNL', 'bpost', 'Correos',
        'Poste Italiane', 'Aramex', 'Amazon Shipping', 'Other',
    ];

    /**
     * A carrier map keyed by carrier id, re-keyed to the carriers' current
     * ids (PrestaShop replaces a carrier's id each time it is edited).
     */
    public static function currentCarrierKeys(array $map)
    {
        require_once dirname(__FILE__) . '/classes/AmazonOrderCreator.php';
        $out = [];
        foreach ($map as $idCarrier => $value) {
            $current = AmazonOrderCreator::currentCarrier((int) $idCarrier);
            $out[$current ? $current : (int) $idCarrier] = $value;
        }

        return $out;
    }

    /**
     * Map a PS carrier to an Amazon carrier code: explicit merchant mapping
     * first (the current shop's), name heuristics as fallback.
     */
    private function mapCarrierToAmazon($carrierName, $idCarrier = 0)
    {
        if ($idCarrier) {
            $map = self::currentCarrierKeys((array) json_decode((string) AmzproShop::get('AMZPRO_CARRIER_MAP'), true));
            $current = AmazonOrderCreator::currentCarrier($idCarrier);
            foreach ([(int) $idCarrier, $current] as $id) {
                if ($id && !empty($map[$id])) {
                    return $map[$id];
                }
            }
        }

        $name = strtolower(trim($carrierName));
        $map = [
            'dhl' => 'DHL', 'fedex' => 'FedEx', 'ups' => 'UPS',
            'usps' => 'USPS', 'royal mail' => 'Royal Mail',
            'dpd' => 'DPD', 'gls' => 'GLS', 'hermes' => 'Hermes',
            'tnt' => 'TNT', 'chronopost' => 'Chronopost',
            'colissimo' => 'Colissimo', 'la poste' => 'La Poste',
            'mondial relay' => 'Mondial Relay', 'postnl' => 'PostNL',
            'bpost' => 'bpost', 'correos' => 'Correos',
            'aramex' => 'Aramex', 'post' => 'Other',
        ];
        foreach ($map as $key => $code) {
            if (strpos($name, $key) !== false) {
                return $code;
            }
        }

        return 'Other';
    }

    /* ─────────────────── Logging ─────────────────── */

    /**
     * Write an activity log line for the shop the request acts for; 0 with
     * "All shops" selected, where the line belongs to no one shop.
     */
    protected function logActivity($level, $source, $message)
    {
        $now = date('Y-m-d H:i:s');
        // No buyer data in the log: an error from the mailer or an API can
        // quote an e-mail address.
        $message = AmzproShop::maskEmails($message);
        Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'amazonmarketplacepro_log`
             (`id_shop`, `level`, `source`, `message`, `date_add`)
             VALUES (
                ' . (int) AmzproShop::id() . ',
                \'' . pSQL($level) . '\',
                \'' . pSQL($source) . '\',
                \'' . pSQL(Tools::substr((string) $message, 0, 2000)) . '\',
                \'' . pSQL($now) . '\'
             )'
        );
    }

    /**
     * Replace every e-mail address in a log message.
     */
    public static function maskEmails($message)
    {
        return AmzproShop::maskEmails($message);
    }

    /**
     * The latest log lines: the selected shop's and those that belong to no
     * shop. With "All shops" selected, every line, with its shop's name.
     */
    protected function getRecentLogs($limit = 50)
    {
        $sql = 'SELECT `id_shop`, `level`, `source`, `message`, `date_add`
                FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_log`
                WHERE ' . (AmzproShop::isAllShops() ? '1' : AmzproShop::sqlShared()) . '
                ORDER BY `id_amazonmarketplacepro_log` DESC
                LIMIT ' . (int) $limit;
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $this->withShopNames($rows) : [];
    }
}
