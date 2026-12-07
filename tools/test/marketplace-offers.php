<?php
/**
 * 1.6.32: offers on the marketplaces added under Multi-Account - chosen
 * products only, the product's own price and shipping template there - plus
 * shipping templates sent by Amazon's id, the GPSR fields in Amazon's
 * structure, yes/no attributes of a profile, and the profile chosen on a
 * product page (it was saved as 1 whatever was chosen).
 *
 *     php tools/test/marketplace-offers.php <shop root>
 */
require __DIR__ . '/bootstrap.php';
require_once _PS_MODULE_DIR_ . 'amazonmarketplacepro/amazonmarketplacepro.php';

class OffersClient extends AmazonSpApiClient
{
    public $calls = [];
    public $schemaCalls = 0;
    public $templates = ['legacy-template-id' => 'Migrated Template', 'uuid-fr-1' => 'Deutsche Post international (Frankreich)'];

    public function request($method, $path, $query = [], $body = null)
    {
        if (strpos($path, '/definitions/') === 0) {
            ++$this->schemaCalls;

            return ['status' => 200, 'body' => ['displayName' => 'Product', 'schema' => ['link' => ['resource' => 'mem:' . basename($path)]]]];
        }
        $this->calls[rawurldecode(basename($path))] = [$method, $body];

        return ['status' => 200, 'body' => ['status' => 'ACCEPTED', 'issues' => []]];
    }

    public function downloadDocument($url, $gzip = false)
    {
        return json_encode(['properties' => [
            'merchant_shipping_group' => ['items' => ['properties' => ['value' => [
                'enum' => array_keys($this->templates), 'enumNames' => array_values($this->templates), ]]]],
            'gpsr_manufacturer_reference' => [],
            'dsa_responsible_party_address' => [],
            'gpsr_safety_attestation' => ['title' => 'GPSR', 'items' => ['properties' => ['value' => [
                'type' => 'boolean', 'enum' => [false, true], 'enumNames' => ['Nein', 'Ja'], ]]]],
        ]]);
    }
}

