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
 * Cron front controller for Amazon Marketplace Pro.
 *
 * This used to be nineteen endpoints and nineteen crontab lines, one per task,
 * which put the whole schedule in the merchant's hands. The schedule now lives
 * in the module, and this controller is a shell over it:
 *
 *   ?token=...&action=run_due     run whatever the schedule says is due
 *   ?token=...&action=<task_key>  run one task immediately, whatever its
 *                                 schedule says - kept because it is what
 *                                 existing installs already have in crontab,
 *                                 and because it is useful when testing
 *
 * A shop with no crontab at all can still be automated: it registers with the
 * IntelliPresta scheduler (see AmazonRelaySchedule), which calls run_due on
 * this same URL every five minutes.
 *
 * With multistore, every shop has its own URL (the shop's own address) and
 * its own token. The request runs in the front office of the shop in the URL,
 * so everything it does - the token check, the schedule, the tasks - is for
 * that shop alone.
 *
 * PHP 5.6+ compatible.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AmazonMarketplaceProCronModuleFrontController extends ModuleFrontController
{
    /** @var bool Disable rendering (we output JSON directly) */
    public $display_header = false;
    public $display_footer = false;
    public $display_column_left = false;
    public $display_column_right = false;

    /**
     * Until when a token in the address is still accepted (1 April 2027, UTC).
     * Cron lines from before 1.7.0 put it there, where server access logs
     * record it. The settings page warns the merchant until then.
     */
    const ADDRESS_TOKEN_UNTIL = 1806537600;

    public function initContent()
    {
        require_once dirname(__FILE__) . '/../../classes/AmzproShop.php';

        // The shop in the URL, and its own token: another shop's token does
        // not open this shop's schedule.
        $idShop = AmzproShop::id();
        $token = $this->givenToken();
        $fromAddress = !isset($_SERVER['HTTP_X_AMZPRO_TOKEN']) && $token !== '';
        if ($fromAddress && time() >= self::ADDRESS_TOKEN_UNTIL) {
            $this->logRefused($idShop);
            $this->jsonResponse(['success' => false, 'error' => 'The cron token in the address is no longer accepted. Copy the new cron line from the module settings: it sends the token in the X-Amzpro-Token header.'], 403);

            return;
        }
        $expectedToken = AmzproShop::get('AMZPRO_CRON_TOKEN', $idShop);

        if (!$expectedToken || !hash_equals((string) $expectedToken, (string) $token)) {
            $this->logRefused($idShop);
            $this->jsonResponse(['success' => false, 'error' => 'Invalid or missing cron token.'], 403);

            return;
        }

        if ($fromAddress) {
            $this->noteAddressToken($idShop);
        }

        $action = (string) Tools::getValue('action');

        // The relay proving a registration. Answered before anything else
        // runs, because its whole purpose is to confirm the token without
        // causing a side effect.
        if ($action === 'verify') {
            $this->jsonResponse([
                'success' => true,
                'nonce' => (string) Tools::getValue('nonce'),
                'shop' => Configuration::get('PS_SHOP_NAME', null, AmzproShop::groupId($idShop), $idShop),
                'id_shop' => $idShop,
            ]);

            return;
        }

        // A cron call can reach new code before anyone opens the back office,
        // which is where upgrades run. Free once the tables are up to date.
        AmzproShop::ensureSchema();

        require_once dirname(__FILE__) . '/../../classes/AmazonScheduler.php';
        require_once dirname(__FILE__) . '/../../classes/AmazonTaskRunner.php';

        // The whole schedule in one call. This is the only line a merchant
        // needs in crontab, and running it more often than any task's interval
        // costs nothing: tasks that are not due are skipped.
        if ($action === 'run_due' || $action === '') {
            $scheduler = new AmazonScheduler();
            $this->jsonResponse($scheduler->runDue());

            return;
        }

        $runner = new AmazonTaskRunner();
        $result = $runner->run($action);
        $runner->log($action, $result);

        // A task run by hand still counts as a run, so the schedule does not
        // immediately repeat work that has just been done.
        AmazonScheduler::noteManualRun($action, $result);

        $this->jsonResponse($result);
    }

    /**
     * The token of the request: from the X-Amzpro-Token header, which stays
     * out of access logs. The address parameter is still read until
     * ADDRESS_TOKEN_UNTIL, because cron lines set up before 1.7.0 use it.
     */
    private function givenToken()
    {
        if (isset($_SERVER['HTTP_X_AMZPRO_TOKEN'])) {
            return (string) $_SERVER['HTTP_X_AMZPRO_TOKEN'];
        }
        $token = Tools::getValue('token');

        return is_string($token) ? $token : '';
    }

    /**
     * Remember that this shop's cron line still sends the token in the
     * address, so that the settings page can say so. At most once an hour.
     */
    private function noteAddressToken($idShop)
    {
        if ((int) AmzproShop::get('AMZPRO_CRON_ADDRESS_SEEN', $idShop) < time() - 3600) {
            AmzproShop::set('AMZPRO_CRON_ADDRESS_SEEN', (string) time(), $idShop);
        }
    }

    /**
     * Record a call with a wrong token and where it came from. Once a minute
     * per address, so that guessing does not fill the log.
     */
    private function logRefused($idShop)
    {
        $ip = (string) Tools::getRemoteAddr();
        if (!AmzproLock::once('cronfail:' . hash('sha256', $ip), 60)) {
            return;
        }
        Db::getInstance()->insert('amazonmarketplacepro_log', [
            'id_shop' => (int) $idShop,
            'level' => 'warning',
            'source' => 'cron',
            'message' => pSQL('Refused: wrong or missing cron token, from ' . $ip),
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Emit a JSON body and stop. Kept here rather than in the runner because
     * it is the only part of the old controller that was ever about HTTP.
     */
    private function jsonResponse($data, $httpCode = 200)
    {
        header('Content-Type: application/json; charset=utf-8', true, $httpCode);
        echo json_encode($data);
        exit;
    }
}
