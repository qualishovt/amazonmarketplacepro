<?php
/**
 * 1.7.3: setting an Amazon order to "Shipped", or entering its tracking
 * number, the way the back office does it: PrestaShop loads the module's
 * main file and nothing else. In 1.7.2 that ended in 'Attempted to load class
 * "AmazonOrderCreator"' and the order kept its old status. bootstrap.php loads
 * every class first, which hid it, so this test does not use its class list.
 *
 *     php tools/test/order-status.php <shop root>
 */
define('AMZPRO_TEST_NO_CLASSES', true);
require __DIR__ . '/bootstrap.php';
require_once _PS_MODULE_DIR_ . 'amazonmarketplacepro/amazonmarketplacepro.php';

/** Production, but never further than building the request. */
class ZzAmazonModule extends AmazonMarketplacePro
{
    public $break = false;

    public function isProduction()
    {
        return true;
    }

    public function confirmShipmentOnAmazon($order)
    {
        if ($this->break) {
            throw new Exception('zz-broken');
        }
        parent::confirmShipmentOnAmazon($order);
    }
}

class ZzShippedOrder extends Order
{
    public function hasBeenShipped()
    {
        return 1;
    }
}

$db = Db::getInstance();
$p = _DB_PREFIX_;
$idShop = (int) AmzproShop::actingId();
AmzproShop::ensureSchema();
$row = $db->getRow('SELECT o.`id_order`, oc.`id_order_carrier`, oc.`id_carrier`, oc.`tracking_number`
    FROM `' . $p . 'orders` o
    INNER JOIN `' . $p . 'order_carrier` oc ON (oc.`id_order` = o.`id_order`)
    INNER JOIN `' . $p . 'carrier` c ON (c.`id_carrier` = oc.`id_carrier`)
    WHERE o.`id_shop` = ' . $idShop . ' ORDER BY o.`id_order` ASC');
$order = new Order((int) $row['id_order']);
$names = "'AMZPRO_CARRIER_MAP', 'AMZPRO_CARRIER_METHOD', 'AMZPRO_CARRIER_UNTRACKED', 'AMZPRO_SELLER_ID', 'AMZPRO_SYNC_ORDER_STATUS_HOOK'";
$keepConfig = $db->executeS('SELECT * FROM `' . $p . 'configuration` WHERE `name` IN (' . $names . ')');
$amazonId = 'ZZT-302-0000002-0000002';
$lastLog = (int) $db->getValue('SELECT MAX(`id_amazonmarketplacepro_log`) FROM `' . $p . 'amazonmarketplacepro_log`');
$logged = function () use ($db, $p, &$lastLog) {
    $rows = $db->executeS('SELECT `id_amazonmarketplacepro_log`, `message` FROM `' . $p . 'amazonmarketplacepro_log` WHERE `id_amazonmarketplacepro_log` > ' . $lastLog . ' ORDER BY `id_amazonmarketplacepro_log`', true, false);
    $text = '';
    foreach ((array) $rows as $r) {
        $lastLog = (int) $r['id_amazonmarketplacepro_log'];
        $text .= $r['message'] . "\n";
    }

    return $text;
};
$firstLog = $lastLog;

try {
    check('only the main file is loaded', class_exists('AmazonOrderCreator', false), false);
    $db->execute('INSERT INTO `' . $p . 'amazonmarketplacepro_order`
        (`amazon_order_id`, `marketplace_id`, `fulfillment_channel`, `id_order`, `id_shop`, `import_status`, `date_add`, `date_upd`)
        VALUES (\'' . $amazonId . '\', \'A1PA6795UKMFR9\', \'MFN\', ' . (int) $order->id . ', ' . $idShop . ', \'imported\', NOW(), NOW())');
    $idStaged = (int) $db->Insert_ID();
    $db->execute('INSERT INTO `' . $p . 'amazonmarketplacepro_order_item`
        (`id_amazonmarketplacepro_order`, `amazon_order_id`, `order_item_id`, `seller_sku`, `quantity`)
        VALUES (' . $idStaged . ', \'' . $amazonId . '\', \'11111\', \'A\', 3)');
    $db->execute('UPDATE `' . $p . 'order_carrier` SET `tracking_number` = \'\' WHERE `id_order_carrier` = ' . (int) $row['id_order_carrier']);
    AmzproShop::set('AMZPRO_SYNC_ORDER_STATUS_HOOK', 1);
    // Without a seller ID the feed stops before anything is sent.
    AmzproShop::set('AMZPRO_SELLER_ID', '');
    AmzproShop::set('AMZPRO_CARRIER_UNTRACKED', json_encode([(int) $row['id_carrier'] => 1]));
    AmzproShop::set('AMZPRO_CARRIER_MAP', json_encode([(int) $row['id_carrier'] => 'Deutsche Post']));

    $module = new ZzAmazonModule();
    $shipped = new OrderState((int) Configuration::get('PS_OS_SHIPPING'));
    $status = function () use ($module, $order, $shipped) {
        try {
            $module->hookActionOrderStatusUpdate(['newOrderStatus' => $shipped, 'id_order' => (int) $order->id]);
        } catch (Throwable $e) {
            return get_class($e) . ': ' . $e->getMessage();
        }

        return 'done';
    };

    check('letter set to "Shipped": the status change goes through', $status(), 'done');
    check('letter set to "Shipped": it got as far as the feed', strpos($logged(), 'Deutsche Post, no tracking number') !== false, true);

    AmzproShop::set('AMZPRO_CARRIER_UNTRACKED', '[]');
    check('no tracking number, box not ticked: goes through', $status(), 'done');
    check('no tracking number, box not ticked: the log says so', strpos($logged(), 'shipped without a tracking number') !== false, true);

    // Whatever breaks inside the module, the merchant can ship.
    $module->break = true;
    check('an error in the module does not stop the status change', $status(), 'done');
    check('and it is in the log', strpos($logged(), 'zz-broken') !== false, true);
    $track = 'done';
    try {
        $shippedOrder = new ZzShippedOrder((int) $order->id);
        $module->hookActionAdminOrdersTrackingNumberUpdate(['order' => $shippedOrder]);
    } catch (Throwable $e) {
        $track = get_class($e) . ': ' . $e->getMessage();
    }
    check('nor the tracking number', $track, 'done');
    check('and that is in the log', strpos($logged(), 'zz-broken') !== false, true);

    // Every class of the module loads by itself.
    $missing = [];
    foreach (glob(_PS_MODULE_DIR_ . 'amazonmarketplacepro/classes/Am*.php') as $file) {
        if (!class_exists(basename($file, '.php'))) {
            $missing[] = basename($file);
        }
    }
    check('every class loads when it is used', $missing, []);
} finally {
    $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_log` WHERE `id_amazonmarketplacepro_log` > ' . $firstLog);
    $db->execute('UPDATE `' . $p . 'order_carrier` SET `tracking_number` = \'' . pSQL($row['tracking_number']) . '\' WHERE `id_order_carrier` = ' . (int) $row['id_order_carrier']);
    $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_order_item` WHERE `amazon_order_id` = \'' . $amazonId . '\'');
    $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_order` WHERE `amazon_order_id` = \'' . $amazonId . '\'');
    $db->execute('DELETE FROM `' . $p . 'configuration` WHERE `name` IN (' . $names . ')');
    foreach ($keepConfig as $r) {
        $db->insert('configuration', array_map(function ($v) {
            return $v === null ? null : pSQL($v, true);
        }, $r), true);
    }
    Configuration::loadConfiguration();
}
done();
