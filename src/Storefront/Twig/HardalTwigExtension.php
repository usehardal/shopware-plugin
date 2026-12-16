<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront\Twig;

use Hardal\Analytics\Config\SalesChannelConfigResolver;
use Hardal\Analytics\Config\TrackingConfig;
use Hardal\Analytics\Ecommerce\AuthEventQueue;
use Hardal\Analytics\Ecommerce\EventPayloadFactory;
use Hardal\Analytics\Ecommerce\ProductCategoryPath;
use Hardal\Analytics\Ecommerce\ShopwareLineMapper;
use Hardal\Analytics\Storefront\CustomerIdentity;
use Hardal\Analytics\Storefront\HardalRequest;
use Hardal\Analytics\Storefront\StorefrontRequest;
use Hardal\Analytics\Storefront\TrackerMarkupRenderer;
use JsonException;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class HardalTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly SalesChannelConfigResolver $resolver,
        private readonly TrackerMarkupRenderer $renderer,
        private readonly UrlGeneratorInterface $router,
        private readonly ProductCategoryPath $categoryPath,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('hardal_storefront_markup', $this->renderMarkup(...)),
            new TwigFunction('hardal_product_json', $this->productJson(...)),
            new TwigFunction('hardal_select_json', $this->selectJson(...)),
            new TwigFunction('hardal_line_item_json', $this->lineItemJson(...)),
            new TwigFunction('hardal_listing_markup', $this->listingMarkup(...)),
        ];
    }

    public function renderMarkup(string $helperSrc): string
    {
        $config = null;
        $request = $this->activeRequest($config);
        if ($request === null) {
            return '';
        }

        $context = $request->attributes->get('sw-sales-channel-context');
        $customer = $context instanceof SalesChannelContext ? $context->getCustomer() : null;
        $events = $customer !== null ? $this->authEvents($request, $customer->getId()) : [];
        $referrer = $request->headers->get('referer');
        if (is_string($referrer) && StorefrontRequest::isSensitiveReferrer($referrer)) {
            $request->attributes->set(HardalRequest::PRIVATE_MARKUP, true);

            return '';
        }

        $private = $events !== [];
        $identity = $private && $customer !== null && $config?->identifyEnabled
            ? (new CustomerIdentity())->payload($customer)
            : null;
        foreach (HardalRequest::pageEventKeys() as $key) {
            if ($key === HardalRequest::AUTH_EVENTS) {
                continue;
            }
            $event = $request->attributes->get($key);
            if (is_array($event) && isset($event['name'], $event['payload'])) {
                $events[] = $event;
                if (in_array($key, [
                    HardalRequest::VIEW_CART,
                    HardalRequest::BEGIN_CHECKOUT,
                    HardalRequest::ADD_SHIPPING_INFO,
                    HardalRequest::ADD_PAYMENT_INFO,
                    HardalRequest::PURCHASE,
                ], true)) {
                    $private = true;
                }
            }
        }

        if ($private) {
            $request->attributes->set(HardalRequest::PRIVATE_MARKUP, true);
        }

        return $this->renderer->render($config, $events, $helperSrc, true, $identity);
    }

    public function productJson(mixed $product): string
    {
        $data = $this->productData($product, false);
        if ($data === null) {
            return '';
        }

        return $this->encode($data);
    }

    public function selectJson(mixed $product): string
    {
        $data = $this->productData($product, true);
        if ($data === null || !isset($data['item']['index'])) {
            return '';
        }

        return $this->encode($data);
    }

    public function lineItemJson(mixed $lineItem): string
    {
        if (!$lineItem instanceof LineItem) {
            return '';
        }

        $request = $this->activeRequest();
        if ($request === null) {
            return '';
        }

        $context = $request->attributes->get('sw-sales-channel-context');
        if (!$context instanceof SalesChannelContext) {
            return '';
        }

        $products = $request->attributes->get(HardalRequest::CART_PRODUCTS);
        $mapped = (new ShopwareLineMapper($this->router))->fromCartLineItem(
            $lineItem,
            $context->getTaxState(),
            is_array($products) ? $products : []
        );
        if ($mapped === null || ($mapped['type'] ?? '') !== LineItem::PRODUCT_LINE_ITEM_TYPE) {
            return '';
        }

        $event = (new EventPayloadFactory())->lineEvent(
            'remove_from_cart',
            $context->getCurrency()->getIsoCode(),
            $mapped,
            (int) $mapped['quantity']
        );
        if ($event === null) {
            return '';
        }

        return $this->encode([
            'currency' => $event['payload']['currency'],
            'item' => $event['payload']['items'][0],
        ]);
    }

    public function listingMarkup(): string
    {
        $request = $this->activeRequest();
        if ($request === null) {
            return '';
        }

        $events = [];
        foreach ([HardalRequest::SEARCH, HardalRequest::VIEW_ITEM_LIST] as $key) {
            $event = $request->attributes->get($key);
            if (is_array($event) && isset($event['name'], $event['payload'])) {
                $events[] = $event;
            }
        }
        if ($events === []) {
            return '';
        }

        $json = $this->encode(['events' => $events]);
        if ($json === '') {
            return '';
        }

        return '<script type="application/json" id="hardal-analytics-listing">' . $json . '</script>';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function productData(mixed $product, bool $listedOnly): ?array
    {
        if (!$product instanceof ProductEntity) {
            return null;
        }

        $request = $this->activeRequest();
        if ($request === null) {
            return null;
        }

        $context = $request->attributes->get('sw-sales-channel-context');
        if (!$context instanceof SalesChannelContext) {
            return null;
        }

        $data = (new ShopwareLineMapper($this->router, $this->categoryPath))->productDataAttribute($product, $context);
        if ($data === null) {
            return null;
        }

        $listing = $request->attributes->get(HardalRequest::LISTING);
        if (!is_array($listing)) {
            return $listedOnly ? null : $data;
        }

        $indexMap = isset($listing['index']) && is_array($listing['index']) ? $listing['index'] : [];
        if (!isset($indexMap[$product->getId()])) {
            return $listedOnly ? null : $data;
        }

        $data['item_list_id'] = (string) ($listing['item_list_id'] ?? '');
        $data['item_list_name'] = (string) ($listing['item_list_name'] ?? '');
        $data['item']['index'] = (int) $indexMap[$product->getId()];

        return $data;
    }

    private function isSensitive(Request $request): bool
    {
        return StorefrontRequest::isSensitive(
            (string) $request->attributes->get('_route'),
            $request->getPathInfo(),
            $request->query->all()
        );
    }

    private function activeRequest(?TrackingConfig &$config = null): ?Request
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || $this->isSensitive($request) || !StorefrontRequest::isStorefront($request->attributes->all())) {
            return null;
        }

        $salesChannelId = $request->attributes->get('sw-sales-channel-id');
        if (!is_string($salesChannelId) || $salesChannelId === '' || ($config = $this->resolver->resolve($salesChannelId)) === null) {
            return null;
        }

        return $request;
    }

    /**
     * Account events are read only for a signed-in customer so anonymous HTTP cache never starts a session.
     *
     * @return list<array<string, mixed>>
     */
    private function authEvents(Request $request, string $customerId): array
    {
        if (!$request->hasSession()) {
            return [];
        }

        $session = $request->getSession();
        if (!$session->has(AuthEventQueue::KEY)) {
            return [];
        }

        $flash = $session->remove(AuthEventQueue::KEY);
        if (!is_array($flash) || ($flash['channel'] ?? null) !== $request->attributes->get('sw-sales-channel-id')
            || ($flash['customer'] ?? null) !== $customerId) {
            return [];
        }

        $pulled = (new AuthEventQueue())->pull($flash);
        $events = [];
        $factory = new EventPayloadFactory();
        foreach ($pulled['events'] as $name) {
            $event = $factory->account($name);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encode(array $data): string
    {
        try {
            return json_encode(
                $data,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return '';
        }
    }
}
