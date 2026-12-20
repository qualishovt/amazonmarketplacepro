<?php
/**
 * IntelliPresta SP-API OAuth relay — authorization callback.
 *
 * Amazon redirects the merchant here after they approve the app on Seller
 * Central. We exchange the one-time authorization code for the merchant's
 * refresh token (this requires our client secret, which only lives on this
 * server) and hand it to the merchant's shop, which stores it.
 *
 * WHO GETS THE TOKEN. The shop address arrives in "state", which start.php
 * signed for this browser. A state that is forged, expired, used or started in
 * another browser is refused before the code is exchanged (connect-state.php).
 * The relay still cannot know which shops are genuine, but the merchant does:
 * this page names the shop, and the token leaves only when the merchant presses
 * the button. It travels in a POST body,
 * never in a URL, so it stays out of access logs and browser history.
 *
 * Registered as the app's OAuth Redirect URI in the Solution Provider Portal.
 */

require_once dirname(__FILE__) . '/lwa.php';
require_once dirname(__FILE__) . '/guard.php';

// Holds a refresh token: never cached, by the browser or anything between.
header('Cache-Control: no-store');
header('Pragma: no-cache');
ipresta_connect_one_host();

$code = isset($_GET['spapi_oauth_code']) && is_string($_GET['spapi_oauth_code']) ? $_GET['spapi_oauth_code'] : '';
$state = isset($_GET['state']) && is_string($_GET['state']) ? $_GET['state'] : '';
$sellingPartnerId = isset($_GET['selling_partner_id']) && is_string($_GET['selling_partner_id']) ? $_GET['selling_partner_id'] : '';

$decoded = ipresta_connect_verify($state, 'consent', ipresta_state_key());
if (!is_array($decoded)) {
    ipresta_refuse($decoded);
}
// Once only, and before anything else happens with it.
$first = ipresta_connect_use($decoded['id']);
if ($first !== true) {
    ipresta_refuse($first === false ? 'used' : 'storage');
}

// Merchant denied consent, or Amazon reported an error.
if ($code === '') {
    $reason = isset($_GET['error_description']) && is_string($_GET['error_description']) ? $_GET['error_description']
        : (isset($_GET['error']) && is_string($_GET['error']) ? $_GET['error'] : 'Authorization was cancelled or no code was returned.');
    ipresta_handover_page(
        'Amazon was not connected',
        $decoded['r'],
        'You can go back to your shop and try again:',
        'Return to my shop',
        array('mkpro_oauth_error' => $reason, 'nonce' => $decoded['n']),
        ''
    );
}

// Exchange the one-time code for the merchant's refresh token.
// Which app client authorized the merchant is carried in the state we issued.
$res = ipresta_lwa_request(array(
    'grant_type' => 'authorization_code',
    'code' => $code,
    'redirect_uri' => IPRESTA_REDIRECT_URI,
), $decoded['s']);

if ($res['status'] !== 200 || !isset($res['data']['refresh_token'])) {
    $detail = isset($res['data']['error_description']) ? $res['data']['error_description'] : $res['raw'];
    ipresta_error_page('Amazon token exchange failed', 'Amazon rejected the authorization code (HTTP '
        . $res['status'] . '): ' . $detail);
}

// The shop's own key for token.php. Required from now on for this token.
$token = (string) $res['data']['refresh_token'];
$shopKey = ipresta_shop_key($token);
if ($shopKey === null || !ipresta_require_shop_key($token)) {
    ipresta_refuse('storage');
}

ipresta_handover_page(
    'Connect Amazon to your shop?',
    $decoded['r'],
    'This shop will get access to your Amazon seller account:',
    'Yes, this is my shop',
    array(
        'refresh_token' => $token,
        'relay_key' => $shopKey,
        'selling_partner_id' => $sellingPartnerId,
        'nonce' => $decoded['n'],
    ),
    'Do not press the button. Close this page. Nothing has been sent. You can also remove the app in '
        . 'Seller Central under Apps and Services &rsaquo; Manage Your Apps.'
);
