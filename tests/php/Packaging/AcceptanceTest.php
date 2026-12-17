<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Packaging;

use Hardal\Analytics\Config\ConfigKeys;
use Hardal\Analytics\Config\TrackingConfigFactory;
use Hardal\Analytics\Ecommerce\ItemObject;
use Hardal\Analytics\Ecommerce\ProductCategoryPath;
use Hardal\Analytics\Ecommerce\ShopwareLineMapper;
use Hardal\Analytics\HardalAnalytics;
use Hardal\Analytics\Storefront\HardalRequest;
use Hardal\Analytics\Storefront\Subscriber\HardalStorefrontSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\Event\BeforeSystemConfigChangedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Page;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

require_once dirname(__DIR__, 3) . '/stubs/platform.php';

final class AcceptanceTest extends TestCase
{
    public function testUninstallAfterDeactivationUsesCoreRepositoryOnlyForRemoval(): void
    {
        $plugin = new HardalAnalytics();
        $container = $this->createMock(Container::class);
        $plugin->container = $container;
        $repository = $this->createMock(EntityRepository::class);
        $container->expects(self::once())->method('get')->with('custom_field_set.repository')->willReturn($repository);
        $result = $this->createStub(IdSearchResult::class);
        $result->method('firstId')->willReturn('field-set');
        $repository->method('searchIds')->willReturn($result);
        $repository->expects(self::once())->method('delete')->with([['id' => 'field-set']]);
        $keep = $this->createMock(UninstallContext::class);
        $keep->method('keepUserData')->willReturn(true);
        $plugin->uninstall($keep);
        $plugin->uninstall(new UninstallContext());
    }

    public function testOnlyAccountFormLoginAndNonGuestRegistrationAreQueued(): void
    {
        foreach ([
            [true, 'frontend.account.login', false, null],
            [true, 'frontend.account.register.save', true, null],
            [false, 'frontend.account.register.save', false, null],
            [false, 'frontend.account.register.save', true, 'sign_up'],
            [false, 'frontend.account.login', false, 'login'],
        ] as [$guest, $route, $register, $expected]) {
            $customer = $this->createMock(CustomerEntity::class);
            $customer->method('getId')->willReturn('customer');
            $customer->method('getGuest')->willReturn($guest);
            $event = $this->createMock($register ? CustomerRegisterEvent::class : CustomerLoginEvent::class);
            $event->method('getCustomer')->willReturn($customer);
            $session = $this->createMock(Session::class);
            $session->expects($expected === null ? self::never() : self::once())
                ->method('set')->with('hardal_auth_events', ['channel' => 'shop', 'customer' => 'customer', 'hardal_auth_events' => [$expected]]);
            $request = $this->createMock(Request::class);
            $request->attributes = new \Symfony\Component\HttpFoundation\ParameterBag();
            $request->attributes->set('_route', $route);
            $request->attributes->set('sw-sales-channel-id', 'shop');
            $request->method('hasSession')->willReturn(true);
            $request->method('getSession')->willReturn($session);
            $stack = $this->createMock(RequestStack::class);
            $stack->method('getCurrentRequest')->willReturn($request);
            $subscriber = new HardalStorefrontSubscriber(
                new SalesChannelRepository(), new EntityRepository(), new EntityRepository(),
                $stack, $this->createMock(UrlGeneratorInterface::class),
                new ProductCategoryPath(new CategoryBreadcrumbBuilder(), new EntityRepository())
            );
            if ($register) {
                $subscriber->onRegister($event);
            } else {
                $subscriber->onLogin($event);
            }
        }
    }

    public function testOptionalFields(): void
    {
        $item = ItemObject::normalize(['productId' => 'variant', 'item_brand' => ' ', 'item_category' => ''], 1);
        self::assertArrayNotHasKey('item_brand', $item);
        self::assertArrayNotHasKey('item_category', $item);
        self::assertSame('variant', $item['item_id']);
        self::assertSame('Men', ItemObject::normalize(['item_category' => ' Men '], 1)['item_category']);
    }

