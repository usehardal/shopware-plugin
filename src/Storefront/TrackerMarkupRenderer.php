<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

use Hardal\Analytics\Config\TrackingConfig;
use JsonException;

final class TrackerMarkupRenderer
{
    /**
     * @param list<array<string, mixed>> $events
     */
    public function render(
        ?TrackingConfig $config,
        string $initialConsent,
        array $events,
        string $helperSrc,
        bool $storefront,
        string $identifyUrl = '',
    ): string {
        if (!$storefront || !$config instanceof TrackingConfig) {
            return '';
        }

        $consent = $initialConsent === 'granted' ? 'granted' : 'denied';
        $html = '<script async src="' . $this->escape($config->trackerSrc()) . '"'
            . ' data-tenant-id="' . $this->escape($config->tenantId) . '"'
            . ' data-source-id="' . $this->escape($config->sourceId) . '"'
            . ' data-auto-track="' . ($config->autoTrack ? 'true' : 'false') . '"'
            . ' data-spa="' . ($config->spaTracking ? 'true' : 'false') . '"'
            . ' data-consent="' . $consent . '"'
            . ' id="hardal-analytics-tracker"></script>';

        $encodedEvents = $this->encodeEvents($events);
        if ($encodedEvents !== null) {
            $html .= '<script type="application/json" id="hardal-analytics-page-events">' . $encodedEvents . '</script>';
        }

        $runtime = $this->encodeJson([
            'identifyEnabled' => $config->identifyEnabled,
            'identifyUrl' => $this->safeIdentifyUrl($identifyUrl) ?? '',
        ]);
        if ($runtime !== null) {
            $html .= '<script type="application/json" id="hardal-analytics-runtime">' . $runtime . '</script>';
        }

        $helper = $this->safeHelperSrc($helperSrc);
        if ($helper !== null) {
            $html .= '<script src="' . $this->escape($helper) . '" defer></script>';
        }

        return $html;
    }

    /**
     * @param list<array<string, mixed>> $events
     */
    private function encodeEvents(array $events): ?string
    {
        $clean = [];
        foreach ($events as $event) {
            if (!isset($event['name'], $event['payload']) || !is_string($event['name']) || !is_array($event['payload'])) {
                continue;
            }
            $clean[] = [
                'name' => $event['name'],
                'dedupeKey' => isset($event['dedupeKey']) && is_string($event['dedupeKey']) ? $event['dedupeKey'] : $event['name'],
                'payload' => $event['payload'],
            ];
        }

        if ($clean === []) {
            return null;
        }

        return $this->encodeJson(['events' => $clean]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encodeJson(array $data): ?string
    {
        try {
            return json_encode(
                $data,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return null;
        }
    }

    private function safeIdentifyUrl(string $src): ?string
    {
        $src = trim($src);
        if ($src === '' || str_contains($src, '..') || preg_match('/[\s<>"\']/', $src) === 1) {
            return null;
        }

        if (str_starts_with($src, '/') && !str_starts_with($src, '//')) {
            return $src;
        }

        $parts = parse_url($src);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }

        return isset($parts['host']) && $parts['host'] !== '' ? $src : null;
    }

    private function safeHelperSrc(string $src): ?string
    {
        $src = trim($src);
        if ($src === '' || str_contains($src, '..') || preg_match('/[\s<>"\']/', $src) === 1) {
            return null;
        }

        $parts = parse_url($src);
        if (!is_array($parts) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (!str_ends_with($path, '/hardal-analytics.js')) {
            return null;
        }

        if (str_starts_with($src, '/')) {
            return $src;
        }

        $scheme = $parts['scheme'] ?? '';
        if (($scheme === 'https' || $scheme === 'http') && isset($parts['host']) && $parts['host'] !== '') {
            return $src;
        }

        return null;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
