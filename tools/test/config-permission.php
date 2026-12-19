<?php
/**
 * Finding 14: an employee who may only view modules can open the settings
 * page, but nothing on it runs for them.
 *
 *     php tools/test/config-permission.php <shop root>
 */
require __DIR__ . '/bootstrap.php';
require_once _PS_MODULE_DIR_ . 'amazonmarketplacepro/amazonmarketplacepro.php';

// Every action name in the dispatcher is recognised as an action.
$source = Tools::file_get_contents(_PS_MODULE_DIR_ . 'amazonmarketplacepro/amazonmarketplacepro.php');
preg_match_all("/isSubmit\\('([A-Za-z_]+)'\\)|'(ajax[A-Z][A-Za-z]+)' => 'run/", $source, $m);
$names = array_unique(array_filter(array_merge($m[1], $m[2])));
$_SERVER['REQUEST_METHOD'] = 'GET';
$missed = [];
foreach ($names as $name) {
    $_GET = [$name => '1'];
    // A settings field read only while saving, not an action of its own.
    if ($name !== 'mkpro_regenerate_cron_token' && !AmazonMarketplacePro::isActionRequest()) {
        $missed[] = $name;
    }
}
check('actions found in the dispatcher', count($names) > 60, true);
check('actions not recognised', $missed, []);

$_GET = ['configure' => 'amazonmarketplacepro', 'mkpro_connected' => '1'];
check('opening the page is not an action', AmazonMarketplacePro::isActionRequest(), false);
$_SERVER['REQUEST_METHOD'] = 'POST';
check('any POST is an action', AmazonMarketplacePro::isActionRequest(), true);

// A profile without the right to configure the module.
$context = Context::getContext();
$context->employee = new Employee();
$context->employee->id = 999999;
$context->employee->id_profile = 999999;
$module = Module::getInstanceByName('amazonmarketplacepro');
$key = AmazonSpApiClient::refreshTokenKey();
$before = AmzproShop::get($key);
$_POST = ['mkproDisconnectAmazon' => '1', 'mkpro_id_shop' => (string) AmzproShop::id()];
$html = $module->getContent();
check('disconnect refused', strpos($html, 'alert-danger') !== false && strpos($html, 'submitMkproSettings') === false, true);
// Compared here so that check() never prints a token.
check('the Amazon token is untouched', AmzproShop::get($key) === $before, true);
done();
