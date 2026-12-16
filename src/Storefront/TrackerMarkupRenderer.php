<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

use Hardal\Analytics\Config\TrackingConfig;
use JsonException;

final class TrackerMarkupRenderer
{
    // Same rule as consentFromUpdate in hardal-analytics.js: hardal-analytics=1 grants; =0, or saved
    // preferences without the Hardal entry, deny; anything else leaves the tracker's default.
    private const LOADER = '(function(d,c){'
        . 'var k=" "+d.cookie+";",v=k.indexOf(" hardal-analytics=1;")>-1?"granted"'
        . ':k.indexOf(" hardal-analytics=0;")>-1||k.indexOf(" cookie-preference=1;")>-1?"denied":"",'
        . 's=d.createElement("script"),p=d.currentScript;'
        . 's.async=true;s.src=c.src;s.id="hardal-analytics-tracker";'
        . 's.setAttribute("data-tenant-id",c.tenantId);s.setAttribute("data-source-id",c.sourceId);'
        . 's.setAttribute("data-auto-track",c.autoTrack);s.setAttribute("data-spa",c.spa);'
        . 'if(v){s.setAttribute("data-consent",v);}'
        . 'p&&p.parentNode?p.parentNode.insertBefore(s,p.nextSibling):d.head.appendChild(s);'
        . '})(document,__CONFIG__);';

    /**
     * @param list<array<string, mixed>> $events
     * @param array{userId: string, traits: array<string, string>}|null $identity
     */
    public function render(
        ?TrackingConfig $config,
        array $events,
        string $helperSrc,
        bool $storefront,
        ?array $identity = null,
    ): string {
        if (!$storefront || !$config instanceof TrackingConfig) {
            return '';
        }

        $tracker = $this->encodeJson([
            'src' => $config->trackerSrc(),
            'tenantId' => $config->tenantId,
            'sourceId' => $config->sourceId,
            'autoTrack' => $config->autoTrack ? 'true' : 'false',
            'spa' => $config->spaTracking ? 'true' : 'false',
        ]);
        if ($tracker === null) {
            return '';
        }

        // The HTML stays the same for every visitor so shared caches remain safe. The loader reads
        // Shopware's stored choice in the browser and passes it as data-consent, so the tracker's
        // first page_view already carries it.
        $html = '<script id="hardal-analytics-loader">' . str_replace('__CONFIG__', $tracker, self::LOADER) . '</script>';

        $encodedEvents = $this->encodeEvents($events, $config->identifyEnabled ? $identity : null);
        if ($encodedEvents !== null) {
            $html .= '<script type="application/json" id="hardal-analytics-page-events">' . $encodedEvents . '</script>';
        }

        $helper = $this->safeHelperSrc($helperSrc);
        if ($helper !== null) {
            $html .= '<script src="' . $this->escape($helper) . '" defer></script>';
        }

        return $html;
    }

    /**
     * @param list<array<string, mixed>> $events
     * @param array{userId: string, traits: array<string, string>}|null $identity
     */
    private function encodeEvents(array $events, ?array $identity): ?string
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

        $data = ['events' => $clean];
        if ($identity !== null && array_intersect(['login', 'sign_up'], array_column($clean, 'name'))) {
            $data['identity'] = $identity;
        }

        return $this->encodeJson($data);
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
