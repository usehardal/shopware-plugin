<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

interface SalesChannelConfigSource
{
    /**
     * Resolved plugin config for one sales channel. Shopware already applies
     * sales-channel overrides before this array is returned.
     *
     * @return array<string, mixed>
     */
    public function read(string $salesChannelId): array;
}
