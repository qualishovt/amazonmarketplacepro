<?php
/**
 * 1.7.2: an Amazon order for three pieces of one product.
 *
 * 37.69 / 3 = 12.563333333333 has more decimals than PrestaShop accepts for a
 * price (nine), so the order line was refused after the order itself was
 * saved: an empty order, and on 1.6.x a new one every 15 minutes, while the
 * tasks after it never ran (Schwietz orders 6042-6047, 28 Dec 2026).
 *
 * Creates real orders through createAllPending() and removes them again.
 *
 *     php tools/test/multi-quantity.php <shop root>
 */
require __DIR__ . '/bootstrap.php';

$db = Db::getInstance();
$p = _DB_PREFIX_;
$ctx = Context::getContext();
$idShop = (int) AmzproShop::actingId();
if (!$ctx->currency) {
    $ctx->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
}
if (!$ctx->employee) {
    $ctx->employee = new Employee(1);
}
$module = Module::getInstanceByName('amazonmarketplacepro');
AmzproShop::ensureSchema();
$db->execute("SET SESSION sql_mode = ''");

$idProduct = (int) $db->getValue('SELECT p.`id_product` FROM `' . $p . 'product` p
    LEFT JOIN `' . $p . 'product_attribute` a ON (a.`id_product` = p.`id_product`)
    WHERE a.`id_product` IS NULL ORDER BY p.`id_product`');
$oldIds = array_column((array) $db->executeS('SELECT `id_order` FROM `' . $p . 'orders`'), 'id_order');
$max = [];
foreach (['customer', 'address', 'cart'] as $t) {
    $max[$t] = (int) $db->getValue('SELECT MAX(`id_' . $t . '`) FROM `' . $p . $t . '`');
}
// Other staged orders of the test shop stay out of this run.
$parked = array_column((array) $db->executeS('SELECT `id_amazonmarketplacepro_order` AS i FROM `' . $p . 'amazonmarketplacepro_order`
    WHERE `import_status` = \'imported\' AND `id_order` = 0'), 'i');
if ($parked) {
    $db->execute('UPDATE `' . $p . 'amazonmarketplacepro_order` SET `import_status` = \'zz_parked\'
        WHERE `id_amazonmarketplacepro_order` IN (' . implode(',', array_map('intval', $parked)) . ')');
}
$noStock = $db->executeS('SELECT * FROM `' . $p . 'configuration` WHERE `name` IN (\'AMZPRO_SKIP_NO_STOCK\', \'AMZPRO_TAX_MODE\')');

/** Stage one order with one line. */
function stage($amazonId, $qty, $net, $tax, $title, $idProduct, $idShop)
{
    $db = Db::getInstance();
    $now = date('Y-m-d H:i:s');
    $db->insert('amazonmarketplacepro_order', ['amazon_order_id' => $amazonId, 'purchase_date' => $now,
        'order_status' => 'Unshipped', 'order_total' => $net + $tax + 9.95, 'currency' => 'EUR',
        'buyer_email' => strtolower($amazonId) . '@example.test', 'buyer_name' => 'Zoe', 'marketplace_id' => 'A13V1IB3VIYZZH',
        'fulfillment_channel' => 'MFN', 'shipping_total' => 8.36, 'shipping_tax' => 1.59, 'order_tax' => $tax,
        'ship_country_code' => 'FR', 'items_matched' => 1, 'id_order' => 0, 'import_status' => 'imported',
        'id_shop' => $idShop, 'date_add' => $now, 'date_upd' => $now]);
    $id = (int) $db->Insert_ID();
    $db->insert('amazonmarketplacepro_order_item', ['id_amazonmarketplacepro_order' => $id, 'amazon_order_id' => $amazonId,
        'order_item_id' => '1' . $id, 'seller_sku' => 'ZZ', 'title' => pSQL($title), 'quantity' => $qty, 'item_price' => $net,
        'item_tax' => $tax, 'currency' => 'EUR', 'id_product' => $idProduct, 'match_status' => 'matched']);

    return $id;
}
function staged($id)
{
    return Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_order`
        WHERE `id_amazonmarketplacepro_order` = ' . (int) $id);
}
function orderCount()
{
    return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders`');
}

try {
    AmzproShop::set('AMZPRO_SKIP_NO_STOCK', '0');
    $idState = (int) Configuration::get('PS_OS_PAYMENT');
    foreach (['amazon', 'ps_rules'] as $mode) {
        AmzproShop::set('AMZPRO_TAX_MODE', $mode);
        foreach ([3, 6, 7] as $qty) {
            $id = stage('ZZT-' . $mode . '-' . $qty, $qty, 37.69, 7.16, 'ZZ', $idProduct, $idShop);
            $before = orderCount();
            $creator = new AmazonOrderCreator(0, $idState, 0, $idShop);
            $error = '';
            try {
                $s = $creator->createAllPending();
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
            check("$mode, $qty pieces: no error", $error, '');
            $row = staged($id);
            $line = $db->getRow('SELECT * FROM `' . $p . 'order_detail` WHERE `id_order` = ' . (int) $row['id_order']);
            check("$mode, $qty pieces: one order, linked", [orderCount() - $before, $row['import_status'], (int) $row['id_order'] > 0], [1, 'created', true]);
            check("$mode, $qty pieces: its line is there", $line ? (int) $line['product_quantity'] : 0, $qty);
            check("$mode, $qty pieces: line total 44.85", $line ? round((float) $line['total_price_tax_incl'], 2) : 0, 44.85);
            $creator->createAllPending();
            check("$mode, $qty pieces: the next run creates nothing", orderCount() - $before, 1);
        }
    }

    // A line PrestaShop refuses, and a product deleted since: no empty order, a clear error, and the
    // orders after it are still created.
    AmzproShop::set('AMZPRO_TAX_MODE', 'amazon');
    $bad = stage('ZZT-BAD', 1, -5, 0, 'ZZ', $idProduct, $idShop);
    $gone = stage('ZZT-GONE', 1, 10, 2, 'ZZ', 99999999, $idShop);
    $good = stage('ZZT-GOOD', 1, 10, 2, 'ZZ', $idProduct, $idShop);
    $before = orderCount();
    $customers = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'customer`');
    $creator = new AmazonOrderCreator(0, $idState, 0, $idShop);
    $s = $creator->createAllPending();
    check('refused line: no empty order is left', [(int) staged($bad)['id_order'], orderCount() - $before], [0, 1]);
    check('refused line: no customer either', (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'customer`') - $customers, 1);
    check('deleted product: no empty order is left', (int) staged($gone)['id_order'], 0);
    check('both reported with their order numbers', [$s['failed'], strpos(implode('', $s['errors']), 'ZZT-BAD') !== false,
        strpos(implode('', $s['errors']), 'ZZT-GONE') !== false], [2, true, true]);
    check('the next order is created', staged($good)['import_status'], 'created');

    // The task says so in the log instead of "OK".
    $runner = new AmazonTaskRunner();
    $r = $runner->run('create_orders');
    check('task: a failed order is an error', [$r['success'], strpos((string) $r['error'], 'ZZT-BAD') !== false], [false, true]);

    // A task that throws does not take the others down.
    $probe = new ReflectionMethod('AmazonTaskRunner', 'guard');
    $probe->setAccessible(true);
    $r = $probe->invoke($runner, 'zz', function () {
        throw new PrestaShopException('zz broke');
    });
    check('a task that throws returns an error', [$r['success'], $r['error']], [false, 'zz broke']);
} finally {
    $ids = array_diff(array_column((array) $db->executeS('SELECT `id_order` FROM `' . $p . 'orders`'), 'id_order'), $oldIds);
    foreach ($ids as $i) {
        $i = (int) $i;
        $ref = $db->getValue('SELECT `reference` FROM `' . $p . 'orders` WHERE `id_order` = ' . $i);
        $db->execute('DELETE t FROM `' . $p . 'order_detail_tax` t INNER JOIN `' . $p . 'order_detail` d ON (d.`id_order_detail` = t.`id_order_detail`) WHERE d.`id_order` = ' . $i);
        foreach (['order_detail', 'order_history', 'order_carrier', 'order_invoice', 'order_invoice_payment', 'orders'] as $t) {
            $db->execute('DELETE FROM `' . $p . $t . '` WHERE `id_order` = ' . $i);
        }
        $db->execute('DELETE FROM `' . $p . 'order_payment` WHERE `order_reference` = \'' . pSQL($ref) . '\'');
    }
    $db->execute('DELETE FROM `' . $p . 'cart_product` WHERE `id_cart` > ' . $max['cart']);
    $db->execute('DELETE FROM `' . $p . 'customer_group` WHERE `id_customer` > ' . $max['customer']);
    foreach ($max as $t => $m) {
        $db->execute('DELETE FROM `' . $p . $t . '` WHERE `id_' . $t . '` > ' . $m);
    }
    $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_order_item` WHERE `amazon_order_id` LIKE \'ZZT-%\'');
    $db->execute('DELETE FROM `' . $p . 'amazonmarketplacepro_order` WHERE `amazon_order_id` LIKE \'ZZT-%\'');
    $db->execute('UPDATE `' . $p . 'amazonmarketplacepro_order` SET `import_status` = \'imported\' WHERE `import_status` = \'zz_parked\'');
    $db->execute('DELETE FROM `' . $p . 'configuration` WHERE `name` IN (\'AMZPRO_SKIP_NO_STOCK\', \'AMZPRO_TAX_MODE\')');
    foreach ((array) $noStock as $r) {
        $db->insert('configuration', array_map(function ($v) {
            return $v === null ? null : pSQL($v, true);
        }, $r), true);
    }
    Configuration::loadConfiguration();
}
done();
