<?php

namespace App\Domain\Purchases\Actions;

use App\Domain\Inventory\Services\StockService;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReceivePurchaseAction
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    /**
     * Confirm reception of a pending purchase inside an atomic transaction:
     * - Verifies 'purchases.receive' permission and business ownership
     * - Locks the Purchase row via lockForUpdate() and rejects non-pending orders
     * - Sorts purchase_items by product_id ASC (deadlock-free stock locking)
     * - Records inbound stock movement + Kardex + weighted average cost via StockService
     * - Updates products.purchase_cost to the latest base unit cost
     * - Marks purchase received (received_by, received_at) and writes AuditLogger
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        Purchase $purchase,
        User $user,
        ?string $supplierInvoiceNumber = null,
        ?string $receptionNotes = null,
    ): Purchase {
        if (! $user->can('purchases.receive')) {
            throw new AuthorizationException('No tienes permiso para recibir compras en inventario.');
        }

        return DB::transaction(function () use ($purchase, $user, $supplierInvoiceNumber, $receptionNotes): Purchase {
            /** @var Purchase $lockedPurchase */
            $lockedPurchase = Purchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->business_id !== null && (int) $lockedPurchase->business_id !== (int) $user->business_id) {
                throw new AuthorizationException('La compra no pertenece al negocio activo.');
            }

            if ($lockedPurchase->status !== Purchase::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'purchase' => match ($lockedPurchase->status) {
                        Purchase::STATUS_RECEIVED => 'Esta orden de compra ya fue recibida anteriormente.',
                        Purchase::STATUS_CANCELLED => 'No se puede recibir una orden de compra cancelada.',
                        default => 'Solo se pueden recibir órdenes de compra en estado pendiente.',
                    },
                ]);
            }

            // Deadlock-free deterministic ordering by product_id ascending
            $items = $lockedPurchase->items()
                ->orderBy('product_id')
                ->orderBy('id')
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'purchase' => 'La orden de compra no contiene productos para recibir.',
                ]);
            }

            $oldValues = [
                'status' => $lockedPurchase->status,
                'received_by' => $lockedPurchase->getRawOriginal('received_by'),
                'received_at' => $lockedPurchase->received_at?->toIso8601String(),
                'supplier_invoice_number' => $lockedPurchase->supplier_invoice_number,
            ];

            $cleanedInvoice = $supplierInvoiceNumber !== null ? trim($supplierInvoiceNumber) : null;
            if ($cleanedInvoice !== null && $cleanedInvoice !== '') {
                $lockedPurchase->supplier_invoice_number = $cleanedInvoice;
            }

            $invoiceRef = $lockedPurchase->supplier_invoice_number
                ? " (Factura {$lockedPurchase->supplier_invoice_number})"
                : '';
            $movementNotes = $receptionNotes !== null && trim($receptionNotes) !== ''
                ? trim($receptionNotes)
                : "Recepción de compra {$lockedPurchase->purchase_number}{$invoiceRef}";

            foreach ($items as $item) {
                $baseQuantity = Money::normalize((string) $item->base_quantity, Money::QUANTITY_SCALE);
                if (Money::compare($baseQuantity, '0', Money::QUANTITY_SCALE) <= 0) {
                    throw ValidationException::withMessages([
                        'purchase' => "La línea del producto #{$item->product_id} tiene una cantidad base inválida.",
                    ]);
                }

                // Exact cost per BASE unit: line_total / base_quantity with 4-decimal bcmath precision
                $baseUnitCost = Money::div(
                    (string) $item->line_total,
                    $baseQuantity,
                    Money::QUANTITY_SCALE
                );

                $this->stockService->recordMovement(
                    businessId: (int) $lockedPurchase->business_id,
                    branchId: (int) $lockedPurchase->branch_id,
                    productId: (int) $item->product_id,
                    movementType: StockMovement::TYPE_PURCHASE_RECEIVED,
                    quantityIn: $baseQuantity,
                    quantityOut: '0.0000',
                    unitCost: $baseUnitCost,
                    documentType: 'purchase',
                    documentId: (int) $lockedPurchase->id,
                    documentReference: $lockedPurchase->purchase_number,
                    userId: (int) $user->id,
                    notes: $movementNotes,
                    allowNegative: false,
                    updateAverageCost: true,
                );

                // Update latest purchase_cost per base unit on the product catalog
                Product::query()
                    ->whereKey($item->product_id)
                    ->where('business_id', $lockedPurchase->business_id)
                    ->update(['purchase_cost' => $baseUnitCost]);
            }

            $lockedPurchase->status = Purchase::STATUS_RECEIVED;
            $lockedPurchase->received_by = $user->id;
            $lockedPurchase->received_at = now();

            $cleanedNotes = $receptionNotes !== null ? trim($receptionNotes) : null;
            if ($cleanedNotes !== null && $cleanedNotes !== '') {
                $lockedPurchase->notes = $lockedPurchase->notes
                    ? $lockedPurchase->notes."\n[Recepción] {$cleanedNotes}"
                    : "[Recepción] {$cleanedNotes}";
            }

            $lockedPurchase->save();

            AuditLogger::record(
                action: 'purchase.received',
                subject: $lockedPurchase,
                old: $oldValues,
                new: [
                    'status' => $lockedPurchase->status,
                    'purchase_number' => $lockedPurchase->purchase_number,
                    'supplier_invoice_number' => $lockedPurchase->supplier_invoice_number,
                    'received_by' => $user->id,
                    'received_at' => $lockedPurchase->received_at?->toIso8601String(),
                    'total' => Money::normalize((string) $lockedPurchase->total, Money::MONEY_SCALE),
                    'items_count' => $items->count(),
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
