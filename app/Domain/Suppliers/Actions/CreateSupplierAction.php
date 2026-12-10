<?php

namespace App\Domain\Suppliers\Actions;

use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CreateSupplierAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(int $businessId, array $data, ?User $user = null): Supplier
    {
        return DB::transaction(function () use ($businessId, $data, $user): Supplier {
            $supplier = Supplier::query()->create([
                'business_id' => $businessId,
                'name' => trim((string) $data['name']),
                'contact_name' => $this->cleanNullableString($data['contact_name'] ?? null),
                'phone' => $this->cleanNullableString($data['phone'] ?? null),
                'email' => $this->cleanNullableString($data['email'] ?? null),
                'tax_id' => $this->cleanNullableString($data['tax_id'] ?? null),
                'address' => $this->cleanNullableString($data['address'] ?? null),
                'notes' => $this->cleanNullableString($data['notes'] ?? null),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            AuditLogger::record(
                action: 'supplier.created',
                subject: $supplier,
                old: null,
                new: $supplier->only([
                    'name',
                    'contact_name',
                    'phone',
                    'email',
                    'tax_id',
                    'address',
                    'is_active',
                ]),
                user: $user,
            );

            return $supplier;
        });
    }

    private function cleanNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
