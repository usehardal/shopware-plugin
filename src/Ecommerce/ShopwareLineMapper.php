<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

final class ShopwareLineMapper
{
    public function __construct(private readonly ?UrlGeneratorInterface $router = null)
    {
    }
    /**
     * @return array{productId: string, currency: string, item: array<string, mixed>}|null
     */
    public function productDataAttribute(ProductEntity $product, SalesChannelContext $context): ?array
    {
        $item = $this->itemFromProduct($product, $context->getTaxState());
        if ($item === null) {
            return null;
        }

        return [
            'productId' => $product->getId(),
            'currency' => $context->getCurrency()->getIsoCode(),
            'item' => $item,
        ];
    }

    /**
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    /**
     * @return array<string, mixed>|null
     */
    public function catalogItem(ProductEntity $product, string $taxState, ?int $index = null): ?array
    {
        $item = $this->itemFromProduct($product, $taxState);
        if ($item === null) {
            return null;
        }
        if ($index !== null) {
            $item['index'] = $index;
        }

        return $item;
    }

    /**
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function viewItem(ProductEntity $product, SalesChannelContext $context): ?array
    {
        $item = $this->itemFromProduct($product, $context->getTaxState());
        if ($item === null) {
            return null;
        }

        return (new EventPayloadFactory())->viewItem($context->getCurrency()->getIsoCode(), $item);
    }

    /**
     * @param array<string, array<string, mixed>> $enrichment
     *
     * @return array<string, mixed>|null
     */
    public function fromCartLineItem(LineItem $lineItem, string $taxState, array $enrichment): ?array
    {
        return $this->fromLine(
            $lineItem->getType(),
            $lineItem->getReferencedId(),
            $lineItem->getLabel(),
            $lineItem->getQuantity(),
            $lineItem->getPrice(),
            $lineItem->getPayload() ?? [],
            $taxState,
            $enrichment
        );
    }

    /**
     * @param array<string, array<string, mixed>> $enrichment
     *
     * @return array<string, mixed>|null
     */
    public function fromOrderLineItem(OrderLineItemEntity $lineItem, string $taxState, array $enrichment): ?array
    {
        $productId = $lineItem->getReferencedId();
        if ($productId === null || $productId === '') {
            $productId = $lineItem->getProductId();
        }

        return $this->fromLine(
            (string) $lineItem->getType(),
            is_string($productId) ? $productId : null,
            $lineItem->getLabel(),
            $lineItem->getQuantity(),
            $lineItem->getPrice(),
            $lineItem->getPayload() ?? [],
            $taxState,
            $enrichment
        );
    }

