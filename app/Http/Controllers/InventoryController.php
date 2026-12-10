<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\Actions\AdjustStockAction;
use App\Domain\Inventory\Exceptions\InsufficientStockException;
use App\Domain\Inventory\Services\BranchContextResolver;
use App\Domain\Products\Services\ProductImageService;
use App\Http\Requests\Inventory\AdjustStockRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InventoryController extends Controller
{
    public function __construct(
        private readonly BranchContextResolver $contextResolver,
        private readonly AdjustStockAction $adjustStockAction,
        private readonly ProductImageService $imageService,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $branch = $this->contextResolver->resolveBranch($request, $business, $requestedBranchId);

        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $stockStatus = (string) $request->input('stock_status', 'all');
        $activeStatus = (string) $request->input('active_status', 'active');
        $perPage = max(5, min(100, (int) $request->input('per_page', 15)));

        // Compute branch KPI stats with pure bcmath (ZERO floats)
        $statRows = Product::query()
            ->where('products.business_id', $business->id)
            ->leftJoin('stock_balances', function ($join) use ($business, $branch): void {
                $join->on('stock_balances.product_id', '=', 'products.id')
                    ->where('stock_balances.business_id', '=', $business->id)
                    ->where('stock_balances.branch_id', '=', $branch->id);
            })
            ->select([
                'products.id',
                'products.is_active',
                'products.minimum_stock',
                'products.purchase_cost',
                'stock_balances.quantity as sb_quantity',
                'stock_balances.average_cost as sb_average_cost',
            ])
            ->get();

        $totalSkus = 0;
        $activeSkus = 0;
        $lowStockCount = 0;
        $outOfStockCount = 0;
        $inventoryValue = '0.00';

        foreach ($statRows as $row) {
            $totalSkus++;
            $isActive = (bool) $row->is_active;
            $qty = Money::normalize((string) ($row->sb_quantity ?? '0'), Money::QUANTITY_SCALE);
            $avgCost = ($row->sb_average_cost !== null && Money::compare((string) $row->sb_average_cost, '0', 4) > 0)
                ? Money::normalize((string) $row->sb_average_cost, Money::QUANTITY_SCALE)
                : Money::normalize((string) ($row->purchase_cost ?? '0'), Money::QUANTITY_SCALE);
            $minStock = Money::normalize((string) ($row->minimum_stock ?? '0'), Money::QUANTITY_SCALE);

            if (Money::compare($qty, '0', Money::QUANTITY_SCALE) > 0) {
                $lineValue = Money::mul($qty, $avgCost, Money::MONEY_SCALE);
                $inventoryValue = Money::add($inventoryValue, $lineValue, Money::MONEY_SCALE);
            }

            if ($isActive) {
                $activeSkus++;
                if (Money::compare($qty, '0', Money::QUANTITY_SCALE) <= 0) {
                    $outOfStockCount++;
                } elseif (
                    Money::compare($minStock, '0', Money::QUANTITY_SCALE) > 0
                    && Money::compare($qty, $minStock, Money::QUANTITY_SCALE) <= 0
                ) {
                    $lowStockCount++;
                }
            }
        }

        // Main filtered inventory listing
        $query = Product::query()
            ->where('products.business_id', $business->id)
            ->leftJoin('stock_balances', function ($join) use ($business, $branch): void {
                $join->on('stock_balances.product_id', '=', 'products.id')
                    ->where('stock_balances.business_id', '=', $business->id)
                    ->where('stock_balances.branch_id', '=', $branch->id);
            })
            ->with(['category.parent', 'baseUnit'])
            ->select([
                'products.*',
                'stock_balances.id as sb_id',
                'stock_balances.quantity as sb_quantity',
                'stock_balances.reserved_quantity as sb_reserved_quantity',
                'stock_balances.average_cost as sb_average_cost',
                'stock_balances.updated_at as sb_updated_at',
            ]);

        if ($search !== '') {
            $needle = '%'.mb_strtolower($search).'%';
            $query->where(function ($sub) use ($needle): void {
                $sub->whereRaw('LOWER(products.name) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(products.sku) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(products.barcode, \'\')) LIKE ?', [$needle]);
            });
        }

        if ($categoryId !== null) {
            $childIds = Category::query()
                ->where('business_id', $business->id)
                ->where('parent_id', $categoryId)
                ->pluck('id')
                ->all();
            $query->whereIn('products.category_id', array_merge([$categoryId], $childIds));
        }

        if ($activeStatus === 'active') {
            $query->where('products.is_active', true);
        } elseif ($activeStatus === 'inactive') {
            $query->where('products.is_active', false);
        }

        if ($stockStatus === 'out') {
            $query->whereRaw('COALESCE(stock_balances.quantity, 0) <= 0');
        } elseif ($stockStatus === 'low') {
            $query->whereRaw('COALESCE(stock_balances.quantity, 0) > 0')
                ->whereRaw('products.minimum_stock > 0')
                ->whereRaw('COALESCE(stock_balances.quantity, 0) <= products.minimum_stock');
        } elseif ($stockStatus === 'ok') {
            $query->whereRaw('COALESCE(stock_balances.quantity, 0) > products.minimum_stock');
        }

        $items = $query
            ->orderByRaw('CASE WHEN COALESCE(stock_balances.quantity, 0) <= 0 THEN 0 WHEN products.minimum_stock > 0 AND COALESCE(stock_balances.quantity, 0) <= products.minimum_stock THEN 1 ELSE 2 END')
            ->orderBy('products.name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Product $product) use ($branch): array {
                $qty = Money::normalize((string) ($product->getAttribute('sb_quantity') ?? '0'), Money::QUANTITY_SCALE);
                $reserved = Money::normalize((string) ($product->getAttribute('sb_reserved_quantity') ?? '0'), Money::QUANTITY_SCALE);
                $available = Money::sub($qty, $reserved, Money::QUANTITY_SCALE);
                $rawAvg = $product->getAttribute('sb_average_cost');
                $avgCost = ($rawAvg !== null && Money::compare((string) $rawAvg, '0', Money::QUANTITY_SCALE) > 0)
                    ? Money::normalize((string) $rawAvg, Money::QUANTITY_SCALE)
                    : Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE);
                $minStock = Money::normalize((string) $product->minimum_stock, Money::QUANTITY_SCALE);
                $stockValue = Money::compare($qty, '0', Money::QUANTITY_SCALE) > 0
                    ? Money::mul($qty, $avgCost, Money::MONEY_SCALE)
                    : '0.00';

                $status = 'ok';
                if (Money::compare($qty, '0', Money::QUANTITY_SCALE) <= 0) {
                    $status = 'out';
                } elseif (
                    Money::compare($minStock, '0', Money::QUANTITY_SCALE) > 0
                    && Money::compare($qty, $minStock, Money::QUANTITY_SCALE) <= 0
                ) {
                    $status = 'low';
                }

                return [
                    'balance_id' => $product->getAttribute('sb_id') !== null ? (int) $product->getAttribute('sb_id') : null,
                    'branch_id' => $branch->id,
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'name' => $product->name,
                    'image_url' => $this->imageService->resolveUrl($product->image_path),
                    'is_active' => (bool) $product->is_active,
                    'category_name' => $product->category?->parent
                        ? "{$product->category->parent->name} / {$product->category->name}"
                        : $product->category?->name,
                    'unit_abbreviation' => $product->baseUnit?->abbreviation ?? 'UND',
                    'unit_name' => $product->baseUnit?->name ?? 'Unidad',
                    'quantity' => $qty,
                    'reserved_quantity' => $reserved,
                    'available_quantity' => $available,
                    'minimum_stock' => $minStock,
                    'average_cost' => $avgCost,
                    'purchase_cost' => Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE),
                    'sale_price' => Money::normalize((string) $product->sale_price, Money::MONEY_SCALE),
                    'stock_value' => $stockValue,
                    'stock_status' => $status,
                    'updated_at' => $product->getAttribute('sb_updated_at'),
                ];
            });

        $stats = [
            'total_skus' => $totalSkus,
            'active_skus' => $activeSkus,
            'inventory_value' => $inventoryValue,
            'low_stock_count' => $lowStockCount,
            'out_of_stock_count' => $outOfStockCount,
        ];

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'branch' => [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                ],
                'stats' => $stats,
                'items' => $items,
            ]);
        }

        $categories = Category::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->with('parent')
            ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->get()
            ->map(static fn (Category $cat): array => [
                'id' => $cat->id,
                'parent_id' => $cat->parent_id,
                'name' => $cat->name,
                'parent_name' => $cat->parent?->name,
            ])
            ->values()
            ->all();

        return Inertia::render('Inventory/Index', [
            'items' => $items,
            'stats' => $stats,
            'categories' => $categories,
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId ? (string) $categoryId : '',
                'stock_status' => $stockStatus,
                'active_status' => $activeStatus,
            ],
        ]);
    }

    public function adjust(AdjustStockRequest $request): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        $validated = $request->validated();

        $branch = $this->contextResolver->resolveBranch(
            $request,
            $business,
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );

        /** @var Product $product */
        $product = Product::query()
            ->where('business_id', $business->id)
            ->findOrFail((int) $validated['product_id']);

        /** @var User $user */
        $user = $request->user();

        try {
            $result = $this->adjustStockAction->execute(
                business: $business,
                branch: $branch,
                product: $product,
                user: $user,
                movementType: (string) $validated['movement_type'],
                quantity: (string) $validated['quantity'],
                unitCost: $validated['unit_cost'] !== null ? (string) $validated['unit_cost'] : null,
                notes: (string) $validated['notes']
            );
        } catch (InsufficientStockException $e) {
            if ($this->wantsJsonResponse($request)) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'quantity' => [$e->getMessage()],
                    ],
                    'details' => $e->toArray(),
                ], 422);
            }

            throw ValidationException::withMessages([
                'quantity' => $e->getMessage(),
            ]);
        }

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => "Ajuste {$result['document_reference']} registrado correctamente.",
                'data' => [
                    'document_reference' => $result['document_reference'],
                    'balance' => $result['balance'],
                    'movement' => $result['movement'],
                    'kardex' => $result['kardex'],
                ],
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', "Ajuste {$result['document_reference']} registrado para \"{$product->name}\".");
    }

    private function wantsJsonResponse(Request $request): bool
    {
        return $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));
    }
}
