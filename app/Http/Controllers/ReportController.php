<?php

namespace App\Http\Controllers;

use App\Domain\Kardex\Services\KardexQueryService;
use App\Domain\Reports\Services\ReportExportService;
use App\Domain\Reports\Services\ReportScopeResolver;
use App\Domain\Reports\Services\ReportService;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly ReportExportService $exportService,
        private readonly KardexQueryService $kardexQueryService,
        private readonly ReportScopeResolver $scopeResolver,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $scope = $this->scopeResolver->resolve($request);
        $user = $request->user();
        $canViewProfit = $this->canViewProfit($user);

        $type = (string) $request->query('type', ReportService::TYPE_DAILY_SALES);
        if (! ReportService::isValidType($type)) {
            $type = ReportService::TYPE_DAILY_SALES;
        }

        $this->authorizeReportType($type, $user);

        $filters = $this->extractFilters($request);
        $report = $this->reportService->generate(
            type: $type,
            business: $scope['business'],
            branchId: $scope['branch_id'],
            filters: $filters,
        );

        return Inertia::render('Reports/Index', [
            'report' => $report,
            'availableReports' => $this->reportService->availableReports($canViewProfit),
            'products' => $this->kardexQueryService->productOptions($scope['business']->id),
            'movementTypes' => $this->kardexQueryService->movementTypeOptions(),
            'availableBranches' => $this->scopeResolver->activeBranches($scope['business']),
            'canExport' => $user instanceof User && $user->can('reports.export'),
            'canViewProfit' => $canViewProfit,
            'filters' => [
                'type' => $type,
                'from' => $report['period']['from'],
                'to' => $report['period']['to'],
                'branch_id' => $scope['branch_scope'],
                'product_id' => $filters['product_id'] ?? '',
                'movement_type' => $filters['movement_type'] ?? '',
                'status' => $filters['status'] ?? '',
                'limit' => (string) ($filters['limit'] ?? '20'),
            ],
        ]);
    }

    public function export(Request $request, string $type, string $format): HttpResponse|StreamedResponse
    {
        abort_unless(ReportService::isValidType($type), 404, 'Tipo de reporte no reconocido.');

        $normalizedFormat = strtolower($format);
        abort_unless(in_array($normalizedFormat, ['pdf', 'excel', 'csv'], true), 422, 'Formato de exportación inválido.');

        $user = $request->user();
        $this->authorizeReportType($type, $user);

        $scope = $this->scopeResolver->resolve($request);
        $filters = $this->extractFilters($request);

        $report = $this->reportService->generate(
            type: $type,
            business: $scope['business'],
            branchId: $scope['branch_id'],
            filters: $filters,
        );

        AuditLogger::record(
            action: 'reports.exported',
            subject: null,
            old: null,
            new: [
                'report_type' => $type,
                'format' => $normalizedFormat,
                'branch_id' => $scope['branch_id'],
                'from' => $report['period']['from'],
                'to' => $report['period']['to'],
                'rows_count' => count($report['rows'] ?? []),
            ],
            user: $user instanceof User ? $user : null,
        );

        if ($normalizedFormat === 'pdf') {
            return $this->exportService->exportPdf(
                report: $report,
                business: $scope['business'],
                branch: $scope['branch'],
                user: $user instanceof User ? $user : null,
            );
        }

        return $this->exportService->exportExcel(
            report: $report,
            business: $scope['business'],
            branch: $scope['branch'],
            user: $user instanceof User ? $user : null,
        );
    }

    /**
     * GET /api/reports/sales — Combined or typed sales report endpoint.
     */
    public function apiSales(Request $request): JsonResponse
    {
        $type = (string) $request->query('type', ReportService::TYPE_DAILY_SALES);
        $allowed = [
            ReportService::TYPE_DAILY_SALES,
            ReportService::TYPE_PERIOD_SALES,
            ReportService::TYPE_SALES_BY_PRODUCT,
            ReportService::TYPE_TOP_PRODUCTS,
        ];
        if (! in_array($type, $allowed, true)) {
            $type = ReportService::TYPE_DAILY_SALES;
        }

        return $this->apiShow($request, $type);
    }

    /**
     * GET /api/reports/inventory — Current or low-stock inventory report endpoint.
     */
    public function apiInventory(Request $request): JsonResponse
    {
        $type = (string) $request->query('type', ReportService::TYPE_INVENTORY_CURRENT);
        $allowed = [
            ReportService::TYPE_INVENTORY_CURRENT,
            ReportService::TYPE_INVENTORY_LOW,
            ReportService::TYPE_KARDEX,
        ];
        if (! in_array($type, $allowed, true)) {
            $type = ReportService::TYPE_INVENTORY_CURRENT;
        }

        return $this->apiShow($request, $type);
    }

    /**
     * GET /api/reports/{type} — Generate any of the 9 PRD reports in JSON format.
     */
    public function apiShow(Request $request, string $type): JsonResponse
    {
        abort_unless(ReportService::isValidType($type), 404, 'Tipo de reporte no reconocido.');

        $user = $request->user();
        $this->authorizeReportType($type, $user);

        $scope = $this->scopeResolver->resolve($request);
        $filters = $this->extractFilters($request);

        $report = $this->reportService->generate(
            type: $type,
            business: $scope['business'],
            branchId: $scope['branch_id'],
            filters: $filters,
        );

        return response()->json([
            'data' => $report,
        ]);
    }

    private function authorizeReportType(string $type, mixed $user): void
    {
        if ($type === ReportService::TYPE_ESTIMATED_PROFIT && ! $this->canViewProfit($user)) {
            abort(403, 'No tienes permiso para consultar el reporte de utilidad estimada.');
        }
    }

    private function canViewProfit(mixed $user): bool
    {
        return $user instanceof User && $user->can('reports.profit');
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'from' => $request->query('from') ? (string) $request->query('from') : null,
            'to' => $request->query('to') ? (string) $request->query('to') : null,
            'product_id' => $request->query('product_id') ? (string) $request->query('product_id') : null,
            'movement_type' => $request->query('movement_type') ? (string) $request->query('movement_type') : null,
            'status' => $request->query('status') ? (string) $request->query('status') : null,
            'limit' => $request->query('limit') ? (int) $request->query('limit') : 20,
        ];
    }
}
