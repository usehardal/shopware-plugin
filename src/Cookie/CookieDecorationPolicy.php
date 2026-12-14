<?php declare(strict_types=1);

namespace Hardal\Analytics\Cookie;

use Hardal\Analytics\Config\TrackingConfig;

final class CookieDecorationPolicy
{
    /**
     * @param array<int|string, mixed> $groups
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function decorate(array $groups, ?TrackingConfig $config, bool $storefront): array
    {
        if (!$storefront || !$config instanceof TrackingConfig) {
            return $groups;
        }

        return HardalCookieRegistrar::append($groups);
    }
}
