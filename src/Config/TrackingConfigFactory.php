<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

use Shopware\Core\System\SystemConfig\Event\BeforeSystemConfigChangedEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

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
            $this->bool($raw['identifyEnabled'] ?? null, false),
        );
    }

    public function validateSave(BeforeSystemConfigChangedEvent $event): void
    {
        $key = $event->getKey();
        $value = $event->getValue();
        // Null removes an override and restores sales-channel inheritance.
        if ($value === null) {
            return;
        }
        if ($key === ConfigKeys::TRACKING_DOMAIN && $this->normalizeDomain($value) === null) {
            throw new BadRequestHttpException('Invalid Hardal tracking domain. Enter an HTTPS origin such as https://track.example.com without credentials, path, query or fragment.');
        }
        if (in_array($key, [ConfigKeys::TENANT_ID, ConfigKeys::SOURCE_ID], true) && $this->normalizeId($value) === null) {
            throw new BadRequestHttpException($key === ConfigKeys::TENANT_ID ? 'Invalid Hardal Tenant ID. Enter a UUID.' : 'Invalid Hardal Source ID. Enter a UUID.');
        }
    }

    public function normalizeDomain(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        // parse_url can silently truncate a malformed port to its numeric prefix.
        if (preg_match('~^https://(?:\[[^\]]+\]|[^:/?#]+)(?::[0-9]+)?/?$~iD', $value) !== 1) {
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
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            if (filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return null;
            }
        } else {
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($host) : $host;
            if ($ascii === false || filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
                return null;
            }
            // Browsers parse a numeric final label as an IPv4 address.
            $hostname = rtrim($ascii, '.');
            if (preg_match('/(?:^|\.)(?:[0-9]+|0x[0-9a-f]*)$/iD', $hostname) === 1
                && filter_var($hostname, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                return null;
            }
        }

        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return 'https://' . $host . $port;
    }

    public function normalizeId(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $value) !== 1) {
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
