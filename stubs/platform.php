<?php

namespace PHPUnit\Framework {
    if (!class_exists(TestCase::class)) {
        abstract class TestCase
        {
            protected function setUp(): void {}

            public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void {}

            public static function assertNotNull(mixed $actual, string $message = ''): void {}

            public static function assertNull(mixed $actual, string $message = ''): void {}

            public static function assertTrue(mixed $condition, string $message = ''): void {}

            public static function assertFalse(mixed $condition, string $message = ''): void {}

            public static function assertEqualsWithDelta(mixed $expected, mixed $actual, float $delta, string $message = ''): void {}

            public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void {}

            public static function assertStringNotContainsString(string $needle, string $haystack, string $message = ''): void {}

            public static function assertContains(mixed $needle, iterable $haystack, string $message = ''): void {}

            public static function assertNotContains(mixed $needle, iterable $haystack, string $message = ''): void {}

            public static function assertCount(int $expected, \Countable|iterable $haystack, string $message = ''): void {}

            public static function assertArrayNotHasKey(int|string $key, array $array, string $message = ''): void {}

            public static function assertGreaterThan(mixed $expected, mixed $actual, string $message = ''): void {}

            public static function assertDirectoryDoesNotExist(string $directory, string $message = ''): void {}

            public static function fail(string $message = ''): never {}
        }
    }
}

namespace Doctrine\DBAL {
    class Connection
    {
        /** @param array<string, mixed> $params */
        public function executeStatement(string $sql, array $params = []): int { return 0; }
    }
}

namespace Symfony\Component\HttpFoundation {
    class ParameterBag
    {
        /** @var array<string, mixed> */
        private array $values = [];

        /** @return array<string, mixed> */
        public function all(): array { return $this->values; }

        public function get(string $key, mixed $default = null): mixed { return $this->values[$key] ?? $default; }

        public function set(string $key, mixed $value): void { $this->values[$key] = $value; }

        public function has(string $key): bool { return isset($this->values[$key]); }
    }

    class InputBag extends ParameterBag
    {
    }

    class HeaderBag extends ParameterBag
    {
    }

    class Session
    {
        public function get(string $name, mixed $default = null): mixed { return $default; }

        public function set(string $name, mixed $value): void {}

        public function has(string $name): bool { return false; }

        public function remove(string $name): mixed { return null; }
    }

    class Request
    {
        public ParameterBag $attributes;

        public HeaderBag $headers;

        public InputBag $cookies;

        public InputBag $query;

        public function __construct()
        {
            $this->attributes = new ParameterBag();
            $this->headers = new HeaderBag();
            $this->cookies = new InputBag();
            $this->query = new InputBag();
        }

        public function getPathInfo(): string { return '/'; }

        public function hasSession(): bool { return false; }

        public function getSession(): Session { return new Session(); }
    }

    class RequestStack
    {
        public function getCurrentRequest(): ?Request { return null; }
    }

    class Response
    {
        public HeaderBag $headers;

        public function __construct()
        {
            $this->headers = new HeaderBag();
        }
    }
}

namespace Symfony\Component\HttpKernel\Event {
    class ResponseEvent
    {
        public function getRequest(): \Symfony\Component\HttpFoundation\Request { return new \Symfony\Component\HttpFoundation\Request(); }
        public function getResponse(): \Symfony\Component\HttpFoundation\Response { return new \Symfony\Component\HttpFoundation\Response(); }
    }
}

namespace Symfony\Component\Routing\Generator {
    interface UrlGeneratorInterface
    {
        public const ABSOLUTE_URL = 0;

        /** @param array<string, mixed> $parameters */
        public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_URL): string;
    }
}

namespace Symfony\Component\EventDispatcher {
    interface EventSubscriberInterface
    {
        /** @return array<string, string|array<mixed>> */
        public static function getSubscribedEvents(): array;
    }
}

namespace Symfony\Component\DependencyInjection {
    class Reference
    {
        public function __construct(string $id) {}
    }

    class Definition
    {
        public function addArgument(mixed $argument): static { return $this; }
        /** @param array<string, string> $attributes */
        public function addTag(string $name, array $attributes): static { return $this; }
    }

