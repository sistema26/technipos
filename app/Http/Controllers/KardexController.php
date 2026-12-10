<?php

namespace App\Http\Controllers;

use App\Domain\Kardex\Services\KardexQueryService;
use App\Domain\Reports\Services\ReportScopeResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KardexController extends Controller
{
    public function __construct(
        private readonly KardexQueryService $kardexService,
        private readonly ReportScopeResolver $scopeResolver,
    ) {}

    public function index(Request $request): Response
    {
        $scope = $this->scopeResolver->resolve($request);
        $filters = $this->extractFilters($request);
        $perPage = (int) $request->query('per_page', 25);

        $result = $this->kardexService->paginate(
            businessId: $scope['business']->id,
            branchId: $scope['branch_id'],
            filters: $filters,
            perPage: $perPage,
        );

        return Inertia::render('Kardex/Index', [
            'entries' => $result['entries'],
            'summary' => $result['summary'],
            'movementTypes' => $result['movement_types'],
            'products' => $this->kardexService->productOptions($scope['business']->id),
            'availableBranches' => $this->scopeResolver->activeBranches($scope['business']),
            'filters' => [
                'product_id' => $filters['product_id'] ?? '',
                'movement_type' => $filters['movement_type'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'search' => $filters['search'] ?? '',
                'branch_id' => $scope['branch_scope'],
            ],
        ]);
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $scope = $this->scopeResolver->resolve($request);
        $filters = $this->extractFilters($request);
        $perPage = (int) $request->query('per_page', 25);

        $result = $this->kardexService->paginate(
            businessId: $scope['business']->id,
            branchId: $scope['branch_id'],
            filters: $filters,
            perPage: $perPage,
        );

        return response()->json([
            'data' => $result['entries']->items(),
            'summary' => $result['summary'],
            'movement_types' => $result['movement_types'],
            'meta' => [
                'current_page' => $result['entries']->currentPage(),
                'last_page' => $result['entries']->lastPage(),
                'per_page' => $result['entries']->perPage(),
                'total' => $result['entries']->total(),
                'from' => $result['entries']->firstItem(),
                'to' => $result['entries']->lastItem(),
                'immutable' => true,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'product_id' => $request->query('product_id') ? (string) $request->query('product_id') : null,
            'movement_type' => $request->query('movement_type') ? (string) $request->query('movement_type') : null,
            'from' => $request->query('from') ? (string) $request->query('from') : null,
            'to' => $request->query('to') ? (string) $request->query('to') : null,
            'search' => $request->query('search') ? trim((string) $request->query('search')) : null,
        ];
    }
}
