<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

final class TrackingConfigFactory
{
    /**
     * @param array<string, mixed> $raw
     */
    public function fromArray(array $raw): ?TrackingConfig
    {
        $domain = $this->normalizeDomain($raw['trackingDomain'] ?? null);
        $tenantId = $this->normalizeId($raw['tenantId'] ?? null);
        $sourceId = $this->normalizeId($raw['sourceId'] ?? null);
        if ($domain === null || $tenantId === null || $sourceId === null) {
            return null;
        }

        return new TrackingConfig(
            $domain,
            $tenantId,
            $sourceId,
            $this->bool($raw['autoTrack'] ?? null, true),
            $this->bool($raw['spaTracking'] ?? null, true),
            $this->bool($raw['identifyEnabled'] ?? null, true),
        );
    }

    public function normalizeDomain(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $parts = parse_url($value);
        if (!is_array($parts)) {
            return null;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $host = $parts['host'] ?? null;
        if (!is_string($host) || $host === '' || preg_match('/[\s\\\\]/', $host) === 1) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if ($path !== '' && $path !== '/') {
            return null;
        }

        $host = strtolower($host);
        if (str_contains($host, ':')) {
            $host = '[' . $host . ']';
        }

        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return 'https://' . $host . $port;
    }

    public function normalizeId(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 128) {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._~-]*$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    private function bool(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        return $default;
    }
}