    class ContainerBuilder extends Container
    {
        public function removeDefinition(string $id): void {}
        public function register(string $id, string $class): Definition { return new Definition(); }
    }

    class Container
    {
        public function has(string $id): bool { return false; }

        public function get(string $id): object { return new \stdClass(); }
    }
}

namespace Twig\Extension {
    abstract class AbstractExtension
    {
        /** @return array<int, \Twig\TwigFunction> */
        public function getFunctions(): array { return []; }
    }
}

namespace Twig {
    class TwigFunction
    {
        public function __construct(string $name, callable $callable) {}
    }
}

namespace Shopware\Core\Framework {
    class Context
    {
        public function getLanguageId(): string { return ''; }
    }

    class Plugin
    {
        public \Symfony\Component\DependencyInjection\Container $container;

        public function __construct()
        {
            $this->container = new \Symfony\Component\DependencyInjection\Container();
        }

        public function build(\Symfony\Component\DependencyInjection\ContainerBuilder $container): void {}

        public function install(\Shopware\Core\Framework\Plugin\Context\InstallContext $context): void {}

        public function activate(\Shopware\Core\Framework\Plugin\Context\ActivateContext $context): void {}

        public function uninstall(\Shopware\Core\Framework\Plugin\Context\UninstallContext $context): void {}
    }
}

namespace Shopware\Core\Framework\Plugin\Context {
    class InstallContext
    {
        public function getContext(): \Shopware\Core\Framework\Context { return new \Shopware\Core\Framework\Context(); }
    }

    class ActivateContext extends InstallContext {}

    class UninstallContext extends InstallContext
    {
        public function keepUserData(): bool { return false; }
    }
}

namespace Shopware\Core\Framework\DataAbstractionLayer\Search\Filter {
    class EqualsFilter
    {
        public function __construct(string $field, mixed $value) {}
    }
}

namespace Shopware\Core\Framework\DataAbstractionLayer\Search {
    class Criteria
    {
        /** @param list<string> $ids */
        public function __construct(array $ids = []) {}

        public function addFilter(\Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter $filter): void {}

        public function addAssociation(string $path): void {}
    }

    class EntitySearchResult
    {
        public function getEntities(): \Shopware\Core\Framework\DataAbstractionLayer\EntityCollection { return new \Shopware\Core\Framework\DataAbstractionLayer\EntityCollection(); }
    }

    class IdSearchResult
    {
        public function firstId(): ?string { return null; }
    }
}

namespace Shopware\Core\Framework\DataAbstractionLayer {
    class Entity
    {
        public function getId(): string { return ''; }

        public function getTranslation(string $field): mixed { return null; }

        public function getName(): ?string { return null; }
    }

    class EntityRepository
    {
        /** @param array<int, array<string, mixed>> $data */
        public function create(array $data, \Shopware\Core\Framework\Context $context): void {}

        /** @param array<int, array<string, mixed>> $data */
        public function update(array $data, \Shopware\Core\Framework\Context $context): void {}

        /** @param array<int, array<string, mixed>> $data */
        public function delete(array $data, \Shopware\Core\Framework\Context $context): void {}

        public function search(\Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria $criteria, \Shopware\Core\Framework\Context $context): \Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult
        {
            return new \Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult();
        }

        public function searchIds(\Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria $criteria, \Shopware\Core\Framework\Context $context): \Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult
        {
            return new \Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult();
        }
    }

    /** @implements \IteratorAggregate<mixed> */
    class EntityCollection implements \IteratorAggregate
    {
        /** @param list<mixed> $elements */
        public function __construct(private array $elements = []) {}

        public function first(): mixed { return $this->elements[0] ?? null; }

        public function getIterator(): \Iterator { return new \ArrayIterator($this->elements); }
    }
}

namespace Shopware\Core\System\SystemConfig {
    class SystemConfigService
    {
        public function get(string $key, ?string $salesChannelId = null): mixed { return null; }
    }
}

namespace Shopware\Core\System\SalesChannel {
    class SalesChannelEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity {}

