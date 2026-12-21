<?php
/**
 * 1.7.1: the settings page warns about a connection made before 1.7.0 (no
 * relay key, refused from 1 February 2027) and about a cron line that still
 * sends the token in the address (refused from 1 April 2027).
 *
 *     php tools/test/old-connection-notices.php <shop root>
 */
require __DIR__ . '/bootstrap.php';
require_once _PS_MODULE_DIR_ . 'amazonmarketplacepro/amazonmarketplacepro.php';

$keys = ['AMZPRO_REFRESH_TOKEN', 'AMZPRO_RELAY_KEY', 'AMZPRO_AUTH_MODE', 'AMZPRO_ENVIRONMENT', 'AMZPRO_CRON_ADDRESS_SEEN'];
$saved = [];
foreach ($keys as $k) {
    $saved[$k] = AmzproShop::get($k);
}

$context = Context::getContext();
$context->employee = new Employee(1);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['configure' => 'amazonmarketplacepro'];
$_POST = [];
$module = Module::getInstanceByName('amazonmarketplacepro');
$page = function () use ($module) {
    $html = $module->getContent();

    return [
        strpos($html, 'older version of the module') !== false,
        strpos($html, 'still puts the cron token in the address') !== false,
    ];
};

AmzproShop::set('AMZPRO_AUTH_MODE', 'connect');
AmzproShop::set('AMZPRO_ENVIRONMENT', 'production');
AmzproShop::set('AMZPRO_REFRESH_TOKEN', 'Atzr|test-old-connection');
AmzproShop::set('AMZPRO_RELAY_KEY', '');
AmzproShop::set('AMZPRO_CRON_ADDRESS_SEEN', (string) time());
check('old connection and old cron line: both warnings', $page(), [true, true]);

AmzproShop::set('AMZPRO_RELAY_KEY', str_repeat('a', 64));
AmzproShop::set('AMZPRO_CRON_ADDRESS_SEEN', (string) (time() - 8 * 86400));
check('signed connection, old line not seen for 8 days: no warning', $page(), [false, false]);

AmzproShop::set('AMZPRO_RELAY_KEY', '');
AmzproShop::set('AMZPRO_REFRESH_TOKEN', '');
check('not connected: no warning', $page(), [false, false]);

AmzproShop::set('AMZPRO_REFRESH_TOKEN', 'Atzr|test-old-connection');
AmzproShop::set('AMZPRO_AUTH_MODE', 'manual');
check('own credentials, no relay: no warning', $page(), [false, false]);

foreach ($saved as $k => $v) {
    AmzproShop::set($k, $v === false ? '' : $v);
}
done();
