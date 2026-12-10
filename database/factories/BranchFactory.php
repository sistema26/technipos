<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'code' => strtoupper(fake()->unique()->bothify('KIO-###')),
            'name' => 'Kiosco '.fake()->city(),
            'address' => fake()->streetAddress().', Managua',
            'phone' => '+505 '.fake()->numerify('22##-####'),
            'is_main' => false,
            'is_active' => true,
        ];
    }
}