    class SalesChannelContext
    {
        public function getCurrency(): \Shopware\Core\System\Currency\CurrencyEntity { return new \Shopware\Core\System\Currency\CurrencyEntity(); }

        public function getTaxState(): string { return 'gross'; }

        public function getContext(): \Shopware\Core\Framework\Context { return new \Shopware\Core\Framework\Context(); }

        public function getSalesChannelId(): string { return ''; }

        public function getSalesChannel(): \Shopware\Core\System\SalesChannel\SalesChannelEntity { return new \Shopware\Core\System\SalesChannel\SalesChannelEntity(); }

        public function getCustomer(): ?\Shopware\Core\Checkout\Customer\CustomerEntity { return null; }

        public function getShippingMethod(): \Shopware\Core\Checkout\Shipping\ShippingMethodEntity { return new \Shopware\Core\Checkout\Shipping\ShippingMethodEntity(); }

        public function getPaymentMethod(): \Shopware\Core\Checkout\Payment\PaymentMethodEntity { return new \Shopware\Core\Checkout\Payment\PaymentMethodEntity(); }
    }
}

namespace Shopware\Core\System\SalesChannel\Entity {
    class SalesChannelRepository
    {
        public function search(\Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria $criteria, \Shopware\Core\System\SalesChannel\SalesChannelContext $context): \Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult
        {
            return new \Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult();
        }
    }
}

namespace Shopware\Core\System\Currency {
    class CurrencyEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getIsoCode(): string { return 'EUR'; }
    }
}

namespace Shopware\Core\Checkout\Shipping {
    class ShippingMethodEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity {}
}

namespace Shopware\Core\Checkout\Payment {
    class PaymentMethodEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity {}
}

namespace Shopware\Core\Checkout\Cart\Tax\Struct {
    class CalculatedTax
    {
        public function getTax(): float { return 0.0; }
    }
}

namespace Shopware\Core\Checkout\Cart\Price\Struct {
    class ListPrice
    {
        public function getPrice(): float { return 0.0; }

        public function getDiscount(): float { return 0.0; }
    }

    class CalculatedPrice
    {
        public function getUnitPrice(): float { return 0.0; }

        public function getQuantity(): int { return 1; }

        public function getTotalPrice(): float { return 0.0; }

        public function getListPrice(): ?ListPrice { return null; }

        /** @return iterable<\Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax> */
        public function getCalculatedTaxes(): iterable { return []; }
    }

    class CartPrice
    {
        /** @return iterable<\Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax> */
        public function getCalculatedTaxes(): iterable { return []; }
    }
}

namespace Shopware\Core\Checkout\Cart\LineItem {
    class LineItem
    {
        public const PRODUCT_LINE_ITEM_TYPE = 'product';

        public const PROMOTION_LINE_ITEM_TYPE = 'promotion';

        public function getType(): string { return self::PRODUCT_LINE_ITEM_TYPE; }

        public function getReferencedId(): ?string { return null; }

        public function getLabel(): ?string { return null; }

        public function getQuantity(): int { return 1; }

        public function getPrice(): ?\Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice { return null; }

        /** @return array<string, mixed> */
        public function getPayload(): array { return []; }
    }

    class LineItemCollection implements \IteratorAggregate
    {
        public function getIterator(): \Traversable
        {
            return new \ArrayIterator([]);
        }
    }
}

namespace Shopware\Core\Checkout\Cart {
    class Cart
    {
        public function getLineItems(): \Shopware\Core\Checkout\Cart\LineItem\LineItemCollection
        {
            return new \Shopware\Core\Checkout\Cart\LineItem\LineItemCollection();
        }
    }
}

namespace Shopware\Core\Checkout\Order\Aggregate\OrderLineItem {
    class OrderLineItemEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getType(): string { return 'product'; }

        public function getReferencedId(): ?string { return null; }

        public function getProductId(): ?string { return null; }

        public function getLabel(): ?string { return null; }

        public function getQuantity(): int { return 1; }

        public function getPrice(): ?\Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice { return null; }

        /** @return array<string, mixed> */
        public function getPayload(): ?array { return []; }
    }

    class OrderLineItemCollection implements \IteratorAggregate
    {
        public function getIterator(): \Traversable
        {
            return new \ArrayIterator([]);
        }
    }
}

