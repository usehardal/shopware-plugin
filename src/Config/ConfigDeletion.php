<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

interface ConfigDeletion
{
    public function deleteByKeyPrefix(string $prefix): void;
}
