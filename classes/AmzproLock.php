<?php
/**
 * Amazon Marketplace Pro
 *
 * NOTICE OF LICENCE
 *
 * This software is commercial and licensed, not sold. The licence is
 * bundled with this package in the file LICENSE.txt. Redistribution,
 * resale and publication of the source are prohibited.
 *
 *  @author    IntelliPresta
 *  @copyright 2026 IntelliPresta
 *  @license   Proprietary. See LICENSE.txt - redistribution prohibited.
 */

/*
 * Locks that hold across requests, for work that must not run twice at the
 * same time: creating orders, refunds, feeds, invoices.
 *
 * One row per lock in a small table. MySQL decides who gets it, in a single
 * statement, so two requests cannot both succeed. GET_LOCK() is not used:
 * before MySQL 5.7 a second one silently releases the first.
 *
 * A lock expires, so a request that dies cannot block the work for ever.
 * Times are the database server's, the same for every web server.
 *
 * PHP 5.6+ compatible.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/AmzproCrypto.php';
require_once dirname(__FILE__) . '/AmazonI18n.php';

class AmzproLock
{
    /** @var array name => owner, the locks this request holds */
    private static $held = [];

    /** @var bool */
    private static $ready = false;

    /**
     * Take a lock, without waiting.
     *
     * @param string $name
     * @param int $ttl seconds after which it counts as abandoned
     *
     * @return bool
     */
    public static function acquire($name, $ttl = 900)
    {
        if (isset(self::$held[$name])) {
            return false;
        }
        $owner = bin2hex(AmzproCrypto::randomBytes(16));
        if (!self::take($name, $owner, $ttl)) {
            return false;
        }
        self::$held[$name] = $owner;

        return true;
    }

    /** Give back a lock this request holds. */
    public static function release($name)
    {
        if (!isset(self::$held[$name])) {
            return;
        }
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'amzpro_lock`
            WHERE `name` = \'' . pSQL($name) . '\' AND `owner` = \'' . pSQL(self::$held[$name]) . '\'');
        unset(self::$held[$name]);
    }

    /**
     * True the first time $name is used within $ttl seconds, false after
     * that. For values that work once.
     *
     * @return bool
     */
    public static function once($name, $ttl)
    {
        return self::take($name, bin2hex(AmzproCrypto::randomBytes(16)), $ttl);
    }

    /**
     * Run $callable while holding a lock and return its result, or $busy when
     * another request holds it.
     *
     * @param string $name
     * @param callable $callable
     * @param mixed $busy
     * @param int $ttl
     *
     * @return mixed
     */
    public static function run($name, $callable, $busy, $ttl = 900)
    {
        if (!self::acquire($name, $ttl)) {
            return $busy;
        }
        try {
            return call_user_func($callable);
        } finally {
            self::release($name);
        }
    }

    /** What to tell the merchant when the work is already running. */
    public static function busyMessage()
    {
        return AmazonI18n::get()->l('This is already running. Try again in a few minutes.', 'amzprolock');
    }

    /** Released when the request ends, even after a fatal error. */
    public static function releaseAll()
    {
        foreach (array_keys(self::$held) as $name) {
            self::release($name);
        }
    }

    private static function take($name, $owner, $ttl)
    {
        self::ensureTable();
        $db = Db::getInstance();
        $values = '\'' . pSQL($name) . '\', \'' . pSQL($owner) . '\', UNIX_TIMESTAMP() + ' . (int) $ttl;
        $db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'amzpro_lock` (`name`, `owner`, `expires_at`)
            VALUES (' . $values . ')');
        if ((int) $db->Affected_Rows() === 1) {
            return true;
        }
        // Taken already: ours only if that one has expired.
        $db->execute('UPDATE `' . _DB_PREFIX_ . 'amzpro_lock`
            SET `owner` = \'' . pSQL($owner) . '\', `expires_at` = UNIX_TIMESTAMP() + ' . (int) $ttl . '
            WHERE `name` = \'' . pSQL($name) . '\' AND `expires_at` < UNIX_TIMESTAMP()');

        return (int) $db->Affected_Rows() === 1;
    }

    private static function ensureTable()
    {
        if (self::$ready) {
            return;
        }
        Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'amzpro_lock` (
            `name` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `owner` CHAR(32) CHARACTER SET ascii NOT NULL,
            `expires_at` INT(11) UNSIGNED NOT NULL,
            PRIMARY KEY (`name`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8;');
        // One-time values leave their row behind; tidy up after a day.
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'amzpro_lock`
            WHERE `expires_at` < UNIX_TIMESTAMP() - 86400');
        self::$ready = true;
        register_shutdown_function(['AmzproLock', 'releaseAll']);
    }
}
