<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

final class StorefrontRequest
{
    /**
     * @param array<string, mixed> $attributes
     */
    public static function isStorefront(array $attributes): bool
    {
        $scopes = $attributes['_routeScope'] ?? null;
        $list = is_array($scopes) ? $scopes : ($scopes === null || $scopes === '' ? [] : [$scopes]);

        if (in_array('administration', $list, true)) {
            return false;
        }

        return in_array('storefront', $list, true);
    }
}
