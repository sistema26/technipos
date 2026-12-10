<?php

namespace App\Domain\Sales\Actions;

use App\Models\Branch;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CashSessionAction
{
    /**
     * Open a new cash register session for the active branch.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function open(
        User $user,
        Business $business,
        Branch $branch,
        string $openingAmount,
        ?string $notes = null,
    ): CashSession {
        $this->authorizeCashManage($user);

        $normalizedOpening = Money::normalize($openingAmount, 2);
        if (Money::compare($normalizedOpening, '0.00', 2) < 0) {
            throw ValidationException::withMessages([
                'opening_amount' => ['El fondo inicial de caja no puede ser negativo.'],
            ]);
        }

        $session = DB::transaction(function () use ($user, $business, $branch, $normalizedOpening, $notes): CashSession {
            $existingOpen = CashSession::query()
                ->where('business_id', $business->id)
                ->where('branch_id', $branch->id)
                ->where('status', CashSession::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($existingOpen instanceof CashSession) {
                throw ValidationException::withMessages([
                    'cash_session' => ['Ya existe una caja abierta en esta sucursal. Ciérrela antes de abrir un nuevo turno.'],
                ]);
            }

            $created = CashSession::query()->create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'opened_at' => now(),
                'closed_at' => null,
                'opening_amount' => $normalizedOpening,
                'expected_amount' => $normalizedOpening,
                'counted_amount' => null,
                'difference' => null,
                'status' => CashSession::STATUS_OPEN,
                'notes' => $this->normalizeNullable($notes),
            ]);

            AuditLogger::record(
                'cash_session.opened',
                $created,
                null,
                [
                    'opening_amount' => $created->opening_amount,
                    'branch_id' => $branch->id,
                    'notes' => $created->notes,
                ],
                $user,
            );

            return $created;
        });

        return $session->load(['user:id,name', 'branch:id,code,name', 'movements.user:id,name']);
    }

    /**
     * Record a manual cash inflow ('in') or outflow ('out') in an open cash session.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function recordMovement(
        User $user,
        Business $business,
        CashSession $session,
        string $type,
        string $amount,
        string $reason,
    ): CashMovement {
        $this->authorizeCashManage($user);

        if (! in_array($type, [CashMovement::TYPE_IN, CashMovement::TYPE_OUT], true)) {
            throw ValidationException::withMessages([
                'type' => ['El tipo de movimiento manual debe ser ingreso (in) o egreso (out).'],
            ]);
        }

        $normalizedAmount = Money::normalize($amount, 2);
        if (Money::compare($normalizedAmount, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['El monto del movimiento debe ser mayor que cero.'],
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => ['Debe indicar un motivo para el movimiento de caja.'],
            ]);
        }

        $movement = DB::transaction(function () use ($user, $business, $session, $type, $normalizedAmount, $cleanReason): CashMovement {
            /** @var CashSession $lockedSession */
            $lockedSession = CashSession::query()
                ->whereKey($session->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status !== CashSession::STATUS_OPEN) {
                throw ValidationException::withMessages([
                    'cash_session' => ['No se pueden registrar movimientos en una caja cerrada.'],
                ]);
            }

            $created = CashMovement::query()->create([
                'cash_session_id' => $lockedSession->id,
                'business_id' => $lockedSession->business_id,
                'branch_id' => $lockedSession->branch_id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $normalizedAmount,
                'reference_type' => null,
                'reference_id' => null,
                'reason' => $cleanReason,
                'created_at' => now(),
            ]);

            $summary = $this->calculateSummary($lockedSession);
            $lockedSession->update([
                'expected_amount' => $summary['expected_amount'],
            ]);

            AuditLogger::record(
                'cash_movement.recorded',
                $created,
                null,
                [
                    'cash_session_id' => $lockedSession->id,
                    'type' => $created->type,
                    'amount' => $created->amount,
                    'reason' => $created->reason,
                    'expected_amount_after' => $summary['expected_amount'],
                ],
                $user,
            );

            return $created;
        });

        return $movement->load('user:id,name');
    }

    /**
     * Close an open cash session, computing authoritative expected_amount and difference using Money (bcmath).
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function close(
        User $user,
        Business $business,
        CashSession $session,
        string $countedAmount,
        ?string $notes = null,
    ): CashSession {
        $this->authorizeCashManage($user);

        $normalizedCounted = Money::normalize($countedAmount, 2);
        if (Money::compare($normalizedCounted, '0.00', 2) < 0) {
            throw ValidationException::withMessages([
                'counted_amount' => ['El monto contado no puede ser negativo.'],
            ]);
        }

        $closedSession = DB::transaction(function () use ($user, $business, $session, $normalizedCounted, $notes): CashSession {
            /** @var CashSession $lockedSession */
            $lockedSession = CashSession::query()
                ->whereKey($session->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status !== CashSession::STATUS_OPEN) {
                throw ValidationException::withMessages([
                    'cash_session' => ['Esta sesión de caja ya se encuentra cerrada.'],
                ]);
            }

            $oldValues = [
                'status' => $lockedSession->status,
                'expected_amount' => $lockedSession->expected_amount,
            ];

            $summary = $this->calculateSummary($lockedSession);
            $expectedAmount = $summary['expected_amount'];
            $difference = Money::sub($normalizedCounted, $expectedAmount, 2);

            $closingNote = $this->normalizeNullable($notes);
            $combinedNotes = $closingNote !== null
                ? ($lockedSession->notes ? trim($lockedSession->notes)."\nCierre: {$closingNote}" : $closingNote)
                : $lockedSession->notes;

            $lockedSession->update([
                'closed_at' => now(),
                'expected_amount' => $expectedAmount,
                'counted_amount' => $normalizedCounted,
                'difference' => $difference,
                'status' => CashSession::STATUS_CLOSED,
                'notes' => $combinedNotes,
            ]);

            AuditLogger::record(
                'cash_session.closed',
                $lockedSession,
                $oldValues,
                [
                    'status' => $lockedSession->status,
                    'opening_amount' => $lockedSession->opening_amount,
                    'expected_amount' => $expectedAmount,
                    'counted_amount' => $normalizedCounted,
                    'difference' => $difference,
                    'closed_at' => $lockedSession->closed_at?->toIso8601String(),
                ],
                $user,
            );

            return $lockedSession;
        });

        return $closedSession->load(['user:id,name', 'branch:id,code,name', 'movements.user:id,name']);
    }

    /**
     * Compute authoritative cash register figures using Money (bcmath).
     *
     * @param  Collection<int, CashMovement>|null  $preloadedMovements
     * @return array{
     *   opening_amount: string,
     *   cash_sales_total: string,
     *   manual_in_total: string,
     *   manual_out_total: string,
     *   refunds_total: string,
     *   expected_amount: string,
     *   sales_count: int,
     *   non_cash_sales_total: string
     * }
     */
    public function calculateSummary(CashSession $session, ?Collection $preloadedMovements = null): array
    {
        $opening = Money::normalize((string) $session->opening_amount, 2);
        $cashSales = '0.00';
        $manualIn = '0.00';
        $manualOut = '0.00';
        $refunds = '0.00';

        $movements = $preloadedMovements ?? CashMovement::query()
            ->where('cash_session_id', $session->id)
            ->get(['type', 'amount']);

        foreach ($movements as $movement) {
            $amt = Money::normalize((string) $movement->amount, 2);
            match ($movement->type) {
                CashMovement::TYPE_SALE => $cashSales = Money::add($cashSales, $amt, 2),
                CashMovement::TYPE_IN => $manualIn = Money::add($manualIn, $amt, 2),
                CashMovement::TYPE_OUT => $manualOut = Money::add($manualOut, $amt, 2),
                CashMovement::TYPE_REFUND => $refunds = Money::add($refunds, $amt, 2),
                default => null,
            };
        }

        $totalInflows = Money::add(Money::add($opening, $cashSales, 2), $manualIn, 2);
        $totalOutflows = Money::add($manualOut, $refunds, 2);
        $expected = Money::sub($totalInflows, $totalOutflows, 2);

        $salePaymentRows = DB::table('sales')
            ->where('sales.cash_session_id', $session->id)
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->leftJoin('sale_payments', function ($join): void {
                $join->on('sale_payments.sale_id', '=', 'sales.id')
                    ->where('sale_payments.method', '!=', SalePayment::METHOD_CASH);
            })
            ->get(['sales.id as sale_id', 'sale_payments.amount as non_cash_amount']);

        $seenSaleIds = [];
        $nonCashTotal = '0.00';
        foreach ($salePaymentRows as $row) {
            $seenSaleIds[(int) $row->sale_id] = true;
            if ($row->non_cash_amount !== null) {
                $nonCashTotal = Money::add($nonCashTotal, Money::normalize((string) $row->non_cash_amount, 2), 2);
            }
        }

        return [
            'opening_amount' => $opening,
            'cash_sales_total' => $cashSales,
            'manual_in_total' => $manualIn,
            'manual_out_total' => $manualOut,
            'refunds_total' => $refunds,
            'expected_amount' => $expected,
            'sales_count' => count($seenSaleIds),
            'non_cash_sales_total' => $nonCashTotal,
        ];
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeCashManage(User $user): void
    {
        if ($user->is_active === false) {
            throw new AuthorizationException('Su cuenta de usuario está inactiva.');
        }

        if (! $user->can('cash.manage')) {
            throw new AuthorizationException('No tiene permiso para gestionar sesiones de caja.');
        }
    }

    private function normalizeNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
