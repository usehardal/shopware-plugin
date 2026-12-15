<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Packaging;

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

    public function testSettingsAndIdentifyDefault(): void
    {
        $xml = (string) file_get_contents($this->root() . '/src/Resources/config/config.xml');

        self::assertStringNotContainsString('missing or invalid', $xml);
        self::assertMatchesRegularExpression('~<name>identifyEnabled</name>.*?<defaultValue>false</defaultValue>~s', $xml);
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
        $plugin = (string) file_get_contents($this->root() . '/src/HardalAnalytics.php');
        self::assertStringContainsString('class_exists(CookieGroupCollectEvent::class)', $plugin);
        self::assertStringContainsString('removeDefinition(HardalCookieProvider::class)', $plugin);
        self::assertStringContainsString('kernel.event_listener', $plugin);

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
        $listing = (string) file_get_contents($views . '/storefront/component/product/listing.html.twig');
        self::assertStringContainsString('block element_product_listing_row', $listing);
        $twig = (string) file_get_contents($this->root() . '/src/Storefront/Twig/HardalTwigExtension.php');
        self::assertStringNotContainsString('->cookies', $twig);
        self::assertDirectoryDoesNotExist($views . '/administration');
        $meta = (string) file_get_contents($views . '/storefront/layout/meta.html.twig');
        self::assertStringContainsString("@Storefront/storefront/layout/meta.html.twig", $meta);
        self::assertStringContainsString('layout_head_javascript_tracking', $meta);
        self::assertStringContainsString('hardal_storefront_markup', $meta);
    }

    public function testEachBuyWidgetAddsOneItemToItsOwnForm(): void
    {
        $forms = [
            'page/product-detail' => 'page_product_detail_buy_product_buy_info',
            'component/buy-widget' => 'buy_widget_buy_product_buy_info',
        ];

        foreach ($forms as $directory => $block) {
            $path = "storefront/$directory/buy-widget-form.html.twig";
            $file = $this->root() . '/src/Resources/views/' . $path;
            self::assertFileExists($file);
            $template = (string) file_get_contents($file);
            self::assertStringContainsString("{% sw_extends '@Storefront/$path' %}", $template);
            self::assertStringContainsString("{% block $block %}", $template);
            self::assertStringContainsString('hardal_product_json(product)', $template);
            self::assertSame(1, substr_count($template, 'data-hardal-item='), $path);
            self::assertSame(1, substr_count($template, 'parent()'), $path);
        }
    }

    public function testWishlistSupportsTheProductDetailPageContext(): void
    {
        $file = $this->root() . '/src/Resources/views/storefront/component/product/card/wishlist.html.twig';
        $template = (string) file_get_contents($file);
        self::assertStringContainsString('wishlistProduct = product ?? page.product ?? null', $template);
        self::assertStringContainsString('wishlistProduct.id == productId', $template);
        self::assertStringContainsString('hardal_product_json(wishlistProduct)', $template);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
