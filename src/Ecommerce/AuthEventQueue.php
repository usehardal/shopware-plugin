<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class AuthEventQueue
{
    public const KEY = 'hardal_auth_events';

    /**
     * @param array<string, mixed> $bag
     *
     * @return array<string, mixed>
     */
    public function push(array $bag, string $event): array
    {
        $current = isset($bag[self::KEY]) && is_array($bag[self::KEY]) ? $bag[self::KEY] : [];
        if (in_array($event, ['sign_up', 'login'], true) && !in_array($event, $current, true)) {
            $current[] = $event;
        }
        $bag[self::KEY] = $this->ordered($current);

        return $bag;
    }

    /**
     * @param array<string, mixed> $bag
     *
     * @return array{events: list<string>, bag: array<string, mixed>}
     */
    public function pull(array $bag): array
    {
        $current = isset($bag[self::KEY]) && is_array($bag[self::KEY]) ? $this->ordered($bag[self::KEY]) : [];
        unset($bag[self::KEY]);

        return [
            'events' => $current,
            'bag' => $bag,
        ];
    }

    /**
     * @param array<mixed> $events
     *
     * @return list<string>
     */
    private function ordered(array $events): array
    {
        $rank = ['sign_up' => 0, 'login' => 1];
        $clean = [];
        foreach ($events as $event) {
            if (is_string($event) && isset($rank[$event]) && !in_array($event, $clean, true)) {
                $clean[] = $event;
            }
        }
        usort($clean, static fn (string $left, string $right): int => $rank[$left] <=> $rank[$right]);

        return $clean;
    }
}
