<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class EventPayloadFactory
{
    /**
     * @param array<string, mixed> $item
     *
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function viewItem(string $currency, array $item): ?array
    {
        $currency = $this->currency($currency);
        $normalized = $this->item($item, 1, false);
        if ($currency === null || $normalized === null) {
            return null;
        }

        return [
            'name' => 'view_item',
            'dedupeKey' => 'view_item:' . $normalized['item_id'],
            'payload' => [
                'currency' => $currency,
                'value' => $normalized['price'],
                'items' => [$normalized],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function lineEvent(string $name, string $currency, array $item, int $quantity): ?array
    {
        if (!in_array($name, ['add_to_cart', 'remove_from_cart', 'add_to_wishlist'], true)) {
            return null;
        }

        $currency = $this->currency($currency);
        $normalized = $this->item($item, $name === 'add_to_wishlist' ? max(1, $quantity) : $quantity, true);
        if ($currency === null || $normalized === null) {
            return null;
        }

        return [
            'name' => $name,
            'dedupeKey' => $name . ':' . $normalized['item_id'] . ':' . $normalized['quantity'],
            'payload' => [
                'currency' => $currency,
                'value' => Money::fromCents(Money::cents((float) $normalized['price']) * (int) $normalized['quantity']),
                'items' => [$normalized],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function addToCart(string $currency, array $item, int $quantity): ?array
    {
        return $this->lineEvent('add_to_cart', $currency, $item, $quantity);
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function itemList(string $name, string $listId, string $listName, array $items): ?array
    {
        if (!in_array($name, ['view_item_list', 'select_item'], true)) {
            return null;
        }

        $listId = trim($listId);
        $listName = trim($listName);
        if ($listId === '' || $listName === '' || $items === []) {
            return null;
        }

        $normalized = [];
        foreach ($items as $position => $item) {
            $built = $this->item($item, (int) ($item['quantity'] ?? 1), true);
            if ($built === null) {
                continue;
            }
            if (!isset($built['index'])) {
                $built['index'] = $position;
            }
            $normalized[] = $built;
        }

        if ($normalized === []) {
            return null;
        }

        $suffix = $name === 'select_item'
            ? (string) $normalized[0]['item_id']
            : json_encode(
                [$listName, array_column($normalized, 'item_id')],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );

        return [
            'name' => $name,
            'dedupeKey' => $name . ':' . $listId . ':' . $suffix,
            'payload' => [
                'item_list_id' => $listId,
                'item_list_name' => $listName,
                'items' => $normalized,
            ],
        ];
    }

    /**
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function search(string $term): ?array
    {
        $term = trim($term);
        if ($term === '') {
            return null;
        }

        return [
            'name' => 'search',
            'dedupeKey' => 'search:' . $term,
            'payload' => ['search_term' => $term],
        ];
    }

    /**
     * @return array{name: string, dedupeKey: string, payload: array{method: string}}|null
     */
    public function account(string $name): ?array
    {
        if ($name !== 'login' && $name !== 'sign_up') {
            return null;
        }

        return [
            'name' => $name,
            'dedupeKey' => $name,
            'payload' => ['method' => 'Shopware'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<string, mixed> $extra
     *
     * @return array{name: string, dedupeKey: string, payload: array<string, mixed>}|null
     */
    public function fromLines(string $eventName, string $currency, array $lines, ?string $transactionId = null, array $extra = []): ?array
    {
        $currency = $this->currency($currency);
        if ($currency === null) {
            return null;
        }

        $transactionId = $transactionId !== null ? trim($transactionId) : null;
        if ($eventName === 'purchase' && ($transactionId === null || $transactionId === '')) {
            return null;
        }

        $items = [];
        $cents = 0;
        foreach ($lines as $line) {
            $type = (string) ($line['type'] ?? 'product');
            if ($type !== 'product' && $type !== 'promotion') {
                continue;
            }

            $lineCents = Money::cents((float) ($line['totalNet'] ?? 0));
            if ($type === 'promotion') {
                $cents += $lineCents;
                continue;
            }

            $built = $this->item($line, (int) ($line['quantity'] ?? 1), true);
            if ($built === null) {
                continue;
            }

            $cents += $lineCents;
            if ($eventName === 'view_item') {
                $built['quantity'] = 1;
            }
            $items[] = $built;
        }

        if ($items === []) {
            return null;
        }

        if ($eventName === 'view_item') {
            return $this->viewItem($currency, $items[0]);
        }

        $value = Money::fromCents($cents);
        $coupon = trim((string) ($extra['coupon'] ?? ''));
        if ($coupon === '') {
            $coupon = CouponCodes::fromLines($lines) ?? '';
        }

        if ($eventName === 'purchase') {
            $payload = [
                'transaction_id' => $transactionId,
                'value' => $value,
                'currency' => $currency,
                'tax' => Money::round((float) ($extra['tax'] ?? 0)),
                'shipping' => Money::round((float) ($extra['shipping'] ?? 0)),
            ];
            if ($coupon !== '') {
                $payload['coupon'] = $coupon;
            }
            $payload['items'] = $items;

            return [
                'name' => 'purchase',
                'dedupeKey' => 'purchase:' . $transactionId,
                'payload' => $payload,
            ];
        }

        $tier = '';
        $paymentType = '';
        $payload = [
            'currency' => $currency,
            'value' => $value,
        ];
        if ($coupon !== '' && in_array($eventName, ['begin_checkout', 'add_shipping_info', 'add_payment_info'], true)) {
            $payload['coupon'] = $coupon;
        }

        if ($eventName === 'add_shipping_info') {
            $tier = trim((string) ($extra['shipping_tier'] ?? ''));
            if ($tier === '') {
                return null;
            }
            $payload['shipping_tier'] = $tier;
        }

        if ($eventName === 'add_payment_info') {
            $paymentType = trim((string) ($extra['payment_type'] ?? ''));
            if ($paymentType === '') {
                return null;
            }
            $payload['payment_type'] = $paymentType;
        }

        $payload['items'] = $items;
        $dedupe = $eventName;
        if ($eventName === 'add_shipping_info') {
            $dedupe .= ':' . $tier;
        }
        if ($eventName === 'add_payment_info') {
            $dedupe .= ':' . $paymentType;
        }

        return [
            'name' => $eventName,
            'dedupeKey' => $dedupe,
            'payload' => $payload,
        ];
    }

    /**
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>|null
     */
    private function item(array $source, int $quantity, bool $keepIndex): ?array
    {
        $price = $source['price'] ?? $source['unitNet'] ?? null;
        if (!is_numeric($price) && !isset($source['item_id'])) {
            return null;
        }

        $normalized = ItemObject::normalize($source, max(1, $quantity), $keepIndex && isset($source['index']) && is_numeric($source['index']) ? (int) $source['index'] : null);
        if ($normalized['item_id'] === '') {
            return null;
        }

        if (!$keepIndex) {
            unset($normalized['index']);
        }

        return $normalized;
    }

    private function currency(string $currency): ?string
    {
        $currency = strtoupper(trim($currency));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return null;
        }

        return $currency;
    }
}
