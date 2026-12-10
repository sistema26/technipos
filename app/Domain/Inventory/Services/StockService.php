<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Exceptions\InsufficientStockException;
use App\Models\Kardex;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    /**
     * MUST be called inside DB::transaction().
     * Locks stock_balance row via lockForUpdate() (creating row with 0.0000 if absent),
     * validates availability on outbound movements unless $allowNegative is true
     * (throws \App\Domain\Inventory\Exceptions\InsufficientStockException),
     * updates stock_balances.quantity (and weighted average_cost when $updateAverageCost is true and $quantityIn > 0),
     * inserts immutable StockMovement and Kardex rows using bcmath App\Support\Money (ZERO floats).
     *
     * @return array{balance: StockBalance, movement: StockMovement, kardex: Kardex}
     */
    public function recordMovement(
        int $businessId,
        int $branchId,
        int $productId,
        string $movementType,
        string $quantityIn,
        string $quantityOut,
        string $unitCost,
        string $documentType,
        ?int $documentId,
        string $documentReference,
        int $userId,
        ?string $notes = null,
        bool $allowNegative = false,
        bool $updateAverageCost = false,
        ?StockBalance $lockedBalance = null
    ): array {
        $execute = function () use (
            $businessId,
            $branchId,
            $productId,
            $movementType,
            $quantityIn,
            $quantityOut,
            $unitCost,
            $documentType,
            $documentId,
            $documentReference,
            $userId,
            $notes,
            $allowNegative,
            $updateAverageCost,
            $lockedBalance
        ): array {
            $qtyIn = Money::normalize($quantityIn, Money::QUANTITY_SCALE);
            $qtyOut = Money::normalize($quantityOut, Money::QUANTITY_SCALE);
            $cost = Money::normalize($unitCost, Money::QUANTITY_SCALE);

            if (Money::compare($qtyIn, '0', Money::QUANTITY_SCALE) < 0) {
                throw new InvalidArgumentException('La cantidad de entrada no puede ser negativa.');
            }

            if (Money::compare($qtyOut, '0', Money::QUANTITY_SCALE) < 0) {
                throw new InvalidArgumentException('La cantidad de salida no puede ser negativa.');
            }

            if (Money::compare($cost, '0', Money::QUANTITY_SCALE) < 0) {
                throw new InvalidArgumentException('El costo unitario no puede ser negativo.');
            }

            $isInbound = Money::compare($qtyIn, '0', Money::QUANTITY_SCALE) > 0;
            $isOutbound = Money::compare($qtyOut, '0', Money::QUANTITY_SCALE) > 0;

            if (! $isInbound && ! $isOutbound) {
                throw new InvalidArgumentException('El movimiento debe registrar una cantidad de entrada o salida mayor a cero.');
            }

            $balance = (
                $lockedBalance instanceof StockBalance
                && (int) $lockedBalance->business_id === $businessId
                && (int) $lockedBalance->branch_id === $branchId
                && (int) $lockedBalance->product_id === $productId
            )
                ? $lockedBalance
                : $this->lockOrCreateBalance($businessId, $branchId, $productId, $cost);

            $balanceBefore = Money::normalize((string) $balance->quantity, Money::QUANTITY_SCALE);
            $reserved = Money::normalize((string) $balance->reserved_quantity, Money::QUANTITY_SCALE);
            $available = Money::sub($balanceBefore, $reserved, Money::QUANTITY_SCALE);

            $balanceAfter = Money::sub(
                Money::add($balanceBefore, $qtyIn, Money::QUANTITY_SCALE),
                $qtyOut,
                Money::QUANTITY_SCALE
            );

            if ($isOutbound && ! $allowNegative) {
                $availableAfterInbound = Money::add($available, $qtyIn, Money::QUANTITY_SCALE);
                if (
                    Money::compare($availableAfterInbound, $qtyOut, Money::QUANTITY_SCALE) < 0
                    || Money::compare($balanceAfter, '0', Money::QUANTITY_SCALE) < 0
                ) {
                    $productName = (string) (Product::query()->whereKey($productId)->value('name') ?? "Producto #{$productId}");

                    throw new InsufficientStockException(
                        productName: $productName,
                        available: $availableAfterInbound,
                        requested: $qtyOut,
                        productId: $productId
                    );
                }
            }

            $currentAverageCost = Money::normalize((string) $balance->average_cost, Money::QUANTITY_SCALE);
            $newAverageCost = $currentAverageCost;

            if ($updateAverageCost && $isInbound) {
                if (
                    Money::compare($balanceBefore, '0', Money::QUANTITY_SCALE) > 0
                    && Money::compare($balanceAfter, '0', Money::QUANTITY_SCALE) > 0
                ) {
                    $oldValue = Money::mul($balanceBefore, $currentAverageCost, 6);
                    $inValue = Money::mul($qtyIn, $cost, 6);
                    $newAverageCost = Money::div(
                        Money::add($oldValue, $inValue, 6),
                        $balanceAfter,
                        Money::QUANTITY_SCALE
                    );
                } elseif (Money::compare($balanceAfter, '0', Money::QUANTITY_SCALE) > 0) {
                    $newAverageCost = $cost;
                }
            }

            $balance->quantity = $balanceAfter;
            $balance->average_cost = $newAverageCost;
            $balance->save();

            $now = now();

            $movement = StockMovement::query()->create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'movement_type' => $movementType,
                'document_type' => $documentType,
                'document_id' => $documentId,
                'document_number' => $documentReference,
                'quantity_in' => $qtyIn,
                'quantity_out' => $qtyOut,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'unit_cost' => $cost,
                'user_id' => $userId,
                'notes' => $notes,
                'created_at' => $now,
            ]);

            $movedQuantity = $isInbound ? $qtyIn : $qtyOut;
            $totalCost = Money::mul($movedQuantity, $cost, Money::MONEY_SCALE);

            $kardex = Kardex::query()->create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'stock_movement_id' => $movement->id,
                'movement_date' => $now,
                'movement_type' => $movementType,
                'document_reference' => $documentReference,
                'quantity_in' => $qtyIn,
                'quantity_out' => $qtyOut,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'unit_cost' => $cost,
                'total_cost' => $totalCost,
                'user_id' => $userId,
                'notes' => $notes,
                'created_at' => $now,
            ]);

            return [
                'balance' => $balance,
                'movement' => $movement,
                'kardex' => $kardex,
            ];
        };

        if (DB::transactionLevel() === 0) {
            return DB::transaction($execute);
        }

        return $execute();
    }

    private function lockOrCreateBalance(int $businessId, int $branchId, int $productId, string $initialUnitCost): StockBalance
    {
        $balance = StockBalance::query()
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        if ($balance instanceof StockBalance) {
            return $balance;
        }

        $fallbackCost = $initialUnitCost;
        if (Money::compare($fallbackCost, '0', Money::QUANTITY_SCALE) === 0) {
            $productCost = Product::query()->whereKey($productId)->value('purchase_cost');
            if ($productCost !== null && $productCost !== '') {
                $fallbackCost = Money::normalize((string) $productCost, Money::QUANTITY_SCALE);
            }
        }

        try {
            StockBalance::query()->create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'quantity' => '0.0000',
                'reserved_quantity' => '0.0000',
                'average_cost' => $fallbackCost,
            ]);
        } catch (QueryException) {
            // Another concurrent transaction inserted the row first; lock and fetch it below.
        }

        /** @var StockBalance $locked */
        $locked = StockBalance::query()
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }
}
