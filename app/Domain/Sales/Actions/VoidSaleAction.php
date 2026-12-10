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

final class VoidSaleAction
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    /**
     * Atomically void a confirmed sale, reverse all stock via StockService, record cash refund if applicable, and audit.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $user,
        Business $business,
        Sale $sale,
        string $reason,
    ): Sale {
        if ($user->is_active === false) {
            throw new AuthorizationException('Su cuenta de usuario está inactiva.');
        }

        if (! $user->can('sales.void')) {
            throw new AuthorizationException('No tiene permiso para anular ventas.');
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => ['Debe indicar un motivo obligatorio para anular la venta.'],
            ]);
        }

        $voidedSale = DB::transaction(function () use ($user, $business, $sale, $cleanReason): Sale {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->with(['items', 'payments'])
                ->whereKey($sale->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status !== Sale::STATUS_CONFIRMED) {
                throw ValidationException::withMessages([
                    'status' => ['Solo se pueden anular ventas con estado confirmada.'],
                ]);
            }

            $oldValues = [
                'status' => $lockedSale->status,
                'payment_status' => $lockedSale->payment_status,
            ];

            $voidedAt = now();

            $lockedSale->update([
                'status' => Sale::STATUS_VOIDED,
                'payment_status' => Sale::PAYMENT_REFUNDED,
                'voided_by' => $user->id,
                'voided_at' => $voidedAt,
                'void_reason' => $cleanReason,
            ]);

            // Reverse stock in ascending product_id order to prevent deadlocks
            $sortedItems = $lockedSale->items
                ->sortBy('product_id')
                ->values();

            /** @var SaleItem $item */
            foreach ($sortedItems as $item) {
                $this->stockService->recordMovement(
                    $lockedSale->business_id,
                    $lockedSale->branch_id,
                    $item->product_id,
                    StockMovement::TYPE_SALE_VOID,
                    Money::normalize((string) $item->base_quantity, 4),
                    '0.0000',
                    Money::normalize((string) $item->unit_cost_snapshot, 4),
                    'sale',
                    $lockedSale->id,
                    $lockedSale->sale_number,
                    $user->id,
                    "Anulación de venta {$lockedSale->sale_number}: {$cleanReason}",
                    true,
                    false,
                );
            }

            // Record cash refund movement if cash was paid and an open cash session exists for this branch
            $cashRefundTotal = '0.00';
            /** @var SalePayment $payment */
            foreach ($lockedSale->payments as $payment) {
                if ($payment->method === SalePayment::METHOD_CASH) {
                    $cashRefundTotal = Money::add($cashRefundTotal, (string) $payment->amount, 2);
                }
            }

            if (Money::compare($cashRefundTotal, '0.00', 2) > 0) {
                $openCashSession = $this->resolveOpenCashSessionForRefund($lockedSale);
                if ($openCashSession instanceof CashSession) {
                    CashMovement::query()->create([
                        'cash_session_id' => $openCashSession->id,
                        'business_id' => $lockedSale->business_id,
                        'branch_id' => $lockedSale->branch_id,
                        'user_id' => $user->id,
                        'type' => CashMovement::TYPE_REFUND,
                        'amount' => $cashRefundTotal,
                        'reference_type' => Sale::class,
                        'reference_id' => $lockedSale->id,
                        'reason' => "Reembolso por anulación {$lockedSale->sale_number}: {$cleanReason}",
                        'created_at' => $voidedAt,
                    ]);

                    $baseExpected = $openCashSession->expected_amount !== null
                        ? (string) $openCashSession->expected_amount
                        : (string) $openCashSession->opening_amount;

                    $openCashSession->update([
                        'expected_amount' => Money::sub($baseExpected, $cashRefundTotal, 2),
                    ]);
                }
            }

            AuditLogger::record(
                'sale.voided',
                $lockedSale,
                $oldValues,
                [
                    'status' => $lockedSale->status,
                    'payment_status' => $lockedSale->payment_status,
                    'voided_by' => $user->id,
                    'void_reason' => $cleanReason,
                    'cash_refund_amount' => $cashRefundTotal,
                ],
                $user,
            );

            return $lockedSale;
        });

        return $voidedSale->load([
            'items.product',
            'items.productUnit.unit',
            'payments',
            'user:id,name,email',
            'voidedBy:id,name',
            'branch:id,business_id,code,name,address,phone',
            'business:id,name,legal_name,tax_id,currency_code,currency_symbol,secondary_currency_code,exchange_rate',
        ]);
    }

    private function resolveOpenCashSessionForRefund(Sale $sale): ?CashSession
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
