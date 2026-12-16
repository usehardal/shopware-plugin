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
use Hardal\Analytics\Ecommerce\AuthEventQueue;
use Hardal\Analytics\Ecommerce\ProductCategoryPath;
use Hardal\Analytics\Storefront\HardalRequest;
use Hardal\Analytics\Storefront\StorefrontRequest;
use Hardal\Analytics\Storefront\TrackerMarkupRenderer;
use Hardal\Analytics\Storefront\Twig\HardalTwigExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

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
                        'tenantId' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
                        'sourceId' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
                        'autoTrack' => true,
                        'spaTracking' => false,
                    ],
                    'channel-b' => [
                        'trackingDomain' => 'https://b.example',
                        'tenantId' => '11111111-0000-4000-8000-bbbbbbbbbbbb',
                        'sourceId' => '22222222-0000-4000-8000-bbbbbbbbbbbb',
                        'autoTrack' => false,
                        'spaTracking' => true,
                    ],
                    default => [
                        'trackingDomain' => 'http://invalid.example',
                        'tenantId' => '11111111-0000-4000-8000-cccccccccccc',
                        'sourceId' => '22222222-0000-4000-8000-cccccccccccc',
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
        self::assertSame('11111111-0000-4000-8000-aaaaaaaaaaaa', $channelA->tenantId);
        self::assertSame('22222222-0000-4000-8000-aaaaaaaaaaaa', $channelA->sourceId);
        self::assertFalse($channelA->spaTracking);
        self::assertSame('11111111-0000-4000-8000-bbbbbbbbbbbb', $channelB->tenantId);
        self::assertNotSame($channelA->tenantId, $channelB->tenantId);
        self::assertNotSame($channelA->trackingDomain, $channelB->trackingDomain);

        $renderer = new TrackerMarkupRenderer();
        $markupA = $renderer->render($channelA, [], '/bundles/hardalanalytics/hardal-analytics.js', true);
        $markupB = $renderer->render($channelB, [], '/bundles/hardalanalytics/hardal-analytics.js', true);

        self::assertStringContainsString('"tenantId":"11111111-0000-4000-8000-aaaaaaaaaaaa"', $markupA);
        self::assertStringContainsString('"sourceId":"22222222-0000-4000-8000-aaaaaaaaaaaa"', $markupA);
        self::assertStringNotContainsString('11111111-0000-4000-8000-bbbbbbbbbbbb', $markupA);
        self::assertStringContainsString('"tenantId":"11111111-0000-4000-8000-bbbbbbbbbbbb"', $markupB);
        self::assertStringContainsString('"sourceId":"22222222-0000-4000-8000-bbbbbbbbbbbb"', $markupB);
        self::assertStringNotContainsString('11111111-0000-4000-8000-aaaaaaaaaaaa', $markupB);
        self::assertSame('', $renderer->render($channelC, [], '/bundles/hardalanalytics/hardal-analytics.js', true));
    }

    private function twigFor(Request $request, bool $identify = false): HardalTwigExtension
    {
        $request->attributes->set('_routeScope', 'storefront');
        $request->attributes->set('sw-sales-channel-id', 'shop');
        $stack = $this->createStub(RequestStack::class);
        $stack->method('getCurrentRequest')->willReturn($request);
        $source = $this->createStub(SalesChannelConfigSource::class);
        $source->method('read')->willReturn([
            'identifyEnabled' => $identify,
            'trackingDomain' => 'https://track.example.com',
            'tenantId' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
            'sourceId' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
        ]);
        return new HardalTwigExtension(
            $stack,
            new SalesChannelConfigResolver($source, new TrackingConfigFactory()),
            new TrackerMarkupRenderer(),
            $this->createStub(UrlGeneratorInterface::class),
            new ProductCategoryPath(new CategoryBreadcrumbBuilder(), new \Shopware\Core\Framework\DataAbstractionLayer\EntityRepository())
        );
    }

    public function testTwigMarkupIsIdenticalForAllCookiesAndAbsentOnSensitivePages(): void
    {
        require_once dirname(__DIR__, 3) . '/stubs/platform.php';
        $request = new Request();
        $twig = $this->twigFor($request);
        $src = '/bundles/hardalanalytics/hardal-analytics.js';
        $html = $twig->renderMarkup($src);
        self::assertStringContainsString('tracker.js', $html);
        self::assertStringNotContainsString('data-consent=', $html);
        foreach (['1', '0'] as $choice) {
            $request->cookies->set(HardalCookieRegistrar::COOKIE_NAME, $choice);
            self::assertSame($html, $twig->renderMarkup($src));
        }

        $request->attributes->set('_route', 'frontend.account.recover.page');
        self::assertSame('', $twig->renderMarkup($src));
        $request->attributes->set('_route', 'frontend.home.page');
        $request->headers->set('referer', 'https://shop.example/?hash=x');
        self::assertSame('', $twig->renderMarkup($src));
        $request->headers->set('referer', 'https://shop.example/');
        $request->query->set('token', 'x');
        self::assertSame('', $twig->renderMarkup($src));
    }

    public function testIdentityIsPrivateAndConsumedOnlyOnceForTheMatchingAccountAndChannel(): void
    {
        require_once dirname(__DIR__, 3) . '/stubs/platform.php';
        foreach ([
            ['login', 'shop', 'a', true, true],
            ['sign_up', 'shop', 'a', true, true],
            ['login', 'shop', 'a', false, false],
            ['login', 'other', 'a', true, false],
            ['login', 'shop', 'b', true, false],
        ] as [$name, $channel, $id, $enabled, $expected]) {
            $request = $this->getMockBuilder(Request::class)->onlyMethods(['hasSession', 'getSession'])->getMock();
            $customer = $this->createStub(CustomerEntity::class);
            $customer->method('getId')->willReturn('a');
            $customer->method('getEmail')->willReturn('a@example.org');
            $context = $this->createStub(SalesChannelContext::class);
            $context->method('getCustomer')->willReturn($customer);
            $request->attributes->set('sw-sales-channel-context', $context);
            $session = $this->createMock(Session::class);
            $session->method('has')->willReturn(true, false);
            $session->expects(self::once())->method('remove')->with(AuthEventQueue::KEY)
                ->willReturn(['channel' => $channel, 'customer' => $id, AuthEventQueue::KEY => [$name]]);
            $request->method('hasSession')->willReturn(true);
            $request->method('getSession')->willReturn($session);
            $twig = $this->twigFor($request, $enabled);
            $html = $twig->renderMarkup('/hardal-analytics.js');
            self::assertSame($expected, str_contains($html, '"identity"'));
            self::assertSame($expected, str_contains($html, 'a@example.org'));
            if ($expected) {
                self::assertTrue($request->attributes->get(HardalRequest::PRIVATE_MARKUP));
            }
            self::assertStringNotContainsString('"identity"', $twig->renderMarkup('/hardal-analytics.js'));
        }
    }

    public static function cacheCases(): iterable
    {
        yield 'search' => [HardalRequest::SEARCH, 'search', false, [], false];
        yield 'signed-in product' => [HardalRequest::VIEW_ITEM, 'view_item', true, [], false];
        yield 'login' => [HardalRequest::VIEW_ITEM, 'view_item', true, ['login'], true];
        yield 'registration' => [HardalRequest::VIEW_ITEM, 'view_item', true, ['sign_up'], true];
        yield 'cart' => [HardalRequest::VIEW_CART, 'view_cart', false, [], true];
        yield 'checkout' => [HardalRequest::BEGIN_CHECKOUT, 'begin_checkout', false, [], true];
        yield 'shipping' => [HardalRequest::ADD_SHIPPING_INFO, 'add_shipping_info', false, [], true];
        yield 'payment' => [HardalRequest::ADD_PAYMENT_INFO, 'add_payment_info', false, [], true];
        yield 'purchase' => [HardalRequest::PURCHASE, 'purchase', false, [], true];
    }

    #[DataProvider('cacheCases')]
    public function testPrivateMarkup(string $key, string $name, bool $signedIn, array $auth, bool $private): void
    {
        require_once dirname(__DIR__, 3) . '/stubs/platform.php';
        $request = $this->getMockBuilder(Request::class)->onlyMethods(['hasSession', 'getSession'])->getMock();
        $request->attributes->set($key, ['name' => $name, 'payload' => []]);
        if ($signedIn) {
            $context = $this->createStub(SalesChannelContext::class);
            $context->method('getCustomer')->willReturn(new CustomerEntity());
            $request->attributes->set('sw-sales-channel-context', $context);
            $session = $this->createStub(Session::class);
            $session->method('has')->with(AuthEventQueue::KEY)->willReturn($auth !== []);
            $session->method('remove')->willReturn(['channel' => 'shop', 'customer' => '', AuthEventQueue::KEY => $auth]);
            $request->method('hasSession')->willReturn(true);
            $request->method('getSession')->willReturn($session);
        }

        $html = $this->twigFor($request)->renderMarkup('/bundles/hardalanalytics/hardal-analytics.js');
        self::assertStringContainsString($name, $html);
        foreach ($auth as $event) {
            self::assertStringContainsString($event, $html);
        }
        self::assertSame($private, $request->attributes->get(HardalRequest::PRIVATE_MARKUP, false));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function storedConsent(): iterable
    {
        yield 'no choice' => ['', null];
        yield 'statistics accepted' => ['session-=abc; cookie-preference=1; hardal-analytics=1', 'granted'];
        yield 'statistics declined' => ['cookie-preference=1; session-=abc', 'denied'];
        yield 'hardal entry off' => ['hardal-analytics=0', 'denied'];
        yield 'other cookie with the same suffix' => ['x-hardal-analytics=1', null];
    }

    #[DataProvider('storedConsent')]
    public function testLoaderStartsTheTrackerWithTheStoredConsent(string $cookie, ?string $expected): void
    {
        $config = (new TrackingConfigFactory())->fromArray([
            'trackingDomain' => 'https://track.example.com',
            'tenantId' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
            'sourceId' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
            'autoTrack' => true,
            'spaTracking' => false,
        ]);
        $html = (new TrackerMarkupRenderer())->render($config, [], '/bundles/hardalanalytics/hardal-analytics.js', true);
        self::assertSame(1, preg_match('#<script id="hardal-analytics-loader">(.*?)</script>#s', $html, $match));

        $harness = 'var inserted=[],attrs={};'
            . 'var current={parentNode:{insertBefore:function(n,ref){inserted.push(n);}},nextSibling:null};'
            . 'var document={cookie:' . json_encode($cookie) . ',currentScript:current,'
            . 'createElement:function(){return {setAttribute:function(k,v){attrs[k]=v;}};}};'
            . $match[1]
            . 'var s=inserted[0];'
            . 'process.stdout.write(JSON.stringify({count:inserted.length,src:s.src,id:s.id,async:s.async,attrs:attrs}));';
        $output = shell_exec('node -e ' . escapeshellarg($harness));
        self::assertIsString($output, 'node must be on PATH to run the loader');
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        $attrs = [
            'data-tenant-id' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
            'data-source-id' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
            'data-auto-track' => 'true',
            'data-spa' => 'false',
        ];
        if ($expected !== null) {
            $attrs['data-consent'] = $expected;
        }
        self::assertSame([
            'count' => 1,
            'src' => 'https://track.example.com/tracker.js',
            'id' => 'hardal-analytics-tracker',
            'async' => true,
            'attrs' => $attrs,
        ], $result);
    }

    public function testRendererOutputsOneTrackerOnlyWhenStorefrontConfigIsValid(): void
    {
        $config = (new TrackingConfigFactory())->fromArray([
            'trackingDomain' => 'https://track.example.com/',
            'tenantId' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
            'sourceId' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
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
            $events,
            '/bundles/hardalanalytics/hardal-analytics.js?v=1',
            true
        );

        self::assertSame(1, substr_count($html, 'id="hardal-analytics-loader"'));
        self::assertSame(1, substr_count($html, 'https:\/\/track.example.com\/tracker.js'));
        self::assertStringContainsString('"autoTrack":"false"', $html);
        self::assertStringContainsString('"spa":"true"', $html);
        self::assertStringNotContainsString('data-consent=', $html);
        self::assertStringContainsString('"tenantId":"11111111-0000-4000-8000-aaaaaaaaaaaa"', $html);
        self::assertStringContainsString('"sourceId":"22222222-0000-4000-8000-aaaaaaaaaaaa"', $html);
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('\u003C', $html);
        self::assertStringContainsString('src="/bundles/hardalanalytics/hardal-analytics.js?v=1"', $html);
        $httpShop = $renderer->render(
            $config,
            [],
            'http://127.0.0.1:8080/bundles/hardalanalytics/hardal-analytics.js',
            true
        );
        self::assertStringContainsString('src="http://127.0.0.1:8080/bundles/hardalanalytics/hardal-analytics.js"', $httpShop);

        $cdn = $renderer->render($config, [], 'https://cdn.example.com/bundles/hardalanalytics/hardal-analytics.js', true);
        self::assertStringNotContainsString('data-consent=', $cdn);
        self::assertStringNotContainsString('id="hardal-analytics-page-events"', $cdn);

        self::assertSame('', $renderer->render($config, $events, '/bundles/hardalanalytics/hardal-analytics.js', false));
        self::assertSame('', $renderer->render(null, $events, '/bundles/hardalanalytics/hardal-analytics.js', true));
        self::assertStringNotContainsString('evil.example', (string) $renderer->render(
            $config,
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
            'tenantId' => '11111111-0000-4000-8000-aaaaaaaaaaaa',
            'sourceId' => '22222222-0000-4000-8000-aaaaaaaaaaaa',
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

    public function testCredentialAndRecoveryRequestsAreExcluded(): void
    {
        foreach (['hash', 'secure_key', 'access_token', 'token_reset', 'password', 'passwd', 'EMAIL', 'id_customer', 'id_cart'] as $key) {
            self::assertTrue(StorefrontRequest::isSensitive('frontend.home.page', '/', [$key => 'x']));
        }
        self::assertTrue(StorefrontRequest::isSensitive('', '/account/recover', []));
        self::assertTrue(StorefrontRequest::isSensitive('', '/de/account/recover/password', []));
        self::assertTrue(StorefrontRequest::isSensitive('frontend.account.recover.page', '/', []));
        self::assertFalse(StorefrontRequest::isSensitive('', '/checkout/finish', ['orderId' => '42']));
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
