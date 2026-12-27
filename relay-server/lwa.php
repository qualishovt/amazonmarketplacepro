<?php
/**
 * IntelliPresta SP-API OAuth relay — shared LWA helpers.
 * PHP 5.6+ compatible, cURL only.
 */

if (!file_exists(dirname(__FILE__) . '/config.php')) {
    http_response_code(500);
    header('Content-Type: application/json');
    exit(json_encode(array('error' => 'relay_not_configured', 'error_description' => 'config.php is missing on the relay server.')));
}
require_once dirname(__FILE__) . '/config.php';
require_once dirname(__FILE__) . '/connect-state.php';
require_once dirname(__FILE__) . '/secrets.php';

// The PHP version is not shown, whatever the server's own setting is.
header_remove('X-Powered-By');

define('IPRESTA_LWA_TOKEN_URL', 'https://api.amazon.com/auth/o2/token');

/**
 * POST to Amazon's LWA token endpoint.
 *
 * Amazon issues refresh tokens per app client, so the sandbox app and the
 * production app each need their own credential pair here — a token minted
 * for one is rejected by the other.
 *
 * @param array $params  form fields (grant_type etc.)
 * @param bool  $sandbox use the sandbox app client's credentials
 * @return array array('status' => int, 'data' => array|null, 'raw' => string)
 */
function ipresta_lwa_request($params, $sandbox = false)
{
    if ($sandbox) {
        if (!defined('IPRESTA_LWA_SANDBOX_CLIENT_ID') || IPRESTA_LWA_SANDBOX_CLIENT_ID === '') {
            return array(
                'status' => 500,
                'data' => array(
                    'error' => 'sandbox_not_configured',
                    'error_description' => 'No sandbox app credentials are configured on the relay.',
                ),
                'raw' => '',
            );
        }
        $params['client_id'] = IPRESTA_LWA_SANDBOX_CLIENT_ID;
        $params['client_secret'] = ipresta_secret('IPRESTA_LWA_SANDBOX_CLIENT_SECRET');
    } else {
        $params['client_id'] = IPRESTA_LWA_CLIENT_ID;
        $params['client_secret'] = ipresta_secret('IPRESTA_LWA_CLIENT_SECRET');
    }

    // A decryption failure must not fall through as an empty secret - LWA
    // would answer invalid_client and send us hunting the wrong problem.
    if ($params['client_secret'] === '') {
        return array(
            'status' => 500,
            'data' => array(
                'error' => 'secret_unavailable',
                'error_description' => 'The relay could not read its LWA client secret. '
                    . 'Check the master key configuration.',
            ),
            'raw' => '',
        );
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, IPRESTA_LWA_TOKEN_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
    ));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return array('status' => 0, 'data' => null, 'raw' => 'cURL error: ' . $err);
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode($raw, true);
    return array('status' => $status, 'data' => is_array($data) ? $data : null, 'raw' => $raw);
}

/**
 * The key that signs a connection's state (connect-state.php).
 *
 * Derived from the app's client secret, which only this server has, so there
 * is no further secret to store. A new client secret makes connections in
 * progress fail; the merchant starts again.
 *
 * @return string
 */
function ipresta_state_key()
{
    $secret = ipresta_secret('IPRESTA_LWA_CLIENT_SECRET');
    if ($secret === '') {
        ipresta_refuse('storage');
    }

    return hash_hmac('sha256', 'ipresta-connect-state-v1', $secret, true);
}

/** Stop a connection and say why. */
function ipresta_refuse($why)
{
    list($title, $message) = ipresta_connect_refusal($why, 'Amazon Marketplace Pro', '1.7.0');
    ipresta_error_page($title, $message);
}

/**
 * Decode the request the module sends to start.php. Anyone can write one: it
 * says who asks, and proves nothing.
 *
 * @return array|null array('r' => return url, 'n' => nonce, 's' => sandbox bool) or null
 */
