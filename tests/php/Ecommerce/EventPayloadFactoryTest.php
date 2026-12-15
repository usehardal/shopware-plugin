<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Ecommerce;

use Hardal\Analytics\Ecommerce\EventPayloadFactory;
use Hardal\Analytics\Ecommerce\NetPrice;
use Hardal\Analytics\Ecommerce\ProductItemFactory;
use PHPUnit\Framework\TestCase;

final class EventPayloadFactoryTest extends TestCase
{
    public function testNetPriceRemovesTaxOnlyWhenPricesAreGross(): void
    {
        self::assertEqualsWithDelta(100.0, NetPrice::unit(119.0, 19.0, 1, 'gross'), 0.001);
        self::assertEqualsWithDelta(10.0, NetPrice::unit(11.90, 3.80, 2, 'gross'), 0.001);
        self::assertEqualsWithDelta(20.0, NetPrice::total(23.80, 3.80, 'gross'), 0.001);
        self::assertEqualsWithDelta(100.0, NetPrice::unit(100.0, 19.0, 1, 'net'), 0.001);
        self::assertEqualsWithDelta(100.0, NetPrice::total(100.0, 19.0, 'net'), 0.001);
        self::assertEqualsWithDelta(100.0, NetPrice::total(100.0, 0.0, 'tax-free'), 0.001);
    }

    public function testViewItemUsesSkuPriceWithoutTaxAndQuantityOne(): void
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
            'gross'
        );
        self::assertNotNull($item);

        $event = (new EventPayloadFactory())->viewItem('eur', $item);
        self::assertNotNull($event);
        self::assertSame('view_item', $event['name']);
        self::assertSame('view_item:SW10001', $event['dedupeKey']);
        self::assertSame('EUR', $event['payload']['currency']);
        self::assertEqualsWithDelta(100.0, $event['payload']['value'], 0.001);
        self::assertSame('SW10001', $event['payload']['items'][0]['item_id']);
        self::assertSame('Tee', $event['payload']['items'][0]['item_name']);
        self::assertEqualsWithDelta(100.0, $event['payload']['items'][0]['price'], 0.001);
        self::assertSame(1, $event['payload']['items'][0]['quantity']);
        self::assertSame('Shirts', $event['payload']['items'][0]['item_category']);
        self::assertSame('Hardal', $event['payload']['items'][0]['item_brand']);
        self::assertArrayNotHasKey('tax', $event['payload']);
        self::assertArrayNotHasKey('shipping', $event['payload']);
    }

    public function testViewItemFallsBackToProductIdWhenSkuIsMissing(): void
    {
        $item = (new ProductItemFactory())->fromPrice('', '0189aabbccddeeff', 'Tee', '', '', 10.0, 0.0, 1, 'net');
        self::assertNotNull($item);
        self::assertSame('0189aabbccddeeff', $item['item_id']);
        self::assertNull((new ProductItemFactory())->fromPrice('  ', '  ', 'Tee', '', '', 10, 0, 1, 'net'));
    }

    public function testAddToCartSendsQuantityAndNetValue(): void
    {
        $event = (new EventPayloadFactory())->addToCart('EUR', [
            'item_id' => 'SW10002',
            'item_name' => 'Cap',
            'price' => 10.0,
            'item_category' => 'Accessories',
            'item_brand' => 'Hardal',
        ], 2);

        self::assertNotNull($event);
        self::assertSame('add_to_cart', $event['name']);
        self::assertEqualsWithDelta(20.0, $event['payload']['value'], 0.001);
        self::assertSame('EUR', $event['payload']['currency']);
        self::assertSame(2, $event['payload']['items'][0]['quantity']);
        self::assertEqualsWithDelta(10.0, $event['payload']['items'][0]['price'], 0.001);
        self::assertSame('SW10002', $event['payload']['items'][0]['item_id']);
        self::assertArrayNotHasKey('shipping', $event['payload']);
    }

    public function testBeginCheckoutAndPurchaseExcludeShippingAndTax(): void
    {
        $lines = [
            [
                'type' => 'product',
                'item_id' => 'SW10001',
                'item_name' => 'Tee',
                'unitNet' => 100.0,
                'totalNet' => 100.0,
                'quantity' => 1,
                'item_category' => 'Shirts',
                'item_brand' => 'Hardal',
            ],
            [
                'type' => 'product',
                'item_id' => 'SW10002',
                'item_name' => 'Cap',
                'unitNet' => 10.0,
                'totalNet' => 20.0,
                'quantity' => 2,
                'item_category' => 'Accessories',
                'item_brand' => 'Hardal',
            ],
            [
                'type' => 'shipping',
                'item_id' => 'shipping',
                'item_name' => 'Shipping',
                'unitNet' => 5.99,
                'totalNet' => 5.99,
                'quantity' => 1,
            ],
            [
                'type' => 'promotion',
                'totalNet' => -10.0,
                'unitNet' => -10.0,
                'quantity' => 1,
            ],
        ];

        $factory = new EventPayloadFactory();
        $checkout = $factory->fromLines('begin_checkout', 'EUR', $lines);
        self::assertNotNull($checkout);
        self::assertSame('begin_checkout', $checkout['name']);
        self::assertEqualsWithDelta(110.0, $checkout['payload']['value'], 0.001);
        self::assertSame('EUR', $checkout['payload']['currency']);
        self::assertCount(2, $checkout['payload']['items']);
        self::assertSame(2, $checkout['payload']['items'][1]['quantity']);
        self::assertEqualsWithDelta(10.0, $checkout['payload']['items'][1]['price'], 0.001);
        self::assertArrayNotHasKey('shipping', $checkout['payload']);
        self::assertArrayNotHasKey('tax', $checkout['payload']);

        $purchase = $factory->fromLines('purchase', 'EUR', $lines, '10001');
        self::assertNotNull($purchase);
        self::assertSame('purchase:10001', $purchase['dedupeKey']);
        self::assertSame('10001', $purchase['payload']['transaction_id']);
        self::assertEqualsWithDelta(110.0, $purchase['payload']['value'], 0.001);
        self::assertSame('EUR', $purchase['payload']['currency']);
        self::assertSame(['transaction_id', 'value', 'currency', 'tax', 'shipping', 'items'], array_keys($purchase['payload']));
        self::assertEqualsWithDelta(0.0, $purchase['payload']['tax'], 0.001);
        self::assertEqualsWithDelta(0.0, $purchase['payload']['shipping'], 0.001);
        self::assertSame('SW10001', $purchase['payload']['items'][0]['item_id']);
        self::assertSame('Hardal', $purchase['payload']['items'][0]['item_brand']);

        self::assertSame($purchase['dedupeKey'], $factory->fromLines('purchase', 'EUR', $lines, '10001')['dedupeKey']);
        self::assertNull($factory->fromLines('purchase', 'EUR', $lines, '  '));
        self::assertNull($factory->fromLines('begin_checkout', 'EUR', [
            ['type' => 'shipping', 'totalNet' => 5.99, 'unitNet' => 5.99, 'quantity' => 1, 'item_id' => 'ship', 'item_name' => 'Shipping'],
        ]));
    }
}
