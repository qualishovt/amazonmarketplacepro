<?php
/**
 * IntelliPresta SP-API OAuth relay — authorization callback.
 *
 * Amazon redirects the merchant here after they approve the app on Seller
 * Central. We exchange the one-time authorization code for the merchant's
 * refresh token (this requires our client secret, which only lives on this
 * server) and hand it to the merchant's shop, which stores it.
 *
 * WHO GETS THE TOKEN. The shop address arrives in "state", and anyone can
 * write a state: a forged consent link could name an attacker's address. The
 * relay cannot know which shops are genuine, but the merchant does. So nothing
 * is sent anywhere automatically. This page names the shop, and the token
 * leaves only when the merchant presses the button. It travels in a POST body,
 * never in a URL, so it stays out of access logs and browser history.
 *
 * Registered as the app's OAuth Redirect URI in the Solution Provider Portal.
 */

require_once dirname(__FILE__) . '/lwa.php';

// Holds a refresh token: never cached, by the browser or anything between.
header('Cache-Control: no-store');
header('Pragma: no-cache');

$code = isset($_GET['spapi_oauth_code']) ? (string) $_GET['spapi_oauth_code'] : '';
$state = isset($_GET['state']) ? (string) $_GET['state'] : '';
$sellingPartnerId = isset($_GET['selling_partner_id']) ? (string) $_GET['selling_partner_id'] : '';

$decoded = ipresta_decode_state($state);
if ($decoded === null) {
    ipresta_error_page('Invalid request', 'The connection request is missing or malformed (bad state parameter).');
}

// Merchant denied consent, or Amazon reported an error.
if ($code === '') {
    $reason = isset($_GET['error_description']) ? (string) $_GET['error_description']
        : (isset($_GET['error']) ? (string) $_GET['error'] : 'Authorization was cancelled or no code was returned.');
    ipresta_handover_page(
        'Amazon was not connected',
        $decoded['r'],
        'You can go back to your shop and try again:',
        'Return to my shop',
        array('mkpro_oauth_error' => $reason, 'nonce' => $decoded['n']),
        false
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

ipresta_handover_page(
    'Connect Amazon to your shop?',
    $decoded['r'],
    'This shop will get access to your Amazon seller account:',
    'Yes, this is my shop',
    array(
        'refresh_token' => (string) $res['data']['refresh_token'],
        'selling_partner_id' => $sellingPartnerId,
        'nonce' => $decoded['n'],
    ),
    true
);
