<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

use Doctrine\DBAL\Connection;

final class DbalConfigDeletion implements ConfigDeletion
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function deleteByKeyPrefix(string $prefix): void
    {
        $this->connection->executeStatement(
            'DELETE FROM system_config WHERE configuration_key LIKE :prefix',
            ['prefix' => $prefix . '%']
        );
    }
}