    public function testListingSearchProductCartAndPurchaseSendTheSameCategoryPath(): void
    {
        $seo = $this->createStub(CategoryEntity::class);
        $breadcrumbs = $this->createMock(CategoryBreadcrumbBuilder::class);
        $breadcrumbs->expects(self::once())->method('getProductSeoCategory')->willReturn($seo);
        $breadcrumbs->expects(self::once())->method('build')->with($seo)
            ->willReturn(['clothing' => 'Clothing', 'shirts' => ' Shirts ', 'empty' => '']);
        $path = new ProductCategoryPath($breadcrumbs, new EntityRepository());

        $label = $this->createStub(CategoryEntity::class);
        $label->method('getTranslation')->willReturn('Men');
        $labelResult = $this->createStub(EntitySearchResult::class);
        $labelResult->method('getEntities')->willReturn(new EntityCollection([$label]));
        $categories = $this->createStub(EntityRepository::class);
        $categories->method('search')->willReturn($labelResult);

        $product = $this->createStub(SalesChannelProductEntity::class);
        $product->method('getId')->willReturn('product-1');
        $product->method('getProductNumber')->willReturn('SKU-1');
        $product->method('getCalculatedPrice')->willReturn(new CalculatedPrice());
        $context = new SalesChannelContext();
        $subscriber = new HardalStorefrontSubscriber(
            new SalesChannelRepository(), new EntityRepository(), $categories,
            new RequestStack(), $this->createStub(UrlGeneratorInterface::class), $path
        );

        $listed = [];
        $names = [];
        foreach (['category' => ['navigationId', 'men'], 'search' => ['search', 'shirt']] as $kind => [$key, $value]) {
            $request = new Request();
            if ($kind === 'search') {
                $request->query->set($key, $value);
            } else {
                $request->attributes->set($key, $value);
            }
            $listing = $this->createStub(EntitySearchResult::class);
            $listing->method('getEntities')->willReturn(new EntityCollection([$product]));
            $event = $this->createStub(ProductListingResultEvent::class);
            $event->method('getRequest')->willReturn($request);
            $event->method('getResult')->willReturn($listing);
            $event->method('getSalesChannelContext')->willReturn($context);
            $subscriber->onListing($event);
            $list = $request->attributes->get(HardalRequest::VIEW_ITEM_LIST);
            $listed[$kind] = $list['payload']['items'][0];
            $names[$kind] = $list['payload']['item_list_name'];
            self::assertArrayNotHasKey('fallback', $request->attributes->get(HardalRequest::LISTING));
        }
        self::assertSame(['category' => 'Men', 'search' => 'shirt'], $names);

        $mapper = new ShopwareLineMapper($this->createStub(UrlGeneratorInterface::class), $path);
        $detail = $mapper->viewItem($product, $context)['payload']['items'][0];
        $enrichment = ['product-1' => $mapper->enrichmentFromProduct($product, $context)];
        $line = $this->createStub(LineItem::class);
        $line->method('getType')->willReturn('product');
        $line->method('getPrice')->willReturn(new CalculatedPrice());
        $line->method('getReferencedId')->willReturn('product-1');
        $line->method('getPayload')->willReturn(['categoryName' => 'Catalogue #1']);
        $cart = $mapper->fromCartLineItem($line, 'gross', $enrichment);
        $order = $this->createStub(OrderLineItemEntity::class);
        $order->method('getType')->willReturn('product');
        $order->method('getPrice')->willReturn(new CalculatedPrice());
        $order->method('getReferencedId')->willReturn('product-1');
        $order->method('getPayload')->willReturn(['categoryName' => 'Catalogue #1']);
        $purchase = $mapper->fromOrderLineItem($order, 'gross', $enrichment);

        foreach ([$listed['category'], $listed['search'], $detail, $cart, $purchase] as $item) {
            self::assertSame('Clothing', $item['item_category']);
            self::assertSame('Shirts', $item['item_category2']);
            self::assertSame('', $item['item_category3'] ?? '');
        }
    }

