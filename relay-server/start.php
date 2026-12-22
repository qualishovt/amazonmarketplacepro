<?php
/**
 * IntelliPresta SP-API OAuth relay — the start of a connection.
 *
 * "Connect to Amazon" in the module opens this page. It shows which shop is
 * asking, and after the merchant confirms, sends them to Amazon with a state
 * that this relay signed for this browser. See connect-state.php.
 *
 *   GET  state  the module's request: base64url {r: shop address, n: nonce, s: sandbox}
 *        app    the app's id (public)
 *        sc     the Seller Central host of the merchant's marketplace
 *        beta   1 while the app is a draft
 *   POST request  the same, signed by the GET for this browser, so another
 *                 site cannot submit the form on the merchant's behalf
 */

require_once dirname(__FILE__) . '/lwa.php';

header('Cache-Control: no-store');
header('Pragma: no-cache');
ipresta_connect_one_host();

// The Seller Central hosts a merchant may be sent to. Checked on the GET and
// again before the redirect, so the redirect never depends on the signature
// alone.
$sellerCentral = '/^sellercentral(-europe|-japan)?\.amazon\.'
    . '(com|ca|com\.mx|com\.br|co\.uk|de|fr|it|es|nl|pl|se|com\.be|ie|eg|co\.za|com\.tr|in|ae|sa|sg|com\.au|co\.jp)$/D';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = ipresta_connect_verify(isset($_POST['request']) ? $_POST['request'] : '', 'confirm', ipresta_state_key());
    if (!is_array($data)) {
        ipresta_refuse($data);
    }
    if (!isset($data['sc']) || !is_string($data['sc']) || !preg_match($sellerCentral, $data['sc'])) {
        ipresta_refuse('invalid');
    }

    $params = array(
        'application_id' => $data['app'],
        'state' => ipresta_connect_sign(
            array('r' => $data['r'], 'n' => $data['n'], 's' => $data['s']),
            'consent',
            ipresta_connect_set_browser(),
            ipresta_state_key()
        ),
        'redirect_uri' => IPRESTA_REDIRECT_URI,
    );
    if ($data['beta']) {
        $params['version'] = 'beta';
    }
    // nosemgrep: php.lang.security.injection.tainted-url-host.tainted-url-host -- host checked against $sellerCentral above
    header('Location: https://' . $data['sc'] . '/apps/authorize/consent?' . http_build_query($params), true, 303);
    exit;
}

$get = function ($name) {
    return isset($_GET[$name]) && is_string($_GET[$name]) ? $_GET[$name] : '';
};

$request = ipresta_decode_state($get('state'));
if ($request === null
    || !preg_match('/^amzn1\.sp\.solution\.[a-z0-9-]{1,100}$/iD', $get('app'))
    || !preg_match($sellerCentral, $get('sc'))) {
    ipresta_refuse('invalid');
}

ipresta_handover_page(
    'Connect Amazon to your shop?',
    $request['r'],
    'This shop asks for access to your Amazon seller account:',
    'Yes, this is my shop. Continue to Amazon',
    array('request' => ipresta_connect_sign(
        array(
            'r' => $request['r'],
            'n' => $request['n'],
            's' => $request['s'],
            'app' => $get('app'),
            'sc' => $get('sc'),
            'beta' => $get('beta') === '1',
        ),
        'confirm',
        ipresta_connect_set_browser(),
        ipresta_state_key()
    )),
    'Do not press the button. Close this page. Nothing has been sent.',
    'start.php'
);
