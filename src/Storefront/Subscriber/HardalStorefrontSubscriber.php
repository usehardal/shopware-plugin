<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront\Subscriber;

use Hardal\Analytics\Ecommerce\AuthEventQueue;
use Hardal\Analytics\Ecommerce\EventPayloadFactory;
use Hardal\Analytics\Ecommerce\PurchaseDedup;
use Hardal\Analytics\Ecommerce\ShopwareLineMapper;
use Hardal\Analytics\Storefront\HardalRequest;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\Events\ProductSearchResultEvent;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Offcanvas\OffcanvasCartPageLoadedEvent;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

final class HardalStorefrontSubscriber implements EventSubscriberInterface
{
    private readonly ShopwareLineMapper $lines;

    private readonly EventPayloadFactory $events;

    private readonly PurchaseDedup $purchases;

    private readonly AuthEventQueue $authEvents;

    public function __construct(
        private readonly SalesChannelRepository $products,
        private readonly EntityRepository $orders,
        private readonly EntityRepository $categories,
        private readonly RequestStack $requestStack,
        UrlGeneratorInterface $router,
    ) {
        $this->lines = new ShopwareLineMapper($router);
        $this->events = new EventPayloadFactory();
        $this->purchases = new PurchaseDedup();
        $this->authEvents = new AuthEventQueue();
    }

    /**
     * Below Shopware's CacheResponseSubscriber::setResponseCache (-1500), which calls
     * setSharedMaxAge on cacheable routes and would otherwise turn our header public.
     */
    public const PRIVATE_MARKUP_PRIORITY = -2000;

    public static function getSubscribedEvents(): array
    {
        return [
            'kernel.response' => ['protectPrivateMarkup', self::PRIVATE_MARKUP_PRIORITY],
            ProductPageLoadedEvent::class => 'onProductPage',
            ProductListingResultEvent::class => 'onListing',
            ProductSearchResultEvent::class => 'onListing',
            OffcanvasCartPageLoadedEvent::class => 'onCart',
            CheckoutCartPageLoadedEvent::class => 'onCart',
            CheckoutConfirmPageLoadedEvent::class => 'onCheckoutConfirm',
            CheckoutFinishPageLoadedEvent::class => 'onCheckoutFinish',
            CustomerRegisterEvent::class => 'onRegister',
            CustomerLoginEvent::class => 'onLogin',
        ];
    }

    public function protectPrivateMarkup(ResponseEvent $event): void
    {
        if ($event->getRequest()->attributes->get(HardalRequest::PRIVATE_MARKUP) === true) {
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
        }
    }

    public function onProductPage(ProductPageLoadedEvent $event): void
    {
        $payload = $this->lines->viewItem($event->getPage()->getProduct(), $event->getSalesChannelContext());
        if ($payload === null) {
            return;
        }

        $event->getRequest()->attributes->set(HardalRequest::VIEW_ITEM, $payload);
    }

    public function onListing(ProductListingResultEvent $event): void
    {
        $request = $event->getRequest();
        $context = $event->getSalesChannelContext();
        $items = [];
        $index = [];
        $position = 0;
        foreach ($event->getResult()->getEntities() as $product) {
            if (!$product instanceof ProductEntity) {
                continue;
            }
            $item = $this->lines->catalogItem($product, $context->getTaxState(), $position);
            if ($item === null) {
                continue;
            }
            $items[] = $item;
            $index[$product->getId()] = $position;
            ++$position;
        }

        $term = $request->query->get('search');
        $term = is_string($term) ? trim($term) : '';
        $route = (string) $request->attributes->get('_route');
        $navigationId = $request->attributes->get('navigationId');
        $isSearch = $term !== '' || str_contains($route, 'search');

        $fallback = [];
        if ($isSearch && $term !== '') {
            $listId = 'search';
            $listName = $term;
            $search = $this->events->search($term);
            if ($search !== null) {
                $request->attributes->set(HardalRequest::SEARCH, $search);
            }
        } elseif (is_string($navigationId) && $navigationId !== '') {
            $listId = $navigationId;
            $category = trim($this->categoryLabel($navigationId, $context));
            $listName = $category !== '' ? $category : 'Category';
            if (!$isSearch && $category !== '') {
                $fallback = ['item_category' => $category];
                foreach ($items as $position => $item) {
                    $items[$position] = $item + $fallback;
                }
            }
        } else {
            $listId = 'listing';
            $listName = 'Products';
        }

        $request->attributes->set(HardalRequest::LISTING, [
            'item_list_id' => $listId,
            'item_list_name' => $listName,
            'fallback' => $fallback,
            'index' => $index,
        ]);

        $list = $this->events->itemList('view_item_list', $listId, $listName, $items);
        if ($list !== null) {
            $request->attributes->set(HardalRequest::VIEW_ITEM_LIST, $list);
        }
    }

