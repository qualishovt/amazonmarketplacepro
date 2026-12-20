<?php
/**
 * The fixes for the penetration test of December 2026 that live in the module:
 * encrypted credentials, locks, refunds, exports, inbox, reports.
 *
 *     php tools/test/hardening.php <shop root>
 */
require __DIR__ . '/bootstrap.php';

AmzproShop::ensureSchema();
AmazonRefundManager::ensureTable();
$db = Db::getInstance();
$p = _DB_PREFIX_;
$idShop = (int) AmzproShop::actingId();
$raw = function ($key) use ($db, $p) {
    $v = [];
    foreach ((array) $db->executeS("SELECT `value` FROM `{$p}configuration` WHERE `name` = '" . pSQL($key) . "'", true, false) as $r) {
        $v[] = (string) $r['value'];
    }

    return $v;
};

// ── INT-02
$c = AmzproCrypto::encrypt('Atzr|secret', 'A');
check('encrypted values do not show the text', strpos($c, 'secret') === false && AmzproCrypto::isEncrypted($c), true);
check('and can be read again', AmzproCrypto::decrypt($c, 'A'), 'Atzr|secret');
check('two encryptions differ', AmzproCrypto::encrypt('x', 'A') !== AmzproCrypto::encrypt('x', 'A'), true);
check('not under another setting\'s name', AmzproCrypto::decrypt($c, 'B'), false);
check('not when changed', AmzproCrypto::decrypt(substr($c, 0, -6) . 'AAAAA=', 'A'), false);
check('old plain values still read', AmzproCrypto::decrypt('plain', 'A'), 'plain');
$saved = [];
foreach (AmzproShop::$secretKeys as $key) {
    $saved[$key] = AmzproShop::get($key);
}
try {
    foreach (AmzproShop::$secretKeys as $key) {
        AmzproShop::set($key, 'value of ' . $key);
        $stored = array_filter($raw($key));
        $plain = array_filter($stored, function ($v) { return !AmzproCrypto::isEncrypted($v); });
        check($key . ' stored encrypted, read back', [count($stored) > 0, count($plain), AmzproShop::get($key)], [true, 0, 'value of ' . $key]);
    }
    // The upgrade of a shop that still has plain values.
    $db->execute("UPDATE `{$p}configuration` SET `value` = 'Atzr|old' WHERE `name` = 'AMZPRO_REFRESH_TOKEN'");
    $m = new ReflectionMethod('AmzproShop', 'encryptStoredSecrets');
    $m->setAccessible(true);
    check('upgrade encrypts', $m->invoke(null), true);
    check('and keeps the value', [AmzproCrypto::isEncrypted($raw('AMZPRO_REFRESH_TOKEN')[0]), AmzproShop::get('AMZPRO_REFRESH_TOKEN')], [true, 'Atzr|old']);
    check('nothing unreadable', AmzproShop::hasUnreadableSecret(), false);
    $db->execute("UPDATE `{$p}configuration` SET `value` = 'amzenc1:" . base64_encode(str_repeat('x', 96)) . "' WHERE `name` = 'AMZPRO_REFRESH_TOKEN'");
    Configuration::loadConfiguration();
    check('an unreadable token counts as not connected, and is reported', [AmzproShop::get('AMZPRO_REFRESH_TOKEN'), AmzproShop::hasUnreadableSecret()], ['', true]);
} finally {
    foreach ($saved as $key => $v) {
        AmzproShop::set($key, (string) $v);
    }
}
$mm = new AmazonMultiMarketplace();
if (!$mm->getMarketplaceConfig('ZZTEST')) {
    $db->execute("DELETE FROM `{$p}amazonmarketplacepro_marketplace_config` WHERE `marketplace_id` = 'ZZTEST'");
    $mm->saveMarketplaceConfig(['marketplace_id' => 'ZZTEST', 'client_id' => 'id', 'client_secret' => 's1', 'refresh_token' => 'Atzr|' . str_repeat('t', 500), 'active' => 0]);
    $row = $db->getRow("SELECT * FROM `{$p}amazonmarketplacepro_marketplace_config` WHERE `marketplace_id` = 'ZZTEST'");
    $cfg = $mm->getMarketplaceConfig('ZZTEST');
    if ($row) {
        check('added marketplace: credentials encrypted and readable', [AmzproCrypto::isEncrypted($row['client_secret']), AmzproCrypto::isEncrypted($row['refresh_token']),
            $cfg['client_secret'], strlen($cfg['refresh_token'])], [true, true, 's1', 505]);
    } else {
        check('marketplace saved for the test', $mm->getLastError(), null);
    }
    $db->execute("DELETE FROM `{$p}amazonmarketplacepro_marketplace_config` WHERE `marketplace_id` = 'ZZTEST'");
}

