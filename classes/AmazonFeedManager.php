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
 * Bulk listing updates via the SP-API Feeds API (2021-06-30).
 *
 * Instead of one HTTP call per SKU, thousands of listing changes travel in
 * a single JSON_LISTINGS_FEED document that Amazon processes asynchronously:
 *   submit:  create document -> upload JSON -> create feed
 *   poll:    check processingStatus until DONE -> download result -> parse
 * Every submitted feed is tracked in amazonmarketplacepro_feed.
 *
 * Multistore: each feed row belongs to the shop that submitted it, with that
 * shop's seller account (the caller passes its client and seller id). Polling
 * and payload downloads only touch the shop's own feeds.
 *
 * PHP 5.6+ compatible.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/AmazonI18n.php';
require_once dirname(__FILE__) . '/AmzproShop.php';

class AmazonFeedManager
{
    public static $FEED_TYPE = 'JSON_LISTINGS_FEED';
    public static $CONTENT_TYPE = 'application/json; charset=UTF-8';

    /** @var AmazonSpApiClient */
    private $client;
    private $marketplaceId;
    private $sellerId;
    private $lastError;
    private $useMock = false;
    /** The last submitFeed() may have reached Amazon although no answer came. */
    private $uncertain = false;

    public function __construct(AmazonSpApiClient $client, $marketplaceId, $sellerId)
    {
        $this->client = $client;
        $this->marketplaceId = $marketplaceId;
        $this->sellerId = (string) $sellerId;
    }

    public function setMock($enabled)
    {
        $this->useMock = (bool) $enabled;
    }

    public function getLastError()
    {
        return $this->lastError;
    }

    /** @return bool the last feed failed, but Amazon may have taken it */
    public function isUncertain()
    {
        return $this->uncertain;
    }

    /**
     * Collect the pending listing changes and send them as one feed, while no
     * other request does the same for this shop and marketplace.
     *
     * @param AmazonProductSync $sync
     *
     * @return array|false what collectFeedMessages() returned plus feed_id
     *                     (false when nothing was sent), or false when another
     *                     request is at it
     */
    public function collectAndSubmit($sync, $limit = 500)
    {
        $lock = 'feed:' . AmzproShop::actingId() . ':' . $this->marketplaceId;

        return AmzproLock::run($lock, function () use ($sync, $limit) {
            $collected = $sync->collectFeedMessages($limit);
            $collected['feed_id'] = $this->submitListingsFeed($collected['messages']);

            return $collected;
        }, false);
    }

    /**
     * Create the feed tracking table (idempotent).
     */
    public function ensureTable()
    {
        $engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';
        Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed` (
                `id_amazonmarketplacepro_feed` INT(11) NOT NULL AUTO_INCREMENT,
                `feed_id` VARCHAR(64) NOT NULL DEFAULT \'\',
                `feed_type` VARCHAR(64) NOT NULL DEFAULT \'\',
                `marketplace_id` VARCHAR(32) NOT NULL DEFAULT \'\',
                `processing_status` VARCHAR(32) NOT NULL DEFAULT \'SUBMITTED\',
                `messages_count` INT(11) NOT NULL DEFAULT 0,
                `accepted` INT(11) NOT NULL DEFAULT 0,
                `errors` INT(11) NOT NULL DEFAULT 0,
                `warnings` INT(11) NOT NULL DEFAULT 0,
                `issues_json` TEXT NULL,
                `error_message` TEXT NULL,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                `id_shop` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_amazonmarketplacepro_feed`),
                KEY `processing_status` (`processing_status`),
                KEY `shop_status` (`id_shop`, `processing_status`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;'
        );
        AmzproShop::ensureTableShop('amazonmarketplacepro_feed');

