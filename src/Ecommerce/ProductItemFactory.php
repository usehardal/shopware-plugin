<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class ProductItemFactory
{
    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>|null
     */
    public function fromPrice(
        string $productNumber,
        string $productId,
        string $name,
        string $category,
        string $brand,
        float $unitPrice,
        float $taxAmount,
        int $priceQuantity,
        string $taxState,
        array $extra = [],
    ): ?array {
        $sku = trim($productNumber);
        $id = trim($productId);
        if ($sku === '' && $id === '') {
            return null;
        }

        $price = NetPrice::unit($unitPrice, $taxAmount, $priceQuantity, $taxState);
        $categories = isset($extra['categories']) && is_array($extra['categories']) && $extra['categories'] !== []
            ? array_values($extra['categories'])
            : [$category];
        $listUnit = isset($extra['listUnitPrice']) && is_numeric($extra['listUnitPrice'])
            ? (float) $extra['listUnitPrice']
            : null;

        return ItemObject::normalize([
            'item_id' => $sku !== '' ? $sku : $id,
            'productId' => $id,
            'item_sku' => $sku,
            'item_name' => $name,
            'item_brand' => $brand,
            'item_category' => (string) ($categories[0] ?? ''),
            'item_category2' => (string) ($categories[1] ?? ''),
            'item_category3' => (string) ($categories[2] ?? ''),
            'item_variant' => (string) ($extra['variant'] ?? ''),
            'item_url' => (string) ($extra['url'] ?? ''),
            'price' => $price,
            'discount' => NetPrice::unitDiscount($unitPrice, $price, $listUnit, $taxState),
            'index' => $extra['index'] ?? null,
        ], 1, isset($extra['index']) && is_numeric($extra['index']) ? (int) $extra['index'] : null);
    }
}
