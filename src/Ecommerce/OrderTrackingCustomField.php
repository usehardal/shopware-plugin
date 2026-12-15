<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

final class OrderTrackingCustomField
{
    public const SET_NAME = 'hardal_analytics_order';

    public const FIELD_NAME = 'hardal_purchase_tracked';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => self::SET_NAME,
            'config' => [
                'label' => [
                    'en-GB' => 'Hardal Analytics',
                    'de-DE' => 'Hardal Analytics',
                ],
            ],
            'relations' => [
                ['entityName' => 'order'],
            ],
            'customFields' => [[
                'name' => self::FIELD_NAME,
                'type' => 'bool',
                'config' => [
                    'customFieldType' => 'checkbox',
                    'label' => [
                        'en-GB' => 'Purchase tracked',
                        'de-DE' => 'Kauf erfasst',
                    ],
                ],
            ]],
        ];
    }
}