        // Retaining the submitted payload is what makes an Amazon support
        // ticket answerable; added after the original table shipped.
        $hasPayload = false;
        $columns = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`'
        );
        if (is_array($columns)) {
            foreach ($columns as $c) {
                if ($c['Field'] === 'feed_content') {
                    $hasPayload = true;
                    break;
                }
            }
        }
        if (!$hasPayload) {
            Db::getInstance()->execute(
                'ALTER TABLE `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`
                 ADD `feed_content` LONGTEXT NULL'
            );
        }
    }

    /**
     * Submit one JSON_LISTINGS_FEED containing the given messages.
     *
     * @param array $messages Messages from AmazonProductSync::collectFeedMessages()
     *
     * @return string|false The Amazon feedId, or false (see getLastError())
     */
    public function submitListingsFeed($messages)
    {
        if (empty($messages)) {
            $this->lastError = AmazonI18n::get()->l('Nothing to submit: no pending listing changes.', 'amazonfeedmanager');

            return false;
        }

        $document = json_encode([
            'header' => [
                'sellerId' => $this->sellerId,
                'version' => '2.0',
                'issueLocale' => 'en_US',
            ],
            'messages' => $messages,
        ]);

        return $this->submitFeed(self::$FEED_TYPE, self::$CONTENT_TYPE, $document, count($messages));
    }

    /**
     * Submit an arbitrary feed (document create -> upload -> create feed).
     *
     * @param string $feedType e.g. JSON_LISTINGS_FEED, UPLOAD_VAT_INVOICE
     * @param string $contentType Content type of the document
     * @param string $content Raw document body
     * @param int $messagesCount For the tracking table
     * @param array|null $feedOptions Extra feed options (e.g. VCS metadata)
     *
     * @return string|false The Amazon feedId, or false (see getLastError())
     */
    public function submitFeed($feedType, $contentType, $content, $messagesCount, $feedOptions = null)
    {
        $this->lastError = null;
        $this->uncertain = false;
        $this->ensureTable();

        if ($this->sellerId === '') {
            $this->lastError = AmazonI18n::get()->l('Your seller ID is missing. Click "Connect to Amazon" in Settings > Connection to fill it in.', 'amazonfeedmanager');

            return false;
        }

        if ($this->useMock) {
            $feedId = 'MOCKFEED' . rand(1000, 9999);
            $this->storeFeed($feedId, $feedType, $messagesCount, 'DONE', $messagesCount, 0, 0, '[]', $content);

            return $feedId;
        }

        // 1. Create the feed document slot
        $resp = $this->client->request('POST', '/feeds/2021-06-30/documents', [], [
            'contentType' => $contentType,
        ]);
        if ($resp === false || $resp['status'] >= 400 || !isset($resp['body']['feedDocumentId'])) {
            $this->lastError = 'createFeedDocument failed: ' . $this->respError($resp);

            return false;
        }
        $documentId = $resp['body']['feedDocumentId'];
        $uploadUrl = $resp['body']['url'];

        // 2. Upload the document
        if (!$this->client->uploadDocument($uploadUrl, $content, $contentType)) {
            $this->lastError = 'Feed upload failed: ' . $this->client->getLastError();

            return false;
        }

        // 3. Create the feed itself
        $feedSpec = [
            'feedType' => $feedType,
            'marketplaceIds' => [$this->marketplaceId],
            'inputFeedDocumentId' => $documentId,
        ];
        if (is_array($feedOptions) && !empty($feedOptions)) {
            $feedSpec['feedOptions'] = $feedOptions;
        }
        $resp = $this->client->request('POST', '/feeds/2021-06-30/feeds', [], $feedSpec);
        if ($resp === false || $resp['status'] >= 400 || !isset($resp['body']['feedId'])) {
            $this->lastError = 'createFeed failed: ' . $this->respError($resp);
            $this->uncertain = ($resp === false || $resp['status'] >= 500);

            return false;
        }

        $feedId = $resp['body']['feedId'];
        $this->storeFeed($feedId, $feedType, $messagesCount, 'SUBMITTED', 0, 0, 0, null, $content);

        return $feedId;
    }

    /**
     * Poll all unfinished feeds and parse results for the completed ones.
     *
     * @param string $feedType only feeds of this type ('' for all)
     *
     * @return array Summary of what changed this run
     */
    public function pollPendingFeeds($feedType = '')
    {
        $this->lastError = null;
        $this->ensureTable();

        $summary = ['checked' => 0, 'done' => 0, 'failed' => 0, 'still_processing' => 0];

        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`
             WHERE `id_shop` = ' . (int) AmzproShop::actingId() . '
               AND `processing_status` NOT IN (\'DONE\', \'CANCELLED\', \'FATAL\')'
               . ($feedType !== '' ? ' AND `feed_type` = \'' . pSQL($feedType) . '\'' : '') . '
             ORDER BY `id_amazonmarketplacepro_feed` ASC
             LIMIT 20'
        );
        if (!is_array($rows)) {
            return $summary;
        }

