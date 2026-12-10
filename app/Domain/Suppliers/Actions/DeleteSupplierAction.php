<?php

namespace App\Domain\Suppliers\Actions;

use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteSupplierAction
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(Supplier $supplier, int $businessId, ?User $user = null): void
    {
        if ((int) $supplier->business_id !== $businessId) {
            throw new AuthorizationException('El proveedor no pertenece al negocio activo.');
        }

        DB::transaction(function () use ($supplier, $user): void {
            if ($supplier->purchases()->exists()) {
                throw ValidationException::withMessages([
                    'supplier' => 'No se puede eliminar un proveedor con órdenes de compra registradas. Puedes desactivarlo en su lugar.',
                ]);
            }

            $oldValues = $supplier->only([
                'name',
                'contact_name',
                'phone',
                'email',
                'tax_id',
                'is_active',
            ]);

            AuditLogger::record(
                action: 'supplier.deleted',
                subject: $supplier,
                old: $oldValues,
                new: null,
                user: $user,
            );

            $supplier->delete();
        });
    }
}
