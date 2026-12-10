<?php

namespace App\Domain\Suppliers\Actions;

use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class UpdateSupplierAction
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function execute(Supplier $supplier, int $businessId, array $data, ?User $user = null): Supplier
    {
        if ((int) $supplier->business_id !== $businessId) {
            throw new AuthorizationException('El proveedor no pertenece al negocio activo.');
        }

        return DB::transaction(function () use ($supplier, $data, $user): Supplier {
            $trackedFields = [
                'name',
                'contact_name',
                'phone',
                'email',
                'tax_id',
                'address',
                'notes',
                'is_active',
            ];

            $oldValues = $supplier->only($trackedFields);

            $updates = [];
            if (array_key_exists('name', $data)) {
                $updates['name'] = trim((string) $data['name']);
            }
            foreach (['contact_name', 'phone', 'email', 'tax_id', 'address', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $this->cleanNullableString($data[$field]);
                }
            }
            if (array_key_exists('is_active', $data)) {
                $updates['is_active'] = (bool) $data['is_active'];
            }

            $supplier->fill($updates);
            $supplier->save();

            AuditLogger::record(
                action: 'supplier.updated',
                subject: $supplier,
                old: $oldValues,
                new: $supplier->only($trackedFields),
                user: $user,
            );

            return $supplier->fresh();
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