        foreach ($rows as $row) {
            ++$summary['checked'];

            $resp = $this->client->request('GET', '/feeds/2021-06-30/feeds/' . rawurlencode($row['feed_id']));
            if ($resp === false || $resp['status'] >= 400 || !isset($resp['body']['processingStatus'])) {
                ++$summary['failed'];
                $this->updateFeed($row['feed_id'], ['error_message' => $this->respError($resp)]);
                continue;
            }

            $status = $resp['body']['processingStatus'];
            if ($status === 'IN_QUEUE' || $status === 'IN_PROGRESS') {
                ++$summary['still_processing'];
                $this->updateFeed($row['feed_id'], ['processing_status' => $status]);
                continue;
            }

            if ($status !== 'DONE') { // CANCELLED / FATAL
                ++$summary['failed'];
                $this->updateFeed($row['feed_id'], [
                    'processing_status' => $status,
                    'error_message' => 'Feed ended with status ' . $status,
                ]);
                $this->refundRefused($row);
                $this->shipmentRefused($row, 'Feed ended with status ' . $status);
                continue;
            }

            // DONE: fetch and parse the processing report
            $counts = ['accepted' => 0, 'errors' => 0, 'warnings' => 0, 'issues' => []];
            if (isset($resp['body']['resultFeedDocumentId'])) {
                $parsed = $this->fetchResult($resp['body']['resultFeedDocumentId']);
                if ($parsed !== false) {
                    $counts = $parsed;
                }
            }

            $this->updateFeed($row['feed_id'], [
                'processing_status' => 'DONE',
                'accepted' => $counts['accepted'],
                'errors' => $counts['errors'],
                'warnings' => $counts['warnings'],
                'issues_json' => Tools::substr(json_encode($counts['issues']), 0, 60000),
            ]);
            if ($counts['errors'] > 0 && $counts['accepted'] === 0) {
                $this->refundRefused($row);
                $this->shipmentRefused($row, isset($counts['issues'][0]['message']) ? $counts['issues'][0]['message'] : '');
            }
            ++$summary['done'];
        }

