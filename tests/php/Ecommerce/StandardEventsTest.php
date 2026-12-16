<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Ecommerce;

use Hardal\Analytics\Ecommerce\AuthEventQueue;
use Hardal\Analytics\Ecommerce\EventPayloadFactory;
use Hardal\Analytics\Ecommerce\IdentifyPayload;
use Hardal\Analytics\Ecommerce\OrderTrackingCustomField;
use Hardal\Analytics\Ecommerce\ProductItemFactory;
use Hardal\Analytics\Ecommerce\PurchaseDedup;
use Hardal\Analytics\Storefront\Subscriber\HardalStorefrontSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\Events\ProductSearchResultEvent;

final class StandardEventsTest extends TestCase
{
    public function testSearchAndCategoryResultsEachSubscribeToOnListing(): void
    {
        require_once dirname(__DIR__, 3) . '/stubs/platform.php';

        $events = HardalStorefrontSubscriber::getSubscribedEvents();
        self::assertSame('onListing', $events[ProductSearchResultEvent::class] ?? null);
        self::assertSame('onListing', $events[ProductListingResultEvent::class] ?? null);
    }

    public function testPrivateMarkupHeaderIsSetAfterShopwareHttpCache(): void
    {
        require_once dirname(__DIR__, 3) . '/stubs/platform.php';

        // Shopware's CacheResponseSubscriber::setResponseCache runs at -1500 and drops
        // `private`; ours must run after it so the page stays `private, no-store`.
        $events = HardalStorefrontSubscriber::getSubscribedEvents();
        self::assertSame(['protectPrivateMarkup', -2000], $events['kernel.response'] ?? null);
        self::assertLessThan(-1500, HardalStorefrontSubscriber::PRIVATE_MARKUP_PRIORITY);
    }

    public function testCanonicalItemCarriesCategoriesVariantUrlSkuAndDiscount(): void
    {
        $item = (new ProductItemFactory())->fromPrice(
            'SW10001',
            'product-id',
            'Tee',
            'Shirts',
            'Hardal',
            119.0,
            19.0,
            1,
            'gross',
            [
                'categories' => ['Clothes', 'Shirts', 'Tees'],
                'variant' => 'Blue / M',
                'url' => 'https://shop.example/tee',
                'listUnitPrice' => 149.0,
                'index' => 2,
            ]
        );

        self::assertNotNull($item);
        self::assertSame('SW10001', $item['item_id']);
        self::assertSame('SW10001', $item['item_sku']);
        self::assertSame('Tee', $item['item_name']);
        self::assertSame('Hardal', $item['item_brand']);
        self::assertSame('Clothes', $item['item_category']);
        self::assertSame('Shirts', $item['item_category2']);
        self::assertSame('Tees', $item['item_category3']);
        self::assertSame('Blue / M', $item['item_variant']);
        self::assertSame('https://shop.example/tee', $item['item_url']);
        self::assertEqualsWithDelta(100.0, $item['price'], 0.001);
        self::assertGreaterThan(0, $item['discount']);
        self::assertSame(1, $item['quantity']);
        self::assertSame(2, $item['index']);
    }

    public function testListImpressionsDependOnOrderedProductsAndSearchTerm(): void
    {
        $factory = new EventPayloadFactory();
        $tee = ['item_id' => 'SW10001', 'item_name' => 'Tee', 'price' => 10.0];
        $cap = ['item_id' => 'SW10002', 'item_name' => 'Cap', 'price' => 12.0];
        $first = $factory->itemList('view_item_list', 'cat-1', 'Clothing', [$tee, $cap]);
        $repeat = $factory->itemList('view_item_list', 'cat-1', 'Clothing', [$tee, $cap]);
        $sorted = $factory->itemList('view_item_list', 'cat-1', 'Clothing', [$cap, $tee]);
        $filtered = $factory->itemList('view_item_list', 'cat-1', 'Clothing', [$tee]);
        self::assertNotNull($first);
        self::assertNotNull($repeat);
        self::assertNotNull($sorted);
        self::assertNotNull($filtered);
        self::assertSame($first['dedupeKey'], $repeat['dedupeKey']);
        self::assertNotSame($first['dedupeKey'], $sorted['dedupeKey']);
        self::assertNotSame($first['dedupeKey'], $filtered['dedupeKey']);

        $search = $factory->itemList('view_item_list', 'search', 'tee', [$tee]);
        $other = $factory->itemList('view_item_list', 'search', 'shirt', [$tee]);
        self::assertNotNull($search);
        self::assertNotNull($other);
        self::assertNotSame($search['dedupeKey'], $other['dedupeKey']);
        self::assertSame(['item_list_id', 'item_list_name', 'items'], array_keys($search['payload']));
    }

