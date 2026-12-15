<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

final class TrackingConfig
{
    public function __construct(
        public readonly string $trackingDomain,
        public readonly string $tenantId,
        public readonly string $sourceId,
        public readonly bool $autoTrack,
        public readonly bool $spaTracking,
        public readonly bool $identifyEnabled,
    ) {
    }

    public function trackerSrc(): string
    {
        return $this->trackingDomain . '/tracker.js';
    }
}
