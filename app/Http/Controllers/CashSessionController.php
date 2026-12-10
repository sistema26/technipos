<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Actions\CashSessionAction;
use App\Domain\Sales\Services\SalesContextResolver;
use App\Http\Requests\Sales\CloseCashSessionRequest;
use App\Http\Requests\Sales\OpenCashSessionRequest;
use App\Http\Requests\Sales\StoreCashMovementRequest;
use App\Models\CashSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CashSessionController extends Controller
{
    public function __construct(
        private readonly SalesContextResolver $contextResolver,
        private readonly CashSessionAction $action,
    ) {}

    public function current(Request $request): JsonResponse
    {
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $context = $this->contextResolver->resolve($request, $requestedBranchId);

        $session = CashSession::query()
            ->with([
                'user:id,name',
                'branch:id,code,name',
                'movements' => fn ($q) => $q->with('user:id,name')->orderByDesc('created_at')->limit(30),
            ])
            ->where('business_id', $context['business']->id)
            ->where('branch_id', $context['branch']->id)
            ->where('status', CashSession::STATUS_OPEN)
            ->orderByDesc('opened_at')
            ->first();

        $summary = $session instanceof CashSession
            ? $this->action->calculateSummary($session)
            : null;

        $recentClosed = CashSession::query()
            ->with(['user:id,name'])
            ->where('business_id', $context['business']->id)
            ->where('branch_id', $context['branch']->id)
            ->where('status', CashSession::STATUS_CLOSED)
            ->orderByDesc('closed_at')
            ->limit(5)
            ->get();

        return response()->json([
            'cash_session' => $session,
            'summary' => $summary,
            'recent_closed' => $recentClosed,
        ]);
    }

    public function open(OpenCashSessionRequest $request): JsonResponse|RedirectResponse
    {
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $context = $this->contextResolver->resolve($request, $requestedBranchId);

        $session = $this->action->open(
            $context['user'],
            $context['business'],
            $context['branch'],
            (string) $request->validated('opening_amount'),
            $request->validated('notes'),
        );

        $summary = $this->action->calculateSummary($session);

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Caja abierta correctamente.',
                'cash_session' => $session,
                'summary' => $summary,
            ], 201);
        }

        return back()->with('success', 'Caja abierta correctamente.');
    }

    public function movement(StoreCashMovementRequest $request, CashSession $cashSession): JsonResponse|RedirectResponse
    {
        $context = $this->contextResolver->resolve($request);
        $this->ensureSessionBelongsToBusiness($cashSession, $context['business']->id);

        $movement = $this->action->recordMovement(
            $context['user'],
            $context['business'],
            $cashSession,
            (string) $request->validated('type'),
            (string) $request->validated('amount'),
            (string) $request->validated('reason'),
        );

        $cashSession->refresh()->load([
            'user:id,name',
            'branch:id,code,name',
            'movements' => fn ($q) => $q->with('user:id,name')->orderByDesc('created_at')->limit(30),
        ]);
        $summary = $this->action->calculateSummary($cashSession);

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Movimiento de caja registrado correctamente.',
                'movement' => $movement,
                'cash_session' => $cashSession,
                'summary' => $summary,
            ], 201);
        }

        return back()->with('success', 'Movimiento de caja registrado correctamente.');
    }

    public function close(CloseCashSessionRequest $request, CashSession $cashSession): JsonResponse|RedirectResponse
    {
        $context = $this->contextResolver->resolve($request);
        $this->ensureSessionBelongsToBusiness($cashSession, $context['business']->id);

        $closedSession = $this->action->close(
            $context['user'],
            $context['business'],
            $cashSession,
            (string) $request->validated('counted_amount'),
            $request->validated('notes'),
        );

        $summary = $this->action->calculateSummary($closedSession);

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Caja cerrada y arqueada correctamente.',
                'cash_session' => $closedSession,
                'summary' => $summary,
            ]);
        }

        return back()->with('success', 'Caja cerrada y arqueada correctamente.');
    }

    private function ensureSessionBelongsToBusiness(CashSession $cashSession, int $businessId): void
    {
        if ((int) $cashSession->business_id !== $businessId) {
            abort(404, 'Sesión de caja no encontrada.');
        }
    }

    private function wantsJsonResponse(Request $request): bool
    {
        if ($request->header('X-Inertia')) {
            return false;
        }

        return $request->is('api/*') || $request->expectsJson();
    }
}