function ipresta_decode_state($state)
{
    $json = base64_decode(strtr((string) $state, '-_', '+/'), true);
    if ($json === false) {
        return null;
    }
    $data = json_decode($json, true);
    if (!is_array($data) || empty($data['r']) || empty($data['n'])
        || !is_string($data['r']) || !is_string($data['n'])) {
        return null;
    }
    $url = (string) $data['r'];
    if (!ipresta_is_shop_return_url($url)) {
        return null;
    }
    return array(
        'r' => $url,
        'n' => (string) $data['n'],
        's' => !empty($data['s']),
    );
}

/**
 * Is this the address of our module's own connection page in a shop?
 *
 * HTTPS only, because a refresh token is sent there; plain HTTP is accepted
 * for a shop on the merchant's own computer. The path must be the module's
 * own page, in either form PrestaShop builds it, so that a redirect script on
 * a well-known site cannot be used to pass the token on. That page is "oauth"
 * in Amazon Marketplace Pro and "amazonoauth" in Marketplaces Pro, the suite;
 * only these two pairs are accepted.
 *
 * This says the address has the right form, not that the shop is genuine. The
 * merchant confirms that on the pages start.php and callback.php show.
 *
 * @param string $url
 * @return bool
 */
function ipresta_is_shop_return_url($url)
{
    // Characters browsers drop or rewrite, so that what is checked here is
    // what the browser will open.
    if (preg_match('/[\x00-\x20\x7f-\xff\\\\#<>"\']/', $url)) {
        return false;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])
        || isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/i', $parts['host'])) {
        return false;
    }

    $scheme = strtolower($parts['scheme']);
    $local = in_array(strtolower($parts['host']), array('localhost', '127.0.0.1'), true);
    if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
        return false;
    }

    $pages = array(
        'amazonmarketplacepro' => 'oauth',
        'marketplacespro' => 'amazonoauth',
    );

    $path = isset($parts['path']) ? $parts['path'] : '/';
    if (preg_match('#/module/([a-z]+)/([a-z]+)/?$#D', $path, $m)
        && isset($pages[$m[1]]) && $pages[$m[1]] === $m[2]) {
        return true;
    }

    $query = array();
    parse_str(isset($parts['query']) ? $parts['query'] : '', $query);

    return preg_match('#/(?:index\.php)?$#', $path)
        && isset($query['fc'], $query['module'], $query['controller'])
        && $query['fc'] === 'module'
        && is_string($query['module'])
        && isset($pages[$query['module']])
        && $query['controller'] === $pages[$query['module']];
}

/**
 * Show the merchant which shop the result goes to, and send it there as a POST
 * when they press the button. Nothing leaves this page by itself.
 *
 * @param string $title
 * @param string $url     the shop's return address, already checked
 * @param string $lead    the sentence above the shop's address
 * @param string $button
 * @param array  $fields  posted to the shop
 * @param string $warn    what to do if it is not their shop; '' for no warning
 * @param string $action  where the form goes; the shop when empty
 */
function ipresta_handover_page($title, $url, $lead, $button, $fields, $warn, $action = '')
{
    $parts = parse_url($url);
    $shop = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $e = function ($s) {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    };

    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . $e($title) . '</title>'
        . '<link rel="stylesheet" href="login.css"></head><body><div class="card">'
        . '<h1>' . $e($title) . '</h1><p>' . $e($lead) . '</p>'
        . '<p class="shop">' . $e($shop) . '</p>'
        . '<p class="address">Full address: ' . $e($url) . '</p>'
        . '<form method="post" action="' . $e($action !== '' ? $action : $url) . '">';
    foreach ($fields as $name => $value) {
        echo '<input type="hidden" name="' . $e($name) . '" value="' . $e($value) . '">';
    }
    echo '<button type="submit">' . $e($button) . '</button></form>';
    if ($warn !== '') {
        echo '<p class="warn"><strong>Not your shop, or you did not start this from your own PrestaShop?</strong> '
            . $warn . '</p>';
    }
    echo '</div></body></html>';
    exit;
}

/** Minimal HTML error page (shown to the merchant mid-flow). */
function ipresta_error_page($title, $message)
{
    http_response_code(400);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<link rel="stylesheet" href="login.css">'
        . '</head><body><h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p>Please return to your PrestaShop admin and try again, or contact support@intellipresta.com.</p>'
        . '</body></html>';
    exit;
}