// ── Locks
check('lock taken', AmzproLock::acquire('zz-test', 60), true);
check('not twice', AmzproLock::acquire('zz-test', 60), false);
AmzproLock::release('zz-test');
check('free after release', AmzproLock::run('zz-test', function () { return 'ran'; }, 'busy'), 'ran');
check('once', [AmzproLock::once('zz-once', 60), AmzproLock::once('zz-once', 60)], [true, false]);
$db->execute("UPDATE `{$p}amzpro_lock` SET `expires_at` = 1 WHERE `name` = 'zz-once'");
check('an abandoned lock can be taken', AmzproLock::once('zz-once', 60), true);
$db->execute("DELETE FROM `{$p}amzpro_lock` WHERE `name` LIKE 'zz-%'");

Module::getInstanceByName('amazonmarketplacepro');
// ── INT-12
check('cron token: 24 hex, new each time', [preg_match('/^[0-9a-f]{24}$/', AmazonMarketplacePro::newCronToken()), AmazonMarketplacePro::newCronToken() !== AmazonMarketplacePro::newCronToken()], [1, true]);

// ── INT-11
foreach (['=1+1' => "'=1+1", '+cmd' => "'+cmd", '@SUM(A1)' => "'@SUM(A1)", '-2+3' => "'-2+3", "\t=1" => "'\t=1",
    '-12.50' => '-12.50', '+49' => '+49', 'Cable - 2 m' => 'Cable - 2 m', '' => ''] as $in => $out) {
    check('spreadsheet cell ' . json_encode((string) $in), AmazonReferenceTool::spreadsheetSafe($in), $out);
}

// ── INT-18
foreach (['x@marketplace.amazon.de' => true, 'a.b@marketplace.amazon.co.uk' => true, 'no-reply@amazon.com' => true,
    'x@marketplace-amazon.de' => false, 'x@amazon.de.evil.example' => false, 'x@evilamazon.de' => false, 'buyer@gmail.com' => false, '' => false] as $from => $want) {
    check('from Amazon? ' . $from, AmazonBuyerInbox::isFromAmazon($from, false), $want);
}
$mail = new AmazonMailMessage("From: x@marketplace.amazon.de\r\nAuthentication-Results: mx; dkim=fail; dmarc=fail\r\n\r\nhi");
check('a forged sender is seen', [$mail->authenticationFailed(), AmazonBuyerInbox::isFromAmazon($mail->fromAddress(), true)], [true, false]);

// ── INT-16
$m = new ReflectionMethod('AmazonReportManager', 'saveReportFile');
$m->setAccessible(true);
$file = $m->invoke(new AmazonReportManager(testClient(), 'A1PA6795UKMFR9'), 'ZZ9', "name\tamount\r\n=1+1\t-5.00\r\n");
check('report file encrypted', strpos(file_get_contents($file), 'amount'), false);
$db->execute("INSERT INTO `{$p}amazonmarketplacepro_report` (`report_id`, `report_type`, `status`, `file_path`, `id_shop`, `date_add`, `date_upd`)
    VALUES ('ZZ9', 'GET_TEST', 'DONE', '" . pSQL($file) . "', $idShop, '2020-01-01 00:00:00', NOW())");
$f = AmazonReportManager::reportFile('ZZ9');
check('download: readable, no formulas, amounts kept', $f['content'], "name\tamount\r\n'=1+1\t-5.00\r\n");
check('old files are deleted', [AmazonReportManager::deleteOldFiles(3000, $idShop), is_file($file), AmazonReportManager::deleteOldFiles(365, $idShop) >= 1, is_file($file)], [0, true, true, false]);
$db->execute("DELETE FROM `{$p}amazonmarketplacepro_report` WHERE `report_id` = 'ZZ9'");

// ── INT-21: Amazon's XML processing report
$xml = '<MessagesSuccessful>0</MessagesSuccessful><MessagesWithError>1</MessagesWithError><MessagesWithWarning>0</MessagesWithWarning>'
    . '<Result><ResultCode>Error</ResultCode><ResultMessageCode>18028</ResultMessageCode><ResultDescription>The data &amp; more</ResultDescription></Result>';
$r = AmazonFeedManager::parseXmlReport($xml);
check('XML report read', [$r['accepted'], $r['errors'], $r['issues'][0]['message']], [0, 1, 'The data & more']);

done();