    /**
     * @return array{productNumber: string, name: string, brand: string, categories: list<string>, variant: string, url: string}
     */
    public function enrichmentFromProduct(ProductEntity $product): array
    {
        return [
            'productNumber' => (string) $product->getProductNumber(),
            'name' => $this->translatedName($product),
            'brand' => $this->brandName($product),
            'categories' => $this->categoryNames($product),
            'variant' => $this->variantFromProduct($product),
            'url' => $this->productUrl($product->getId()),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function itemFromProduct(ProductEntity $product, string $taxState): ?array
    {
        $price = $product->getCalculatedPrice();
        if ($price === null) {
            return null;
        }

        $categories = $this->categoryNames($product);
        $listUnit = null;
        $listPrice = $price->getListPrice();
        if ($listPrice !== null) {
            $listUnit = $listPrice->getPrice();
        }

        return (new ProductItemFactory())->fromPrice(
            (string) $product->getProductNumber(),
            $product->getId(),
            $this->translatedName($product),
            $categories[0] ?? '',
            $this->brandName($product),
            $price->getUnitPrice(),
            $this->taxAmount($price),
            max(1, $price->getQuantity()),
            $taxState,
            [
                'categories' => $categories,
                'variant' => $this->variantFromProduct($product),
                'url' => $this->productUrl($product->getId()),
                'listUnitPrice' => $listUnit,
            ]
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, array<string, mixed>> $enrichment
     *
     * @return array<string, mixed>|null
     */
    private function fromLine(
        string $type,
        ?string $referencedId,
        ?string $label,
        int $quantity,
        ?CalculatedPrice $price,
        array $payload,
        string $taxState,
        array $enrichment,
    ): ?array {
        if (!in_array($type, [LineItem::PRODUCT_LINE_ITEM_TYPE, LineItem::PROMOTION_LINE_ITEM_TYPE], true)) {
            return null;
        }
        if ($price === null) {
            return null;
        }

        $quantity = max(1, $quantity);
        $priceQuantity = max(1, $price->getQuantity());
        $tax = $this->taxAmount($price);
        $extra = $enrichment[$referencedId ?? ''] ?? [];
        $productNumber = trim((string) ($payload['productNumber'] ?? ''));
        if ($productNumber === '') {
            $productNumber = trim((string) ($extra['productNumber'] ?? ''));
        }

        $itemId = $productNumber !== '' ? $productNumber : trim((string) $referencedId);
        $categories = isset($extra['categories']) && is_array($extra['categories']) ? array_values($extra['categories']) : [];
        if ($categories === [] && isset($extra['category']) && is_string($extra['category']) && $extra['category'] !== '') {
            $categories = [$extra['category']];
        }
        if ($categories === [] && is_string($payload['categoryName'] ?? null)) {
            $categories[] = $payload['categoryName'];
        }
        $brand = $extra['brand'] ?? '';
        if ($brand === '' && is_string($payload['manufacturerName'] ?? null)) {
            $brand = $payload['manufacturerName'];
        }
        $unitNet = NetPrice::unit($price->getUnitPrice(), $tax, $priceQuantity, $taxState);
        $listUnit = null;
        $listPrice = $price->getListPrice();
        if ($listPrice !== null) {
            $listUnit = $listPrice->getPrice();
        }

        return [
            'type' => $type,
            'item_id' => $type === LineItem::PRODUCT_LINE_ITEM_TYPE ? $itemId : '',
            'item_sku' => $productNumber,
            'productId' => trim((string) $referencedId),
            'item_name' => (string) ($label !== null && $label !== '' ? $label : ($extra['name'] ?? '')),
            'unitNet' => $unitNet,
            'price' => $unitNet,
            'quantity' => $quantity,
            'totalNet' => NetPrice::total($price->getTotalPrice(), $tax, $taxState),
            'item_category' => (string) ($categories[0] ?? ''),
            'item_category2' => (string) ($categories[1] ?? ''),
            'item_category3' => (string) ($categories[2] ?? ''),
            'item_brand' => (string) $brand,
            'item_variant' => $this->variantFromPayload($payload, (string) ($extra['variant'] ?? '')),
            'item_url' => (string) ($extra['url'] ?? ($type === LineItem::PRODUCT_LINE_ITEM_TYPE ? $this->productUrl((string) $referencedId) : '')),
            'discount' => NetPrice::unitDiscount($price->getUnitPrice(), $unitNet, $listUnit, $taxState),
            'coupon' => trim((string) ($payload['code'] ?? '')),
        ];
    }

    private function taxAmount(CalculatedPrice $price): float
    {
        $tax = 0.0;
        foreach ($price->getCalculatedTaxes() as $calculatedTax) {
            $tax += $calculatedTax->getTax();
        }

        return $tax;
    }

    private function translatedName(ProductEntity $product): string
    {
        $name = $product->getTranslation('name');

        return is_string($name) ? $name : '';
    }

    private function brandName(ProductEntity $product): string
    {
        $manufacturer = $product->getManufacturer();
        if ($manufacturer === null) {
            return '';
        }

        $name = $manufacturer->getTranslation('name');
        if (is_string($name) && $name !== '') {
            return $name;
        }

        $fallback = $manufacturer->getName();

        return is_string($fallback) ? $fallback : '';
    }

    /**
     * @return list<string>
     */
    private function categoryNames(ProductEntity $product): array
    {
        $category = $product->getSeoCategory();
        if ($category === null && $product->getCategories() !== null) {
            $category = $product->getCategories()->first() ?: null;
        }
        if ($category === null) {
            return [];
        }

        $breadcrumb = $category->getBreadcrumb();
        $names = [];
        if (is_array($breadcrumb)) {
            foreach ($breadcrumb as $name) {
                if (is_string($name) && trim($name) !== '') {
                    $names[] = trim($name);
                }
            }
        }
        if ($names !== []) {
            return array_slice($names, 0, 3);
        }

        $name = $category->getTranslation('name');

        return is_string($name) && $name !== '' ? [$name] : [];
    }

    private function variantFromProduct(ProductEntity $product): string
    {
        $options = $product->getOptions();
        if ($options === null) {
            return '';
        }

        $names = [];
        foreach ($options as $option) {
            $name = $option->getTranslation('name');
            if (!is_string($name) || $name === '') {
                $name = $option->getName();
            }
            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }

        return implode(' / ', $names);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function variantFromPayload(array $payload, string $fallback): string
    {
        $options = $payload['options'] ?? null;
        if (!is_array($options)) {
            return $fallback;
        }

        $names = [];
        foreach ($options as $option) {
            if (is_array($option) && isset($option['option']) && is_string($option['option']) && $option['option'] !== '') {
                $names[] = $option['option'];
            }
        }

        return $names === [] ? $fallback : implode(' / ', $names);
    }

    private function productUrl(string $productId): string
    {
        if ($this->router === null || $productId === '') {
            return '';
        }

        try {
            return $this->router->generate(
                'frontend.detail.page',
                ['productId' => $productId],
                UrlGeneratorInterface::ABSOLUTE_URL
            );
        } catch (Throwable) {
            return '';
        }
    }
}