    public function onCart(CheckoutCartPageLoadedEvent|OffcanvasCartPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $items = $event->getPage()->getCart()->getLineItems();
        $products = $this->enrich($this->productIds($items), $context);
        $event->getRequest()->attributes->set(HardalRequest::CART_PRODUCTS, $products);
        if ($event instanceof OffcanvasCartPageLoadedEvent) {
            return;
        }

        $payload = $this->events->fromLines(
            'view_cart',
            $context->getCurrency()->getIsoCode(),
            $this->mapLines($items, $context, $products)
        );
        if ($payload !== null) {
            $event->getRequest()->attributes->set(HardalRequest::VIEW_CART, $payload);
        }
    }

    public function onCheckoutConfirm(CheckoutConfirmPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $lines = $this->mapLines($event->getPage()->getCart()->getLineItems(), $context);
        $currency = $context->getCurrency()->getIsoCode();
        $request = $event->getRequest();

        $checkout = $this->events->fromLines('begin_checkout', $currency, $lines);
        if ($checkout !== null) {
            $request->attributes->set(HardalRequest::BEGIN_CHECKOUT, $checkout);
        }

        $shipping = $this->events->fromLines('add_shipping_info', $currency, $lines, null, [
            'shipping_tier' => $this->translatedLabel($context->getShippingMethod()),
        ]);
        if ($shipping !== null) {
            $request->attributes->set(HardalRequest::ADD_SHIPPING_INFO, $shipping);
        }

        $payment = $this->events->fromLines('add_payment_info', $currency, $lines, null, [
            'payment_type' => $this->translatedLabel($context->getPaymentMethod()),
        ]);
        if ($payment !== null) {
            $request->attributes->set(HardalRequest::ADD_PAYMENT_INFO, $payment);
        }
    }

    public function onCheckoutFinish(CheckoutFinishPageLoadedEvent $event): void
    {
        $order = $event->getPage()->getOrder();
        $lineItems = $order->getLineItems();
        if ($lineItems === null || $this->purchases->alreadyTracked($order->getCustomFields())) {
            return;
        }

        $context = $event->getSalesChannelContext();
        $currency = $context->getCurrency()->getIsoCode();
        try {
            $orderCurrency = $order->getCurrency();
            if ($orderCurrency !== null && $orderCurrency->getIsoCode() !== '') {
                $currency = $orderCurrency->getIsoCode();
            }
        } catch (Throwable) {
            // Keep the sales-channel currency when the order currency is not loaded.
        }

        $lines = $this->mapLines($lineItems, $context);
        $payload = $this->events->fromLines('purchase', $currency, $lines, $order->getOrderNumber(), [
            'tax' => $this->orderTax($order),
            'shipping' => $this->shippingNet($order, $context->getTaxState()),
        ]);
        if ($payload === null) {
            return;
        }

        $event->getRequest()->attributes->set(HardalRequest::PURCHASE, $payload);
        $this->markPurchaseTracked($order, $context);
    }

    public function onRegister(CustomerRegisterEvent $event): void
    {
        $this->queueAuth('sign_up', $event->getCustomer());
    }

    public function onLogin(CustomerLoginEvent $event): void
    {
        $this->queueAuth('login', $event->getCustomer());
    }