namespace Shopware\Core\Checkout\Order {
    class OrderEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getLineItems(): ?\Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection { return null; }

        /** @return array<string, mixed>|null */
        public function getCustomFields(): ?array { return null; }

        public function getCurrency(): ?\Shopware\Core\System\Currency\CurrencyEntity { return null; }

        public function getOrderNumber(): string { return ''; }

        public function getPrice(): \Shopware\Core\Checkout\Cart\Price\Struct\CartPrice
        {
            return new \Shopware\Core\Checkout\Cart\Price\Struct\CartPrice();
        }

        public function getShippingCosts(): \Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice
        {
            return new \Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice();
        }
    }
}

namespace Shopware\Core\Content\Category {
    class CategoryEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity {}
}

namespace Shopware\Core\Content\Seo\MainCategory {
    /** @implements \IteratorAggregate<int, mixed> */
    class MainCategoryCollection extends \Shopware\Core\Framework\DataAbstractionLayer\EntityCollection {}
}

namespace Shopware\Core\Content\Category\Service {
    class CategoryBreadcrumbBuilder
    {
        public function getProductSeoCategory(\Shopware\Core\Content\Product\ProductEntity $product, \Shopware\Core\System\SalesChannel\SalesChannelContext $context): ?\Shopware\Core\Content\Category\CategoryEntity { return null; }

        /** @return array<mixed>|null */
        public function build(\Shopware\Core\Content\Category\CategoryEntity $category, ?\Shopware\Core\System\SalesChannel\SalesChannelEntity $salesChannel = null, ?string $navigationCategoryId = null): ?array { return null; }
    }
}

namespace Symfony\Contracts\Service {
    interface ResetInterface
    {
        public function reset(): void;
    }
}

namespace Shopware\Core\Content\Product {
    class ProductEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getProductNumber(): string { return ''; }


        public function getParentId(): ?string { return null; }

        public function getMainCategories(): ?\Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection { return null; }

        public function setMainCategories(\Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection $mainCategories): void {}

        public function getManufacturer(): ?\Shopware\Core\Framework\DataAbstractionLayer\Entity { return null; }

        /** @return iterable<\Shopware\Core\Framework\DataAbstractionLayer\Entity>|null */
        public function getOptions(): ?iterable { return null; }
    }
}

namespace Shopware\Core\Content\Product\Events {
    class ProductListingResultEvent
    {
        public function getRequest(): \Symfony\Component\HttpFoundation\Request { return new \Symfony\Component\HttpFoundation\Request(); }

        public function getSalesChannelContext(): \Shopware\Core\System\SalesChannel\SalesChannelContext
        {
            return new \Shopware\Core\System\SalesChannel\SalesChannelContext();
        }

        public function getResult(): \Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult
        {
            return new \Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult();
        }
    }

    class ProductSearchResultEvent extends ProductListingResultEvent {}
}

namespace Shopware\Core\Content\Product\SalesChannel {
    class SalesChannelProductEntity extends \Shopware\Core\Content\Product\ProductEntity
    {
        public function getCalculatedPrice(): ?\Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice { return null; }
    }
}

namespace Shopware\Core\Checkout\Customer {
    class CustomerEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getGuest(): bool { return false; }

        public function getEmail(): string { return ''; }

        public function getFirstName(): string { return ''; }

        public function getLastName(): string { return ''; }

        public function getActiveBillingAddress(): ?\Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity { return null; }

        public function getDefaultBillingAddress(): ?\Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity { return null; }
    }
}

namespace Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress {
    class CustomerAddressEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getPhoneNumber(): ?string { return null; }

        public function getCity(): ?string { return null; }

        public function getZipcode(): ?string { return null; }

        public function getCountryState(): ?\Shopware\Core\Framework\DataAbstractionLayer\Entity { return null; }

        public function getCountry(): ?\Shopware\Core\System\Country\CountryEntity { return null; }
    }
}

namespace Shopware\Core\System\Country {
    class CountryEntity extends \Shopware\Core\Framework\DataAbstractionLayer\Entity
    {
        public function getIso(): ?string { return null; }
    }
}

