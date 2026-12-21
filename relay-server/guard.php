<?php
/**
 * IntelliPresta relay — limits, failure log and shop keys.
 *
 * RATE LIMIT. Counts requests per address, per token and per kind in small
 * files, in windows of ten minutes. Addresses and tokens are stored as hashes.
 *
 * FAILURE LOG. One line per refused token or scheduler request, with the time,
 * the caller's address, the first characters of the token's hash and the
 * reason. Never a token. "log-archive.php review" reports on it.
 *
 * SHOP KEYS. When a shop is connected, the relay gives it a key of its own
 * together with the refresh token. The shop signs its token requests with it.
 * A refresh token that leaks on its own is then of no use: the relay refuses
 * it without the signature. The key is derived from the token and one random
 * value this relay makes for itself (shop-keys/.master), so shop keys are not
 * stored; only a marker (the token's hash) says that this token needs one.
 * Not derived from the client secret: that one is renewed every year, and all
 * shops would have to connect again. Shops connected before December 2026 have
 * no marker and go on without a signature until IPRESTA_UNSIGNED_UNTIL; after
 * that they are refused until they connect again. Until then, each unsigned
 * token leaves a dated note in unsigned/, so we can see who still has to.
 *
 * Everything is kept outside the web root, in IPRESTA_CONNECT_DIR.
 *
 * PHP 5.6+ compatible.
 */

define('IPRESTA_WINDOW', 600);
define('IPRESTA_CLOCK', 300);
// From this moment (1 February 2027, UTC) every token request must be signed.
// Shops connected before 1.7.0 have to connect again before then.
if (!defined('IPRESTA_UNSIGNED_UNTIL')) {
    define('IPRESTA_UNSIGNED_UNTIL', 1801440000);
}

/**
 * A folder under the relay's private one, created when missing.
 *
 * @return string|null null when there is no safe place
 */
function ipresta_private_dir($name)
{
    $dir = getenv('IPRESTA_CONNECT_DIR');
    if (!$dir) {
        $home = getenv('HOME');
        if (!$home) {
            return null;
        }
        $dir = rtrim($home, '/\\') . '/ipresta-connect';
    }
    if (preg_match('#(^|/)(public_html|www|htdocs|public)(/|$)#i', str_replace('\\', '/', $dir))) {
        return null;
    }
    $dir .= '/' . $name;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return null;
    }

    return $dir;
}

function ipresta_client_ip()
{
    return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
}

/**
 * Count one request and say whether it is within the limit.
 *
 * @param string $what  what is counted, e.g. "token-ip:1.2.3.4"
 * @param int    $limit requests per ten minutes
 * @param int    $add   0 = only look
 * @return bool
 */
function ipresta_within_limit($what, $limit, $add = 1)
{
    $dir = ipresta_private_dir('rate');
    if ($dir === null) {
        return false;
    }
    // Now and then, remove what is over.
    if (mt_rand(1, 200) === 1) {
        foreach ((array) glob($dir . '/*') as $old) {
            if (@filemtime($old) < time() - 2 * IPRESTA_WINDOW) {
                @unlink($old);
            }
        }
    }
    $h = @fopen($dir . '/' . hash('sha256', $what . '|' . (int) (time() / IPRESTA_WINDOW)), 'c+');
    if (!$h) {
        return false;
    }
    flock($h, LOCK_EX);
    $n = (int) stream_get_contents($h) + $add;
    if ($add) {
        rewind($h);
        ftruncate($h, 0);
        fwrite($h, (string) $n);
    }
    flock($h, LOCK_UN);
    fclose($h);

    return $n <= $limit;
}

/** Note a refused request. */
function ipresta_log_failure($endpoint, $token, $reason)
{
    $dir = ipresta_private_dir('failures');
    if ($dir === null) {
        return;
    }
    $file = $dir . '/' . gmdate('Y-m') . '.log';
    $new = !is_file($file);
    @file_put_contents($file, implode("\t", array(
        gmdate('Y-m-d H:i:s'),
        ipresta_client_ip(),
        $endpoint,
        $token === '' ? '-' : substr(hash('sha256', $token), 0, 12),
        preg_replace('/[^a-z0-9_ -]/i', '', (string) $reason),
    )) . "\n", FILE_APPEND | LOCK_EX);
    if ($new) {
        @chmod($file, 0600);
    }
}

/**
 * The value shop keys are derived from, made on first use.
 *
 * @return string|null
 */
function ipresta_shop_master()
{
    $dir = ipresta_private_dir('shop-keys');
    if ($dir === null) {
        return null;
    }
    $file = $dir . '/.master';
    if (!is_file($file)) {
        // Written aside and linked into place: of two first requests one wins,
        // and nobody reads a half-written file.
        $tmp = $file . '.' . ipresta_connect_random(8);
        if (@file_put_contents($tmp, ipresta_connect_random(32)) !== 64) {
            return null;
        }
        @chmod($tmp, 0600);
        @link($tmp, $file);
        @unlink($tmp);
    }
    $v = trim((string) @file_get_contents($file));

    return preg_match('/^[0-9a-f]{64}$/D', $v) ? $v : null;
}

/** The key a shop signs its token requests with, or null. */
function ipresta_shop_key($refreshToken)
{
    $master = ipresta_shop_master();

    return $master === null ? null
        : hash_hmac('sha256', 'ipresta-shop-key-v1|' . hash('sha256', $refreshToken), $master);
}

/** From now on this token works only with the shop's signature. */
function ipresta_require_shop_key($refreshToken)
{
    $dir = ipresta_private_dir('shop-keys');

    return $dir !== null && @file_put_contents($dir . '/' . hash('sha256', $refreshToken), gmdate('Y-m-d')) !== false;
}

/**
 * Check the signature of a token request.
 *
 * @return string|null null when it may go on, else 'signature', 'unsigned'
 *                     or 'clock'
 */
function ipresta_check_shop_key($refreshToken, $ts, $sig)
{
    $dir = ipresta_private_dir('shop-keys');
    if ($dir === null) {
        return 'signature';
    }
    if ($sig === '' && !is_file($dir . '/' . hash('sha256', $refreshToken))) {
        if (time() >= IPRESTA_UNSIGNED_UNTIL) {
            return 'unsigned';
        }
        $notes = ipresta_private_dir('unsigned');
        if ($notes !== null) {
            @file_put_contents($notes . '/' . substr(hash('sha256', $refreshToken), 0, 16), gmdate('Y-m-d'));
        }

        return null;
    }
    $key = ipresta_shop_key($refreshToken);
    if ($key === null) {
        return 'signature';
    }
    $want = hash_hmac('sha256', $ts . '|' . hash('sha256', $refreshToken), $key);
    if (!preg_match('/^\d{1,12}$/D', $ts) || !hash_equals($want, $sig)) {
        return 'signature';
    }

    return abs(time() - (int) $ts) > IPRESTA_CLOCK ? 'clock' : null;
}
