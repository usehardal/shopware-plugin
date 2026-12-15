<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class Money
{
    public static function round(float $amount): float
    {
        return self::fromCents(self::cents($amount));
    }

    public static function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    public static function fromCents(int $cents): float
    {
        return $cents / 100;
    }
}
