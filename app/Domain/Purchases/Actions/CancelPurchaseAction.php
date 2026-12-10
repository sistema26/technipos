<?php

namespace App\Domain\Purchases\Actions;

use App\Models\Purchase;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CancelPurchaseAction
{
    /**
     * Cancel a pending purchase order.
     * Received purchases can NEVER be cancelled or deleted.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(Purchase $purchase, User $user, ?string $reason = null): Purchase
    {
        if (! $user->can('purchases.create') && ! $user->can('purchases.receive')) {
            throw new AuthorizationException('No tienes permiso para cancelar órdenes de compra.');
        }

        return DB::transaction(function () use ($purchase, $user, $reason): Purchase {
            /** @var Purchase $lockedPurchase */
            $lockedPurchase = Purchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->business_id !== null && (int) $lockedPurchase->business_id !== (int) $user->business_id) {
                throw new AuthorizationException('La compra no pertenece al negocio activo.');
            }

            if ($lockedPurchase->status === Purchase::STATUS_RECEIVED) {
                throw ValidationException::withMessages([
                    'purchase' => 'Las compras recibidas no pueden cancelarse ni eliminarse porque ya ingresaron al inventario.',
                ]);
            }

            if ($lockedPurchase->status !== Purchase::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'purchase' => 'Esta orden de compra ya fue cancelada anteriormente.',
                ]);
            }

            $oldValues = [
                'status' => $lockedPurchase->status,
                'notes' => $lockedPurchase->notes,
            ];

            $lockedPurchase->status = Purchase::STATUS_CANCELLED;

            $cleanedReason = $reason !== null ? trim($reason) : null;
            if ($cleanedReason !== null && $cleanedReason !== '') {
                $lockedPurchase->notes = $lockedPurchase->notes
                    ? $lockedPurchase->notes."\n[Cancelación] {$cleanedReason}"
                    : "[Cancelación] {$cleanedReason}";
            }

            $lockedPurchase->save();

            AuditLogger::record(
                action: 'purchase.cancelled',
                subject: $lockedPurchase,
                old: $oldValues,
                new: [
                    'status' => $lockedPurchase->status,
                    'purchase_number' => $lockedPurchase->purchase_number,
                    'reason' => $cleanedReason,
                ],
                user: $user,
            );

            return $lockedPurchase->fresh([
                'supplier',
                'branch',
                'user',
                'receivedBy',
                'items.product.baseUnit',
                'items.productUnit.unit',
            ]);
        });
    }
}
