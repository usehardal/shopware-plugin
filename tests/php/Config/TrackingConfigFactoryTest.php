<?php declare(strict_types=1);

namespace Hardal\Analytics\Tests\Config;

use Hardal\Analytics\Config\ConfigDiagnostics;
use Hardal\Analytics\Config\TrackingConfigFactory;
use PHPUnit\Framework\TestCase;

final class TrackingConfigFactoryTest extends TestCase
{
    private TrackingConfigFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new TrackingConfigFactory();
    }

    public function testNormalizesHttpsOriginAndStripsTrailingSlash(): void
    {
        $config = $this->factory->fromArray([
            'trackingDomain' => ' HTTPS://Track.Example.com/ ',
            'tenantId' => ' tenant-1 ',
            'sourceId' => 'source-1',
        ]);

        self::assertNotNull($config);
        self::assertSame('https://track.example.com', $config->trackingDomain);
        self::assertSame('https://track.example.com/tracker.js', $config->trackerSrc());
        self::assertSame('tenant-1', $config->tenantId);
        self::assertSame('source-1', $config->sourceId);
        self::assertTrue($config->autoTrack);
        self::assertTrue($config->spaTracking);
        self::assertTrue($config->identifyEnabled);
    }

    public function testKeepsExplicitPort(): void
    {
        self::assertSame(
            'https://analytics.example.com:8443',
            $this->factory->normalizeDomain('https://analytics.example.com:8443/')
        );
    }

    public function testRejectsInvalidTrackingDomains(): void
    {
        $invalid = [
            '',
            '   ',
            'http://track.example.com',
            'https://track.example.com/tracker.js',
            'https://track.example.com/foo',
            'https://track.example.com?x=1',
            'https://track.example.com#frag',
            'javascript:alert(1)',
            'https://user:pass@track.example.com',
            'ftp://track.example.com',
            'track.example.com',
            '//track.example.com',
            'https://',
        ];

        foreach ($invalid as $domain) {
            self::assertNull($this->factory->normalizeDomain($domain), $domain);
            self::assertNull($this->factory->fromArray([
                'trackingDomain' => $domain,
                'tenantId' => 'tenant',
                'sourceId' => 'source',
            ]), $domain);
        }
    }

    public function testRequiresTenantAndSource(): void
    {
        $base = [
            'trackingDomain' => 'https://track.example.com',
            'tenantId' => 'tenant',
            'sourceId' => 'source',
        ];

        foreach (['tenantId', 'sourceId', 'trackingDomain'] as $field) {
            $raw = $base;
            $raw[$field] = '   ';
            self::assertNull($this->factory->fromArray($raw), $field);
        }

        self::assertNull($this->factory->normalizeId('bad id'));
        self::assertNull($this->factory->normalizeId('a"b'));
        self::assertNull($this->factory->normalizeId("a<b"));
        self::assertNull($this->factory->normalizeId(str_repeat('a', 129)));
        self::assertSame('abc_DEF-1.2', $this->factory->normalizeId(' abc_DEF-1.2 '));
    }

    public function testBoolSwitchesDefaultTrueAndHonorExplicitFalse(): void
    {
        $raw = [
            'trackingDomain' => 'https://track.example.com',
            'tenantId' => 'tenant',
            'sourceId' => 'source',
        ];

        $defaults = $this->factory->fromArray($raw);
        self::assertNotNull($defaults);
        self::assertTrue($defaults->autoTrack);
        self::assertTrue($defaults->spaTracking);

        $disabled = $this->factory->fromArray($raw + ['autoTrack' => false, 'spaTracking' => '0', 'identifyEnabled' => false]);
        self::assertNotNull($disabled);
        self::assertFalse($disabled->autoTrack);
        self::assertFalse($disabled->spaTracking);
        self::assertFalse($disabled->identifyEnabled);

        $enabled = $this->factory->fromArray($raw + ['autoTrack' => 'true', 'spaTracking' => 1]);
        self::assertNotNull($enabled);
        self::assertTrue($enabled->autoTrack);
        self::assertTrue($enabled->spaTracking);
    }

    public function testDiagnosticsNameEachMissingValue(): void
    {
        $diagnostics = new ConfigDiagnostics();

        self::assertSame(
            [ConfigDiagnostics::DOMAIN, ConfigDiagnostics::TENANT, ConfigDiagnostics::SOURCE],
            $diagnostics->missing([])
        );
        self::assertSame(
            [ConfigDiagnostics::SOURCE],
            $diagnostics->missing([
                'trackingDomain' => 'https://track.example.com/',
                'tenantId' => 'tenant',
                'sourceId' => '',
            ])
        );
        self::assertSame([], $diagnostics->missing([
            'trackingDomain' => 'https://track.example.com',
            'tenantId' => 'tenant',
            'sourceId' => 'source',
        ]));
    }
}
