<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

final class StorefrontRequest
{
    public static function isSensitiveReferrer(string $referrer): bool
    {
        $parts = parse_url($referrer);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return true;
        }

        parse_str($parts['query'] ?? '', $query);

        return self::isSensitive('', $parts['path'] ?? '', $query);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public static function isSensitive(string $route, string $path, array $query): bool
    {
        if (str_contains($route, 'account.recover') || preg_match('~/account/recover(?:/|$)~i', rawurldecode($path))) {
            return true;
        }

        foreach (array_keys($query) as $name) {
            if (preg_match('/(?:key|token|hash|password|passwd)$|^(?:id_cart|id_customer|email|reset_token.*|token_.+)$/i', (string) $name)) {
                return true;
            }
        }

        return false;
    }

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
