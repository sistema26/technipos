<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Domain\Products\Actions\UpsertProductAction;
use App\Domain\Products\Services\ProductImageService;
use App\Domain\Products\Services\ProductSerializer;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductController extends Controller
{
    public function __construct(
        private readonly BranchContextResolver $contextResolver,
        private readonly UpsertProductAction $upsertProductAction,
        private readonly ProductSerializer $serializer,
        private readonly ProductImageService $imageService,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $branch = $this->contextResolver->resolveBranch($request, $business, $requestedBranchId);

        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $status = (string) $request->input('status', 'all');
        $perPage = max(5, min(100, (int) $request->input('per_page', 15)));
        $wantsJson = $this->wantsJsonResponse($request);

        $categoriesCollection = null;
        $categoriesById = null;
        $unitsCollection = null;
        $unitsById = null;

        if (! $wantsJson) {
            // Load full business categories & units ONCE and reuse them both for filter dropdowns and product serialization
            $categoriesCollection = Category::query()
                ->where('business_id', $business->id)
                ->withCount(['products', 'children'])
                ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
                ->orderBy('name')
                ->get();

            $categoriesById = $categoriesCollection->keyBy('id');
            foreach ($categoriesCollection as $cat) {
                $cat->setRelation('parent', $cat->parent_id !== null ? $categoriesById->get($cat->parent_id) : null);
            }

            $unitsCollection = Unit::query()
                ->where('business_id', $business->id)
                ->withCount(['baseProducts', 'productUnits'])
                ->orderBy('name')
                ->get();

            $unitsById = $unitsCollection->keyBy('id');
        }

        $query = Product::query()
            ->where('business_id', $business->id)
            ->with($wantsJson
                ? [
                    'category.parent',
                    'baseUnit',
                    'productUnits.unit',
                    'stockBalances' => fn ($q) => $q->where('branch_id', $branch->id),
                ]
                : [
                    'productUnits',
                    'stockBalances' => fn ($q) => $q->where('branch_id', $branch->id),
                ]);

        if ($search !== '') {
            $needle = '%'.mb_strtolower($search).'%';
            $query->where(function ($sub) use ($needle): void {
                $sub->whereRaw('LOWER(name) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(sku) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', [$needle])
                    ->orWhereHas('productUnits', function ($pu) use ($needle): void {
                        $pu->whereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', [$needle]);
                    });
            });
        }

        if ($categoryId !== null) {
            $childIds = $categoriesCollection !== null
                ? $categoriesCollection
                    ->where('parent_id', $categoryId)
                    ->pluck('id')
                    ->all()
                : Category::query()
                    ->where('business_id', $business->id)
                    ->where('parent_id', $categoryId)
                    ->pluck('id')
                    ->all();
            $query->whereIn('category_id', array_merge([$categoryId], $childIds));
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $paginated = $query
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Product $product) use ($categoriesById, $unitsById): array {
                if ($categoriesById !== null) {
                    $product->setRelation('category', $product->category_id !== null ? $categoriesById->get($product->category_id) : null);
                }
                if ($unitsById !== null) {
                    $product->setRelation('baseUnit', $product->base_unit_id !== null ? $unitsById->get($product->base_unit_id) : null);
                    foreach ($product->productUnits as $pu) {
                        $pu->setRelation('unit', $pu->unit_id !== null ? $unitsById->get($pu->unit_id) : null);
                    }
                }

                return $this->serializer->serialize($product);
            });

        if ($wantsJson) {
            return response()->json($paginated);
        }

        $categories = $categoriesCollection
            ->map(static fn (Category $cat): array => [
                'id' => $cat->id,
                'business_id' => $cat->business_id,
                'parent_id' => $cat->parent_id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'description' => $cat->description,
                'is_active' => (bool) $cat->is_active,
                'products_count' => (int) ($cat->products_count ?? 0),
                'children_count' => (int) ($cat->children_count ?? 0),
                'parent' => $cat->parent ? [
                    'id' => $cat->parent->id,
                    'business_id' => $cat->parent->business_id,
                    'parent_id' => $cat->parent->parent_id,
                    'name' => $cat->parent->name,
                    'slug' => $cat->parent->slug,
                    'description' => $cat->parent->description,
                    'is_active' => (bool) $cat->parent->is_active,
                ] : null,
            ])
            ->values()
            ->all();

        $units = $unitsCollection
            ->map(static fn (Unit $unit): array => [
                'id' => $unit->id,
                'business_id' => $unit->business_id,
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'is_active' => (bool) $unit->is_active,
                'base_products_count' => (int) ($unit->base_products_count ?? 0),
                'product_units_count' => (int) ($unit->product_units_count ?? 0),
            ])
            ->values()
            ->all();

        // Single aggregate query replaces 3 separate COUNT(*) round-trips
        $summaryRow = DB::table('products')
            ->where('business_id', $business->id)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) as active_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN EXISTS (SELECT 1 FROM product_units WHERE product_units.product_id = products.id) THEN 1 ELSE 0 END), 0) as with_presentations_count')
            ->first();

        $totalProducts = (int) ($summaryRow->total_count ?? 0);
        $activeProducts = (int) ($summaryRow->active_count ?? 0);
        $withPresentations = (int) ($summaryRow->with_presentations_count ?? 0);

        return Inertia::render('Products/Index', [
            'products' => $paginated,
            'categories' => $categories,
            'units' => $units,
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId ? (string) $categoryId : '',
                'status' => $status,
            ],
            'summary' => [
                'total' => $totalProducts,
                'active' => $activeProducts,
                'inactive' => $totalProducts - $activeProducts,
                'with_presentations' => $withPresentations,
            ],
        ]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        $this->ensureTenantOwnership($product, $business->id);

        $branch = $this->contextResolver->resolveBranch($request, $business);
        $product->load([
            'category.parent',
            'baseUnit',
            'productUnits.unit',
            'stockBalances' => fn ($q) => $q->where('branch_id', $branch->id),
        ]);

        return response()->json([
            'data' => $this->serializer->serialize($product),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        $branch = $this->contextResolver->resolveBranch($request, $business);
        /** @var User $user */
        $user = $request->user();
        $wantsJson = $this->wantsJsonResponse($request);

        $product = $this->upsertProductAction->execute(
            business: $business,
            branch: $branch,
            user: $user,
            data: $request->validated(),
            product: null,
            image: $request->file('image'),
            removeImage: false,
            loadRelations: $wantsJson
        );

        if ($wantsJson) {
            $product->load(['stockBalances' => fn ($q) => $q->where('branch_id', $branch->id)]);

            return response()->json([
                'message' => 'Producto creado correctamente.',
                'data' => $this->serializer->serialize($product),
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', "Producto \"{$product->name}\" ({$product->sku}) creado correctamente.");
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        $this->ensureTenantOwnership($product, $business->id);

        $branch = $this->contextResolver->resolveBranch($request, $business);
        /** @var User $user */
        $user = $request->user();
        $wantsJson = $this->wantsJsonResponse($request);

        try {
            $updated = $this->upsertProductAction->execute(
                business: $business,
                branch: $branch,
                user: $user,
                data: $request->validated(),
                product: $product,
                image: $request->file('image'),
                removeImage: (bool) $request->boolean('remove_image'),
                loadRelations: $wantsJson
            );
        } catch (AuthorizationException $e) {
            if ($wantsJson) {
                return response()->json(['message' => $e->getMessage()], 403);
            }

            throw ValidationException::withMessages([
                'sale_price' => $e->getMessage(),
            ]);
        }

        if ($wantsJson) {
            $updated->load(['stockBalances' => fn ($q) => $q->where('branch_id', $branch->id)]);

            return response()->json([
                'message' => 'Producto actualizado correctamente.',
                'data' => $this->serializer->serialize($updated),
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Producto \"{$updated->name}\" actualizado correctamente.");
    }

    public function toggleStatus(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()?->can('products.edit'), 403, 'No tienes permiso para cambiar el estado de productos.');

        $business = $this->contextResolver->resolveBusiness($request);
        $this->ensureTenantOwnership($product, $business->id);

        /** @var User $user */
        $user = $request->user();
        $oldActive = (bool) $product->is_active;
        $product->is_active = ! $oldActive;
        $product->save();

        AuditLogger::record(
            action: 'product.status_toggled',
            subject: $product,
            old: ['is_active' => $oldActive],
            new: ['is_active' => (bool) $product->is_active],
            user: $user
        );

        $label = $product->is_active ? 'activado' : 'desactivado';

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => "Producto {$label} correctamente.",
                'data' => $this->serializer->serialize($product->load(['category.parent', 'baseUnit', 'productUnits.unit'])),
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Producto \"{$product->name}\" {$label}.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()?->can('products.edit'), 403, 'No tienes permiso para eliminar productos.');

        $business = $this->contextResolver->resolveBusiness($request);
        $this->ensureTenantOwnership($product, $business->id);

        $hasHistory = $product->stockMovements()->exists()
            || $product->kardexEntries()->exists()
            || $product->saleItems()->exists()
            || $product->purchaseItems()->exists();

        if ($hasHistory) {
            $message = 'Este producto tiene historial comercial o de kardex y no puede eliminarse. Desactívalo en su lugar.';
            if ($this->wantsJsonResponse($request)) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        /** @var User $user */
        $user = $request->user();
        $snapshot = [
            'sku' => $product->sku,
            'name' => $product->name,
        ];
        $imagePath = $product->image_path;

        $product->delete();
        $this->imageService->delete($imagePath);

        AuditLogger::record(
            action: 'product.deleted',
            subject: $product,
            old: $snapshot,
            new: null,
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json(['message' => 'Producto eliminado correctamente.']);
        }

        return redirect()
            ->back()
            ->with('success', "Producto \"{$snapshot['name']}\" eliminado.");
    }

    private function ensureTenantOwnership(Product $product, int $businessId): void
    {
        abort_unless($product->business_id === $businessId, 404, 'Producto no encontrado.');
    }

    private function wantsJsonResponse(Request $request): bool
    {
        return $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));
    }
}
