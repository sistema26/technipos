<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $cost = fake()->numberBetween(10, 80);
        $price = $cost + fake()->numberBetween(8, 35);

        return [
            'business_id' => Business::factory(),
            'category_id' => Category::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('PRD-####')),
            'barcode' => fake()->unique()->ean13(),
            'name' => ucfirst(fake()->words(3, true)),
            'description' => fake()->sentence(),
            'purchase_cost' => number_format($cost, 4, '.', ''),
            'sale_price' => number_format($price, 2, '.', ''),
            'minimum_stock' => '10.0000',
            'base_unit_id' => Unit::factory(),
            'image_path' => null,
            'is_active' => true,
        ];
    }
}