$db = Db::getInstance();
$p = _DB_PREFIX_;
$t = $p . 'amazonmarketplacepro_product';
$main = (string) AmzproShop::get('AMZPRO_MARKETPLACE_ID');
$fr = ($main === 'A13V1IB3VIYZZH') ? 'APJ6JRA9NG5V4' : 'A13V1IB3VIYZZH';
$idShop = (int) AmzproShop::actingId();
AmazonProductOverride::ensureTable();
AmzproShop::ensureSchema();
$mm = new AmazonMultiMarketplace();
$had = $mm->getMarketplaceConfig($fr, $idShop);
$keepOptions = AmzproShop::get('AMZPRO_OFFER_OPTIONS');
$keepTemplate = AmzproShop::get('AMZPRO_SHIPPING_TEMPLATE');
$keepResponsible = AmzproShop::get('AMZPRO_GPSR_RESPONSIBLE');
// Products the scan collects (with an article number, not excluded).
$collect = new ReflectionMethod("AmazonProductSync", "collectPrestashopProducts");
$collect->setAccessible(true);
$collected = [0];
foreach ($collect->invoke(new AmazonProductSync(testClient(), $main, "SELLERTEST")) as $c) {
    $collected[] = (int) $c['id_product'];
}
$ids = $db->executeS('SELECT ps.`id_product` FROM `' . $p . 'product_shop` ps
    LEFT JOIN `' . $p . 'amazonmarketplacepro_product_setting` s ON (s.`id_product` = ps.`id_product`)
    WHERE ps.`id_shop` = ' . $idShop . ' AND ps.`active` = 1 AND ps.`price` > 0 AND s.`id_product` IS NULL AND ps.`id_product` IN (' . implode(',', $collected) . ')
      AND NOT EXISTS (SELECT 1 FROM `' . $p . 'product_attribute` pa WHERE pa.`id_product` = ps.`id_product`) LIMIT 3');
list($pYes, $pNo, $pDefault) = [(int) $ids[0]['id_product'], (int) $ids[1]['id_product'], (int) $ids[2]['id_product']];

withStagedSnapshot(function () use ($db, $p, $t, $main, $fr, $idShop, $mm, $had, $keepOptions, $keepTemplate, $keepResponsible, $pYes, $pNo, $pDefault) {
    try {
        AmzproShop::set('AMZPRO_OFFER_OPTIONS', '');
        AmzproShop::set('AMZPRO_SHIPPING_TEMPLATE', '');
        if ($had) {
            $mm->deleteMarketplaceConfig($fr);
        }
        $mm->saveMarketplaceConfig(['marketplace_id' => $fr, 'active' => 1]);
        check('template of the marketplace saved', $mm->setShippingTemplate($fr, 'deutsche post international (frankreich)'), true);
        check('switch "only chosen products" saved', (bool) $mm->setMarketplaceFlag($fr, 'new_offers_chosen', 1), true);

        // The product page's values.
        $json = AmazonProductOverride::marketplaceSettingsJson([$fr => ['send' => '1', 'price' => '17,50', 'template' => ''],
            'APJ6JRA9NG5V4X' => ['send' => '', 'price' => '', 'template' => ''], 'bad id!' => ['send' => '1'], ]);
        check('only what differs is stored, comma price read', json_decode($json, true), [$fr => ['send' => 1, 'price' => 17.5, 'template' => '']]);
        AmazonProductOverride::save($pYes, ['marketplace_settings' => $json, 'gpsr_contact' => 'gpsr@example.com', 'gpsr_safe' => 1, 'id_profile' => 7]);
        AmazonProductOverride::save($pNo, ['marketplace_settings' => AmazonProductOverride::marketplaceSettingsJson([$fr => ['send' => '0']])]);
        $own = AmazonProductOverride::marketplaceSetting(AmazonProductOverride::get($pYes), $fr);
        check('read back', [$own['send'], $own['price']], [1, 17.5]);
        check('the chosen profile is kept, not turned into 1', (int) $db->getValue('SELECT `id_profile` FROM `' . $p . 'amazonmarketplacepro_product_setting` WHERE `id_product` = ' . $pYes), 7);

        // Own price on the marketplace only.
        $client = new OffersClient('id', 'secret', 'token', 'https://sellingpartnerapi-eu.amazon.com');
        $mainSync = new AmazonProductSync($client, $main, 'SELLERTEST');
        $mainSync->syncPrestashopSide();
        $frSync = new AmazonProductSync($client, $fr, 'SELLERTEST');
        $frSync->syncPrestashopSide();
        $price = function ($id, $mp) use ($db, $t, $idShop) {
            return (float) $db->getValue('SELECT `ps_price` FROM `' . $t . '` WHERE `id_shop` = ' . $idShop . ' AND `marketplace_id` = \'' . $mp . '\' AND `id_product` = ' . (int) $id);
        };
        check('own price on the marketplace, as entered', $price($pYes, $fr), 17.5);
        check('main marketplace keeps the shop price', $price($pYes, '') !== 17.5 && $price($pYes, '') > 0, true);

        // Which products are offered there.
        $db->execute('DELETE FROM `' . $t . '` WHERE `id_shop` = ' . $idShop);
        $row = function ($mp, $sku, $id, $exists) use ($db, $idShop) {
            $db->insert('amazonmarketplacepro_product', ['id_shop' => $idShop, 'marketplace_id' => $mp, 'seller_sku' => $sku, 'id_product' => $id,
                'ps_exists' => 1, 'ps_name' => 'N', 'ps_price' => 17.5, 'ps_quantity' => 5, 'amazon_exists' => $exists,
                'amazon_asin' => $mp === '' ? 'B0' . $sku : '', 'sync_direction' => $mp === '' ? 'in_sync' : ($exists ? 'conflict' : 'ps_only'),
                'date_add' => date('Y-m-d H:i:s'), 'date_upd' => date('Y-m-d H:i:s'), ]);
        };
        foreach ([['ZZO-YES', $pYes, 0], ['ZZO-NO', $pNo, 1], ['ZZO-DEF', $pDefault, 0], ['ZZO-DEFLIVE', 0, 1]] as $x) {
            $row('', $x[0], $x[1], 1);
            $row($fr, $x[0], $x[1], $x[2]);
        }
        check('only chosen: chosen + already offered, never "No"', $frSync->countPending(), 2);
        AmzproShop::set('AMZPRO_GPSR_RESPONSIBLE', 'eu-rep@example.com');
        $client->calls = [];
        $frSync->pushToAmazon(50);
        $sent = array_keys($client->calls);
        sort($sent);
        check('sent', $sent, ['ZZO-DEFLIVE', 'ZZO-YES']);
        $a = $client->calls['ZZO-YES'][1]['attributes'];
        check('template by Amazon id, found by name in any case', $a['merchant_shipping_group'][0], ['value' => 'uuid-fr-1', 'marketplace_id' => $fr]);
        check('price in the offer', $a['purchasable_offer'][0]['our_price'][0]['schedule'][0]['value_with_tax'], 17.5);
        check('GPSR manufacturer in Amazon\'s structure', $a['gpsr_manufacturer_reference'], [['gpsr_manufacturer_email_address' => 'gpsr@example.com', 'marketplace_id' => $fr]]);
        check('GPSR attestation is a real yes', $a['gpsr_safety_attestation'][0]['value'], true);
        check('GPSR responsible person by its e-mail', $a['dsa_responsible_party_address'], [['value' => 'eu-rep@example.com', 'marketplace_id' => $fr]]);
        check('Amazon\'s list asked once', $client->schemaCalls, 1);
        $live = $client->calls['ZZO-DEFLIVE'];
        $paths = array_map(function ($x) { return $x['path']; }, $live[1]['patches']);
        check('live offer: PATCH with the responsible person besides price and stock', [$live[0], in_array('/attributes/dsa_responsible_party_address', $paths, true), in_array('/attributes/purchasable_offer', $paths, true)], ['PATCH', true, true]);

        $mm->setMarketplaceFlag($fr, 'new_offers_chosen', 0);
        $frSync2 = new AmazonProductSync($client, $fr, 'SELLERTEST');
        check('every product: all but "No"', $frSync2->countPending(), 3);

        // The product's own template, one Amazon does not have.
        AmazonProductOverride::save($pYes, ['marketplace_settings' => AmazonProductOverride::marketplaceSettingsJson([$fr => ['send' => '1', 'template' => 'Tippfehler']])]);
        $client->calls = [];
        $frSync2->pushToAmazon(50);
        check('a template chosen here but unknown is sent as it is', $client->calls['ZZO-YES'][1]['attributes']['merchant_shipping_group'][0]['value'], 'Tippfehler');
        check('the list was read again once for it', $client->schemaCalls, 2);

        // A template meant for the main marketplace.
        $mm->setShippingTemplate($fr, '');
        AmzproShop::set('AMZPRO_SHIPPING_TEMPLATE', 'Deutsche Post (Preiskategorie 2)');
        AmazonProductOverride::save($pYes, ['marketplace_settings' => AmazonProductOverride::marketplaceSettingsJson([$fr => ['send' => '1']])]);
        $client->calls = [];
        (new AmazonProductSync($client, $fr, 'SELLERTEST'))->pushToAmazon(50);
        check('the main marketplace\'s template is left out elsewhere', isset($client->calls['ZZO-YES'][1]['attributes']['merchant_shipping_group']), false);
        $client->templates['uuid-main'] = 'Deutsche Post (Preiskategorie 2)';
        $db->execute('UPDATE `' . $t . '` SET `sync_direction` = \'ps_only\', `amazon_exists` = 0 WHERE `seller_sku` = \'ZZO-YES\' AND `marketplace_id` = \'\'');
        $client->calls = [];
        (new AmazonProductSync($client, $main, 'SELLERTEST'))->pushToAmazon(50);
        check('main marketplace: name turned into the id too', $client->calls['ZZO-YES'][1]['attributes']['merchant_shipping_group'][0]['value'], 'uuid-main');

        // Yes/no attributes in a profile.
        $definition = (new AmazonProductTypeDefinitions($client, $main))->getDefinition('ZZ_TEST_TYPE', true);
        $att = null;
        foreach ($definition['attributes'] as $x) {
            $att = ($x['name'] === 'gpsr_safety_attestation') ? $x : $att;
        }
        check('profile form offers yes and no', $att['enum'], ['false' => 'Nein', 'true' => 'Ja']);
        $r = AmazonProfile::resolveAttributes(['gpsr_safety_attestation' => ['src' => 'allowed', 'value' => 'false']], [], $main);
        check('and sends a real no', $r['gpsr_safety_attestation'][0]['value'], false);

        // The product page.
        $module = Module::getInstanceByName('amazonmarketplacepro');
        $_GET['id_product'] = $pYes;
        $html = $module->hookDisplayAdminProductsExtra(['id_product' => $pYes]);
        check('product page: marketplace row, chosen', preg_match('/amzpro_mp\[' . $fr . '\]\[send\][^§]*?value="1" selected/', $html), 1);
        check('product page: attestation ticked', (bool) preg_match('/name="amzpro_gpsr_safe" value="1" checked/', $html), true);
        $_POST = ['amzpro_tab_present' => 1, 'amzpro_sync' => 1, 'amzpro_id_profile' => 12, 'amzpro_mp_present' => 1,
            'amzpro_mp' => [$fr => ['send' => '1', 'price' => '18.95', 'template' => 'X']], ];
        $save = new ReflectionMethod($module, 'saveProductOverrides');
        $save->setAccessible(true);
        $save->invoke($module, $pYes);
        $saved = AmazonProductOverride::get($pYes);
        check('product page saves', [AmazonProductOverride::marketplaceSetting($saved, $fr), (int) $saved['id_profile'], (int) $saved['gpsr_safe']],
            [['send' => 1, 'price' => 18.95, 'template' => 'X'], 12, 0]);
        $_POST = [];
    } finally {
        $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_product_setting` WHERE `id_product` IN (' . $pYes . ', ' . $pNo . ')');
        $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_pt_schema` WHERE `product_type` = \'ZZ_TEST_TYPE\'');
        $mm->deleteMarketplaceConfig($fr);
        if ($had) {
            $mm->saveMarketplaceConfig($had);
            $mm->setShippingTemplate($fr, isset($had['shipping_template']) ? $had['shipping_template'] : '');
            $mm->setMarketplaceFlag($fr, 'new_offers_chosen', !empty($had['new_offers_chosen']));
        }
        AmzproShop::set('AMZPRO_OFFER_OPTIONS', (string) $keepOptions);
        AmzproShop::set('AMZPRO_SHIPPING_TEMPLATE', (string) $keepTemplate);
        AmzproShop::set('AMZPRO_GPSR_RESPONSIBLE', (string) $keepResponsible);
    }
});
done();
