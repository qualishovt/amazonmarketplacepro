<?php
/**
 * Amazon Marketplace Pro
 *
 *  @author    IntelliPresta
 *  @copyright 2026 IntelliPresta
 *  @license   Proprietary. See LICENSE.txt - redistribution prohibited.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.7.0 - credentials and report files stored encrypted, locks against
 * parallel runs, refunds recorded before they are sent.
 */
function upgrade_module_1_7_0($module)
{
    require_once dirname(__FILE__) . '/../classes/AmzproShop.php';
    require_once dirname(__FILE__) . '/../classes/AmazonRefundManager.php';
    require_once dirname(__FILE__) . '/../classes/AmazonReportManager.php';

    // Adds what is missing and encrypts what is stored in plain text.
    if (!AmzproShop::ensureSchema()) {
        return false;
    }
    AmazonRefundManager::ensureTable();
    AmazonReportManager::encryptStoredFiles();

    // The relay address is fixed in the code now, and the schedule's lock has
    // its own table.
    Configuration::deleteByName('AMZPRO_RELAY_URL');
    Configuration::deleteByName('AMZPRO_CRON_LOCK');

    return true;
}
