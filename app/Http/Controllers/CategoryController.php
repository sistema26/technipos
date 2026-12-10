<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Http\Requests\Products\StoreCategoryRequest;
use App\Http\Requests\Products\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function __construct(
        private readonly BranchContextResolver $contextResolver,
    ) {}

    public function index(Request $request): JsonResponse|RedirectResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);

        if (! $this->wantsJsonResponse($request)) {
            return redirect('/products?tab=categories');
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
                    'name' => $cat->parent->name,
                    'slug' => $cat->parent->slug,
                ] : null,
            ])
            ->values();

        return response()->json([
            'data' => $categories,
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $slug = $this->uniqueSlug($business->id, (string) $validated['name']);

        $category = Category::query()->create([
            'business_id' => $business->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => trim((string) $validated['name']),
            'slug' => $slug,
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLogger::record(
            action: 'category.created',
            subject: $category,
            old: null,
            new: [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_id' => $category->parent_id,
                'is_active' => (bool) $category->is_active,
            ],
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Categoría creada correctamente.',
                'data' => $category->load('parent'),
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', "Categoría \"{$category->name}\" creada correctamente.");
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        abort_unless($category->business_id === $business->id, 404, 'Categoría no encontrada.');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $old = [
            'name' => $category->name,
            'slug' => $category->slug,
            'parent_id' => $category->parent_id,
            'description' => $category->description,
            'is_active' => (bool) $category->is_active,
        ];

        $newName = trim((string) $validated['name']);
        $slug = $newName !== $category->name
            ? $this->uniqueSlug($business->id, $newName, $category->id)
            : $category->slug;

        $category->fill([
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => $newName,
            'slug' => $slug,
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);
        $category->save();

        AuditLogger::record(
            action: 'category.updated',
            subject: $category,
            old: $old,
            new: [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_id' => $category->parent_id,
                'description' => $category->description,
                'is_active' => (bool) $category->is_active,
            ],
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Categoría actualizada correctamente.',
                'data' => $category->load('parent'),
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Categoría \"{$category->name}\" actualizada.");
    }

    public function destroy(Request $request, Category $category): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()?->can('products.edit'), 403, 'No tienes permiso para eliminar categorías.');

        $business = $this->contextResolver->resolveBusiness($request);
        abort_unless($category->business_id === $business->id, 404, 'Categoría no encontrada.');

        if ($category->children()->exists()) {
            $message = 'No puedes eliminar una categoría que tiene subcategorías asociadas.';
            if ($this->wantsJsonResponse($request)) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        if ($category->products()->exists()) {
            $message = 'No puedes eliminar una categoría con productos asignados. Reasigna los productos o desactívala.';
            if ($this->wantsJsonResponse($request)) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        /** @var User $user */
        $user = $request->user();
        $old = ['name' => $category->name, 'slug' => $category->slug];
        $category->delete();

        AuditLogger::record(
            action: 'category.deleted',
            subject: $category,
            old: $old,
            new: null,
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json(['message' => 'Categoría eliminada correctamente.']);
        }

        return redirect()
            ->back()
            ->with('success', "Categoría \"{$old['name']}\" eliminada.");
    }

    private function uniqueSlug(int $businessId, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'categoria';
        }

        $slug = $base;
        $counter = 2;

        while (
            Category::query()
                ->where('business_id', $businessId)
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function wantsJsonResponse(Request $request): bool
    {
        return $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));
    }
}
