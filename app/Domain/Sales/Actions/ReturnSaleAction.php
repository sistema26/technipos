<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Inventory\Services\StockService;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReturnSaleAction
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    /**
     * Atomically register a partial or full sale return, restoring stock via StockService and logging audit trail.
     *
     * @param  array<int, array{sale_item_id?: int|string|null, product_id?: int|string|null, quantity: string|int|float}>  $items
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $user,
        Business $business,
        Sale $sale,
        array $items,
        string $reason,
    ): Sale {
        if ($user->is_active === false) {
            throw new AuthorizationException('Su cuenta de usuario está inactiva.');
        }

        if (! $user->can('sales.return')) {
            throw new AuthorizationException('No tiene permiso para registrar devoluciones de ventas.');
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => ['Debe indicar un motivo para la devolución.'],
            ]);
        }

        if (count($items) === 0) {
            throw ValidationException::withMessages([
                'items' => ['Debe seleccionar al menos un producto con cantidad a devolver.'],
            ]);
        }

        $returnedSale = DB::transaction(function () use ($user, $business, $sale, $items, $cleanReason): Sale {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->with(['items', 'payments'])
                ->whereKey($sale->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status === Sale::STATUS_VOIDED) {
                throw ValidationException::withMessages([
                    'status' => ['No se pueden registrar devoluciones sobre una venta anulada.'],
                ]);
            }

            // Aggregate previously returned base quantities by product_id for this sale
            $previousReturnMovements = StockMovement::query()
                ->where('business_id', $lockedSale->business_id)
                ->where('document_id', $lockedSale->id)
                ->where('movement_type', StockMovement::TYPE_SALE_RETURN)
                ->whereIn('document_type', ['sale', Sale::class])
                ->get(['product_id', 'quantity_in']);

            /** @var array<int, string> $alreadyReturnedBaseByProduct */
            $alreadyReturnedBaseByProduct = [];
            foreach ($previousReturnMovements as $movement) {
                $pid = (int) $movement->product_id;
                $alreadyReturnedBaseByProduct[$pid] = Money::add(
                    $alreadyReturnedBaseByProduct[$pid] ?? '0.0000',
                    Money::normalize((string) $movement->quantity_in, 4),
                    4
                );
            }

            /** @var \Illuminate\Support\Collection<int, SaleItem> $saleItemsById */
            $saleItemsById = $lockedSale->items->keyBy('id');

            /** @var array<int, string> $soldBaseByProduct */
            $soldBaseByProduct = [];
            foreach ($lockedSale->items as $saleItem) {
                $pid = (int) $saleItem->product_id;
                $soldBaseByProduct[$pid] = Money::add(
                    $soldBaseByProduct[$pid] ?? '0.0000',
                    Money::normalize((string) $saleItem->base_quantity, 4),
                    4
                );
            }

            $preparedReturns = [];
            /** @var array<int, string> $requestedBaseByProduct */
            $requestedBaseByProduct = [];
            $totalRefundAmount = '0.00';

            foreach (array_values($items) as $index => $returnInput) {
                $saleItem = null;
                if (isset($returnInput['sale_item_id']) && $returnInput['sale_item_id'] !== '') {
                    $saleItem = $saleItemsById->get((int) $returnInput['sale_item_id']);
                } elseif (isset($returnInput['product_id']) && $returnInput['product_id'] !== '') {
                    $saleItem = $lockedSale->items->firstWhere('product_id', (int) $returnInput['product_id']);
                }

                if (! $saleItem instanceof SaleItem) {
                    throw ValidationException::withMessages([
                        "items.{$index}.sale_item_id" => ['La línea de venta seleccionada no pertenece a esta transacción.'],
                    ]);
                }

                $returnQty = Money::normalize((string) ($returnInput['quantity'] ?? '0'), 4);
                if (Money::compare($returnQty, '0.0000', 4) <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => ["La cantidad a devolver para «{$saleItem->product_name_snapshot}» debe ser mayor que cero."],
                    ]);
                }

                $soldQty = Money::normalize((string) $saleItem->quantity, 4);
                if (Money::compare($returnQty, $soldQty, 4) > 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => [
                            "La cantidad a devolver de «{$saleItem->product_name_snapshot}» supera la cantidad vendida ({$soldQty}).",
                        ],
                    ]);
                }

                $conversionFactor = Money::compare($soldQty, '0.0000', 4) > 0
                    ? Money::div((string) $saleItem->base_quantity, $soldQty, 4)
                    : '1.0000';

                $returnBaseQty = Money::mul($returnQty, $conversionFactor, 4);
                $pid = (int) $saleItem->product_id;

                $cumulativeBase = Money::add(
                    $alreadyReturnedBaseByProduct[$pid] ?? '0.0000',
                    Money::add($requestedBaseByProduct[$pid] ?? '0.0000', $returnBaseQty, 4),
                    4
                );

                $maxBaseForProduct = $soldBaseByProduct[$pid] ?? '0.0000';
                if (Money::compare($cumulativeBase, $maxBaseForProduct, 4) > 0) {
                    $remainingBase = Money::sub(
                        $maxBaseForProduct,
                        $alreadyReturnedBaseByProduct[$pid] ?? '0.0000',
                        4
                    );

                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => [
                            "La devolución acumulada de «{$saleItem->product_name_snapshot}» excede lo vendido. Disponible para devolver (unidad base): {$remainingBase}.",
                        ],
                    ]);
                }

                $requestedBaseByProduct[$pid] = Money::add(
                    $requestedBaseByProduct[$pid] ?? '0.0000',
                    $returnBaseQty,
                    4
                );

                // Compute proportional monetary refund for this line using Money (bcmath)
                $effectiveUnitAmount = Money::compare($soldQty, '0.0000', 4) > 0
                    ? Money::div((string) $saleItem->line_total, $soldQty, 4)
                    : (string) $saleItem->unit_price;
                $lineRefund = Money::mul($returnQty, $effectiveUnitAmount, 2);
                $totalRefundAmount = Money::add($totalRefundAmount, $lineRefund, 2);

                $preparedReturns[] = [
                    'sale_item' => $saleItem,
                    'quantity' => $returnQty,
                    'base_quantity' => $returnBaseQty,
                    'line_refund' => $lineRefund,
                ];
            }

            // Cap refund at sale total (accounts for any global discount on the sale)
            if (Money::compare($totalRefundAmount, (string) $lockedSale->total, 2) > 0) {
                $totalRefundAmount = Money::normalize((string) $lockedSale->total, 2);
            }

            // Sort returns by product_id ascending to prevent deadlocks
            usort($preparedReturns, static fn (array $a, array $b): int => $a['sale_item']->product_id <=> $b['sale_item']->product_id);

            foreach ($preparedReturns as $entry) {
                /** @var SaleItem $saleItem */
                $saleItem = $entry['sale_item'];

                $this->stockService->recordMovement(
                    $lockedSale->business_id,
                    $lockedSale->branch_id,
                    $saleItem->product_id,
                    StockMovement::TYPE_SALE_RETURN,
                    $entry['base_quantity'],
                    '0.0000',
                    Money::normalize((string) $saleItem->unit_cost_snapshot, 4),
                    'sale',
                    $lockedSale->id,
                    $lockedSale->sale_number,
                    $user->id,
                    "Devolución venta {$lockedSale->sale_number}: {$cleanReason}",
                    true,
                    false,
                );
            }

            // Determine whether all base units sold have now been returned
            $allFullyReturned = true;
            foreach ($soldBaseByProduct as $pid => $soldBase) {
                $newReturnedBase = Money::add(
                    $alreadyReturnedBaseByProduct[$pid] ?? '0.0000',
                    $requestedBaseByProduct[$pid] ?? '0.0000',
                    4
                );
                if (Money::compare($newReturnedBase, $soldBase, 4) < 0) {
                    $allFullyReturned = false;
                    break;
                }
            }

            $oldValues = [
                'status' => $lockedSale->status,
                'payment_status' => $lockedSale->payment_status,
                'notes' => $lockedSale->notes,
            ];

            $returnStamp = now()->format('Y-m-d H:i');
            $returnNoteLine = "[Devolución {$returnStamp} por {$user->name}]: {$cleanReason}";
            $updatedNotes = $lockedSale->notes
                ? trim($lockedSale->notes)."\n".$returnNoteLine
                : $returnNoteLine;

            $lockedSale->update([
                'status' => Sale::STATUS_RETURNED,
                'payment_status' => $allFullyReturned ? Sale::PAYMENT_REFUNDED : $lockedSale->payment_status,
                'notes' => $updatedNotes,
            ]);

            // Record cash refund movement if cash was paid and an open cash session exists
            $cashPaid = '0.00';
            /** @var SalePayment $payment */
            foreach ($lockedSale->payments as $payment) {
                if ($payment->method === SalePayment::METHOD_CASH) {
                    $cashPaid = Money::add($cashPaid, (string) $payment->amount, 2);
                }
            }

            $cashRefundToRecord = '0.00';
            if (Money::compare($cashPaid, '0.00', 2) > 0 && Money::compare($totalRefundAmount, '0.00', 2) > 0) {
                $cashRefundToRecord = Money::compare($totalRefundAmount, $cashPaid, 2) > 0
                    ? $cashPaid
                    : $totalRefundAmount;

                $openCashSession = $this->resolveOpenCashSession($lockedSale);
                if ($openCashSession instanceof CashSession) {
                    CashMovement::query()->create([
                        'cash_session_id' => $openCashSession->id,
                        'business_id' => $lockedSale->business_id,
                        'branch_id' => $lockedSale->branch_id,
                        'user_id' => $user->id,
                        'type' => CashMovement::TYPE_REFUND,
                        'amount' => $cashRefundToRecord,
                        'reference_type' => Sale::class,
                        'reference_id' => $lockedSale->id,
                        'reason' => "Devolución venta {$lockedSale->sale_number}: {$cleanReason}",
                        'created_at' => now(),
                    ]);

                    $baseExpected = $openCashSession->expected_amount !== null
                        ? (string) $openCashSession->expected_amount
                        : (string) $openCashSession->opening_amount;

                    $openCashSession->update([
                        'expected_amount' => Money::sub($baseExpected, $cashRefundToRecord, 2),
                    ]);
                }
            }

            AuditLogger::record(
                'sale.returned',
                $lockedSale,
                $oldValues,
                [
                    'status' => $lockedSale->status,
                    'payment_status' => $lockedSale->payment_status,
                    'reason' => $cleanReason,
                    'fully_returned' => $allFullyReturned,
                    'refund_amount' => $totalRefundAmount,
                    'cash_refund_recorded' => $cashRefundToRecord,
                    'returned_items' => array_map(
                        static fn (array $entry): array => [
                            'sale_item_id' => $entry['sale_item']->id,
                            'product_id' => $entry['sale_item']->product_id,
                            'sku' => $entry['sale_item']->sku_snapshot,
                            'quantity' => $entry['quantity'],
                            'base_quantity' => $entry['base_quantity'],
                            'line_refund' => $entry['line_refund'],
                        ],
                        $preparedReturns
                    ),
                ],
                $user,
            );

            return $lockedSale;
        });

        return $returnedSale->load([
            'items.product',
            'items.productUnit.unit',
            'payments',
            'user:id,name,email',
            'voidedBy:id,name',
            'branch:id,business_id,code,name,address,phone',
            'business:id,name,legal_name,tax_id,currency_code,currency_symbol,secondary_currency_code,exchange_rate',
        ]);
    }

    private function resolveOpenCashSession(Sale $sale): ?CashSession
    {
        if ($sale->cash_session_id !== null) {
            $originalSession = CashSession::query()
                ->whereKey($sale->cash_session_id)
                ->where('status', CashSession::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($originalSession instanceof CashSession) {
                return $originalSession;
            }
        }

        return CashSession::query()
            ->where('business_id', $sale->business_id)
            ->where('branch_id', $sale->branch_id)
            ->where('status', CashSession::STATUS_OPEN)
            ->orderByDesc('opened_at')
            ->lockForUpdate()
            ->first();
    }
}
