<?php declare(strict_types=1);

namespace Hardal\Analytics\Cookie;

use Hardal\Analytics\Config\SalesChannelConfigResolver;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Struct\CookieEntry;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;

final class HardalCookieRegistrar
{
    public const COOKIE_NAME = 'hardal-analytics';

    public const GROUP_SNIPPET = 'cookie.groupStatistical';

    public function __construct(private readonly SalesChannelConfigResolver $resolver)
    {
    }

    public function collect(CookieGroupCollectEvent $event): void
    {
        if ($this->resolver->resolve($event->getSalesChannelContext()->getSalesChannelId()) === null) {
            return;
        }

        $groups = $event->cookieGroupCollection;
        $group = $groups->get(self::GROUP_SNIPPET) ?? new CookieGroup(self::GROUP_SNIPPET);
        $entries = $group->getEntries() ?? new CookieEntryCollection([]);
        $definition = self::entry();
        $entry = new CookieEntry(self::COOKIE_NAME);
        $entry->name = $definition['snippet_name'];
        $entry->description = $definition['snippet_description'];
        $entry->value = $definition['value'];
        $entry->expiration = (int) $definition['expiration'];
        $entries->add($entry);
        $group->setEntries($entries);
        $groups->add($group);
    }

    /**
     * @param array<int|string, mixed> $groups
     *
     * @return array<int|string, array<string, mixed>>
     */
    public static function append(array $groups): array
    {
        $entry = self::entry();
        foreach ($groups as $index => $group) {
            if (!is_array($group) || ($group['snippet_name'] ?? '') !== self::GROUP_SNIPPET) {
                continue;
            }

            $entries = array_values(is_array($group['entries'] ?? null) ? $group['entries'] : []);
            foreach ($entries as $existing) {
                if (is_array($existing) && ($existing['cookie'] ?? '') === self::COOKIE_NAME) {
                    return $groups;
                }
            }

            $entries[] = $entry;
            $group['entries'] = $entries;
            $groups[$index] = $group;

            return $groups;
        }

        $groups[] = [
            'snippet_name' => self::GROUP_SNIPPET,
            'snippet_description' => 'cookie.groupStatisticalDescription',
            'entries' => [$entry],
        ];

        return $groups;
    }

    /**
     * @return array{snippet_name: string, snippet_description: string, cookie: string, value: string, expiration: string}
     */
    private static function entry(): array
    {
        return [
            'snippet_name' => 'hardal-analytics.cookie.name',
            'snippet_description' => 'hardal-analytics.cookie.description',
            'cookie' => self::COOKIE_NAME,
            'value' => '1',
            'expiration' => '30',
        ];
    }
}
