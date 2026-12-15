<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

final class ConfigKeys
{
    public const PREFIX = 'HardalAnalytics.config.';

    public const TRACKING_DOMAIN = self::PREFIX . 'trackingDomain';

    public const TENANT_ID = self::PREFIX . 'tenantId';

    public const SOURCE_ID = self::PREFIX . 'sourceId';

    public const AUTO_TRACK = self::PREFIX . 'autoTrack';

    public const SPA_TRACKING = self::PREFIX . 'spaTracking';

    public const IDENTIFY_ENABLED = self::PREFIX . 'identifyEnabled';
}
