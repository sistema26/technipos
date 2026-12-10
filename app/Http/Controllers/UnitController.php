<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Http\Requests\Products\StoreUnitRequest;
use App\Http\Requests\Products\UpdateUnitRequest;
use App\Models\Unit;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function __construct(
        private readonly BranchContextResolver $contextResolver,
    ) {}

    public function index(Request $request): JsonResponse|RedirectResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);

        if (! $this->wantsJsonResponse($request)) {
            return redirect('/products?tab=units');
        }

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
            ->values();

        return response()->json([
            'data' => $units,
        ]);
    }

    public function store(StoreUnitRequest $request): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $unit = Unit::query()->create([
            'business_id' => $business->id,
            'name' => trim((string) $validated['name']),
            'abbreviation' => strtoupper(trim((string) $validated['abbreviation'])),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLogger::record(
            action: 'unit.created',
            subject: $unit,
            old: null,
            new: [
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'is_active' => (bool) $unit->is_active,
            ],
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Unidad de medida creada correctamente.',
                'data' => $unit,
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', "Unidad \"{$unit->name}\" ({$unit->abbreviation}) creada correctamente.");
    }

    public function update(UpdateUnitRequest $request, Unit $unit): RedirectResponse|JsonResponse
    {
        $business = $this->contextResolver->resolveBusiness($request);
        abort_unless($unit->business_id === $business->id, 404, 'Unidad de medida no encontrada.');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $old = [
            'name' => $unit->name,
            'abbreviation' => $unit->abbreviation,
            'is_active' => (bool) $unit->is_active,
        ];

        $unit->fill([
            'name' => trim((string) $validated['name']),
            'abbreviation' => strtoupper(trim((string) $validated['abbreviation'])),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);
        $unit->save();

        AuditLogger::record(
            action: 'unit.updated',
            subject: $unit,
            old: $old,
            new: [
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'is_active' => (bool) $unit->is_active,
            ],
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json([
                'message' => 'Unidad de medida actualizada correctamente.',
                'data' => $unit,
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Unidad \"{$unit->name}\" actualizada.");
    }

    public function destroy(Request $request, Unit $unit): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()?->can('products.edit'), 403, 'No tienes permiso para eliminar unidades de medida.');

        $business = $this->contextResolver->resolveBusiness($request);
        abort_unless($unit->business_id === $business->id, 404, 'Unidad de medida no encontrada.');

        if ($unit->baseProducts()->exists() || $unit->productUnits()->exists()) {
            $message = 'No puedes eliminar esta unidad porque está siendo utilizada por uno o más productos.';
            if ($this->wantsJsonResponse($request)) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        /** @var User $user */
        $user = $request->user();
        $old = ['name' => $unit->name, 'abbreviation' => $unit->abbreviation];
        $unit->delete();

        AuditLogger::record(
            action: 'unit.deleted',
            subject: $unit,
            old: $old,
            new: null,
            user: $user
        );

        if ($this->wantsJsonResponse($request)) {
            return response()->json(['message' => 'Unidad eliminada correctamente.']);
        }

        return redirect()
            ->back()
            ->with('success', "Unidad \"{$old['name']}\" eliminada.");
    }

    private function wantsJsonResponse(Request $request): bool
    {
        return $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));
    }
}
