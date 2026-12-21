<?php
/**
 * IntelliPresta SP-API OAuth relay — access token endpoint.
 *
 * The merchant's module POSTs its refresh token here (server-to-server) and
 * receives a short-lived access token. This is the only ongoing call that
 * needs our client secret; all SP-API data traffic goes directly from the
 * merchant's shop to Amazon.
 *
 * POST refresh_token=<token>[&sandbox=1]
 * ts and sig: the shop's signature, for shops that have a key (guard.php).
 * -> 200 {"access_token": "...", "expires_in": 3600}
 * -> 4xx {"error": "...", "error_description": "..."}
 *
 * LIMITS, per ten minutes: 1200 requests per address, 600 per refresh token,
 * and 20 refused ones per address. Shops behind one hosting address share the
 * first, which is why it is not lower.
 */

require_once dirname(__FILE__) . '/lwa.php';
require_once dirname(__FILE__) . '/guard.php';

header('Content-Type: application/json');
// The answer holds an access token (RFC 6749, section 5.1).
header('Cache-Control: no-store');
header('Pragma: no-cache');
header_remove('X-Powered-By');

/** Refuse, and keep a note of it. */
function ipresta_token_refuse($status, $error, $description, $token, $more = array())
{
    // While an address is over the limit, one line is enough.
    if ($status !== 429 || ipresta_within_limit('token-429:' . ipresta_client_ip(), 1)) {
        ipresta_log_failure('token', $token, $error);
    }
    if ($status !== 429) {
        ipresta_within_limit('token-fail:' . ipresta_client_ip(), 0);
    }
    http_response_code($status);
    if ($status === 429) {
        header('Retry-After: ' . IPRESTA_WINDOW);
    }
    exit(json_encode(array('error' => $error, 'error_description' => $description) + $more));
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(array('error' => 'method_not_allowed', 'error_description' => 'POST only.')));
}

$field = function ($name) {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : '';
};
$refreshToken = $field('refresh_token');

if (!ipresta_within_limit('token-fail:' . ipresta_client_ip(), 20, 0)
    || !ipresta_within_limit('token-ip:' . ipresta_client_ip(), 1200)
    || ($refreshToken !== '' && !ipresta_within_limit('token:' . $refreshToken, 600))) {
    ipresta_token_refuse(429, 'too_many_requests', 'Too many requests. Try again in ten minutes.', $refreshToken);
}
if ($refreshToken === '' || strpos($refreshToken, 'Atzr|') !== 0 || strlen($refreshToken) > 2048) {
    ipresta_token_refuse(400, 'invalid_request', 'Missing or malformed refresh_token.', $refreshToken);
}
$why = ipresta_check_shop_key($refreshToken, $field('ts'), $field('sig'));
if ($why === 'clock') {
    // The signature is right, only the shop's clock is not: it signs again
    // with our time.
    http_response_code(400);
    exit(json_encode(array('error' => 'clock', 'error_description' => 'The clock of this server is wrong.', 'now' => time())));
}
if ($why === 'unsigned') {
    ipresta_token_refuse(401, 'connect_again', 'This shop was connected with an older version of the module. Update the module to 1.7.0 or later, then press Disconnect and Connect to Amazon again in its settings.', $refreshToken);
}
if ($why !== null) {
    ipresta_token_refuse(401, 'invalid_signature', 'This shop could not be identified. Connect to Amazon again in the module settings.', $refreshToken);
}

$sandbox = !empty($_POST['sandbox']);

$res = ipresta_lwa_request(array(
    'grant_type' => 'refresh_token',
    'refresh_token' => $refreshToken,
), $sandbox);

if ($res['status'] !== 200 || !isset($res['data']['access_token'])) {
    $err = isset($res['data']['error']) ? $res['data']['error'] : 'lwa_error';
    $desc = isset($res['data']['error_description']) ? $res['data']['error_description'] : $res['raw'];
    if ($res['status'] >= 400 && $res['status'] < 500 && $err !== 'invalid_client' && $err !== 'unauthorized_client') {
        ipresta_token_refuse($res['status'], $err, $desc, $refreshToken);
    }
    // Our problem or Amazon's, not the caller's: noted, not counted against it.
    ipresta_log_failure('token', $refreshToken, $err);
    http_response_code($res['status'] >= 400 ? $res['status'] : 502);
    exit(json_encode(array('error' => $err, 'error_description' => $desc)));
}

exit(json_encode(array(
    'access_token' => $res['data']['access_token'],
    'expires_in' => isset($res['data']['expires_in']) ? (int) $res['data']['expires_in'] : 3600,
)));
