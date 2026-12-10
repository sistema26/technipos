<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Actions\CreateSaleAction;
use App\Domain\Sales\Actions\ReturnSaleAction;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Services\SalesContextResolver;
use App\Http\Requests\Sales\ReturnSaleRequest;
use App\Http\Requests\Sales\StoreSaleRequest;
use App\Http\Requests\Sales\VoidSaleRequest;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\Money;
use App\Support\TenantContextCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SaleController extends Controller
{
    public function __construct(
        private readonly SalesContextResolver $contextResolver,
        private readonly TenantContextCache $contextCache,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $context = $this->contextResolver->resolve($request);
        $business = $context['business'];
        $branch = $context['branch'];

        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', ''));
        $paymentMethod = trim((string) $request->input('payment_method', ''));
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        $branchScope = trim((string) $request->input('branch_id', ''));
        $perPage = max(5, min(100, (int) $request->input('per_page', 15)));

        $query = Sale::query()
            ->where('business_id', $business->id);

        if ($branchScope !== 'all') {
            $filterBranchId = $branchScope !== '' && ctype_digit($branchScope)
                ? (int) $branchScope
                : $branch->id;
            $query->where('branch_id', $filterBranchId);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('sale_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like);
            });
        }

        if (in_array($status, [Sale::STATUS_CONFIRMED, Sale::STATUS_VOIDED, Sale::STATUS_RETURNED], true)) {
            $query->where('status', $status);
        }

        if (in_array($paymentMethod, ['cash', 'transfer', 'card', 'other'], true)) {
            $query->whereHas('payments', fn (Builder $p) => $p->where('method', $paymentMethod));
        }

        if ($dateFrom !== '') {
            $query->whereDate('sale_date', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('sale_date', '<=', $dateTo);
        }

        // Compute filtered summary KPIs with bcmath Money (excluding voided sales from net revenue)
        $summaryRows = (clone $query)->get(['status', 'total', 'discount']);
        $confirmedCount = 0;
        $voidedCount = 0;
        $returnedCount = 0;
        $confirmedTotal = '0.00';
        $discountsTotal = '0.00';

        foreach ($summaryRows as $row) {
            if ($row->status === Sale::STATUS_VOIDED) {
                $voidedCount++;
                continue;
            }
            if ($row->status === Sale::STATUS_RETURNED) {
                $returnedCount++;
            } else {
                $confirmedCount++;
            }
            $confirmedTotal = Money::add($confirmedTotal, (string) $row->total, 2);
            $discountsTotal = Money::add($discountsTotal, (string) $row->discount, 2);
        }

        $activeCount = $confirmedCount + $returnedCount;
        $averageTicket = $activeCount > 0
            ? Money::div($confirmedTotal, $activeCount, 2)
            : '0.00';

        $branchesById = $this->contextCache->activeBranches((int) $business->id)->keyBy('id');

        $sales = $query
            ->with([
                'user:id,name,email',
                'voidedBy:id,name',
                'payments',
            ])
            ->withCount('items')
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Sale $sale) use ($branchesById): array {
                if ($branchesById->has($sale->branch_id)) {
                    $sale->setRelation('branch', $branchesById->get($sale->branch_id));
                }

                return $this->serializeSale($sale);
            });

        $summary = [
            'confirmed_total' => $confirmedTotal,
            'discounts_total' => $discountsTotal,
            'average_ticket' => $averageTicket,
            'confirmed_count' => $confirmedCount,
            'returned_count' => $returnedCount,
            'voided_count' => $voidedCount,
            'total_count' => $summaryRows->count(),
        ];

        $filters = [
            'search' => $search,
            'status' => $status,
            'payment_method' => $paymentMethod,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'branch_id' => $branchScope,
        ];

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'sales' => $sales,
                'summary' => $summary,
                'filters' => $filters,
            ]);
        }

        return Inertia::render('Sales/Index', [
            'sales' => $sales,
            'summary' => $summary,
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, Sale $sale): InertiaResponse|JsonResponse
    {
        $context = $this->contextResolver->resolve($request);
        $this->ensureSaleBelongsToBusiness($sale, $context['business']->id);

        $sale->load([
            'items.product:id,sku,name,barcode',
            'items.productUnit.unit:id,name,abbreviation',
            'payments',
            'user:id,name,email',
            'voidedBy:id,name',
            'branch:id,business_id,code,name,address,phone',
            'business:id,name,legal_name,tax_id,currency_code,currency_symbol,secondary_currency_code,exchange_rate',
            'cashSession:id,status,opened_at,closed_at',
        ]);

        $returnedBaseByProduct = $this->computeReturnedBaseByProduct($sale);
        $serialized = $this->serializeSale($sale, $returnedBaseByProduct);

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'sale' => $serialized,
                'returned_base_by_product' => $returnedBaseByProduct,
            ]);
        }

        return Inertia::render('Sales/Show', [
            'sale' => $serialized,
            'returnedBaseByProduct' => $returnedBaseByProduct,
        ]);
    }

    public function store(StoreSaleRequest $request, CreateSaleAction $action): JsonResponse|RedirectResponse
    {
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $context = $this->contextResolver->resolve($request, $requestedBranchId);
        $wantsJson = $this->wantsJsonResponse($request);

        $sale = $action->execute(
            $context['user'],
            $context['business'],
            $context['branch'],
            $request->validated(),
            $wantsJson,
        );

        $idempotentReplay = ! $sale->wasRecentlyCreated;

        if ($wantsJson) {
            $serialized = $this->serializeSale($sale);

            return response()->json([
                'message' => $idempotentReplay
                    ? "Venta {$sale->sale_number} recuperada (operación idempotente)."
                    : "Venta {$sale->sale_number} confirmada correctamente.",
                'idempotent_replay' => $idempotentReplay,
                'sale' => $serialized,
            ], $idempotentReplay ? 200 : 201);
        }

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', "Venta {$sale->sale_number} confirmada correctamente.");
    }

    public function void(VoidSaleRequest $request, Sale $sale, VoidSaleAction $action): JsonResponse|RedirectResponse
    {
        $context = $this->contextResolver->resolve($request);
        $this->ensureSaleBelongsToBusiness($sale, $context['business']->id);

        $voidedSale = $action->execute(
            $context['user'],
            $context['business'],
            $sale,
            (string) $request->validated('reason'),
        );

        $serialized = $this->serializeSale($voidedSale);

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => "Venta {$voidedSale->sale_number} anulada y stock revertido correctamente.",
                'sale' => $serialized,
            ]);
        }

        return redirect()
            ->route('sales.show', $voidedSale)
            ->with('success', "Venta {$voidedSale->sale_number} anulada y existencias revertidas correctamente.");
    }

    public function returnItems(ReturnSaleRequest $request, Sale $sale, ReturnSaleAction $action): JsonResponse|RedirectResponse
    {
        $context = $this->contextResolver->resolve($request);
        $this->ensureSaleBelongsToBusiness($sale, $context['business']->id);

        $returnedSale = $action->execute(
            $context['user'],
            $context['business'],
            $sale,
            $request->validated('items'),
            (string) $request->validated('reason'),
        );

        $returnedBaseByProduct = $this->computeReturnedBaseByProduct($returnedSale);
        $serialized = $this->serializeSale($returnedSale, $returnedBaseByProduct);

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => "Devolución registrada sobre la venta {$returnedSale->sale_number}.",
                'sale' => $serialized,
                'returned_base_by_product' => $returnedBaseByProduct,
            ]);
        }

        return redirect()
            ->route('sales.show', $returnedSale)
            ->with('success', "Devolución registrada correctamente en la venta {$returnedSale->sale_number}.");
    }

    private function ensureSaleBelongsToBusiness(Sale $sale, int $businessId): void
    {
        if ((int) $sale->business_id !== $businessId) {
            abort(404, 'Venta no encontrada.');
        }
    }

    private function wantsJsonResponse(Request $request): bool
    {
        if ($request->header('X-Inertia')) {
            return false;
        }

        return $request->is('api/*') || $request->expectsJson();
    }

    /**
     * @return array<int, string>
     */
    private function computeReturnedBaseByProduct(Sale $sale): array
    {
        $movements = StockMovement::query()
            ->where('business_id', $sale->business_id)
            ->where('document_id', $sale->id)
            ->where('movement_type', StockMovement::TYPE_SALE_RETURN)
            ->whereIn('document_type', ['sale', Sale::class])
            ->get(['product_id', 'quantity_in']);

        $result = [];
        foreach ($movements as $movement) {
            $pid = (int) $movement->product_id;
            $result[$pid] = Money::add(
                $result[$pid] ?? '0.0000',
                Money::normalize((string) $movement->quantity_in, 4),
                4
            );
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $returnedBaseByProduct
     * @return array<string, mixed>
     */
    private function serializeSale(Sale $sale, array $returnedBaseByProduct = []): array
    {
        $voidedByUser = $sale->relationLoaded('voidedBy') && $sale->voidedBy !== null
            ? [
                'id' => $sale->voidedBy->id,
                'name' => $sale->voidedBy->name,
            ]
            : null;

        $data = [
            'id' => $sale->id,
            'business_id' => $sale->business_id,
            'branch_id' => $sale->branch_id,
            'user_id' => $sale->user_id,
            'cash_session_id' => $sale->cash_session_id,
            'sale_number' => $sale->sale_number,
            'sale_date' => $sale->sale_date?->toIso8601String(),
            'customer_name' => $sale->customer_name,
            'subtotal' => (string) $sale->subtotal,
            'discount' => (string) $sale->discount,
            'tax' => (string) $sale->tax,
            'total' => (string) $sale->total,
            'currency_code' => $sale->currency_code,
            'payment_status' => $sale->payment_status,
            'status' => $sale->status,
            'idempotency_key' => $sale->idempotency_key,
            'voided_by' => $sale->voided_by,
            'voided_at' => $sale->voided_at?->toIso8601String(),
            'void_reason' => $sale->void_reason,
            'notes' => $sale->notes,
            'voided_by_user' => $voidedByUser,
            'items_count' => $sale->getAttribute('items_count') ?? ($sale->relationLoaded('items') ? $sale->items->count() : null),
            'created_at' => $sale->created_at?->toIso8601String(),
            'updated_at' => $sale->updated_at?->toIso8601String(),
        ];

        if ($sale->relationLoaded('user')) {
            $data['user'] = $sale->user ? [
                'id' => $sale->user->id,
                'name' => $sale->user->name,
                'email' => $sale->user->email,
            ] : null;
        }

        if ($sale->relationLoaded('branch')) {
            $data['branch'] = $sale->branch ? [
                'id' => $sale->branch->id,
                'business_id' => $sale->branch->business_id,
                'code' => $sale->branch->code,
                'name' => $sale->branch->name,
                'address' => $sale->branch->address,
                'phone' => $sale->branch->phone,
            ] : null;
        }

        if ($sale->relationLoaded('payments')) {
            $data['payments'] = $sale->payments->map(static fn ($p): array => [
                'id' => $p->id,
                'sale_id' => $p->sale_id,
                'method' => $p->method,
                'amount' => (string) $p->amount,
                'amount_received' => $p->amount_received !== null ? (string) $p->amount_received : null,
                'change_amount' => (string) $p->change_amount,
                'reference' => $p->reference,
                'paid_at' => $p->paid_at?->toIso8601String(),
            ])->values()->all();
        }

        if ($sale->relationLoaded('items')) {
            $data['items'] = $sale->items->map(static function (SaleItem $item) use ($returnedBaseByProduct): array {
                $soldQty = Money::normalize((string) $item->quantity, 4);
                $conversionFactor = Money::compare($soldQty, '0.0000', 4) > 0
                    ? Money::div((string) $item->base_quantity, $soldQty, 4)
                    : '1.0000';
                $returnedBase = $returnedBaseByProduct[(int) $item->product_id] ?? '0.0000';
                $returnedUnits = Money::compare($conversionFactor, '0.0000', 4) > 0
                    ? Money::div($returnedBase, $conversionFactor, 4)
                    : $returnedBase;
                $remainingQty = Money::sub($soldQty, $returnedUnits, 4);
                if (Money::compare($remainingQty, '0.0000', 4) < 0) {
                    $remainingQty = '0.0000';
                }

                return [
                    'id' => $item->id,
                    'sale_id' => $item->sale_id,
                    'product_id' => $item->product_id,
                    'product_unit_id' => $item->product_unit_id,
                    'product_name_snapshot' => $item->product_name_snapshot,
                    'sku_snapshot' => $item->sku_snapshot,
                    'unit_name_snapshot' => $item->unit_name_snapshot,
                    'quantity' => (string) $item->quantity,
                    'base_quantity' => (string) $item->base_quantity,
                    'unit_price' => (string) $item->unit_price,
                    'unit_cost_snapshot' => (string) $item->unit_cost_snapshot,
                    'discount' => (string) $item->discount,
                    'tax' => (string) $item->tax,
                    'line_total' => (string) $item->line_total,
                    'returned_base_quantity' => $returnedBase,
                    'returnable_quantity' => $remainingQty,
                ];
            })->values()->all();
        }

        return $data;
    }
}
