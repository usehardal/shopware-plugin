<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class ItemObject
{
    /**
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $source, int $quantity, ?int $index = null): array
    {
        $sku = trim((string) ($source['item_sku'] ?? $source['productNumber'] ?? ''));
        $productId = trim((string) ($source['productId'] ?? ''));
        $itemId = trim((string) ($source['item_id'] ?? ''));
        if ($itemId === '') {
            $itemId = $sku !== '' ? $sku : $productId;
        }

        $item = [
            'item_id' => $itemId,
            'item_name' => (string) ($source['item_name'] ?? ''),
            'item_brand' => (string) ($source['item_brand'] ?? ''),
            'item_category' => (string) ($source['item_category'] ?? ''),
            'price' => Money::round((float) ($source['price'] ?? $source['unitNet'] ?? 0)),
            'quantity' => max(1, $quantity),
        ];

        if ($sku !== '') {
            $item['item_sku'] = $sku;
        }

        foreach (['item_category2', 'item_category3', 'item_variant', 'item_url'] as $key) {
            $value = trim((string) ($source[$key] ?? ''));
            if ($value !== '') {
                $item[$key] = $value;
            }
        }

        $discount = Money::round((float) ($source['discount'] ?? 0));
        if ($discount > 0) {
            $item['discount'] = $discount;
        }

        if ($index === null && isset($source['index']) && is_numeric($source['index'])) {
            $index = (int) $source['index'];
        }
        if ($index !== null) {
            $item['index'] = $index;
        }

        return $item;
    }
}