    private function queueAuth(string $name, CustomerEntity $customer): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || !$request->hasSession()) {
            return;
        }

        if ($customer->getGuest() || ($name === 'login' && $request->attributes->get('_route') !== 'frontend.account.login')) {
            return;
        }

        $session = $request->getSession();
        $channel = $request->attributes->get('sw-sales-channel-id');
        $bag = $session->get(AuthEventQueue::KEY);
        if (!is_array($bag) || ($bag['channel'] ?? null) !== $channel || ($bag['customer'] ?? null) !== $customer->getId()) {
            $bag = ['channel' => $channel, 'customer' => $customer->getId()];
        }
        $session->set(AuthEventQueue::KEY, $this->authEvents->push($bag, $name));
    }

    private function markPurchaseTracked(OrderEntity $order, SalesChannelContext $context): void
    {
        try {
            $this->orders->update([[
                'id' => $order->getId(),
                'customFields' => $this->purchases->mark($order->getCustomFields()),
            ]], $context->getContext());
        } catch (Throwable) {
            // Keep the finish page usable if the order flag cannot be saved.
        }
    }

    /**
     * @param iterable<mixed> $lineItems
     * @param array<string, array<string, mixed>>|null $enrichment
     *
     * @return list<array<string, mixed>>
     */
    private function mapLines(iterable $lineItems, SalesChannelContext $context, ?array $enrichment = null): array
    {
        $enrichment ??= $this->enrich($this->productIds($lineItems), $context);
        $lines = [];
        foreach ($lineItems as $lineItem) {
            if ($lineItem instanceof LineItem) {
                $mapped = $this->lines->fromCartLineItem($lineItem, $context->getTaxState(), $enrichment);
            } elseif ($lineItem instanceof OrderLineItemEntity) {
                $mapped = $this->lines->fromOrderLineItem($lineItem, $context->getTaxState(), $enrichment);
            } else {
                continue;
            }

            if ($mapped !== null) {
                $lines[] = $mapped;
            }
        }

        return $lines;
    }

    /**
     * @param iterable<mixed> $lineItems
     *
     * @return list<string>
     */
    private function productIds(iterable $lineItems): array
    {
        $ids = [];
        foreach ($lineItems as $lineItem) {
            if (!is_object($lineItem) || !method_exists($lineItem, 'getType') || !method_exists($lineItem, 'getReferencedId')) {
                continue;
            }
            if ($lineItem->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE) {
                continue;
            }
            $id = $lineItem->getReferencedId();
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param list<string> $productIds
     *
     * @return array<string, array<string, mixed>>
     */
    private function enrich(array $productIds, SalesChannelContext $context): array
    {
        $productIds = array_values(array_unique($productIds));
        if ($productIds === []) {
            return [];
        }

        try {
            $criteria = new Criteria($productIds);
            $criteria->addAssociation('manufacturer');
            $criteria->addAssociation('seoCategory');
            $criteria->addAssociation('categories');
            $criteria->addAssociation('options');
            $result = $this->products->search($criteria, $context);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($result->getEntities() as $product) {
            if (!$product instanceof ProductEntity) {
                continue;
            }
            $map[$product->getId()] = $this->lines->enrichmentFromProduct($product);
        }

        return $map;
    }

    private function categoryLabel(string $categoryId, SalesChannelContext $context): string
    {
        try {
            $category = $this->categories->search(new Criteria([$categoryId]), $context->getContext())->first();
        } catch (Throwable) {
            return '';
        }

        if (!$category instanceof CategoryEntity) {
            return '';
        }

        $name = $category->getTranslation('name');

        return is_string($name) && $name !== '' ? $name : '';
    }

    private function translatedLabel(object $entity): string
    {
        if (method_exists($entity, 'getTranslation')) {
            $translated = $entity->getTranslation('name');
            if (is_string($translated) && $translated !== '') {
                return $translated;
            }
        }
        if (method_exists($entity, 'getName')) {
            $name = $entity->getName();
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return '';
    }

    private function orderTax(OrderEntity $order): float
    {
        $price = $order->getPrice();
        $tax = 0.0;
        foreach ($price->getCalculatedTaxes() as $calculatedTax) {
            $tax += $calculatedTax->getTax();
        }

        return $tax;
    }

    private function shippingNet(OrderEntity $order, string $taxState): float
    {
        $costs = $order->getShippingCosts();
        $tax = 0.0;
        foreach ($costs->getCalculatedTaxes() as $calculatedTax) {
            $tax += $calculatedTax->getTax();
        }

        return \Hardal\Analytics\Ecommerce\NetPrice::total($costs->getTotalPrice(), $tax, $taxState);
    }
}
