<?php
/**
 * IntelliPresta relay — scheduler registration.
 *
 * Shops that cannot, or would rather not, keep a crontab line register here.
 * schedule-run.php then calls their run_due endpoint every five minutes.
 *
 *   POST action=register    cron_url, token, shop_name, seller_id, module_version
 *   POST action=unregister  cron_url, token
 *
 * WHAT THIS STORES, AND WHY IT MATTERS. A registration is a URL and that
 * shop's cron token. The token is enough to trigger a sync on that shop, so
 * the registry is a credential store: it lives outside the web root, 0600,
 * and this script refuses to run rather than write it anywhere servable. No
 * Amazon Information passes through here - the relay only asks the shop to run
 * its own schedule; the shop talks to Amazon itself.
 *
 * WHY A CALLBACK. Registration is not taken on trust. Before storing anything
 * this calls the URL back with a nonce and requires the shop to echo it using
 * the same token. That proves three things at once: the address runs our
 * module, the token is genuine for it, and whoever posted here controls that
 * shop. Without it, anyone could register any address and this scheduler would
 * become a machine for making requests to hosts of their choosing.
 *
 * PHP 5.6+ compatible.
 */

header('Content-Type: application/json; charset=utf-8');

header('Cache-Control: no-store');
header_remove('X-Powered-By');

require_once dirname(__FILE__) . '/connect-state.php';
require_once dirname(__FILE__) . '/guard.php';
require_once dirname(__FILE__) . '/schedule-store.php';

/** Answer and stop. */
function reply(array $data, $code = 200)
{
    header('HTTP/1.1 ' . $code . ' ' . ($code === 200 ? 'OK' : 'Error'), true, $code);
    echo json_encode($data);
    exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(array('success' => false, 'error' => 'POST only.'), 405);
}

if (!ipresta_within_limit('schedule:' . ipresta_client_ip(), 30)) {
    if (ipresta_within_limit('schedule-429:' . ipresta_client_ip(), 1)) {
        ipresta_log_failure('schedule', '', 'too_many_requests');
    }
    header('Retry-After: ' . IPRESTA_WINDOW);
    reply(array('success' => false, 'error' => 'Too many requests. Try again in ten minutes.'), 429);
}

$action = isset($_POST['action']) ? (string) $_POST['action'] : '';
$cronUrl = isset($_POST['cron_url']) ? trim((string) $_POST['cron_url']) : '';
$token = isset($_POST['token']) ? trim((string) $_POST['token']) : '';

if ($cronUrl === '' || $token === '') {
    reply(array('success' => false, 'error' => 'cron_url and token are required.'), 400);
}

$store = new ScheduleStore();

if ($action !== 'register' && $action !== 'unregister') {
    reply(array('success' => false, 'error' => 'Unknown action.'), 400);
}

/**
 * Does this shop answer with the token it gave? Proof that whoever asks
 * controls the shop.
 *
 * @return array array(bool, the connection error or '')
 */
function proves_control($cronUrl, $token)
{
    $nonce = bin2hex(openssl_random_pseudo_bytes(16));
    list($body, , $error) = ScheduleStore::request($cronUrl, $token, array('action' => 'verify', 'nonce' => $nonce), 15);
    $answer = $body === false ? null : json_decode($body, true);

    return array(is_array($answer) && !empty($answer['success']) && isset($answer['nonce'])
        && hash_equals($nonce, (string) $answer['nonce']), $body === false ? $error : '');
}

/* ── Remove a shop ─────────────────────────────────────────────────────── */

if ($action === 'unregister') {
    // The token it was registered with, or the one the shop uses now. The
    // answer is the same for a shop we do not know, so nobody can find out
    // which shops are registered.
    $known = $store->get($cronUrl);
    $ok = $known && hash_equals((string) $known['token'], $token);
    if ($known && !$ok) {
        list($ok) = proves_control($cronUrl, $token);
    }
    if (!$ok) {
        ipresta_log_failure('schedule', $token, 'unregister_refused');
        reply(array('success' => false, 'error' => 'This shop is not registered, or the token is not the right one.'), 403);
    }
    $store->remove($cronUrl);
    reply(array('success' => true, 'message' => 'Removed from the scheduler.'));
}

/* ── The address has to be one we are willing to call ──────────────────── */

$why = ScheduleStore::rejectUrl($cronUrl);
if ($why !== null) {
    reply(array('success' => false, 'error' => $why), 400);
}

/* ── Prove the shop asked for this ─────────────────────────────────────── */

list($proven, $unreachable) = proves_control($cronUrl, $token);
if ($unreachable !== '') {
    reply(array(
        'success' => false,
        'error' => 'The scheduler could not reach this shop: ' . $unreachable,
    ), 400);
}
if (!$proven) {
    ipresta_log_failure('schedule', $token, 'register_refused');
    reply(array(
        'success' => false,
        'error' => 'The shop did not confirm the registration. Check that the cron token is correct.',
    ), 400);
}

/* ── Store it ──────────────────────────────────────────────────────────── */

$store->put(array(
    'cron_url' => $cronUrl,
    'token' => $token,
    'shop_name' => isset($_POST['shop_name']) ? (string) $_POST['shop_name'] : '',
    'seller_id' => isset($_POST['seller_id']) ? (string) $_POST['seller_id'] : '',
    'module_version' => isset($_POST['module_version']) ? (string) $_POST['module_version'] : '',
    'registered_at' => gmdate('Y-m-d H:i:s'),
    'last_run_at' => null,
    'last_status' => null,
    'consecutive_failures' => 0,
));

reply(array(
    'success' => true,
    'message' => 'This shop is now on the IntelliPresta schedule, checked every five minutes.',
));