namespace Shopware\Core\Checkout\Customer\Event {
    class CustomerLoginEvent
    {
        public function getCustomer(): \Shopware\Core\Checkout\Customer\CustomerEntity
        {
            return new \Shopware\Core\Checkout\Customer\CustomerEntity();
        }
    }

    class CustomerRegisterEvent extends CustomerLoginEvent {}
}

namespace Shopware\Storefront\Page {
    class Page
    {
        public function getCart(): \Shopware\Core\Checkout\Cart\Cart { return new \Shopware\Core\Checkout\Cart\Cart(); }

        public function getProduct(): \Shopware\Core\Content\Product\ProductEntity { return new \Shopware\Core\Content\Product\ProductEntity(); }

        public function getOrder(): \Shopware\Core\Checkout\Order\OrderEntity { return new \Shopware\Core\Checkout\Order\OrderEntity(); }
    }
}

namespace Shopware\Storefront\Page\Product {
    class ProductPageLoadedEvent
    {
        public function getPage(): \Shopware\Storefront\Page\Page { return new \Shopware\Storefront\Page\Page(); }

        public function getSalesChannelContext(): \Shopware\Core\System\SalesChannel\SalesChannelContext
        {
            return new \Shopware\Core\System\SalesChannel\SalesChannelContext();
        }

        public function getRequest(): \Symfony\Component\HttpFoundation\Request { return new \Symfony\Component\HttpFoundation\Request(); }
    }
}

namespace Shopware\Storefront\Page\Checkout\Cart {
    class CheckoutCartPageLoadedEvent extends \Shopware\Storefront\Page\Product\ProductPageLoadedEvent {}
}

namespace Shopware\Storefront\Page\Checkout\Confirm {
    class CheckoutConfirmPageLoadedEvent extends \Shopware\Storefront\Page\Product\ProductPageLoadedEvent {}
}

namespace Shopware\Storefront\Page\Checkout\Finish {
    class CheckoutFinishPageLoadedEvent extends \Shopware\Storefront\Page\Product\ProductPageLoadedEvent {}
}

namespace Shopware\Storefront\Framework\Cookie {
    interface CookieProviderInterface
    {
        /** @return array<int|string, array<string, mixed>> */
        public function getCookieGroups(): array;
    }
}

namespace Shopware\Core\Content\Cookie\Struct {
    class CookieEntry
    {
        public ?string $name;
        public ?string $description;
        public ?string $value;
        public ?int $expiration;

        public function __construct(public string $cookie) {}
    }

    class CookieEntryCollection
    {
        /** @param list<CookieEntry> $entries */
        public function __construct(array $entries) {}
        public function add(CookieEntry $entry): void {}
    }

    class CookieGroup
    {
        public function __construct(string $technicalName) {}
        public function getEntries(): ?CookieEntryCollection { return null; }
        public function setEntries(?CookieEntryCollection $entries): void {}
    }

    class CookieGroupCollection
    {
        public function get(string $key): ?CookieGroup { return null; }
        public function add(CookieGroup $group): void {}
    }
}

namespace Shopware\Core\Content\Cookie\Event {
    class CookieGroupCollectEvent
    {
        public \Shopware\Core\Content\Cookie\Struct\CookieGroupCollection $cookieGroupCollection;

        public function getSalesChannelContext(): \Shopware\Core\System\SalesChannel\SalesChannelContext
        {
            return new \Shopware\Core\System\SalesChannel\SalesChannelContext();
        }
    }
}

namespace Shopware\Core\System\SystemConfig\Event {
    class BeforeSystemConfigChangedEvent
    {
        public function __construct(private string $key, private mixed $value, ?string $salesChannelId) {}

        public function getKey(): string { return $this->key; }

        public function getValue(): mixed { return $this->value; }
    }
}

namespace Symfony\Component\HttpKernel\Exception {
    class BadRequestHttpException extends \RuntimeException {}
}

namespace Shopware\Storefront\Page\Checkout\Offcanvas {
    class OffcanvasCartPageLoadedEvent extends \Shopware\Storefront\Page\Product\ProductPageLoadedEvent {}
}
