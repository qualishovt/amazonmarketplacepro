<?php
/**
 * IntelliPresta relay — the signed "state" of a connection.
 *
 * The same file serves the Amazon relay (/spapi/) and the eBay relay (/ebay/).
 * Keep the two copies identical; tools/test/connect-flow.py compares them.
 *
 * THE ATTACK. The marketplace returns the merchant with a one-time code and a
 * "state" naming the shop that gets the token. If anyone could write a state,
 * a forged consent link could name an attacker's shop.
 *
 * THE DEFENCE. Four things must hold before a code is exchanged:
 *
 *   signed   only this relay can write a state (HMAC-SHA256);
 *   bound    the state belongs to the browser that started the connection, by
 *            a cookie. A signature alone is not enough: an attacker could ask
 *            the relay to sign a state for their own shop and send the link to
 *            a merchant. That link does not work in the merchant's browser;
 *   fresh    it expires after ten minutes;
 *   unused   it works once.
 *
 * What is left is a merchant who opens our own start page from a stranger's
 * link and confirms a shop that is not theirs. The relay cannot know whose shop
 * it is, so both pages show its full address and ask.
 *
 * PHP 5.6+ compatible.
 */

define('IPRESTA_CONNECT_TTL', 600);
define('IPRESTA_CONNECT_COOKIE', 'ipresta_connect');

function ipresta_connect_b64($raw)
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

/** @return string random hex, $bytes long before encoding */
function ipresta_connect_random($bytes)
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes($bytes));
    }
    $raw = openssl_random_pseudo_bytes($bytes, $strong);
    if ($raw === false || !$strong) {
        throw new Exception('No cryptographically strong random source available.');
    }

    return bin2hex($raw);
}

/**
 * The cookie belongs to one host name. A page opened with "www." continues on
 * the name without it, so that start and return always use the same one.
 */
function ipresta_connect_one_host()
{
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('/^www\.([a-z0-9.-]+)$/iD', $host, $m)) {
        header('Location: https://' . $m[1] . $_SERVER['REQUEST_URI'], true, 302);
        exit;
    }
}

/**
 * The browser's own random value, or '' when it has none.
 *
 * @return string
 */
function ipresta_connect_browser()
{
    $v = isset($_COOKIE[IPRESTA_CONNECT_COOKIE]) ? $_COOKIE[IPRESTA_CONNECT_COOKIE] : '';

    return (is_string($v) && preg_match('/^[0-9a-f]{64}$/D', $v)) ? $v : '';
}

/**
 * Give the browser its value, or renew the one it has (so that two shops can
 * be connected in two tabs). Sent before any output.
 *
 * SameSite=Lax: the cookie comes back when the marketplace returns the
 * merchant here, which is an ordinary page load, but not on a form another
 * site submits. setcookie() cannot set it before PHP 7.3, hence the header.
 *
 * @return string
 */
function ipresta_connect_set_browser()
{
    $v = ipresta_connect_browser();
    if ($v === '') {
        $v = ipresta_connect_random(32);
    }
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
    $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
    header('Set-Cookie: ' . IPRESTA_CONNECT_COOKIE . '=' . $v . '; Max-Age=' . (2 * IPRESTA_CONNECT_TTL)
        . '; Path=' . $path . '; HttpOnly; SameSite=Lax' . ($https ? '; Secure' : ''), false);

    return $v;
}

/**
 * Sign a state for one step of the connection.
 *
 * @param array  $data    what to carry; 'r' is the shop's address, 'n' its nonce
 * @param string $step    'confirm' (our own form) or 'consent' (through the marketplace)
 * @param string $browser from ipresta_connect_set_browser()
 * @param string $key
 * @return string
 */
function ipresta_connect_sign($data, $step, $browser, $key)
{
    $data['step'] = $step;
    $data['b'] = hash('sha256', $browser);
    $data['exp'] = time() + IPRESTA_CONNECT_TTL;
    $data['id'] = ipresta_connect_random(16);
    $body = ipresta_connect_b64(json_encode($data));

    return $body . '.' . ipresta_connect_b64(hash_hmac('sha256', $body, $key, true));
}

