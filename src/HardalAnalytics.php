<?php declare(strict_types=1);

namespace Hardal\Analytics;

use Doctrine\DBAL\Connection;
use Hardal\Analytics\Config\ConfigUninstaller;
use Hardal\Analytics\Config\DbalConfigDeletion;
use Hardal\Analytics\Config\SalesChannelConfigResolver;
use Hardal\Analytics\Cookie\HardalCookieRegistrar;
use Hardal\Analytics\Ecommerce\OrderTrackingCustomField;
use Hardal\Analytics\Ecommerce\OrderTrackingCustomFieldInstaller;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Hardal\Analytics\Storefront\Cookie\HardalCookieProvider;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class HardalAnalytics extends Plugin
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        if (class_exists(CookieGroupCollectEvent::class)) {
            $container->removeDefinition(HardalCookieProvider::class);
            $container->register(HardalCookieRegistrar::class, HardalCookieRegistrar::class)
                ->addArgument(new Reference(SalesChannelConfigResolver::class))
                ->addTag('kernel.event_listener', ['event' => CookieGroupCollectEvent::class, 'method' => 'collect']);
        }
    }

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

        // Plugin services may already be gone after deactivation.
        $sets = $this->container->get('custom_field_set.repository');
        if (!$sets instanceof EntityRepository) {
            throw new \LogicException('Cannot remove Hardal order fields without the custom field set repository.');
        }
        (new OrderTrackingCustomFieldInstaller($sets, new OrderTrackingCustomField()))
            ->remove($uninstallContext->getContext());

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
