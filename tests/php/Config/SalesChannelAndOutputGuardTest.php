<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Config;

use Hardal\Analytics\Config\ConfigDeletion;
use Hardal\Analytics\Config\ConfigKeys;
use Hardal\Analytics\Config\ConfigUninstaller;
use Hardal\Analytics\Config\SalesChannelConfigResolver;
use Hardal\Analytics\Config\SalesChannelConfigSource;
use Hardal\Analytics\Config\TrackingConfigFactory;
use Hardal\Analytics\Cookie\CookieDecorationPolicy;
use Hardal\Analytics\Cookie\HardalCookieRegistrar;
use Hardal\Analytics\Storefront\StorefrontRequest;
use Hardal\Analytics\Storefront\TrackerMarkupRenderer;
use PHPUnit\Framework\TestCase;

final class SalesChannelAndOutputGuardTest extends TestCase
{
    public function testSalesChannelsStayIsolated(): void
    {
        $resolver = new SalesChannelConfigResolver(new class implements SalesChannelConfigSource {
            public function read(string $salesChannelId): array
            {
                return match ($salesChannelId) {
                    'channel-a' => [
                        'trackingDomain' => 'https://a.example/',
                        'tenantId' => 'tenant-a',
                        'sourceId' => 'source-a',
                        'autoTrack' => true,
                        'spaTracking' => false,
                    ],
                    'channel-b' => [
                        'trackingDomain' => 'https://b.example',
                        'tenantId' => 'tenant-b',
                        'sourceId' => 'source-b',
                        'autoTrack' => false,
                        'spaTracking' => true,
                    ],
                    default => [
                        'trackingDomain' => 'http://invalid.example',
                        'tenantId' => 'tenant-c',
                        'sourceId' => 'source-c',
                    ],
                };
            }
        }, new TrackingConfigFactory());

        $channelA = $resolver->resolve('channel-a');
        $channelB = $resolver->resolve('channel-b');
        $channelC = $resolver->resolve('channel-c');

        self::assertNotNull($channelA);
        self::assertNotNull($channelB);
        self::assertNull($channelC);
        self::assertSame('https://a.example', $channelA->trackingDomain);
        self::assertSame('tenant-a', $channelA->tenantId);
        self::assertSame('source-a', $channelA->sourceId);
        self::assertFalse($channelA->spaTracking);
        self::assertSame('tenant-b', $channelB->tenantId);
        self::assertNotSame($channelA->tenantId, $channelB->tenantId);
        self::assertNotSame($channelA->trackingDomain, $channelB->trackingDomain);

        $renderer = new TrackerMarkupRenderer();
        $markupA = $renderer->render($channelA, 'denied', [], '/bundles/hardalanalytics/hardal-analytics.js', true);
        $markupB = $renderer->render($channelB, 'granted', [], '/bundles/hardalanalytics/hardal-analytics.js', true);

        self::assertStringContainsString('data-tenant-id="tenant-a"', $markupA);
        self::assertStringContainsString('data-source-id="source-a"', $markupA);
        self::assertStringNotContainsString('tenant-b', $markupA);
        self::assertStringContainsString('data-tenant-id="tenant-b"', $markupB);
        self::assertStringContainsString('data-source-id="source-b"', $markupB);
        self::assertStringNotContainsString('tenant-a', $markupB);
        self::assertSame('', $renderer->render($channelC, 'granted', [], '/bundles/hardalanalytics/hardal-analytics.js', true));
    }

    public function testRendererOutputsOneTrackerOnlyWhenStorefrontConfigIsValid(): void
    {
        $config = (new TrackingConfigFactory())->fromArray([
            'trackingDomain' => 'https://track.example.com/',
            'tenantId' => 'tenant',
            'sourceId' => 'source',
            'autoTrack' => false,
            'spaTracking' => true,
        ]);
        self::assertNotNull($config);

        $events = [[
            'name' => 'view_item',
            'dedupeKey' => 'view_item:1',
            'payload' => [
                'currency' => 'EUR',
                'value' => 10,
                'items' => [[
                    'item_id' => '1',
                    'item_name' => '</script><script>alert(1)</script>',
                    'price' => 10,
                    'quantity' => 1,
                    'item_category' => 'Shirts',
                    'item_brand' => 'Hardal',
                ]],
            ],
        ]];

        $renderer = new TrackerMarkupRenderer();
        $html = $renderer->render(
            $config,
            'denied',
            $events,
            '/bundles/hardalanalytics/hardal-analytics.js?v=1',
            true
        );

        self::assertSame(1, preg_match_all('#<script async src="https://track\.example\.com/tracker\.js"#', $html));
        self::assertSame(1, substr_count($html, 'id="hardal-analytics-tracker"'));
        self::assertStringContainsString('data-auto-track="false"', $html);
        self::assertStringContainsString('data-spa="true"', $html);
        self::assertStringContainsString('data-consent="denied"', $html);
        self::assertStringContainsString('data-tenant-id="tenant"', $html);
        self::assertStringContainsString('data-source-id="source"', $html);
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('\u003C', $html);
        self::assertStringContainsString('src="/bundles/hardalanalytics/hardal-analytics.js?v=1"', $html);
        $httpShop = $renderer->render(
            $config,
            'denied',
            [],
            'http://127.0.0.1:8080/bundles/hardalanalytics/hardal-analytics.js',
            true
        );
        self::assertStringContainsString('src="http://127.0.0.1:8080/bundles/hardalanalytics/hardal-analytics.js"', $httpShop);

        $granted = $renderer->render($config, 'granted', [], 'https://cdn.example.com/bundles/hardalanalytics/hardal-analytics.js', true);
        self::assertStringContainsString('data-consent="granted"', $granted);
        self::assertStringNotContainsString('id="hardal-analytics-page-events"', $granted);

        self::assertSame('', $renderer->render($config, 'granted', $events, '/bundles/hardalanalytics/hardal-analytics.js', false));
        self::assertSame('', $renderer->render(null, 'granted', $events, '/bundles/hardalanalytics/hardal-analytics.js', true));
        self::assertStringNotContainsString('evil.example', (string) $renderer->render(
            $config,
            'denied',
            [],
            'https://evil.example/tracker.js',
            true
        ));
    }

