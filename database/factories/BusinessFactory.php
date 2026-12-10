<?php

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'legal_name' => fake()->company().' S.A.',
            'tax_id' => 'J031'.fake()->numerify('##########'),
            'currency_code' => 'NIO',
            'currency_symbol' => 'C$',
            'secondary_currency_code' => 'USD',
            'exchange_rate' => '36.6243',
            'tax_rate' => '0.00',
            'allow_negative_stock' => false,
            'logo_path' => null,
            'settings' => [
                'receipt_width' => '80mm',
                'receipt_footer' => 'Gracias por su compra.',
                'require_open_cash_session' => true,
                'timezone' => 'America/Managua',
            ],
            'is_active' => true,
        ];
    }
}
