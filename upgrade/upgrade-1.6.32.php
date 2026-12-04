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
 * 1.6.32 - offers per added marketplace (choice, price, shipping template),
 * shipping templates sent by Amazon's id, GPSR fields in Amazon's structure.
 */
function upgrade_module_1_6_32($module)
{
    require_once dirname(__FILE__) . '/../classes/AmazonProductOverride.php';
    AmazonProductOverride::ensureTable();

    return AmzproShop::ensureSchema();
}
