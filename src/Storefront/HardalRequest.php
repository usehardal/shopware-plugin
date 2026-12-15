<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

final class HardalRequest
{
    public const PRIVATE_MARKUP = 'hardal_analytics.private_markup';

    public const SEARCH = 'hardal_analytics.search';

    public const VIEW_ITEM_LIST = 'hardal_analytics.view_item_list';

    public const LISTING = 'hardal_analytics.listing';

    public const VIEW_ITEM = 'hardal_analytics.view_item';

    public const CART_PRODUCTS = 'hardal_analytics.cart_products';

    public const VIEW_CART = 'hardal_analytics.view_cart';

    public const BEGIN_CHECKOUT = 'hardal_analytics.begin_checkout';

    public const ADD_SHIPPING_INFO = 'hardal_analytics.add_shipping_info';

    public const ADD_PAYMENT_INFO = 'hardal_analytics.add_payment_info';

    public const PURCHASE = 'hardal_analytics.purchase';

    public const AUTH_EVENTS = 'hardal_analytics.auth_events';

    /**
     * @return list<string>
     */
    public static function pageEventKeys(): array
    {
        return [
            self::AUTH_EVENTS,
            self::SEARCH,
            self::VIEW_ITEM_LIST,
            self::VIEW_ITEM,
            self::VIEW_CART,
            self::BEGIN_CHECKOUT,
            self::ADD_SHIPPING_INFO,
            self::ADD_PAYMENT_INFO,
            self::PURCHASE,
        ];
    }
}