        return $summary;
    }

    /**
     * Recent feeds for the admin UI: the shop's, or every shop's in "All
     * shops" (id_shop tells them apart).
     */
    public function listFeeds($limit = 20)
    {
        $this->ensureTable();
        $rows = Db::getInstance()->executeS(
            'SELECT `id_shop`, `feed_id`, `processing_status`, `messages_count`, `accepted`,
                    `errors`, `warnings`, `error_message`, `date_add`, `date_upd`
             FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`
             WHERE ' . AmzproShop::sqlWhere() . '
             ORDER BY `id_amazonmarketplacepro_feed` DESC
             LIMIT ' . (int) $limit
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Download and parse a JSON_LISTINGS_FEED processing report.
     *
     * @return array|false array(accepted, errors, warnings, issues[])
     */
    private function fetchResult($resultDocumentId)
    {
        $resp = $this->client->request('GET', '/feeds/2021-06-30/documents/' . rawurlencode($resultDocumentId));
        if ($resp === false || $resp['status'] >= 400 || !isset($resp['body']['url'])) {
            return false;
        }

        $compression = isset($resp['body']['compressionAlgorithm']) ? $resp['body']['compressionAlgorithm'] : '';
        $raw = $this->client->downloadDocument($resp['body']['url'], $compression);
        if ($raw === false) {
            return false;
        }

        $report = json_decode($raw, true);
        if (!is_array($report)) {
            return self::parseXmlReport($raw);
        }

        $out = ['accepted' => 0, 'errors' => 0, 'warnings' => 0, 'issues' => []];
        if (isset($report['summary'])) {
            $s = $report['summary'];
            $out['accepted'] = isset($s['messagesAccepted']) ? (int) $s['messagesAccepted'] : 0;
            $out['errors'] = isset($s['errors']) ? (int) $s['errors'] : 0;
            $out['warnings'] = isset($s['warnings']) ? (int) $s['warnings'] : 0;
        }
        if (isset($report['issues']) && is_array($report['issues'])) {
            foreach (array_slice($report['issues'], 0, 200) as $issue) {
                $out['issues'][] = [
                    'sku' => isset($issue['sku']) ? $issue['sku'] : '',
                    'severity' => isset($issue['severity']) ? $issue['severity'] : '',
                    'code' => isset($issue['code']) ? $issue['code'] : '',
                    'message' => isset($issue['message']) ? $issue['message'] : '',
                ];
            }
        }

        return $out;
    }

    /**
     * Amazon's XML processing report, for the feeds that are XML themselves
     * (refunds, shipment confirmations, cancellations).
     *
     * @return array|false as fetchResult()
     */
    public static function parseXmlReport($raw)
    {
        $out = ['accepted' => 0, 'errors' => 0, 'warnings' => 0, 'issues' => []];
        if (!preg_match('#<MessagesSuccessful>\s*(\d+)#', $raw, $m)) {
            return false;
        }
        $out['accepted'] = (int) $m[1];
        foreach (['errors' => 'MessagesWithError', 'warnings' => 'MessagesWithWarning'] as $k => $tag) {
            if (preg_match('#<' . $tag . '>\s*(\d+)#', $raw, $m)) {
                $out[$k] = (int) $m[1];
            }
        }
        preg_match_all('#<Result>(.*?)</Result>#s', $raw, $results);
        foreach (array_slice($results[1], 0, 200) as $r) {
            $value = function ($tag) use ($r) {
                return preg_match('#<' . $tag . '>(.*?)</' . $tag . '>#s', $r, $m)
                    ? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) : '';
            };
            $out['issues'][] = ['sku' => $value('SKU'), 'severity' => Tools::strtoupper($value('ResultCode')),
                'code' => $value('ResultMessageCode'), 'message' => $value('ResultDescription')];
        }

        return $out;
    }

    /** Poll only the shipments sent without a tracking number. */
    public function pollShipmentFeeds()
    {
        return $this->pollPendingFeeds('POST_ORDER_FULFILLMENT_DATA');
    }

    /**
     * The feed that tells Amazon an order was shipped without a tracking
     * number. The Orders API requires a number; this feed does not.
     *
     * @param string $sellerId
     * @param string $amazonOrderId
     * @param array $package packageDetail as for the Orders API
     *
     * @return string XML
     */
    public static function shipmentXml($sellerId, $amazonOrderId, array $package)
    {
        $x = function ($v) {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<AmazonEnvelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="amzn-envelope.xsd">' . "\n"
            . '  <Header><DocumentVersion>1.01</DocumentVersion><MerchantIdentifier>' . $x($sellerId) . '</MerchantIdentifier></Header>' . "\n"
            . '  <MessageType>OrderFulfillment</MessageType>' . "\n"
            . '  <Message>' . "\n"
            . '    <MessageID>1</MessageID>' . "\n"
            . '    <OrderFulfillment>' . "\n"
            . '      <AmazonOrderID>' . $x($amazonOrderId) . '</AmazonOrderID>' . "\n"
            . '      <FulfillmentDate>' . $x($package['shipDate']) . '</FulfillmentDate>' . "\n"
            . '      <FulfillmentData>' . "\n"
            . '        <CarrierCode>' . $x($package['carrierCode']) . '</CarrierCode>' . "\n";
        if (!empty($package['carrierName'])) {
            $xml .= '        <CarrierName>' . $x($package['carrierName']) . '</CarrierName>' . "\n";
        }
        if (!empty($package['shippingMethod'])) {
            $xml .= '        <ShippingMethod>' . $x($package['shippingMethod']) . '</ShippingMethod>' . "\n";
        }
        $xml .= '      </FulfillmentData>' . "\n";
        foreach ($package['orderItems'] as $item) {
            $xml .= '      <Item><AmazonOrderItemCode>' . $x($item['orderItemId']) . '</AmazonOrderItemCode><Quantity>'
                . (int) $item['quantity'] . '</Quantity></Item>' . "\n";
        }

        return $xml . '    </OrderFulfillment>' . "\n" . '  </Message>' . "\n" . '</AmazonEnvelope>';
    }

    /** Amazon refused a shipment: the order counts as not confirmed again. */
    private function shipmentRefused(array $feed, $why)
    {
        if ($feed['feed_type'] !== 'POST_ORDER_FULFILLMENT_DATA'
            || !preg_match('#<AmazonOrderID>([^<]+)</AmazonOrderID>#', (string) $feed['feed_content'], $m)) {
            return;
        }
        $db = Db::getInstance();
        $db->execute('UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_order` SET `shipment_confirmed` = 0
            WHERE `amazon_order_id` = \'' . pSQL($m[1]) . '\' AND `id_shop` = ' . (int) $feed['id_shop']);
        $db->insert('amazonmarketplacepro_log', [
            'id_shop' => (int) $feed['id_shop'],
            'level' => 'warning',
            'source' => 'hook_shipment',
            'message' => pSQL(AmzproShop::maskEmails('Amazon refused the shipment of order ' . $m[1] . ': ' . $why)),
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Amazon refused a refund: its amount can be refunded again. */
    private function refundRefused(array $feed)
    {
        if ($feed['feed_type'] === 'POST_PAYMENT_ADJUSTMENT_DATA') {
            require_once dirname(__FILE__) . '/AmazonRefundManager.php';
            AmazonRefundManager::markRefused($feed['feed_id'], (int) $feed['id_shop']);
        }
    }

    private function storeFeed($feedId, $feedType, $messagesCount, $status, $accepted, $errors, $warnings, $issuesJson, $payload = null)
    {
        $now = date('Y-m-d H:i:s');
        Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`
             (`id_shop`, `feed_id`, `feed_type`, `marketplace_id`, `processing_status`, `messages_count`,
              `accepted`, `errors`, `warnings`, `issues_json`, `feed_content`, `date_add`, `date_upd`)
             VALUES (
                ' . (int) AmzproShop::actingId() . ',
                \'' . pSQL($feedId) . '\',
                \'' . pSQL($feedType) . '\',
                \'' . pSQL($this->marketplaceId) . '\',
                \'' . pSQL($status) . '\',
                ' . (int) $messagesCount . ',
                ' . (int) $accepted . ',
                ' . (int) $errors . ',
                ' . (int) $warnings . ',
                ' . ($issuesJson === null ? 'NULL' : '\'' . pSQL($issuesJson, true) . '\'') . ',
                ' . ($payload === null ? 'NULL' : '\'' . pSQL(Tools::substr($payload, 0, 4000000), true) . '\'') . ',
                \'' . pSQL($now) . '\',
                \'' . pSQL($now) . '\'
             )'
        );
    }

    /**
     * The exact JSON submitted for a feed, for support tickets. Only a feed
     * of the shop (of any shop in "All shops") is returned.
     */
    public function getFeedPayload($feedId)
    {
        $this->ensureTable();

        return (string) Db::getInstance()->getValue(
            'SELECT `feed_content` FROM `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`
             WHERE `feed_id` = \'' . pSQL($feedId) . '\'
               AND ' . AmzproShop::sqlWhere()
        );
    }

    private function updateFeed($feedId, $fields)
    {
        $sets = [];
        foreach ($fields as $col => $val) {
            $sets[] = '`' . bqSQL($col) . '` = ' . (is_int($val) ? (int) $val : '\'' . pSQL((string) $val, true) . '\'');
        }
        $sets[] = '`date_upd` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'';

        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'amazonmarketplacepro_feed`
             SET ' . implode(', ', $sets) . '
             WHERE `feed_id` = \'' . pSQL($feedId) . '\'
               AND `id_shop` = ' . (int) AmzproShop::actingId()
        );
    }

    private function respError($resp)
    {
        if ($resp === false) {
            return (string) $this->client->getLastError();
        }
        $body = is_array($resp['body']) ? json_encode($resp['body']) : (string) $resp['body'];

        return 'HTTP ' . $resp['status'] . ': ' . Tools::substr($body, 0, 300);
    }
}
