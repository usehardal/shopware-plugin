<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class IdentifyPayload
{
    /**
     * @param array<string, mixed> $traits
     *
     * @return array{userId: string, traits: array<string, string>}|null
     */
    public static function fromValues(string $userId, array $traits): ?array
    {
        $userId = trim($userId);
        if ($userId === '') {
            return null;
        }

        $clean = [];
        foreach (['email', 'firstName', 'lastName', 'phone', 'city', 'state', 'zip', 'country'] as $key) {
            $value = trim((string) ($traits[$key] ?? ''));
            if ($value !== '') {
                $clean[$key] = $value;
            }
        }

        return [
            'userId' => $userId,
            'traits' => $clean,
        ];
    }
}
