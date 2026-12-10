<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->company(),
            'contact_name' => fake()->name(),
            'phone' => '+505 '.fake()->numerify('22##-####'),
            'email' => fake()->companyEmail(),
            'tax_id' => 'J031'.fake()->numerify('##########'),
            'address' => fake()->address(),
            'notes' => null,
            'is_active' => true,
        ];
    }
}
