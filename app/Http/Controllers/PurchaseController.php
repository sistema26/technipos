<?php

namespace App\Http\Controllers;

use App\Domain\Purchases\Actions\CancelPurchaseAction;
use App\Domain\Purchases\Actions\CreatePurchaseAction;
use App\Domain\Purchases\Actions\ReceivePurchaseAction;
use App\Domain\Purchases\Services\PurchasePresenter;
use App\Domain\Purchases\Services\TenantContextResolver;
use App\Http\Requests\Purchases\CancelPurchaseRequest;
use App\Http\Requests\Purchases\ReceivePurchaseRequest;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function __construct(
        private readonly TenantContextResolver $contextResolver,
        private readonly PurchasePresenter $presenter,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if ($user === null || ! $user->can('purchases.view')) {
            abort(403, 'No tienes permiso para ver compras.');
        }

        $businessId = $this->contextResolver->resolveBusinessId($request);

        $status = $request->string('status')->trim()->value();
        $supplierId = $request->integer('supplier_id') ?: null;
        $branchId = $request->integer('branch_id') ?: null;
        $search = $request->string('search')->trim()->value();
        $dateFrom = $request->string('date_from')->trim()->value();
        $dateTo = $request->string('date_to')->trim()->value();
        $perPage = max(5, min(100, $request->integer('per_page', 15)));

        $query = Purchase::query()
            ->where('business_id', $businessId)
            ->with(['supplier', 'branch', 'user', 'receivedBy'])
            ->withCount('items');

        if (in_array($status, [Purchase::STATUS_PENDING, Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true)) {
            $query->where('status', $status);
        } else {
            $status = '';
        }

        if ($supplierId !== null) {
            $query->where('supplier_id', $supplierId);
        }

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($dateFrom !== '') {
            $query->whereDate('purchase_date', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('purchase_date', '<=', $dateTo);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('purchase_number', 'like', $like)
                    ->orWhere('supplier_invoice_number', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('supplier', fn (Builder $sq) => $sq->where('name', 'like', $like));
            });
        }

        $purchases = $query
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $purchases->through(fn (Purchase $purchase): array => $this->presenter->format($purchase, false));

        $summary = $this->buildSummary($businessId);

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'data' => $purchases->items(),
                'meta' => [
                    'current_page' => $purchases->currentPage(),
                    'last_page' => $purchases->lastPage(),
                    'per_page' => $purchases->perPage(),
                    'total' => $purchases->total(),
                    'from' => $purchases->firstItem(),
                    'to' => $purchases->lastItem(),
                ],
                'summary' => $summary,
            ]);
        }

        $suppliers = Supplier::query()
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'is_active' => (bool) $supplier->is_active,
            ])
            ->values()
            ->all();

        return Inertia::render('Purchases/Index', [
            'purchases' => $purchases,
            'suppliers' => $suppliers,
            'summary' => $summary,
            'filters' => [
                'status' => $status,
                'supplier_id' => $supplierId ? (string) $supplierId : '',
                'search' => $search,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->can('purchases.create')) {
            abort(403, 'No tienes permiso para crear órdenes de compra.');
        }

        $businessId = $this->contextResolver->resolveBusinessId($request);
        $defaultBranchId = $this->contextResolver->resolveBranchId($request, $businessId);

        $suppliers = Supplier::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'tax_id', 'contact_name', 'phone'])
            ->map(fn (Supplier $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'tax_id' => $s->tax_id,
                'contact_name' => $s->contact_name,
                'phone' => $s->phone,
            ])
            ->values()
            ->all();

        $branches = Branch::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'is_main'])
            ->map(fn (Branch $b): array => [
                'id' => $b->id,
                'code' => $b->code,
                'name' => $b->name,
                'is_main' => (bool) $b->is_main,
            ])
            ->values()
            ->all();

        $stockByProduct = StockBalance::query()
            ->where('business_id', $businessId)
            ->where('branch_id', $defaultBranchId)
            ->pluck('quantity', 'product_id');

        $products = Product::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->with([
                'baseUnit:id,name,abbreviation',
                'productUnits' => fn ($q) => $q->where('is_purchasable', true)->with('unit:id,name,abbreviation')->orderBy('conversion_factor'),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($stockByProduct): array {
                $stock = $stockByProduct->get($product->id);

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'name' => $product->name,
                    'purchase_cost' => Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE),
                    'sale_price' => Money::normalize((string) $product->sale_price, Money::MONEY_SCALE),
                    'current_stock' => $stock !== null ? Money::normalize((string) $stock, Money::QUANTITY_SCALE) : '0.0000',
                    'base_unit' => $product->baseUnit !== null
                        ? [
                            'id' => $product->baseUnit->id,
                            'name' => $product->baseUnit->name,
                            'abbreviation' => $product->baseUnit->abbreviation,
                        ]
                        : null,
                    'product_units' => $product->productUnits->map(fn ($pu): array => [
                        'id' => $pu->id,
                        'product_id' => $pu->product_id,
                        'unit_id' => $pu->unit_id,
                        'conversion_factor' => Money::normalize((string) $pu->conversion_factor, Money::QUANTITY_SCALE),
                        'barcode' => $pu->barcode,
                        'is_purchasable' => (bool) $pu->is_purchasable,
                        'unit' => $pu->unit !== null
                            ? [
                                'id' => $pu->unit->id,
                                'name' => $pu->unit->name,
                                'abbreviation' => $pu->unit->abbreviation,
                            ]
                            : null,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        $requestedSupplierId = $request->integer('supplier_id') ?: null;
        $defaultSupplierId = null;
        if ($requestedSupplierId !== null) {
            foreach ($suppliers as $sup) {
                if ($sup['id'] === $requestedSupplierId) {
                    $defaultSupplierId = $requestedSupplierId;
                    break;
                }
            }
        }

        return Inertia::render('Purchases/Create', [
            'suppliers' => $suppliers,
            'branches' => $branches,
            'products' => $products,
            'defaultBranchId' => $defaultBranchId,
            'defaultSupplierId' => $defaultSupplierId,
            'today' => now()->toDateString(),
        ]);
    }

    public function store(
        StorePurchaseRequest $request,
        CreatePurchaseAction $createAction,
        ReceivePurchaseAction $receiveAction,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        $businessId = $this->contextResolver->resolveBusinessId($request);
        $validated = $request->validated();

        $requestedBranchId = isset($validated['branch_id']) && $validated['branch_id'] !== null
            ? (int) $validated['branch_id']
            : null;
        $branchId = $this->contextResolver->resolveBranchId($request, $businessId, $requestedBranchId);

        $idempotencyKey = $request->header('Idempotency-Key')
            ?? ($validated['idempotency_key'] ?? null);

        $purchase = $createAction->execute(
            businessId: $businessId,
            branchId: $branchId,
            user: $user,
            data: $validated,
            idempotencyKey: is_string($idempotencyKey) ? $idempotencyKey : null,
        );

        $receivedImmediately = false;
        if ($request->boolean('receive_immediately') && $purchase->status === Purchase::STATUS_PENDING) {
            $purchase = $receiveAction->execute(
                purchase: $purchase,
                user: $user,
            );
            $receivedImmediately = true;
        }

        $formatted = $this->presenter->format($purchase, true);

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'message' => $receivedImmediately
                    ? "Compra {$purchase->purchase_number} creada y recibida en inventario."
                    : "Orden de compra {$purchase->purchase_number} creada en estado pendiente.",
                'data' => $formatted,
            ], 201);
        }

        return redirect()
            ->route('purchases.show', $purchase)
            ->with(
                'success',
                $receivedImmediately
                    ? "Compra {$purchase->purchase_number} creada y recibida en inventario correctamente."
                    : "Orden de compra {$purchase->purchase_number} guardada como Pendiente. Confirma su recepción cuando llegue la mercadería."
            );
    }

    public function show(Request $request, Purchase $purchase): Response|JsonResponse
    {
        $user = $request->user();
        if ($user === null || ! $user->can('purchases.view')) {
            abort(403, 'No tienes permiso para ver compras.');
        }

        $businessId = $this->contextResolver->resolveBusinessId($request);
        if ((int) $purchase->business_id !== $businessId) {
            abort(404);
        }

        $purchase->load([
            'supplier',
            'branch',
            'user',
            'receivedBy',
            'items.product.baseUnit',
            'items.productUnit.unit',
        ]);

        $formatted = $this->presenter->format($purchase, true);

        $auditLogs = AuditLog::query()
            ->where('business_id', $businessId)
            ->where('auditable_type', $purchase->getMorphClass())
            ->where('auditable_id', $purchase->id)
            ->with('user:id,name,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'user' => $log->user !== null
                    ? [
                        'id' => $log->user->id,
                        'name' => $log->user->name,
                        'email' => $log->user->email,
                    ]
                    : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $totalBaseUnits = '0.0000';
        foreach ($purchase->items as $item) {
            $totalBaseUnits = Money::add($totalBaseUnits, (string) $item->base_quantity, Money::QUANTITY_SCALE);
        }

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'data' => $formatted,
                'audit_logs' => $auditLogs,
                'total_base_units' => $totalBaseUnits,
            ]);
        }

        return Inertia::render('Purchases/Show', [
            'purchase' => $formatted,
            'auditLogs' => $auditLogs,
            'totalBaseUnits' => $totalBaseUnits,
        ]);
    }

    public function receive(
        ReceivePurchaseRequest $request,
        Purchase $purchase,
        ReceivePurchaseAction $action,
    ): JsonResponse|RedirectResponse {
        $businessId = $this->contextResolver->resolveBusinessId($request);
        if ((int) $purchase->business_id !== $businessId) {
            abort(404);
        }

        $validated = $request->validated();
        $received = $action->execute(
            purchase: $purchase,
            user: $request->user(),
            supplierInvoiceNumber: $validated['supplier_invoice_number'] ?? null,
            receptionNotes: $validated['notes'] ?? null,
        );

        $formatted = $this->presenter->format($received, true);

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'message' => "Compra {$received->purchase_number} recibida e ingresada al inventario.",
                'data' => $formatted,
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Compra {$received->purchase_number} recibida. El stock, costo promedio y Kardex han sido actualizados.");
    }

    public function cancel(
        CancelPurchaseRequest $request,
        Purchase $purchase,
        CancelPurchaseAction $action,
    ): JsonResponse|RedirectResponse {
        $businessId = $this->contextResolver->resolveBusinessId($request);
        if ((int) $purchase->business_id !== $businessId) {
            abort(404);
        }

        $validated = $request->validated();
        $cancelled = $action->execute(
            purchase: $purchase,
            user: $request->user(),
            reason: $validated['reason'] ?? null,
        );

        $formatted = $this->presenter->format($cancelled, true);

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'message' => "Orden de compra {$cancelled->purchase_number} cancelada.",
                'data' => $formatted,
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Orden de compra {$cancelled->purchase_number} cancelada sin afectar inventario.");
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSummary(int $businessId): array
    {
        $rows = Purchase::query()
            ->where('business_id', $businessId)
            ->get(['status', 'total']);

        $pendingCount = 0;
        $pendingTotal = '0.00';
        $receivedCount = 0;
        $receivedTotal = '0.00';
        $cancelledCount = 0;

        foreach ($rows as $row) {
            $amount = (string) $row->total;
            if ($row->status === Purchase::STATUS_PENDING) {
                $pendingCount++;
                $pendingTotal = Money::add($pendingTotal, $amount);
            } elseif ($row->status === Purchase::STATUS_RECEIVED) {
                $receivedCount++;
                $receivedTotal = Money::add($receivedTotal, $amount);
            } elseif ($row->status === Purchase::STATUS_CANCELLED) {
                $cancelledCount++;
            }
        }

        return [
            'total_count' => $rows->count(),
            'pending_count' => $pendingCount,
            'pending_total' => $pendingTotal,
            'received_count' => $receivedCount,
            'received_total' => $receivedTotal,
            'cancelled_count' => $cancelledCount,
        ];
    }
}
