<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class PurchaseDedup
{
    public const FIELD = 'hardal_purchase_tracked';

    /**
     * @param array<string, mixed>|null $customFields
     */
    public function alreadyTracked(?array $customFields): bool
    {
        return is_array($customFields) && ($customFields[self::FIELD] ?? false) === true;
    }

    /**
     * @param array<string, mixed>|null $customFields
     *
     * @return array<string, mixed>
     */
    public function mark(?array $customFields): array
    {
        $customFields = is_array($customFields) ? $customFields : [];
        $customFields[self::FIELD] = true;

        return $customFields;
    }
}
