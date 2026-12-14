<?php declare(strict_types=1);

namespace Hardal\Analytics;

use Doctrine\DBAL\Connection;
use Hardal\Analytics\Config\ConfigUninstaller;
use Hardal\Analytics\Config\DbalConfigDeletion;
use Hardal\Analytics\Ecommerce\OrderTrackingCustomFieldInstaller;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

class HardalAnalytics extends Plugin
{
    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->trackingFields()?->ensure($installContext->getContext());
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->trackingFields()?->ensure($activateContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $this->trackingFields()?->remove($uninstallContext->getContext());

        if (!$this->container->has(Connection::class)) {
            return;
        }

        $connection = $this->container->get(Connection::class);
        if (!$connection instanceof Connection) {
            return;
        }

        (new ConfigUninstaller())->uninstall(false, new DbalConfigDeletion($connection));
    }

    private function trackingFields(): ?OrderTrackingCustomFieldInstaller
    {
        if (!$this->container->has(OrderTrackingCustomFieldInstaller::class)) {
            return null;
        }

        $installer = $this->container->get(OrderTrackingCustomFieldInstaller::class);

        return $installer instanceof OrderTrackingCustomFieldInstaller ? $installer : null;
    }
}
