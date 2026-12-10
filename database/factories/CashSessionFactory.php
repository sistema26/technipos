<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Business;
use App\Models\CashSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashSession>
 */
class CashSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'opened_at' => now(),
            'closed_at' => null,
            'opening_amount' => '1500.00',
            'expected_amount' => '1500.00',
            'counted_amount' => null,
            'difference' => null,
            'status' => CashSession::STATUS_OPEN,
            'notes' => null,
        ];
    }
}
