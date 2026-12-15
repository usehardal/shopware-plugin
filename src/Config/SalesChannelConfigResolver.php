<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

final class SalesChannelConfigResolver
{
    public function __construct(
        private readonly SalesChannelConfigSource $source,
        private readonly TrackingConfigFactory $factory,
    ) {
    }

    public function resolve(string $salesChannelId): ?TrackingConfig
    {
        return $this->factory->fromArray($this->source->read($salesChannelId));
    }
}