    public function testCookieIsAddedOnlyForAConfiguredStorefront(): void
    {
        $groups = [
            [
                'snippet_name' => 'cookie.groupRequired',
                'entries' => [['cookie' => 'session-']],
            ],
            [
                'snippet_name' => 'cookie.groupStatistical',
                'snippet_description' => 'cookie.groupStatisticalDescription',
                'entries' => [[
                    'snippet_name' => 'cookie.groupStatisticalGoogleAnalytics',
                    'cookie' => 'google-analytics-enabled',
                ]],
            ],
            [
                'snippet_name' => 'cookie.groupMarketing',
                'entries' => [],
            ],
        ];
        $config = (new TrackingConfigFactory())->fromArray([
            'trackingDomain' => 'https://track.example.com',
            'tenantId' => 'tenant',
            'sourceId' => 'source',
        ]);
        $policy = new CookieDecorationPolicy();

        $decorated = $policy->decorate($groups, $config, true);
        $statistics = $this->group($decorated, 'cookie.groupStatistical');
        $cookies = array_column($statistics['entries'], 'cookie');
        self::assertContains(HardalCookieRegistrar::COOKIE_NAME, $cookies);
        self::assertNotContains(HardalCookieRegistrar::COOKIE_NAME, array_column($this->group($decorated, 'cookie.groupMarketing')['entries'], 'cookie'));

        $again = HardalCookieRegistrar::append($decorated);
        self::assertSame(
            1,
            count(array_filter(
                $this->group($again, 'cookie.groupStatistical')['entries'],
                static fn (array $entry): bool => ($entry['cookie'] ?? '') === HardalCookieRegistrar::COOKIE_NAME
            ))
        );

        self::assertSame($groups, $policy->decorate($groups, $config, false));
        self::assertSame($groups, $policy->decorate($groups, null, true));
    }

    public function testCookieGroupIsCreatedWhenStatisticsIsMissing(): void
    {
        $groups = HardalCookieRegistrar::append([
            ['snippet_name' => 'cookie.groupRequired', 'entries' => []],
        ]);

        self::assertSame('cookie.groupStatistical', $groups[1]['snippet_name']);
        self::assertSame(HardalCookieRegistrar::COOKIE_NAME, $groups[1]['entries'][0]['cookie']);
    }

    public function testAdministrationIsNeverTreatedAsStorefront(): void
    {
        self::assertTrue(StorefrontRequest::isStorefront(['_routeScope' => ['storefront']]));
        self::assertTrue(StorefrontRequest::isStorefront(['_routeScope' => 'storefront']));
        self::assertFalse(StorefrontRequest::isStorefront(['_routeScope' => ['administration']]));
        self::assertFalse(StorefrontRequest::isStorefront(['_routeScope' => ['storefront', 'administration']]));
        self::assertFalse(StorefrontRequest::isStorefront([]));
    }

    public function testUninstallDeletesConfigOnlyWhenRequested(): void
    {
        $deletion = new class implements ConfigDeletion {
            public int $calls = 0;
            public ?string $prefix = null;

            public function deleteByKeyPrefix(string $prefix): void
            {
                $this->calls++;
                $this->prefix = $prefix;
            }
        };

        $uninstaller = new ConfigUninstaller();
        $uninstaller->uninstall(true, $deletion);
        self::assertSame(0, $deletion->calls);

        $uninstaller->uninstall(false, $deletion);
        self::assertSame(1, $deletion->calls);
        self::assertSame(ConfigKeys::PREFIX, $deletion->prefix);
    }

    /**
     * @param list<array<string, mixed>> $groups
     *
     * @return array<string, mixed>
     */
    private function group(array $groups, string $snippet): array
    {
        foreach ($groups as $group) {
            if (($group['snippet_name'] ?? '') === $snippet) {
                return $group;
            }
        }

        self::fail('Missing cookie group ' . $snippet);
    }
}
