<?php

namespace App\Http\Controllers;

use App\Domain\Purchases\Services\TenantContextResolver;
use App\Domain\Suppliers\Actions\CreateSupplierAction;
use App\Domain\Suppliers\Actions\DeleteSupplierAction;
use App\Domain\Suppliers\Actions\UpdateSupplierAction;
use App\Domain\Suppliers\Services\SupplierQueryService;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function __construct(
        private readonly TenantContextResolver $contextResolver,
        private readonly SupplierQueryService $queryService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if ($user === null || (! $user->can('suppliers.manage') && ! $user->can('purchases.view'))) {
            abort(403, 'No tienes permiso para ver proveedores.');
        }

        $businessId = $this->contextResolver->resolveBusinessId($request);

        $filters = [
            'search' => $request->string('search')->trim()->value() ?: null,
            'status' => $request->string('status', 'all')->value() ?: 'all',
            'per_page' => $request->integer('per_page', 15),
        ];

        $suppliers = $this->queryService->paginate($businessId, $filters);
        $summary = $this->queryService->summary($businessId);

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'data' => $suppliers->items(),
                'meta' => [
                    'current_page' => $suppliers->currentPage(),
                    'last_page' => $suppliers->lastPage(),
                    'per_page' => $suppliers->perPage(),
                    'total' => $suppliers->total(),
                    'from' => $suppliers->firstItem(),
                    'to' => $suppliers->lastItem(),
                ],
                'summary' => $summary,
            ]);
        }

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? 'all',
            ],
            'summary' => $summary,
            'canManage' => $user->can('suppliers.manage'),
        ]);
    }

    public function show(Request $request, Supplier $supplier): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if ($user === null || (! $user->can('suppliers.manage') && ! $user->can('purchases.view'))) {
            abort(403, 'No tienes permiso para ver proveedores.');
        }

        $businessId = $this->contextResolver->resolveBusinessId($request);
        if ((int) $supplier->business_id !== $businessId) {
            abort(404);
        }

        $supplier->loadCount([
            'purchases',
            'purchases as received_purchases_count' => fn (Builder $q) => $q->where('status', Purchase::STATUS_RECEIVED),
            'purchases as pending_purchases_count' => fn (Builder $q) => $q->where('status', Purchase::STATUS_PENDING),
        ]);
        $supplier->loadSum([
            'purchases as received_purchases_total' => fn (Builder $q) => $q->where('status', Purchase::STATUS_RECEIVED),
        ], 'total');
        $supplier->loadSum('purchases as total_purchases_amount', 'total');

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'data' => $this->queryService->formatSupplier($supplier),
            ]);
        }

        return redirect()->route('suppliers.index', ['search' => $supplier->name]);
    }

    public function store(
        StoreSupplierRequest $request,
        CreateSupplierAction $action,
    ): JsonResponse|RedirectResponse {
        $businessId = $this->contextResolver->resolveBusinessId($request);
        $supplier = $action->execute($businessId, $request->validated(), $request->user());

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'message' => 'Proveedor registrado correctamente.',
                'data' => $this->queryService->formatSupplier($supplier),
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', "Proveedor \"{$supplier->name}\" registrado correctamente.");
    }

    public function update(
        UpdateSupplierRequest $request,
        Supplier $supplier,
        UpdateSupplierAction $action,
    ): JsonResponse|RedirectResponse {
        $businessId = $this->contextResolver->resolveBusinessId($request);
        if ((int) $supplier->business_id !== $businessId) {
            abort(404);
        }

        $updated = $action->execute($supplier, $businessId, $request->validated(), $request->user());

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'message' => 'Proveedor actualizado correctamente.',
                'data' => $this->queryService->formatSupplier($updated),
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Proveedor \"{$updated->name}\" actualizado correctamente.");
    }

    public function destroy(
        Request $request,
        Supplier $supplier,
        DeleteSupplierAction $action,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        if ($user === null || ! $user->can('suppliers.manage')) {
            abort(403, 'No tienes permiso para eliminar proveedores.');
        }

        $businessId = $this->contextResolver->resolveBusinessId($request);
        if ((int) $supplier->business_id !== $businessId) {
            abort(404);
        }

        $name = $supplier->name;
        $action->execute($supplier, $businessId, $user);

        if ($this->contextResolver->isApiRequest($request)) {
            return response()->json([
                'message' => 'Proveedor eliminado correctamente.',
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Proveedor \"{$name}\" eliminado correctamente.");
    }
}
