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
 * Encrypts the credentials the module keeps in the shop's database: Amazon
 * tokens and secrets, the cron token and the mailbox password.
 *
 * AES-256-CBC, then HMAC-SHA256 over the result (encrypt-then-MAC). The keys
 * are derived from the shop's own _COOKIE_KEY_, which PrestaShop keeps in a
 * file outside the database, so a copy of the database alone opens nothing.
 * The name of the setting is part of the MAC: one stored value cannot be put
 * in the place of another.
 *
 * GCM is not used because openssl_encrypt() supports it only from PHP 7.1.
 *
 * PHP 5.6+ compatible.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AmzproCrypto
{
    /** Marks an encrypted value; anything else is a value from before 1.7.0. */
    public static $PREFIX = 'amzenc1:';

    /** @return bool */
    public static function isEncrypted($value)
    {
        return strpos((string) $value, self::$PREFIX) === 0;
    }

    /**
     * @param string $plain
     * @param string $name what the value is, e.g. the setting's name
     *
     * @return string '' for an empty value
     *
     * @throws Exception when the server cannot encrypt
     */
    public static function encrypt($plain, $name)
    {
        $plain = (string) $plain;
        if ($plain === '') {
            return '';
        }
        $iv = self::randomBytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', self::key('enc'), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new Exception('Encryption failed.');
        }

        return self::$PREFIX . base64_encode(self::mac($iv . $cipher, $name) . $iv . $cipher);
    }

    /**
     * @param string $stored
     * @param string $name as given to encrypt()
     *
     * @return string|false false when the value cannot be read: it was changed,
     *                      or the shop's _COOKIE_KEY_ is no longer the same
     */
    public static function decrypt($stored, $name)
    {
        $stored = (string) $stored;
        if (!self::isEncrypted($stored)) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, strlen(self::$PREFIX)), true);
        if ($raw === false || strlen($raw) < 64) {
            return false;
        }
        $body = substr($raw, 32);
        if (!hash_equals(self::mac($body, $name), substr($raw, 0, 32))) {
            return false;
        }

        return openssl_decrypt(substr($body, 16), 'aes-256-cbc', self::key('enc'), OPENSSL_RAW_DATA, substr($body, 0, 16));
    }

    /**
     * @param int $length
     *
     * @return string
     *
     * @throws Exception when there is no secure random source
     */
    public static function randomBytes($length)
    {
        if (function_exists('random_bytes')) {
            return random_bytes($length);
        }
        $raw = openssl_random_pseudo_bytes($length, $strong);
        if ($raw === false || !$strong) {
            throw new Exception('No secure random source.');
        }

        return $raw;
    }

    private static function mac($data, $name)
    {
        return hash_hmac('sha256', $name . "\0" . $data, self::key('mac'), true);
    }

    private static function key($use)
    {
        return hash_hmac('sha256', 'amazonmarketplacepro-credentials-v1-' . $use, (string) _COOKIE_KEY_, true);
    }
}
