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

        $query = Product::query()
            ->where('business_id', $business->id)
            ->with([
                'category.parent',
                'baseUnit',
                'productUnits.unit',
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
            $childIds = Category::query()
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
            ->through(fn (Product $product): array => $this->serializer->serialize($product));

        if ($this->wantsJsonResponse($request)) {
            return response()->json($paginated);
        }

        $categories = Category::query()
            ->where('business_id', $business->id)
            ->with('parent')
            ->withCount(['products', 'children'])
            ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->get()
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

        $units = Unit::query()
            ->where('business_id', $business->id)
            ->withCount(['baseProducts', 'productUnits'])
            ->orderBy('name')
            ->get()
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

        $totalProducts = Product::query()->where('business_id', $business->id)->count();
        $activeProducts = Product::query()->where('business_id', $business->id)->where('is_active', true)->count();
        $withPresentations = Product::query()
            ->where('business_id', $business->id)
            ->has('productUnits')
            ->count();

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

        $product = $this->upsertProductAction->execute(
            business: $business,
            branch: $branch,
            user: $user,
            data: $request->validated(),
            product: null,
            image: $request->file('image'),
            removeImage: false
        );

        $product->load(['stockBalances' => fn ($q) => $q->where('branch_id', $branch->id)]);

        if ($this->wantsJsonResponse($request)) {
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

        try {
            $updated = $this->upsertProductAction->execute(
                business: $business,
                branch: $branch,
                user: $user,
                data: $request->validated(),
                product: $product,
                image: $request->file('image'),
                removeImage: (bool) $request->boolean('remove_image')
            );
        } catch (AuthorizationException $e) {
            if ($this->wantsJsonResponse($request)) {
                return response()->json(['message' => $e->getMessage()], 403);
            }

            throw ValidationException::withMessages([
                'sale_price' => $e->getMessage(),
            ]);
        }

        $updated->load(['stockBalances' => fn ($q) => $q->where('branch_id', $branch->id)]);

        if ($this->wantsJsonResponse($request)) {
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
