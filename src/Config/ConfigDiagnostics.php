<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

final class ConfigDiagnostics
{
    public const DOMAIN = 'Tracking domain is missing or invalid. Use an HTTPS origin with no path, for example https://track.example.com.';

    public const TENANT = 'Tenant ID is required.';

    public const SOURCE = 'Source ID is required.';

    public const SILENT = 'Nothing is output on the Storefront until Tracking domain, Tenant ID and Source ID are valid.';

    /**
     * @param array<string, mixed> $raw
     *
     * @return list<string>
     */
    public function missing(array $raw): array
    {
        $factory = new TrackingConfigFactory();
        $messages = [];
        if ($factory->normalizeDomain($raw['trackingDomain'] ?? null) === null) {
            $messages[] = self::DOMAIN;
        }
        if ($factory->normalizeId($raw['tenantId'] ?? null) === null) {
            $messages[] = self::TENANT;
        }
        if ($factory->normalizeId($raw['sourceId'] ?? null) === null) {
            $messages[] = self::SOURCE;
        }

        return $messages;
    }
}
