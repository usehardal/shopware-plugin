<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

use Shopware\Core\System\SystemConfig\SystemConfigService;

final class SystemConfigSalesChannelConfigSource implements SalesChannelConfigSource
{
    public function __construct(private readonly SystemConfigService $systemConfig)
    {
    }

    public function read(string $salesChannelId): array
    {
        return [
            'trackingDomain' => $this->systemConfig->get(ConfigKeys::TRACKING_DOMAIN, $salesChannelId),
            'tenantId' => $this->systemConfig->get(ConfigKeys::TENANT_ID, $salesChannelId),
            'sourceId' => $this->systemConfig->get(ConfigKeys::SOURCE_ID, $salesChannelId),
            'autoTrack' => $this->systemConfig->get(ConfigKeys::AUTO_TRACK, $salesChannelId),
            'spaTracking' => $this->systemConfig->get(ConfigKeys::SPA_TRACKING, $salesChannelId),
            'identifyEnabled' => $this->systemConfig->get(ConfigKeys::IDENTIFY_ENABLED, $salesChannelId),
        ];
    }
}
