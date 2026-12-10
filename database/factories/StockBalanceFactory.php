<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\StockBalance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockBalance>
 */
class StockBalanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => Branch::factory(),
            'product_id' => Product::factory(),
            'quantity' => '25.0000',
            'reserved_quantity' => '0.0000',
            'average_cost' => '20.0000',
        ];
    }
}
