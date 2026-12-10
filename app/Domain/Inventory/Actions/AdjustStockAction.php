<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Services\StockService;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Kardex;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdjustStockAction
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    /**
     * Execute an audited inventory adjustment inside a database transaction.
     *
     * @return array{balance: StockBalance, movement: StockMovement, kardex: Kardex, document_reference: string}
     */
    public function execute(
        Business $business,
        Branch $branch,
        Product $product,
        User $user,
        string $movementType,
        string $quantity,
        ?string $unitCost,
        string $notes,
    ): array {
        if (! in_array($movementType, [StockMovement::TYPE_ADJUSTMENT_IN, StockMovement::TYPE_ADJUSTMENT_OUT], true)) {
            throw new InvalidArgumentException('Tipo de ajuste inválido. Debe ser entrada o salida.');
        }

        if ($product->business_id !== $business->id || $branch->business_id !== $business->id) {
            throw new InvalidArgumentException('El producto o la sucursal no pertenecen al negocio activo.');
        }

        $normalizedQty = Money::normalize($quantity, Money::QUANTITY_SCALE);
        if (Money::compare($normalizedQty, '0', Money::QUANTITY_SCALE) <= 0) {
            throw new InvalidArgumentException('La cantidad del ajuste debe ser mayor a cero.');
        }

        $trimmedNotes = trim($notes);
        if ($trimmedNotes === '') {
            throw new InvalidArgumentException('El motivo del ajuste es obligatorio.');
        }

        return DB::transaction(function () use (
            $business,
            $branch,
            $product,
            $user,
            $movementType,
            $normalizedQty,
            $unitCost,
            $trimmedNotes
        ): array {
            $existingBalance = StockBalance::query()
                ->where('business_id', $business->id)
                ->where('branch_id', $branch->id)
                ->where('product_id', $product->id)
                ->first();

            $averageCostBefore = $existingBalance instanceof StockBalance
                ? Money::normalize((string) $existingBalance->average_cost, Money::QUANTITY_SCALE)
                : Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE);

            $effectiveUnitCost = ($unitCost !== null && trim($unitCost) !== '')
                ? Money::normalize($unitCost, Money::QUANTITY_SCALE)
                : (Money::compare($averageCostBefore, '0', Money::QUANTITY_SCALE) > 0
                    ? $averageCostBefore
                    : Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE));

            $isInbound = $movementType === StockMovement::TYPE_ADJUSTMENT_IN;
            $quantityIn = $isInbound ? $normalizedQty : '0.0000';
            $quantityOut = $isInbound ? '0.0000' : $normalizedQty;

            $documentReference = $this->generateReference($business, $branch);

            $result = $this->stockService->recordMovement(
                businessId: $business->id,
                branchId: $branch->id,
                productId: $product->id,
                movementType: $movementType,
                quantityIn: $quantityIn,
                quantityOut: $quantityOut,
                unitCost: $effectiveUnitCost,
                documentType: 'inventory_adjustment',
                documentId: null,
                documentReference: $documentReference,
                userId: $user->id,
                notes: $trimmedNotes,
                allowNegative: (bool) $business->allow_negative_stock,
                updateAverageCost: $isInbound && Money::compare($effectiveUnitCost, '0', Money::QUANTITY_SCALE) > 0
            );

            AuditLogger::record(
                action: 'inventory.adjusted',
                subject: $result['movement'],
                old: [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'branch_id' => $branch->id,
                    'balance_before' => $result['movement']->balance_before,
                    'average_cost_before' => $averageCostBefore,
                ],
                new: [
                    'document_reference' => $documentReference,
                    'movement_type' => $movementType,
                    'quantity_in' => $result['movement']->quantity_in,
                    'quantity_out' => $result['movement']->quantity_out,
                    'balance_after' => $result['movement']->balance_after,
                    'unit_cost' => $result['movement']->unit_cost,
                    'average_cost_after' => $result['balance']->average_cost,
                    'notes' => $trimmedNotes,
                ],
                user: $user
            );

            return [
                'balance' => $result['balance'],
                'movement' => $result['movement'],
                'kardex' => $result['kardex'],
                'document_reference' => $documentReference,
            ];
        });
    }

    private function generateReference(Business $business, Branch $branch): string
    {
        $settings = is_array($business->settings) ? $business->settings : [];
        $prefix = strtoupper((string) ($settings['adjustment_prefix'] ?? 'AJU'));
        $branchSegment = str_pad((string) $branch->id, 3, '0', STR_PAD_LEFT);

        $existingCount = StockMovement::query()
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->where('document_type', 'inventory_adjustment')
            ->count();

        $nextNumber = $existingCount + 1;

        do {
            $candidate = sprintf('%s-%s-%06d', $prefix, $branchSegment, $nextNumber);
            $exists = StockMovement::query()
                ->where('business_id', $business->id)
                ->where('document_number', $candidate)
                ->exists();
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }
}
