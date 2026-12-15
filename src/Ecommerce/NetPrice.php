<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class NetPrice
{
    public static function unit(float $unitPrice, float $taxAmount, int $priceQuantity, string $taxState): float
    {
        $priceQuantity = max(1, $priceQuantity);
        if ($taxState === 'gross') {
            return Money::round($unitPrice - ($taxAmount / $priceQuantity));
        }

        return Money::round($unitPrice);
    }

    public static function total(float $totalPrice, float $taxAmount, string $taxState): float
    {
        if ($taxState === 'gross') {
            return Money::round($totalPrice - $taxAmount);
        }

        return Money::round($totalPrice);
    }

    public static function unitDiscount(float $unitPrice, float $netUnit, ?float $listUnitPrice, string $taxState): float
    {
        if ($listUnitPrice === null || $listUnitPrice <= $unitPrice) {
            return 0.0;
        }

        if ($taxState === 'gross' && $unitPrice > 0) {
            $listNet = Money::round($listUnitPrice * ($netUnit / $unitPrice));
        } else {
            $listNet = Money::round($listUnitPrice);
        }

        return max(0.0, Money::round($listNet - $netUnit));
    }
}
