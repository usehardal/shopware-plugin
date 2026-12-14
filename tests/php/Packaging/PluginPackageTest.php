<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Packaging;

use Hardal\Analytics\Config\ConfigDiagnostics;
use Hardal\Analytics\Config\ConfigKeys;
use PHPUnit\Framework\TestCase;

final class PluginPackageTest extends TestCase
{
    public function testComposerTargetsShopware6AndThePluginClass(): void
    {
        $composer = json_decode((string) file_get_contents($this->root() . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('shopware-platform-plugin', $composer['type']);
        self::assertSame('MIT', $composer['license']);
        self::assertSame('Hardal\\Analytics\\HardalAnalytics', $composer['extra']['shopware-plugin-class']);
        self::assertSame('^6.5 || ^6.6 || ^6.7', $composer['require']['shopware/core']);
        self::assertSame('^6.5 || ^6.6 || ^6.7', $composer['require']['shopware/storefront']);
        self::assertSame('src/', $composer['autoload']['psr-4']['Hardal\\Analytics\\']);
    }

    public function testSettingsPageExplainsEachMissingValue(): void
    {
        $xml = (string) file_get_contents($this->root() . '/src/Resources/config/config.xml');

        foreach ([ConfigDiagnostics::DOMAIN, ConfigDiagnostics::TENANT, ConfigDiagnostics::SOURCE, ConfigDiagnostics::SILENT] as $message) {
            self::assertStringContainsString($message, $xml);
        }

        self::assertStringContainsString('<name>trackingDomain</name>', $xml);
        self::assertStringContainsString('<name>tenantId</name>', $xml);
        self::assertStringContainsString('<name>sourceId</name>', $xml);
        self::assertStringContainsString('<name>autoTrack</name>', $xml);
        self::assertStringContainsString('<name>spaTracking</name>', $xml);
        self::assertStringContainsString('<name>identifyEnabled</name>', $xml);
        self::assertStringContainsString('<defaultValue>true</defaultValue>', $xml);
        self::assertStringContainsString(ConfigKeys::TRACKING_DOMAIN, 'HardalAnalytics.config.trackingDomain');
    }

    public function testServicesRegisterConsentAndStorefrontEvents(): void
    {
        $xml = (string) file_get_contents($this->root() . '/src/Resources/config/services.xml');

        self::assertStringContainsString('Shopware\Storefront\Framework\Cookie\CookieProviderInterface', $xml);
        self::assertStringContainsString('decorates="Shopware\Storefront\Framework\Cookie\CookieProviderInterface"', $xml);
        self::assertStringContainsString('<tag name="kernel.event_subscriber"/>', $xml);
        self::assertStringContainsString('<tag name="twig.extension"/>', $xml);
        self::assertStringContainsString('ProductPageLoadedEvent', (string) file_get_contents(
            $this->root() . '/src/Storefront/Subscriber/HardalStorefrontSubscriber.php'
        ));
    }

    public function testStorefrontTemplateDoesNotTouchAdministration(): void
    {
        $views = $this->root() . '/src/Resources/views';
        self::assertDirectoryDoesNotExist($views . '/administration');
        $meta = (string) file_get_contents($views . '/storefront/layout/meta.html.twig');
        self::assertStringContainsString("@Storefront/storefront/layout/meta.html.twig", $meta);
        self::assertStringContainsString('layout_head_javascript_tracking', $meta);
        self::assertStringContainsString('hardal_storefront_markup', $meta);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
