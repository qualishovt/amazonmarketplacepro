<?php
/**
 * The relay hands a refresh token only to the module's own page, over HTTPS:
 * "oauth" in Amazon Marketplace Pro, "amazonoauth" in the suite Marketplaces Pro.
 * The scheduler takes the cron address of either.
 *
 *     php tools/test/relay-state.php
 */
define('IPRESTA_LWA_CLIENT_ID', 'x');
$src = file_get_contents(__DIR__ . '/../../relay-server/lwa.php');
// The functions without the config.php that only exists on the server.
eval(substr($src, strpos($src, 'function ipresta_lwa_request') ));

$M = '/module/amazonmarketplacepro/oauth';
$Q = 'fc=module&module=amazonmarketplacepro&controller=oauth';
$SM = '/module/marketplacespro/amazonoauth';
$SQ = 'fc=module&module=marketplacespro&controller=amazonoauth';
$cases = [
    // Marketplaces Pro, and nothing between the two modules.
    ["https://shop.example$SM", true], ["https://shop.example/sub/fr$SM/", true], ["http://localhost:8080$SM", true],
    ["https://shop.example/index.php?$SQ", true], ["https://shop.example/shop/?$SQ&id_lang=1", true],
    ['https://shop.example/module/marketplacespro/oauth', false], ['https://shop.example/module/amazonmarketplacepro/amazonoauth', false],
    ['https://shop.example/index.php?fc=module&module=marketplacespro&controller=oauth', false],
    ['https://shop.example/index.php?fc=module&module=amazonmarketplacepro&controller=amazonoauth', false],
    ['https://shop.example/module/marketplacespro/ebayoauth', false], ['https://shop.example/module/othermodule/amazonoauth', false],
    ['https://shop.example/index.php?fc=module&module[]=marketplacespro&controller=amazonoauth', false],
    ['https://shop.example/index.php?fc=module&module=marketplacespro&controller[]=amazonoauth', false],
    ["https://shop.example$SM/x", false], ["https://shop.example/x?u=$SM", false], ["https://shop.example/redirect.php?$SQ", false],
    ["http://shop.example$SM", false], ["https://shop.example@evil.example$SM", false], ["https://evil.example#$SM", false],
    ["https://shop.example$M", true], ["https://shop.example/en$M", true], ["https://shop.example/sub/fr$M", true],
    ["https://shop.example/index.php?$Q", true], ["https://shop.example/index.php?$Q&id_lang=1", true],
    ["https://shop.example/shop/?$Q", true], ["https://shop.example:8443$M", true], ["https://xn--mller-kva.example$M", true],
    ["http://localhost:8080/index.php?$Q", true], ["http://127.0.0.1$M", true],
    ["http://shop.example$M", false], ["https://attacker.example/steal", false], ["https://shop.example/redirect?url=https://evil.example$M", false],
    ["https://shop.example@evil.example$M", false], ["https://evil.example#$M", false], ["https://evil.example\\@shop.example$M", false],
    ["https://shop.example/other?module=x&fc=module&controller=oauth", false], ["https://shop.example/redirect.php?$Q&u=https://evil.example", false],
    ["http://localhost.evil.example$M", false], ["javascript:alert(1)//$M", false], ["//evil.example$M", false],
    ["https://shop.example\"><script>$M", false], ["https://shop.example\r\nX: y$M", false], ['', false],
];
$bad = 0;
foreach ($cases as $c) {
    $state = rtrim(strtr(base64_encode(json_encode(['r' => $c[0], 'n' => '1.a', 's' => 0])), '+/', '-_'), '=');
    $ok = (ipresta_decode_state($state) !== null) === $c[1];
    $bad += $ok ? 0 : 1;
    echo($ok ? 'ok   ' : 'FAIL ') . ($c[1] ? 'accept ' : 'refuse ') . json_encode($c[0], JSON_UNESCAPED_SLASHES) . "\n";
}
foreach (['', '%%%', base64_encode('[]'), base64_encode('{"r":["x"],"n":"1"}'), base64_encode('{"r":"https://a.example' . $M . '","n":["1"]}')] as $s) {
    $r = @ipresta_decode_state($s);
    $ok = $r === null;
    $bad += $ok ? 0 : 1;
    echo($ok ? 'ok   ' : 'FAIL ') . 'refuse malformed ' . $s . "\n";
}

// The scheduler looks at where an address leads, not at the module's name. A
// numeric host keeps DNS out of the test.
require __DIR__ . '/../../relay-server/schedule-store.php';
foreach (['amazonmarketplacepro/cron', 'marketplacespro/amazoncron', 'marketplacespro/cdiscountcron'] as $page) {
    list($module, $controller) = explode('/', $page);
    foreach (["/module/$page", "/index.php?fc=module&module=$module&controller=$controller"] as $path) {
        foreach (['https://8.8.8.8' => true, 'http://8.8.8.8' => false, 'https://10.0.0.1' => false] as $host => $want) {
            $ok = (ScheduleStore::rejectUrl($host . $path) === null) === $want;
            $bad += $ok ? 0 : 1;
            echo($ok ? 'ok   ' : 'FAIL ') . ($want ? 'schedule ' : 'refuse ') . $host . $path . "\n";
        }
    }
}
echo $bad ? "\n$bad FAILED\n" : "\nall passed\n";
exit($bad ? 1 : 0);
