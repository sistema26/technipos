<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => Branch::factory(),
            'supplier_id' => Supplier::factory(),
            'user_id' => User::factory(),
            'purchase_number' => 'CMP-001-'.fake()->unique()->numerify('######'),
            'supplier_invoice_number' => 'FAC-'.fake()->numerify('#####'),
            'purchase_date' => now()->toDateString(),
            'subtotal' => '500.00',
            'discount' => '0.00',
            'tax' => '0.00',
            'total' => '500.00',
            'status' => Purchase::STATUS_PENDING,
            'idempotency_key' => (string) Str::uuid(),
            'notes' => null,
        ];
    }
}
