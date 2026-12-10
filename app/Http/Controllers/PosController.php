<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Actions\CashSessionAction;
use App\Domain\Sales\Services\SalesContextResolver;
use App\Models\Branch;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PosController extends Controller
{
    public function __construct(
        private readonly SalesContextResolver $contextResolver,
        private readonly CashSessionAction $cashSessionAction,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $context = $this->contextResolver->resolve($request);
        $business = $context['business'];
        $branch = $context['branch'];

        $categories = Category::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'business_id', 'parent_id', 'name', 'slug', 'description', 'is_active']);

        $products = $this->queryPosProducts(
            $business,
            $branch,
            null,
            null,
            false,
            $categories->keyBy('id'),
        );

        $openCashSession = CashSession::query()
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->where('status', CashSession::STATUS_OPEN)
            ->orderByDesc('opened_at')
            ->first();

        $sessionMovements = collect();
        $cashSummary = null;
        if ($openCashSession instanceof CashSession) {
            $sessionMovements = CashMovement::query()
                ->where('cash_session_id', $openCashSession->id)
                ->orderByDesc('created_at')
                ->get();

            $cashSummary = $this->cashSessionAction->calculateSummary($openCashSession, $sessionMovements);
        }

        $recentSaleModels = Sale::query()
            ->with(['items', 'payments'])
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->orderByDesc('sale_date')
            ->limit(5)
            ->get();

        // Batch-load all users referenced by cash session, its recent movements, and recent sales in 1 query
        $topMovements = $sessionMovements->take(20)->values();
        $userIds = [];
        if ($openCashSession instanceof CashSession && $openCashSession->user_id !== null) {
            $userIds[(int) $openCashSession->user_id] = true;
        }
        foreach ($topMovements as $movement) {
            if ($movement->user_id !== null) {
                $userIds[(int) $movement->user_id] = true;
            }
        }
        foreach ($recentSaleModels as $sale) {
            if ($sale->user_id !== null) {
                $userIds[(int) $sale->user_id] = true;
            }
        }

        $usersById = $userIds !== []
            ? User::query()->whereIn('id', array_keys($userIds))->get(['id', 'name', 'email'])->keyBy('id')
            : collect();

        if ($openCashSession instanceof CashSession) {
            $openCashSession->setRelation('user', $usersById->get($openCashSession->user_id));
            $openCashSession->setRelation('branch', $branch);
            foreach ($topMovements as $movement) {
                $movement->setRelation('user', $usersById->get($movement->user_id));
            }
            $openCashSession->setRelation('movements', $topMovements);
        }

        $recentSales = $recentSaleModels
            ->map(function (Sale $sale) use ($usersById, $branch): array {
                $sale->setRelation('user', $usersById->get($sale->user_id));
                $sale->setRelation('branch', $branch);

                return $this->formatSaleSummary($sale);
            })
            ->values();

        return Inertia::render('Sales/Pos', [
            'products' => $products,
            'categories' => $categories,
            'cashSession' => $openCashSession,
            'cashSummary' => $cashSummary,
            'recentSales' => $recentSales,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $context = $this->contextResolver->resolve($request, $requestedBranchId);

        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $inStockOnly = $request->boolean('in_stock_only', false);

        $products = $this->queryPosProducts(
            $context['business'],
            $context['branch'],
            $search !== '' ? $search : null,
            $categoryId,
            $inStockOnly,
        );

        return response()->json([
            'data' => $products,
            'meta' => [
                'branch_id' => $context['branch']->id,
                'total' => count($products),
            ],
        ]);
    }

    /**
     * @param  Collection<int, Category>|null  $preloadedCategories
     * @return list<array<string, mixed>>
     */
    private function queryPosProducts(
        Business $business,
        Branch $branch,
        ?string $search = null,
        ?int $categoryId = null,
        bool $inStockOnly = false,
        ?Collection $preloadedCategories = null,
    ): array {
        $eagerLoads = [
            'productUnits' => fn ($q) => $q->where('is_sellable', true)->orderBy('conversion_factor'),
        ];

        if ($preloadedCategories === null) {
            $eagerLoads[] = 'category:id,name,slug,parent_id';
        }

        $query = Product::query()
            ->with($eagerLoads)
            ->where('business_id', $business->id)
            ->where('is_active', true);

        if ($categoryId !== null) {
            $childCategoryIds = Category::query()
                ->where('business_id', $business->id)
                ->where('parent_id', $categoryId)
                ->pluck('id')
                ->all();

            $categoryIds = array_merge([$categoryId], $childCategoryIds);
            $query->whereIn('category_id', $categoryIds);
        }

        if ($search !== null) {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like, $search): void {
                $q->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', '=', $search)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhereHas('productUnits', function (Builder $unitQuery) use ($search, $like): void {
                        $unitQuery->where('is_sellable', true)
                            ->where(function (Builder $u) use ($search, $like): void {
                                $u->where('barcode', '=', $search)
                                    ->orWhere('barcode', 'like', $like);
                            });
                    });
            });
        }

        $products = $query->orderBy('name')->get();
        if ($products->isEmpty()) {
            return [];
        }

        $productIds = $products->pluck('id')->all();

        // Single query for all business units covers both base_unit and product_units.unit
        $unitsById = Unit::query()
            ->where('business_id', $business->id)
            ->get(['id', 'name', 'abbreviation'])
            ->keyBy('id');

        $balances = StockBalance::query()
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('product_id');

        $result = [];
        foreach ($products as $product) {
            /** @var StockBalance|null $balance */
            $balance = $balances->get($product->id);
            $currentStock = $balance instanceof StockBalance
                ? Money::normalize((string) $balance->quantity, 4)
                : '0.0000';

            if ($inStockOnly && Money::compare($currentStock, '0.0000', 4) <= 0) {
                continue;
            }

            $averageCost = ($balance instanceof StockBalance && Money::compare((string) $balance->average_cost, '0.0000', 4) > 0)
                ? Money::normalize((string) $balance->average_cost, 4)
                : Money::normalize((string) $product->purchase_cost, 4);

            /** @var Category|null $categoryModel */
            $categoryModel = $preloadedCategories !== null
                ? ($product->category_id !== null ? $preloadedCategories->get($product->category_id) : null)
                : $product->category;

            /** @var Unit|null $baseUnitModel */
            $baseUnitModel = $product->base_unit_id !== null ? $unitsById->get($product->base_unit_id) : null;

            $result[] = [
                'id' => $product->id,
                'business_id' => $product->business_id,
                'category_id' => $product->category_id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name' => $product->name,
                'description' => $product->description,
                'purchase_cost' => (string) $product->purchase_cost,
                'sale_price' => (string) $product->sale_price,
                'minimum_stock' => (string) $product->minimum_stock,
                'base_unit_id' => $product->base_unit_id,
                'image_path' => $product->image_path,
                'is_active' => $product->is_active,
                'category' => $categoryModel ? [
                    'id' => $categoryModel->id,
                    'name' => $categoryModel->name,
                    'slug' => $categoryModel->slug,
                    'parent_id' => $categoryModel->parent_id,
                ] : null,
                'base_unit' => $baseUnitModel ? [
                    'id' => $baseUnitModel->id,
                    'name' => $baseUnitModel->name,
                    'abbreviation' => $baseUnitModel->abbreviation,
                ] : null,
                'product_units' => $product->productUnits->map(static function (ProductUnit $pu) use ($unitsById): array {
                    /** @var Unit|null $unitModel */
                    $unitModel = $pu->unit_id !== null ? $unitsById->get($pu->unit_id) : null;

                    return [
                        'id' => $pu->id,
                        'product_id' => $pu->product_id,
                        'unit_id' => $pu->unit_id,
                        'conversion_factor' => (string) $pu->conversion_factor,
                        'barcode' => $pu->barcode,
                        'sale_price' => $pu->sale_price !== null ? (string) $pu->sale_price : null,
                        'is_sellable' => $pu->is_sellable,
                        'is_purchasable' => $pu->is_purchasable,
                        'unit' => $unitModel ? [
                            'id' => $unitModel->id,
                            'name' => $unitModel->name,
                            'abbreviation' => $unitModel->abbreviation,
                        ] : null,
                    ];
                })->values()->all(),
                'stock_balance' => $balance instanceof StockBalance ? [
                    'id' => $balance->id,
                    'business_id' => $balance->business_id,
                    'branch_id' => $balance->branch_id,
                    'product_id' => $balance->product_id,
                    'quantity' => $currentStock,
                    'reserved_quantity' => (string) $balance->reserved_quantity,
                    'average_cost' => $averageCost,
                ] : null,
                'current_stock' => $currentStock,
                'average_cost' => $averageCost,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSaleSummary(Sale $sale): array
    {
        return [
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
            'items' => $sale->items->toArray(),
            'payments' => $sale->payments->toArray(),
            'user' => $sale->user ? [
                'id' => $sale->user->id,
                'name' => $sale->user->name,
                'email' => $sale->user->email,
            ] : null,
            'branch' => $sale->branch ? [
                'id' => $sale->branch->id,
                'name' => $sale->branch->name,
                'code' => $sale->branch->code,
                'address' => $sale->branch->address,
                'phone' => $sale->branch->phone,
            ] : null,
        ];
    }
}
