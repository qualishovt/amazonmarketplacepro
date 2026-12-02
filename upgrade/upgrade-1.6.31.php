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
 * 1.6.31 - size and model name per product; other marketplaces offer a
 * product on its existing Amazon page; the feed follows the same rules as the
 * direct send.
 */
function upgrade_module_1_6_31($module)
{
    require_once dirname(__FILE__) . '/../classes/AmazonProductOverride.php';
    AmazonProductOverride::ensureTable();

    return true;
}
