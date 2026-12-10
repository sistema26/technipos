<?php

namespace App\Domain\Reports\Services;

use App\Domain\Kardex\Services\KardexQueryService;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Kardex;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBalance;
use App\Support\Money;
use App\Support\TenantContextCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class DashboardMetricsService
{
    public function __construct(
        private readonly ?TenantContextCache $contextCache = null,
    ) {}
    public const array PERIOD_PRESETS = [
        'today' => 'Hoy',
        'yesterday' => 'Ayer',
        'last_7_days' => 'Últimos 7 días',
        'current_month' => 'Mes actual',
        'custom' => 'Personalizado',
    ];

    /**
     * Spanish short month labels (independent of system locale availability).
     *
     * @var array<int, string>
     */
    private const array MONTHS_ES = [
        1 => 'ene',
        2 => 'feb',
        3 => 'mar',
        4 => 'abr',
        5 => 'may',
        6 => 'jun',
        7 => 'jul',
        8 => 'ago',
        9 => 'sep',
        10 => 'oct',
        11 => 'nov',
        12 => 'dic',
    ];

    /**
     * Resolve a period preset or custom date bounds into normalized inclusive Carbon bounds.
     *
     * @return array{preset: string, label: string, from: CarbonImmutable, to: CarbonImmutable}
     */
    public function resolvePeriod(string $period = 'last_7_days', ?string $from = null, ?string $to = null): array
    {
        $normalized = array_key_exists($period, self::PERIOD_PRESETS) ? $period : 'last_7_days';
        $now = CarbonImmutable::now();

        [$start, $end] = match ($normalized) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            'last_7_days' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            'current_month' => [$now->startOfMonth()->startOfDay(), $now->endOfDay()],
            'custom' => [
                $this->parseDateOrDefault($from, $now->startOfMonth())->startOfDay(),
                $this->parseDateOrDefault($to, $now)->endOfDay(),
            ],
        };

        if ($start->gt($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        return [
            'preset' => $normalized,
            'label' => self::PERIOD_PRESETS[$normalized],
            'from' => $start,
            'to' => $end,
        ];
    }

    /**
     * Compute executive and operational dashboard metrics using pure bcmath arithmetic.
     *
     * @return array<string, mixed>
     */
    public function getMetrics(
        Business $business,
        ?int $branchId,
        string $period = 'last_7_days',
        ?string $from = null,
        ?string $to = null,
        bool $fullAccess = true
    ): array {
        $resolvedPeriod = $this->resolvePeriod($period, $from, $to);
        $start = $resolvedPeriod['from'];
        $end = $resolvedPeriod['to'];
        $businessId = $business->id;
        $exchangeRate = (string) ($business->exchange_rate ?: '0');

        // 1. Confirmed & Voided Sales in a single query (strictly excluding voided and returned sales from revenue)
        $periodSales = Sale::query()
            ->where('business_id', $businessId)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->whereIn('status', [Sale::STATUS_CONFIRMED, Sale::STATUS_VOIDED])
            ->whereBetween('sale_date', [$start, $end])
            ->get(['id', 'sale_date', 'status', 'subtotal', 'discount', 'tax', 'total']);

        $salesTotal = '0.00';
        $salesDiscountTotal = '0.00';
        $salesByDay = [];
        $confirmedSaleIds = [];
        $salesCount = 0;
        $voidedSalesCount = 0;

        foreach ($periodSales as $sale) {
            if ($sale->status === Sale::STATUS_VOIDED) {
                $voidedSalesCount++;
                continue;
            }

            $salesCount++;
            $confirmedSaleIds[] = $sale->id;
            $salesTotal = Money::add($salesTotal, (string) $sale->total, Money::MONEY_SCALE);
            $salesDiscountTotal = Money::add($salesDiscountTotal, (string) $sale->discount, Money::MONEY_SCALE);

            $dayKey = $sale->sale_date?->format('Y-m-d') ?? $start->format('Y-m-d');
            if (! isset($salesByDay[$dayKey])) {
                $salesByDay[$dayKey] = ['total' => '0.00', 'transactions' => 0];
            }
            $salesByDay[$dayKey]['total'] = Money::add($salesByDay[$dayKey]['total'], (string) $sale->total, Money::MONEY_SCALE);
            $salesByDay[$dayKey]['transactions']++;
        }

        $averageTicket = $salesCount > 0
            ? Money::div($salesTotal, $salesCount, Money::MONEY_SCALE)
            : '0.00';

        $salesTotalUsd = Money::compare($exchangeRate, '0', 4) > 0
            ? Money::div($salesTotal, $exchangeRate, Money::MONEY_SCALE)
            : '0.00';

        // 2. Received Purchases (gated to dashboard.view)
        $purchasesTotal = null;
        $purchasesCount = null;
        $purchasesByDay = [];

        if ($fullAccess) {
            $receivedPurchases = Purchase::query()
                ->where('business_id', $businessId)
                ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
                ->where('status', Purchase::STATUS_RECEIVED)
                ->where(function (Builder $q) use ($start, $end): void {
                    $q->whereBetween('received_at', [$start, $end])
                        ->orWhere(function (Builder $fallback) use ($start, $end): void {
                            $fallback->whereNull('received_at')
                                ->whereDate('purchase_date', '>=', $start->toDateString())
                                ->whereDate('purchase_date', '<=', $end->toDateString());
                        });
                })
                ->get(['id', 'purchase_date', 'received_at', 'total']);

            $purchasesTotal = '0.00';
            $purchasesCount = $receivedPurchases->count();

            foreach ($receivedPurchases as $purchase) {
                $purchasesTotal = Money::add($purchasesTotal, (string) $purchase->total, Money::MONEY_SCALE);
                $dayKey = $purchase->received_at?->format('Y-m-d')
                    ?? $purchase->purchase_date?->format('Y-m-d')
                    ?? $start->format('Y-m-d');

                if (! isset($purchasesByDay[$dayKey])) {
                    $purchasesByDay[$dayKey] = '0.00';
                }
                $purchasesByDay[$dayKey] = Money::add($purchasesByDay[$dayKey], (string) $purchase->total, Money::MONEY_SCALE);
            }
        }

        // Reuse cached active branches to avoid repeated `branches` eager-load queries
        $branchesById = ($this->contextCache ?? app(TenantContextCache::class))
            ->activeBranches($businessId)
            ->keyBy('id');

        // 3. Inventory Valuation & Stock Alerts
        $balances = StockBalance::query()
            ->where('business_id', $businessId)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->whereHas('product', fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'product:id,sku,name,minimum_stock,sale_price,base_unit_id,category_id',
                'product.baseUnit:id,name,abbreviation',
            ])
            ->get();

        /** @var array<int, Product> $loadedProducts */
        $loadedProducts = [];
        $inventoryValuePrecise = '0.0000';
        $inventoryUnitsTotal = '0.0000';
        $lowStockCount = 0;
        $outOfStockCount = 0;
        $stockAlerts = [];

        foreach ($balances as $balance) {
            if ($balance->product instanceof Product) {
                $loadedProducts[$balance->product_id] = $balance->product;
            }

            /** @var Branch|null $branchModel */
            $branchModel = $branchesById->get($balance->branch_id);
            $qty = (string) $balance->quantity;
            $avgCost = (string) $balance->average_cost;
            $minStock = (string) ($balance->product?->minimum_stock ?? '0.0000');

            $inventoryUnitsTotal = Money::add($inventoryUnitsTotal, $qty, Money::QUANTITY_SCALE);

            if ($fullAccess) {
                $lineValue = Money::mul($qty, $avgCost, Money::QUANTITY_SCALE);
                $inventoryValuePrecise = Money::add($inventoryValuePrecise, $lineValue, Money::QUANTITY_SCALE);
            }

            $qtyCmpZero = Money::compare($qty, '0', Money::QUANTITY_SCALE);
            $qtyCmpMin = Money::compare($qty, $minStock, Money::QUANTITY_SCALE);

            if ($qtyCmpZero <= 0) {
                $outOfStockCount++;
                $stockAlerts[] = [
                    'product_id' => $balance->product_id,
                    'sku' => $balance->product?->sku ?? '',
                    'name' => $balance->product?->name ?? 'Producto',
                    'unit' => $balance->product?->baseUnit?->abbreviation ?? 'UND',
                    'branch_id' => $balance->branch_id,
                    'branch_name' => $branchModel?->name ?? '',
                    'branch_code' => $branchModel?->code ?? '',
                    'quantity' => Money::normalize($qty, Money::QUANTITY_SCALE),
                    'minimum_stock' => Money::normalize($minStock, Money::QUANTITY_SCALE),
                    'status' => 'out_of_stock',
                ];
            } elseif ($qtyCmpMin <= 0) {
                $lowStockCount++;
                $stockAlerts[] = [
                    'product_id' => $balance->product_id,
                    'sku' => $balance->product?->sku ?? '',
                    'name' => $balance->product?->name ?? 'Producto',
                    'unit' => $balance->product?->baseUnit?->abbreviation ?? 'UND',
                    'branch_id' => $balance->branch_id,
                    'branch_name' => $branchModel?->name ?? '',
                    'branch_code' => $branchModel?->code ?? '',
                    'quantity' => Money::normalize($qty, Money::QUANTITY_SCALE),
                    'minimum_stock' => Money::normalize($minStock, Money::QUANTITY_SCALE),
                    'status' => 'low_stock',
                ];
            }
        }

        usort($stockAlerts, static function (array $a, array $b): int {
            if ($a['status'] !== $b['status']) {
                return $a['status'] === 'out_of_stock' ? -1 : 1;
            }

            return Money::compare($a['quantity'], $b['quantity'], Money::QUANTITY_SCALE);
        });

        $inventoryValue = $fullAccess ? Money::round($inventoryValuePrecise, Money::MONEY_SCALE) : null;
        $inventoryValueUsd = ($fullAccess && $inventoryValue !== null && Money::compare($exchangeRate, '0', 4) > 0)
            ? Money::div($inventoryValue, $exchangeRate, Money::MONEY_SCALE)
            : null;

        // 4. Top 5 Best-Selling Products (confirmed sales only)
        $topProducts = [];

        if ($confirmedSaleIds !== []) {
            $saleItems = SaleItem::query()
                ->whereIn('sale_id', $confirmedSaleIds)
                ->get([
                    'id',
                    'sale_id',
                    'product_id',
                    'product_name_snapshot',
                    'sku_snapshot',
                    'base_quantity',
                    'line_total',
                ]);

            $missingProductIds = [];
            foreach ($saleItems as $item) {
                if (! isset($loadedProducts[$item->product_id])) {
                    $missingProductIds[$item->product_id] = true;
                }
            }
            if ($missingProductIds !== []) {
                $extraProducts = Product::query()
                    ->whereIn('id', array_keys($missingProductIds))
                    ->with('baseUnit:id,abbreviation')
                    ->get(['id', 'sku', 'name', 'base_unit_id']);
                foreach ($extraProducts as $extraProduct) {
                    $loadedProducts[$extraProduct->id] = $extraProduct;
                }
            }

            $grouped = [];
            foreach ($saleItems as $item) {
                $pid = $item->product_id;
                if (! isset($grouped[$pid])) {
                    $grouped[$pid] = [
                        'product_id' => $pid,
                        'name' => $item->product_name_snapshot,
                        'sku' => $item->sku_snapshot,
                        'unit' => $loadedProducts[$pid]?->baseUnit?->abbreviation ?? 'UND',
                        'units_sold' => '0.0000',
                        'total_amount' => '0.00',
                        'sale_ids' => [],
                    ];
                }

                $grouped[$pid]['units_sold'] = Money::add(
                    $grouped[$pid]['units_sold'],
                    (string) $item->base_quantity,
                    Money::QUANTITY_SCALE
                );
                $grouped[$pid]['total_amount'] = Money::add(
                    $grouped[$pid]['total_amount'],
                    (string) $item->line_total,
                    Money::MONEY_SCALE
                );
                $grouped[$pid]['sale_ids'][$item->sale_id] = true;
            }

            $list = array_values($grouped);
            usort($list, static function (array $a, array $b): int {
                $amountCmp = Money::compare($b['total_amount'], $a['total_amount'], Money::MONEY_SCALE);
                if ($amountCmp !== 0) {
                    return $amountCmp;
                }

                return Money::compare($b['units_sold'], $a['units_sold'], Money::QUANTITY_SCALE);
            });

            foreach (array_slice($list, 0, 5) as $idx => $entry) {
                $sharePercent = Money::compare($salesTotal, '0', Money::MONEY_SCALE) > 0
                    ? Money::round(
                        Money::mul(
                            Money::div($entry['total_amount'], $salesTotal, 6),
                            '100',
                            6
                        ),
                        1
                    )
                    : '0.0';

                $topProducts[] = [
                    'rank' => $idx + 1,
                    'product_id' => $entry['product_id'],
                    'name' => $entry['name'],
                    'sku' => $entry['sku'],
                    'unit' => $entry['unit'],
                    'units_sold' => $entry['units_sold'],
                    'total_amount' => $entry['total_amount'],
                    'transactions_count' => count($entry['sale_ids']),
                    'share_percent' => $sharePercent,
                ];
            }
        }

        // 5. Daily Sales Series (continuous date points across period)
        $dailySeries = $this->buildDailySeries($start, $end, $salesByDay, $purchasesByDay, $fullAccess);

        // 6. Last 10 Inventory Movements (Kardex) — reuse already-loaded products & cached branches
        $recentKardexRows = Kardex::query()
            ->where('business_id', $businessId)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->with('user:id,name')
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $missingKardexProductIds = [];
        foreach ($recentKardexRows as $entry) {
            if ($entry->product_id !== null && ! isset($loadedProducts[$entry->product_id])) {
                $missingKardexProductIds[$entry->product_id] = true;
            }
        }
        if ($missingKardexProductIds !== []) {
            $extraKardexProducts = Product::query()
                ->whereIn('id', array_keys($missingKardexProductIds))
                ->with('baseUnit:id,abbreviation')
                ->get(['id', 'sku', 'name', 'base_unit_id']);
            foreach ($extraKardexProducts as $extraProduct) {
                $loadedProducts[$extraProduct->id] = $extraProduct;
            }
        }

        $recentMovements = $recentKardexRows
            ->map(function (Kardex $entry) use ($fullAccess, $loadedProducts, $branchesById): array {
                $product = $loadedProducts[$entry->product_id] ?? null;
                /** @var Branch|null $branchModel */
                $branchModel = $branchesById->get($entry->branch_id);

                return [
                    'id' => $entry->id,
                    'movement_date' => $entry->movement_date?->toIso8601String(),
                    'movement_type' => $entry->movement_type,
                    'movement_type_label' => KardexQueryService::labelForType($entry->movement_type),
                    'document_reference' => $entry->document_reference,
                    'quantity_in' => Money::normalize((string) $entry->quantity_in, Money::QUANTITY_SCALE),
                    'quantity_out' => Money::normalize((string) $entry->quantity_out, Money::QUANTITY_SCALE),
                    'balance_before' => Money::normalize((string) $entry->balance_before, Money::QUANTITY_SCALE),
                    'balance_after' => Money::normalize((string) $entry->balance_after, Money::QUANTITY_SCALE),
                    'unit_cost' => $fullAccess ? Money::normalize((string) $entry->unit_cost, Money::QUANTITY_SCALE) : null,
                    'total_cost' => $fullAccess ? Money::normalize((string) $entry->total_cost, Money::MONEY_SCALE) : null,
                    'notes' => $entry->notes,
                    'product' => $product ? [
                        'id' => $product->id,
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'unit' => $product->baseUnit?->abbreviation ?? 'UND',
                    ] : null,
                    'branch' => $branchModel ? [
                        'id' => $branchModel->id,
                        'code' => $branchModel->code,
                        'name' => $branchModel->name,
                    ] : null,
                    'user' => $entry->user ? [
                        'id' => $entry->user->id,
                        'name' => $entry->user->name,
                    ] : null,
                ];
            })
            ->values()
            ->all();

        return [
            'period' => [
                'preset' => $resolvedPeriod['preset'],
                'label' => $resolvedPeriod['label'],
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'can_view_financials' => $fullAccess,
            'kpis' => [
                'sales_total' => $salesTotal,
                'sales_total_usd' => $salesTotalUsd,
                'sales_count' => $salesCount,
                'average_ticket' => $averageTicket,
                'sales_discount_total' => $salesDiscountTotal,
                'voided_sales_count' => $voidedSalesCount,
                'purchases_total' => $purchasesTotal,
                'purchases_count' => $purchasesCount,
                'inventory_value' => $inventoryValue,
                'inventory_value_usd' => $inventoryValueUsd,
                'inventory_units_total' => $inventoryUnitsTotal,
                'tracked_skus_count' => $balances->count(),
                'low_stock_count' => $lowStockCount,
                'out_of_stock_count' => $outOfStockCount,
            ],
            'top_products' => $topProducts,
            'daily_series' => $dailySeries,
            'stock_alerts' => array_slice($stockAlerts, 0, 10),
            'recent_movements' => $recentMovements,
        ];
    }

    /**
     * @param  array<string, array{total: string, transactions: int}>  $salesByDay
     * @param  array<string, string>  $purchasesByDay
     * @return list<array<string, mixed>>
     */
    private function buildDailySeries(
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $salesByDay,
        array $purchasesByDay,
        bool $fullAccess
    ): array {
        $series = [];
        $cursor = $start->startOfDay();
        $limitEnd = $end->startOfDay();

        // Guard against excessively large custom date ranges (> 366 days) by showing days with data if huge
        $totalDays = $cursor->diffInDays($limitEnd) + 1;
        if ($totalDays > 366) {
            $keys = array_unique(array_merge(array_keys($salesByDay), $fullAccess ? array_keys($purchasesByDay) : []));
            sort($keys);
            foreach ($keys as $dayKey) {
                $dt = CarbonImmutable::parse($dayKey);
                $point = [
                    'date' => $dayKey,
                    'label' => $this->shortDayLabel($dt),
                    'sales_total' => $salesByDay[$dayKey]['total'] ?? '0.00',
                    'transactions' => $salesByDay[$dayKey]['transactions'] ?? 0,
                ];
                if ($fullAccess) {
                    $point['purchases_total'] = $purchasesByDay[$dayKey] ?? '0.00';
                }
                $series[] = $point;
            }

            return $series;
        }

        while ($cursor->lte($limitEnd)) {
            $dayKey = $cursor->format('Y-m-d');
            $point = [
                'date' => $dayKey,
                'label' => $this->shortDayLabel($cursor),
                'sales_total' => $salesByDay[$dayKey]['total'] ?? '0.00',
                'transactions' => $salesByDay[$dayKey]['transactions'] ?? 0,
            ];
            if ($fullAccess) {
                $point['purchases_total'] = $purchasesByDay[$dayKey] ?? '0.00';
            }
            $series[] = $point;
            $cursor = $cursor->addDay();
        }

        return $series;
    }

    private function shortDayLabel(CarbonImmutable $date): string
    {
        $month = self::MONTHS_ES[$date->month] ?? $date->format('M');

        return sprintf('%02d %s', $date->day, $month);
    }

    private function parseDateOrDefault(?string $value, CarbonImmutable $fallback): CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return $fallback;
        }

        try {
            return CarbonImmutable::parse(trim($value));
        } catch (Throwable) {
            return $fallback;
        }
    }
}
