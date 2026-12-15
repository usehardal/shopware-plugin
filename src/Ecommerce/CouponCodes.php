<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class CouponCodes
{
    /**
     * @param list<array<string, mixed>> $lines
     */
    public static function fromLines(array $lines): ?string
    {
        $codes = [];
        foreach ($lines as $line) {
            if ((string) ($line['type'] ?? '') !== 'promotion') {
                continue;
            }
            $code = trim((string) ($line['coupon'] ?? ''));
            if ($code !== '' && !in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes === [] ? null : implode(',', $codes);
    }
}