    public function testCategoryPathIsEmptyWhenShopwareFindsNoneOrFailsAndResetsBetweenRequests(): void
    {
        $product = $this->createStub(ProductEntity::class);
        $product->method('getId')->willReturn('product-1');
        $context = new SalesChannelContext();

        $none = $this->createStub(CategoryBreadcrumbBuilder::class);
        $none->method('getProductSeoCategory')->willReturn(null);
        self::assertSame([], (new ProductCategoryPath($none, new EntityRepository()))->names($product, $context));

        $failing = $this->createStub(CategoryBreadcrumbBuilder::class);
        $failing->method('getProductSeoCategory')->willThrowException(new \RuntimeException('db'));
        self::assertSame([], (new ProductCategoryPath($failing, new EntityRepository()))->names($product, $context));

        $deep = $this->createMock(CategoryBreadcrumbBuilder::class);
        $deep->method('getProductSeoCategory')->willReturn($this->createStub(CategoryEntity::class));
        $deep->expects(self::exactly(2))->method('build')->willReturn(['A', 'B', 'C', 'D']);
        $path = new ProductCategoryPath($deep, new EntityRepository());
        self::assertSame(['A', 'B', 'C'], $path->names($product, $context));
        self::assertSame(['A', 'B', 'C'], $path->names($product, $context));
        $path->reset();
        self::assertSame(['A', 'B', 'C'], $path->names($product, $context));
    }

    public function testVariantPathUsesItsOwnMainCategoriesLikeTheProductPage(): void
    {
        $own = new MainCategoryCollection();
        $found = $this->createStub(EntitySearchResult::class);
        $found->method('getEntities')->willReturn($own);
        $mainCategories = $this->createMock(EntityRepository::class);
        $mainCategories->expects(self::once())->method('search')->willReturn($found);
        $seen = [];
        $breadcrumbs = $this->createStub(CategoryBreadcrumbBuilder::class);
        $breadcrumbs->method('getProductSeoCategory')->willReturnCallback(
            static function (ProductEntity $product) use (&$seen): null {
                $seen[] = $product->getMainCategories();

                return null;
            }
        );
        $path = new ProductCategoryPath($breadcrumbs, $mainCategories);
        $context = new SalesChannelContext();

        $listedVariant = self::product('variant', 'parent', null);
        $path->names($listedVariant, $context);
        $path->names(self::product('page-variant', 'parent', $own), $context);
        $path->names(self::product('main', null, null), $context);

        self::assertSame([$own, $own, null], $seen);
        self::assertNull($listedVariant->getMainCategories());
    }

    public function testConfirmPageKeepsCartProductsForItsRemoveButtons(): void
    {
        $request = new Request();
        $event = $this->createStub(CheckoutConfirmPageLoadedEvent::class);
        $event->method('getRequest')->willReturn($request);
        $event->method('getPage')->willReturn(new Page());
        $event->method('getSalesChannelContext')->willReturn(new SalesChannelContext());
        $subscriber = new HardalStorefrontSubscriber(
            new SalesChannelRepository(), new EntityRepository(), new EntityRepository(),
            new RequestStack(), $this->createStub(UrlGeneratorInterface::class),
            new ProductCategoryPath(new CategoryBreadcrumbBuilder(), new EntityRepository())
        );

        $subscriber->onCheckoutConfirm($event);

        self::assertSame([], $request->attributes->get(HardalRequest::CART_PRODUCTS));
    }

    private static function product(string $id, ?string $parentId, ?MainCategoryCollection $mainCategories): ProductEntity
    {
        return new class($id, $parentId, $mainCategories) extends ProductEntity {
            public function __construct(
                private readonly string $id,
                private readonly ?string $parentId,
                private ?MainCategoryCollection $mainCategories,
            ) {
            }

            public function getId(): string { return $this->id; }

            public function getParentId(): ?string { return $this->parentId; }

            public function getMainCategories(): ?MainCategoryCollection { return $this->mainCategories; }

            public function setMainCategories(MainCategoryCollection $mainCategories): void { $this->mainCategories = $mainCategories; }
        };
    }

