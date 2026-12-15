<?php declare(strict_types=1);

namespace Hardal\Analytics\Config;

final class ConfigUninstaller
{
    public function uninstall(bool $keepUserData, ConfigDeletion $deletion): void
    {
        if ($keepUserData) {
            return;
        }

        $deletion->deleteByKeyPrefix(ConfigKeys::PREFIX);
    }
}
