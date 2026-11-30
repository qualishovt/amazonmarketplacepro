<?php
/**
 * 1.6.30: the main marketplace imports the orders of every marketplace the
 * seller sells on. A buyer on Amazon.fr orders the offer of a seller whose
 * shop is set to Amazon.de; that order was never fetched before.
 *
 *     php tools/test/order-marketplaces.php <shop root>
 */
require __DIR__ . '/bootstrap.php';

class OrderMarketplacesClient extends AmazonSpApiClient
{
    public $orderQueries = [];
    public $participationCalls = 0;
    public $participationsFail = false;

    public function request($method, $path, $query = [], $body = null)
    {
        if ($path === '/sellers/v1/marketplaceParticipations') {
            ++$this->participationCalls;
            if ($this->participationsFail) {
                return ['status' => 403, 'body' => ['errors' => [['code' => 'Unauthorized']]]];
            }

            return ['status' => 200, 'body' => ['payload' => [
                ['marketplace' => ['id' => 'A1PA6795UKMFR9', 'domainName' => 'www.amazon.de'], 'participation' => ['isParticipating' => true]],
                ['marketplace' => ['id' => 'A13V1IB3VIYZZH', 'domainName' => 'www.amazon.fr'], 'participation' => ['isParticipating' => true]],
                ['marketplace' => ['id' => 'APJ6JRA9NG5V4', 'domainName' => 'www.amazon.it'], 'participation' => ['isParticipating' => false]],
                ['marketplace' => ['id' => 'A1RKKUPIHCS9HS', 'domainName' => 'www.amazon.es'], 'participation' => ['isParticipating' => true]],
                // Amazon's own non-retail test channel
                ['marketplace' => ['id' => 'A38D8NSA03LJTC', 'domainName' => 'sim1.stores.amazon.de'], 'participation' => ['isParticipating' => true]],
            ]]];
        }
        if ($path === '/orders/v0/orders') {
            $this->orderQueries[] = $query['MarketplaceIds'];

            return ['status' => 200, 'body' => ['payload' => ['Orders' => []]]];
        }

        return ['status' => 404, 'body' => []];
    }
}

$idShop = (int) AmzproShop::actingId();
$keepMain = AmzproShop::get('AMZPRO_MARKETPLACE_ID', $idShop);
$keepCache = AmzproShop::get('AMZPRO_ORDER_MARKETPLACES', $idShop);
$de = 'A1PA6795UKMFR9';

try {
    AmzproShop::set('AMZPRO_MARKETPLACE_ID', $de, $idShop);
    AmzproShop::set('AMZPRO_ORDER_MARKETPLACES', '', $idShop);
    Configuration::loadConfiguration();

    $c = new OrderMarketplacesClient('id', 'secret', 'token', 'https://sellingpartnerapi-eu.amazon.com');
    (new AmazonOrderImporter($c, $de, $idShop))->importNewOrders('2026-11-01T00:00:00Z');
    check('main marketplace: orders of de, fr and es', $c->orderQueries[0], 'A1PA6795UKMFR9,A13V1IB3VIYZZH,A1RKKUPIHCS9HS');
    check('Amazon asked once', $c->participationCalls, 1);

    (new AmazonOrderImporter($c, $de, $idShop))->importNewOrders('2026-11-01T00:00:00Z');
    check('second import: list kept for a day', $c->participationCalls, 1);
    check('second import: same marketplaces', $c->orderQueries[1], 'A1PA6795UKMFR9,A13V1IB3VIYZZH,A1RKKUPIHCS9HS');

    // A marketplace added under Multi-Account fetches only its own orders.
    (new AmazonOrderImporter($c, 'A13V1IB3VIYZZH', $idShop))->importNewOrders('2026-11-01T00:00:00Z');
    check('extra marketplace: its own orders only', $c->orderQueries[2], 'A13V1IB3VIYZZH');

    // Amazon refuses the list: the main marketplace alone, asked again next time.
    AmzproShop::set('AMZPRO_ORDER_MARKETPLACES', '', $idShop);
    Configuration::loadConfiguration();
    $f = new OrderMarketplacesClient('id', 'secret', 'token', 'https://sellingpartnerapi-eu.amazon.com');
    $f->participationsFail = true;
    (new AmazonOrderImporter($f, $de, $idShop))->importNewOrders('2026-11-01T00:00:00Z');
    (new AmazonOrderImporter($f, $de, $idShop))->importNewOrders('2026-11-01T00:00:00Z');
    check('list refused: main marketplace only', $f->orderQueries[0], $de);
    check('list refused: asked again next import', $f->participationCalls, 2);

    // An expired list is read again.
    AmzproShop::set('AMZPRO_ORDER_MARKETPLACES', json_encode(['at' => time() - 90000, 'ids' => [$de]]), $idShop);
    Configuration::loadConfiguration();
    $e = new OrderMarketplacesClient('id', 'secret', 'token', 'https://sellingpartnerapi-eu.amazon.com');
    (new AmazonOrderImporter($e, $de, $idShop))->importNewOrders('2026-11-01T00:00:00Z');
    check('expired list: read again', $e->participationCalls, 1);
    check('expired list: new marketplaces used', $e->orderQueries[0], 'A1PA6795UKMFR9,A13V1IB3VIYZZH,A1RKKUPIHCS9HS');
} finally {
    AmzproShop::set('AMZPRO_MARKETPLACE_ID', (string) $keepMain, $idShop);
    AmzproShop::set('AMZPRO_ORDER_MARKETPLACES', (string) $keepCache, $idShop);
    Configuration::loadConfiguration();
}
done();