    public function testRemovalUsesProductRouteAndLineMetadataWithoutCatalogData(): void
    {
        $line = $this->createMock(LineItem::class);
        $line->method('getType')->willReturn('product');
        $line->method('getPrice')->willReturn(new CalculatedPrice());
        $line->method('getReferencedId')->willReturn('variant');
        $line->method('getPayload')->willReturn([
            'manufacturerName' => 'Maker', 'categoryName' => 'Men', 'productNumber' => 'SKU',
        ]);
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects(self::once())->method('generate')
            ->with('frontend.detail.page', ['productId' => 'variant'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('https://shop.example/detail/variant');
        $item = (new ShopwareLineMapper($router))->fromCartLineItem($line, 'gross', []);
        self::assertSame('SKU', $item['item_id']);
        self::assertSame('Maker', $item['item_brand']);
        self::assertSame('Men', $item['item_category']);
        self::assertSame('https://shop.example/detail/variant', $item['item_url']);
    }

    public function testSaveListenerRejectsBadChannelOverride(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('HTTPS');
        (new TrackingConfigFactory())->validateSave(
            new BeforeSystemConfigChangedEvent(ConfigKeys::TRACKING_DOMAIN, 'http://example.org', 'channel')
        );
    }

    public function testConfigurationSaveErrors(): void
    {
        $factory = new TrackingConfigFactory();
        foreach (['https://example.org:80abc', 'https://example.org:', 'https://256.1.1.1', 'https://host.123', 'https://[example.org]', 'https://bad|host', 'http://example.org', 'https://example.org/path', 'https://example.org?q', 'https://example.org#f', 'https://user@example.org'] as $value) {
            try {
                $factory->validateSave(new BeforeSystemConfigChangedEvent(ConfigKeys::TRACKING_DOMAIN, $value, null));
                self::fail('Invalid domain accepted');
            } catch (BadRequestHttpException $error) {
                self::assertStringContainsString('tracking domain', $error->getMessage());
                self::assertStringContainsString('HTTPS', $error->getMessage());
            }
        }
        foreach (['https://example.org/', null] as $value) {
            $factory->validateSave(new BeforeSystemConfigChangedEvent(ConfigKeys::TRACKING_DOMAIN, $value, null));
        }
        self::assertSame('https://127.0.0.1', $factory->normalizeDomain('https://127.0.0.1/'));
        self::assertSame('https://[::1]:8443', $factory->normalizeDomain('https://[::1]:8443/'));
        $factory->validateSave(new BeforeSystemConfigChangedEvent('other.config.tenantId', 'invalid', null));
        foreach ([ConfigKeys::TENANT_ID, ConfigKeys::SOURCE_ID] as $key) {
            try {
                $factory->validateSave(new BeforeSystemConfigChangedEvent($key, 'invalid', null));
                self::fail('Invalid UUID accepted');
            } catch (BadRequestHttpException $error) {
                self::assertStringContainsString($key === ConfigKeys::TENANT_ID ? 'Tenant ID' : 'Source ID', $error->getMessage());
                self::assertStringContainsString('UUID', $error->getMessage());
            }
            $factory->validateSave(new BeforeSystemConfigChangedEvent($key, '11111111-0000-4000-8000-aaaaaaaaaaaa', null));
        }
    }

    public function testOnlyStorefrontHelperLoadsWithAssetVersion(): void
    {
        $config = (new TrackingConfigFactory())->fromArray([
            'trackingDomain' => 'https://example.org',
            'tenantId' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
            'sourceId' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
        ]);
        $html = (new \Hardal\Analytics\Storefront\TrackerMarkupRenderer())->render(
            $config, [], 'https://cdn.example.org/path/hardal-analytics.js?v=1', true
        );
        self::assertSame(1, substr_count($html, '<script src='));
        self::assertStringContainsString(
            '<script src="https://cdn.example.org/path/hardal-analytics.js?v=1" defer></script>',
            $html
        );
    }

    public function testMerchantAndShopperInstructions(): void
    {
        $root = dirname(__DIR__, 3);
        $readme = (string) file_get_contents($root . '/README.md');
        self::assertStringContainsString('In **Engagement → Events**, confirm one', $readme);
        self::assertStringContainsString('6.5', $readme);
        self::assertStringContainsString('**…**', $readme);
        foreach (glob($root . '/src/Resources/snippet/*/*.json') as $file) {
            $snippet = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertStringContainsString('Tracker', $snippet['hardal-analytics']['cookie']['description']);
        }
    }
}
