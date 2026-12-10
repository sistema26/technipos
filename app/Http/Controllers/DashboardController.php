<?php

namespace App\Http\Controllers;

use App\Domain\Reports\Services\DashboardMetricsService;
use App\Domain\Reports\Services\ReportScopeResolver;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardMetricsService $metricsService,
        private readonly ReportScopeResolver $scopeResolver,
    ) {}

    public function index(Request $request): Response
    {
        $payload = $this->buildPayload($request);

        return Inertia::render('Dashboard/Index', $payload);
    }

    public function apiIndex(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->buildPayload($request),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(Request $request): array
    {
        $scope = $this->scopeResolver->resolve($request);
        $user = $request->user();

        $fullAccess = $this->hasFullDashboardAccess($user);
        $period = (string) $request->query('period', 'last_7_days');
        $from = $request->query('from') ? (string) $request->query('from') : null;
        $to = $request->query('to') ? (string) $request->query('to') : null;

        $metrics = $this->metricsService->getMetrics(
            business: $scope['business'],
            branchId: $scope['branch_id'],
            period: $period,
            from: $from,
            to: $to,
            fullAccess: $fullAccess,
        );

        return [
            'metrics' => $metrics,
            'filters' => [
                'period' => $metrics['period']['preset'],
                'from' => $metrics['period']['from'],
                'to' => $metrics['period']['to'],
                'branch_id' => $scope['branch_scope'],
            ],
            'periodPresets' => collect(DashboardMetricsService::PERIOD_PRESETS)
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values()
                ->all(),
            'availableBranches' => $this->scopeResolver->activeBranches($scope['business']),
            'selectedBranch' => $scope['branch'] ? [
                'id' => $scope['branch']->id,
                'code' => $scope['branch']->code,
                'name' => $scope['branch']->name,
            ] : null,
        ];
    }

    private function hasFullDashboardAccess(mixed $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $user->can('dashboard.view');
    }
}