/**
 * Check a state. Nothing in it is used before the signature has been checked.
 *
 * @return array|string the data, or why it was refused: 'unsigned', 'invalid',
 *                      'expired' or 'browser'
 */
function ipresta_connect_verify($state, $step, $key)
{
    $state = is_string($state) ? $state : '';
    if (strpos($state, '.') === false) {
        // What modules sent before the relay signed states.
        $old = json_decode((string) base64_decode(strtr($state, '-_', '+/')), true);

        return (is_array($old) && isset($old['r'], $old['n'])) ? 'unsigned' : 'invalid';
    }
    $parts = explode('.', $state);
    if (count($parts) !== 2
        || !hash_equals(ipresta_connect_b64(hash_hmac('sha256', $parts[0], $key, true)), $parts[1])) {
        return 'invalid';
    }
    $data = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/')), true);
    if (!is_array($data) || !isset($data['step'], $data['b'], $data['exp'], $data['id'])
        || $data['step'] !== $step) {
        return 'invalid';
    }
    if ((int) $data['exp'] < time()) {
        return 'expired';
    }
    $browser = ipresta_connect_browser();
    if ($browser === '' || !hash_equals((string) $data['b'], hash('sha256', $browser))) {
        return 'browser';
    }

    return $data;
}

/**
 * Mark a state as used. Only its random id and the time are kept, for as long
 * as the state could still be valid.
 *
 * Refuses when it cannot keep the record: a state that might be used twice is
 * not accepted. The directory must be outside the web root, as for the
 * scheduler's registry.
 *
 * @param string $id
 * @return bool|null true = first use, false = used before, null = cannot tell
 */
function ipresta_connect_use($id)
{
    $dir = getenv('IPRESTA_CONNECT_DIR');
    if (!$dir) {
        $home = getenv('HOME');
        if (!$home) {
            return null;
        }
        $dir = rtrim($home, '/\\') . '/ipresta-connect';
    }
    if (preg_match('#(^|/)(public_html|www|htdocs|public)(/|$)#i', str_replace('\\', '/', $dir))
        || !preg_match('/^[0-9a-f]{32}$/D', (string) $id)) {
        return null;
    }
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return null;
    }

    foreach ((array) glob($dir . '/*.used') as $old) {
        if (@filemtime($old) < time() - 2 * IPRESTA_CONNECT_TTL) {
            @unlink($old);
        }
    }

    // "x" creates the file or fails, so of two simultaneous requests one wins.
    $file = $dir . '/' . $id . '.used';
    $h = @fopen($file, 'x');
    if ($h === false) {
        return is_file($file) ? false : null;
    }
    fclose($h);
    @chmod($file, 0600);

    return true;
}

/**
 * What to tell the merchant when a connection is refused.
 *
 * @param string $why     from ipresta_connect_verify(), or 'used' / 'storage'
 * @param string $module  e.g. "Amazon Marketplace Pro"
 * @param string $version the first version that uses start.php
 * @return array array(title, message)
 */
function ipresta_connect_refusal($why, $module, $version)
{
    switch ($why) {
        case 'unsigned':
            return array('Please update the module', 'Your shop uses an older version of ' . $module
                . '. For your security, new connections need version ' . $version . ' or later. '
                . 'Update the module, then connect again. Nothing has been sent.');
        case 'expired':
            return array('The connection has expired', 'More than ten minutes passed since you started it. '
                . 'Nothing has been sent.');
        case 'browser':
            return array('The connection was not started in this browser', 'If someone sent you this link, '
                . 'do not use it. Otherwise start again from your PrestaShop and stay in the same browser. '
                . 'Nothing has been sent.');
        case 'used':
            return array('The connection link was already used', 'Each link works only once. Nothing has been sent.');
        case 'storage':
            return array('The connection service is not available', 'Nothing has been sent.');
        default:
            return array('Invalid request', 'The connection request is missing or has been changed. '
                . 'Nothing has been sent.');
    }
}