    public function testListSearchCartCheckoutAndAccountEvents(): void
    {
        $factory = new EventPayloadFactory();
        $item = [
            'item_id' => 'SW10001',
            'item_sku' => 'SW10001',
            'item_name' => 'Tee',
            'item_brand' => 'Hardal',
            'item_category' => 'Shirts',
            'price' => 100.0,
            'unitNet' => 100.0,
            'totalNet' => 100.0,
            'quantity' => 1,
            'type' => 'product',
        ];

        $list = $factory->itemList('view_item_list', 'cat-1', 'Shirts', [$item]);
        self::assertNotNull($list);
        self::assertSame('cat-1', $list['payload']['item_list_id']);
        self::assertSame('Shirts', $list['payload']['item_list_name']);
        self::assertSame(0, $list['payload']['items'][0]['index']);

        $select = $factory->itemList('select_item', 'search', 'speaker', [$item]);
        self::assertNotNull($select);
        self::assertSame('select_item:search:SW10001', $select['dedupeKey']);

        $search = $factory->search('bluetooth speaker');
        self::assertNotNull($search);
        self::assertSame(['search_term' => 'bluetooth speaker'], $search['payload']);
        self::assertNull($factory->search('  '));

        $lines = [
            $item,
            ['type' => 'shipping', 'totalNet' => 5.99, 'unitNet' => 5.99, 'quantity' => 1, 'item_id' => 'ship', 'item_name' => 'Shipping'],
            ['type' => 'promotion', 'totalNet' => -10.0, 'coupon' => 'WELCOME10'],
        ];
        $checkout = $factory->fromLines('begin_checkout', 'EUR', $lines);
        self::assertNotNull($checkout);
        self::assertEqualsWithDelta(90.0, $checkout['payload']['value'], 0.001);
        self::assertSame('WELCOME10', $checkout['payload']['coupon']);

        $shipping = $factory->fromLines('add_shipping_info', 'EUR', $lines, null, ['shipping_tier' => 'Standard']);
        self::assertNotNull($shipping);
        self::assertSame('Standard', $shipping['payload']['shipping_tier']);
        self::assertEqualsWithDelta(90.0, $shipping['payload']['value'], 0.001);
        self::assertNull($factory->fromLines('add_shipping_info', 'EUR', $lines));

        $payment = $factory->fromLines('add_payment_info', 'EUR', $lines, null, ['payment_type' => 'Invoice']);
        self::assertNotNull($payment);
        self::assertSame('Invoice', $payment['payload']['payment_type']);

        $cart = $factory->fromLines('view_cart', 'EUR', [$item]);
        self::assertNotNull($cart);
        self::assertSame('view_cart', $cart['name']);
        self::assertArrayNotHasKey('shipping', $cart['payload']);

        $removed = $factory->lineEvent('remove_from_cart', 'EUR', $item, 1);
        self::assertNotNull($removed);
        self::assertEqualsWithDelta(100.0, $removed['payload']['value'], 0.001);

        $wishlist = $factory->lineEvent('add_to_wishlist', 'EUR', $item, 1);
        self::assertNotNull($wishlist);
        self::assertSame('add_to_wishlist', $wishlist['name']);

        $purchase = $factory->fromLines('purchase', 'EUR', $lines, '10001', ['tax' => 19.0, 'shipping' => 4.2]);
        self::assertNotNull($purchase);
        self::assertEqualsWithDelta(90.0, $purchase['payload']['value'], 0.001);
        self::assertEqualsWithDelta(19.0, $purchase['payload']['tax'], 0.001);
        self::assertEqualsWithDelta(4.2, $purchase['payload']['shipping'], 0.001);
        self::assertSame('WELCOME10', $purchase['payload']['coupon']);
        self::assertSame('10001', $purchase['payload']['transaction_id']);

        self::assertSame(['method' => 'Shopware'], $factory->account('login')['payload']);
        self::assertSame(['method' => 'Shopware'], $factory->account('sign_up')['payload']);
        self::assertNull($factory->account('identify'));
    }

    public function testIdentifyDropsEmptyTraitsAndRequiresACustomerId(): void
    {
        self::assertNull(IdentifyPayload::fromValues('  ', ['email' => 'a@example.com']));
        $payload = IdentifyPayload::fromValues('customer-1', [
            'email' => 'a@example.com',
            'firstName' => 'Ada',
            'lastName' => '',
            'phone' => '  ',
            'city' => 'Berlin',
            'state' => 'BE',
            'zip' => '10115',
            'country' => 'Germany',
            'password' => 'secret',
        ]);
        self::assertNotNull($payload);
        self::assertSame('customer-1', $payload['userId']);
        self::assertSame('a@example.com', $payload['traits']['email']);
        self::assertArrayNotHasKey('lastName', $payload['traits']);
        self::assertArrayNotHasKey('phone', $payload['traits']);
        self::assertArrayNotHasKey('password', $payload['traits']);
    }

    public function testAuthQueueOrdersSignUpBeforeLoginAndPurchaseFlagBlocksASecondSend(): void
    {
        $queue = new AuthEventQueue();
        $bag = $queue->push([], 'login');
        $bag = $queue->push($bag, 'sign_up');
        $bag = $queue->push($bag, 'login');
        $pulled = $queue->pull($bag);
        self::assertSame(['sign_up', 'login'], $pulled['events']);
        self::assertArrayNotHasKey(AuthEventQueue::KEY, $pulled['bag']);

        $dedup = new PurchaseDedup();
        self::assertFalse($dedup->alreadyTracked(null));
        self::assertFalse($dedup->alreadyTracked([]));
        $marked = $dedup->mark(['other' => 'keep']);
        self::assertTrue($dedup->alreadyTracked($marked));
        self::assertSame('keep', $marked['other']);
        self::assertSame(PurchaseDedup::FIELD, OrderTrackingCustomField::FIELD_NAME);
        self::assertSame('order', (new OrderTrackingCustomField())->definition()['relations'][0]['entityName']);
    }
}
