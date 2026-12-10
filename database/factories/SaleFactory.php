<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'cash_session_id' => null,
            'sale_number' => 'VTA-001-'.fake()->unique()->numerify('######'),
            'sale_date' => now(),
            'customer_name' => 'Consumidor Final',
            'subtotal' => '100.00',
            'discount' => '0.00',
            'tax' => '0.00',
            'total' => '100.00',
            'currency_code' => 'NIO',
            'payment_status' => Sale::PAYMENT_PAID,
            'status' => Sale::STATUS_CONFIRMED,
            'idempotency_key' => (string) Str::uuid(),
            'notes' => null,
        ];
    }
}
