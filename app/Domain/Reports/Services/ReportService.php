<?php

namespace App\Domain\Reports\Services;

use App\Domain\Kardex\Services\KardexQueryService;
use App\Models\Business;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBalance;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Throwable;

class ReportService
{
    public const string TYPE_DAILY_SALES = 'daily_sales';

    public const string TYPE_PERIOD_SALES = 'period_sales';

    public const string TYPE_SALES_BY_PRODUCT = 'sales_by_product';

    public const string TYPE_TOP_PRODUCTS = 'top_products';

    public const string TYPE_PURCHASES = 'purchases';

    public const string TYPE_INVENTORY_CURRENT = 'inventory_current';

    public const string TYPE_INVENTORY_LOW = 'inventory_low';

    public const string TYPE_KARDEX = 'kardex';

    public const string TYPE_ESTIMATED_PROFIT = 'estimated_profit';

    /**
     * Metadata catalog for all 9 PRD reports.
     *
     * @var array<string, array{title: string, short_title: string, subtitle: string, group: string, uses_date_range: bool, requires_permission: string|null}>
     */
    public const array REPORT_CATALOG = [
        self::TYPE_DAILY_SALES => [
            'title' => 'Ventas diarias',
            'short_title' => 'Ventas diarias',
            'subtitle' => 'Detalle de ventas confirmadas, transacciones, descuentos y totales del período.',
            'group' => 'ventas',
            'uses_date_range' => true,
            'requires_permission' => null,
        ],
        self::TYPE_PERIOD_SALES => [
            'title' => 'Ventas por período',
            'short_title' => 'Por período',
            'subtitle' => 'Comparación día a día de facturación, transacciones y ticket promedio.',
            'group' => 'ventas',
            'uses_date_range' => true,
            'requires_permission' => null,
        ],
        self::TYPE_SALES_BY_PRODUCT => [
            'title' => 'Ventas por producto',
            'short_title' => 'Por producto',
            'subtitle' => 'Unidades vendidas, precios promedio y participación por artículo.',
            'group' => 'ventas',
            'uses_date_range' => true,
            'requires_permission' => null,
        ],
        self::TYPE_TOP_PRODUCTS => [
            'title' => 'Productos más vendidos',
            'short_title' => 'Top productos',
            'subtitle' => 'Ranking comercial de artículos con mayor volumen de facturación y rotación.',
            'group' => 'ventas',
            'uses_date_range' => true,
            'requires_permission' => null,
        ],
        self::TYPE_PURCHASES => [
            'title' => 'Compras y abastecimiento',
            'short_title' => 'Compras',
            'subtitle' => 'Órdenes a proveedores, facturas recibidas, unidades y costos totales.',
            'group' => 'abastecimiento',
            'uses_date_range' => true,
            'requires_permission' => null,
        ],
        self::TYPE_INVENTORY_CURRENT => [
            'title' => 'Inventario actual y valorización',
            'short_title' => 'Inventario actual',
            'subtitle' => 'Existencias vigentes por sucursal valorizadas al costo promedio ponderado.',
            'group' => 'inventario',
            'uses_date_range' => false,
            'requires_permission' => null,
        ],
        self::TYPE_INVENTORY_LOW => [
            'title' => 'Stock bajo y productos agotados',
            'short_title' => 'Stock bajo',
            'subtitle' => 'Artículos por debajo del stock mínimo o sin existencia y costo estimado de reposición.',
            'group' => 'inventario',
            'uses_date_range' => false,
            'requires_permission' => null,
        ],
        self::TYPE_KARDEX => [
            'title' => 'Resumen histórico de Kardex',
            'short_title' => 'Kardex',
            'subtitle' => 'Trazabilidad inmutable de entradas, salidas, saldos y costos unitarios.',
            'group' => 'inventario',
            'uses_date_range' => true,
            'requires_permission' => null,
        ],
        self::TYPE_ESTIMATED_PROFIT => [
            'title' => 'Utilidad bruta estimada',
            'short_title' => 'Utilidad estimada',
            'subtitle' => 'Ventas confirmadas menos costo histórico snapshot de productos vendidos y margen bruto.',
            'group' => 'financiero',
            'uses_date_range' => true,
            'requires_permission' => 'reports.profit',
        ],
    ];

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

    public function __construct(
        private readonly KardexQueryService $kardexQueryService,
    ) {}

    public static function isValidType(string $type): bool
    {
        return array_key_exists($type, self::REPORT_CATALOG);
    }

    /**
     * Return report tabs available to the current user (filtering profit report by permission).
     *
     * @return list<array{type: string, title: string, short_title: string, subtitle: string, group: string, uses_date_range: bool}>
     */
    public function availableReports(bool $canViewProfit): array
    {
        $list = [];
        foreach (self::REPORT_CATALOG as $type => $meta) {
            if ($meta['requires_permission'] === 'reports.profit' && ! $canViewProfit) {
                continue;
            }
            $list[] = [
                'type' => $type,
                'title' => $meta['title'],
                'short_title' => $meta['short_title'],
                'subtitle' => $meta['subtitle'],
                'group' => $meta['group'],
                'uses_date_range' => $meta['uses_date_range'],
            ];
        }

        return $list;
    }

    /**
     * Generate any of the 9 commercial reports using exact bcmath calculations.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function generate(string $type, Business $business, ?int $branchId, array $filters = []): array
    {
        if (! self::isValidType($type)) {
            throw new InvalidArgumentException("Tipo de reporte inválido: '{$type}'.");
        }

        [$from, $to] = $this->resolveDateRange($filters);
        $productId = isset($filters['product_id']) && is_numeric($filters['product_id']) && (int) $filters['product_id'] > 0
            ? (int) $filters['product_id']
            : null;

        $payload = match ($type) {
            self::TYPE_DAILY_SALES => $this->buildDailySalesReport($business, $branchId, $from, $to, $productId),
            self::TYPE_PERIOD_SALES => $this->buildPeriodSalesReport($business, $branchId, $from, $to),
            self::TYPE_SALES_BY_PRODUCT => $this->buildSalesByProductReport($business, $branchId, $from, $to, $productId),
            self::TYPE_TOP_PRODUCTS => $this->buildTopProductsReport($business, $branchId, $from, $to, (int) ($filters['limit'] ?? 20)),
            self::TYPE_PURCHASES => $this->buildPurchasesReport($business, $branchId, $from, $to, $productId, isset($filters['status']) ? (string) $filters['status'] : null),
            self::TYPE_INVENTORY_CURRENT => $this->buildInventoryCurrentReport($business, $branchId, $productId),
            self::TYPE_INVENTORY_LOW => $this->buildInventoryLowReport($business, $branchId, $productId),
            self::TYPE_KARDEX => $this->buildKardexReport($business, $branchId, $from, $to, $filters),
            self::TYPE_ESTIMATED_PROFIT => $this->buildEstimatedProfitReport($business, $branchId, $from, $to, $productId),
        };

        $catalogMeta = self::REPORT_CATALOG[$type];

        return [
            'type' => $type,
            'title' => $catalogMeta['title'],
            'subtitle' => $catalogMeta['subtitle'],
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'uses_date_range' => $catalogMeta['uses_date_range'],
            ],
            'currency' => [
                'code' => $business->currency_code,
                'symbol' => $business->currency_symbol,
                'secondary_code' => $business->secondary_currency_code ?? 'USD',
                'exchange_rate' => (string) ($business->exchange_rate ?: '0'),
            ],
            ...$payload,
        ];
    }

    /**
     * 1. Ventas diarias — Confirmed sales register with transactions, discounts, and totals.
     *
     * @return array<string, mixed>
     */
    private function buildDailySalesReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $productId
    ): array {
        $salesQuery = Sale::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('status', Sale::STATUS_CONFIRMED)
            ->whereBetween('sale_date', [$from, $to])
            ->when($productId !== null, fn (Builder $q) => $q->whereHas('items', fn (Builder $i) => $i->where('product_id', $productId)))
            ->with(['branch:id,code,name', 'user:id,name'])
            ->withCount('items')
            ->orderByDesc('sale_date')
            ->orderByDesc('id');

        $sales = $salesQuery->get();

        $voidedCount = Sale::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('status', Sale::STATUS_VOIDED)
            ->whereBetween('sale_date', [$from, $to])
            ->count();

        $totalSubtotal = '0.00';
        $totalDiscount = '0.00';
        $totalTax = '0.00';
        $totalAmount = '0.00';
        $totalItems = 0;

        $rows = [];
        foreach ($sales as $sale) {
            $totalSubtotal = Money::add($totalSubtotal, (string) $sale->subtotal, Money::MONEY_SCALE);
            $totalDiscount = Money::add($totalDiscount, (string) $sale->discount, Money::MONEY_SCALE);
            $totalTax = Money::add($totalTax, (string) $sale->tax, Money::MONEY_SCALE);
            $totalAmount = Money::add($totalAmount, (string) $sale->total, Money::MONEY_SCALE);
            $totalItems += (int) ($sale->items_count ?? 0);

            $rows[] = [
                'id' => $sale->id,
                'sale_date' => $sale->sale_date?->toIso8601String(),
                'sale_number' => $sale->sale_number,
                'branch_name' => $sale->branch?->name ?? '—',
                'user_name' => $sale->user?->name ?? '—',
                'customer_name' => $sale->customer_name ?: 'Consumidor final',
                'items_count' => (int) ($sale->items_count ?? 0),
                'subtotal' => Money::normalize((string) $sale->subtotal, Money::MONEY_SCALE),
                'discount' => Money::normalize((string) $sale->discount, Money::MONEY_SCALE),
                'tax' => Money::normalize((string) $sale->tax, Money::MONEY_SCALE),
                'total' => Money::normalize((string) $sale->total, Money::MONEY_SCALE),
            ];
        }

        $count = $sales->count();
        $avgTicket = $count > 0 ? Money::div($totalAmount, $count, Money::MONEY_SCALE) : '0.00';
        $totalUsd = $this->toUsd($totalAmount, $business);

        return [
            'summary' => [
                [
                    'key' => 'total_sales',
                    'label' => 'Ventas confirmadas',
                    'value' => $totalAmount,
                    'subvalue' => "Ref. USD \${$totalUsd}",
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
                [
                    'key' => 'transactions',
                    'label' => 'Transacciones',
                    'value' => $count,
                    'subvalue' => $voidedCount > 0 ? "{$voidedCount} anulada(s) excluida(s)" : 'Sin anulaciones en período',
                    'format' => 'integer',
                    'tone' => 'default',
                ],
                [
                    'key' => 'discounts',
                    'label' => 'Descuentos otorgados',
                    'value' => $totalDiscount,
                    'subvalue' => "Subtotal {$business->currency_symbol} {$totalSubtotal}",
                    'format' => 'currency',
                    'tone' => 'accent',
                ],
                [
                    'key' => 'average_ticket',
                    'label' => 'Ticket promedio',
                    'value' => $avgTicket,
                    'subvalue' => "{$totalItems} líneas facturadas",
                    'format' => 'currency',
                    'tone' => 'default',
                ],
            ],
            'columns' => [
                ['key' => 'sale_date', 'label' => 'Fecha y hora', 'align' => 'left', 'format' => 'datetime'],
                ['key' => 'sale_number', 'label' => 'Folio', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'branch_name', 'label' => 'Sucursal', 'align' => 'left', 'format' => 'text'],
                ['key' => 'user_name', 'label' => 'Vendedor', 'align' => 'left', 'format' => 'text'],
                ['key' => 'customer_name', 'label' => 'Cliente', 'align' => 'left', 'format' => 'text'],
                ['key' => 'items_count', 'label' => 'Ítems', 'align' => 'right', 'format' => 'integer'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'discount', 'label' => 'Descuento', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'tax', 'label' => 'Impuesto', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total', 'label' => 'Total', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
            'totals' => [
                'sale_date' => 'Totales del período',
                'items_count' => $totalItems,
                'subtotal' => $totalSubtotal,
                'discount' => $totalDiscount,
                'tax' => $totalTax,
                'total' => $totalAmount,
            ],
            'chart' => null,
            'meta' => [
                'voided_sales_excluded' => $voidedCount,
            ],
        ];
    }

    /**
     * 2. Ventas por período — Day-by-day comparison with Recharts series.
     *
     * @return array<string, mixed>
     */
    private function buildPeriodSalesReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $sales = Sale::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('status', Sale::STATUS_CONFIRMED)
            ->whereBetween('sale_date', [$from, $to])
            ->with(['items:id,sale_id,base_quantity'])
            ->get(['id', 'sale_date', 'subtotal', 'discount', 'tax', 'total']);

        $byDay = [];
        foreach ($sales as $sale) {
            $dayKey = $sale->sale_date?->format('Y-m-d') ?? $from->toDateString();
            if (! isset($byDay[$dayKey])) {
                $byDay[$dayKey] = [
                    'transactions' => 0,
                    'units_sold' => '0.0000',
                    'subtotal' => '0.00',
                    'discount' => '0.00',
                    'tax' => '0.00',
                    'total' => '0.00',
                ];
            }

            $byDay[$dayKey]['transactions']++;
            $byDay[$dayKey]['subtotal'] = Money::add($byDay[$dayKey]['subtotal'], (string) $sale->subtotal, Money::MONEY_SCALE);
            $byDay[$dayKey]['discount'] = Money::add($byDay[$dayKey]['discount'], (string) $sale->discount, Money::MONEY_SCALE);
            $byDay[$dayKey]['tax'] = Money::add($byDay[$dayKey]['tax'], (string) $sale->tax, Money::MONEY_SCALE);
            $byDay[$dayKey]['total'] = Money::add($byDay[$dayKey]['total'], (string) $sale->total, Money::MONEY_SCALE);

            foreach ($sale->items as $item) {
                $byDay[$dayKey]['units_sold'] = Money::add($byDay[$dayKey]['units_sold'], (string) $item->base_quantity, Money::QUANTITY_SCALE);
            }
        }

        $rows = [];
        $chartData = [];
        $grandTransactions = 0;
        $grandUnits = '0.0000';
        $grandSubtotal = '0.00';
        $grandDiscount = '0.00';
        $grandTax = '0.00';
        $grandTotal = '0.00';
        $activeDays = 0;

        $cursor = $from->startOfDay();
        $endDay = $to->startOfDay();
        $spanDays = $cursor->diffInDays($endDay) + 1;

        if ($spanDays <= 120) {
            while ($cursor->lte($endDay)) {
                $dayKey = $cursor->format('Y-m-d');
                $bucket = $byDay[$dayKey] ?? [
                    'transactions' => 0,
                    'units_sold' => '0.0000',
                    'subtotal' => '0.00',
                    'discount' => '0.00',
                    'tax' => '0.00',
                    'total' => '0.00',
                ];

                $avg = $bucket['transactions'] > 0
                    ? Money::div($bucket['total'], $bucket['transactions'], Money::MONEY_SCALE)
                    : '0.00';

                $chartData[] = [
                    'date' => $dayKey,
                    'label' => $this->shortDayLabel($cursor),
                    'total' => $bucket['total'],
                    'transactions' => $bucket['transactions'],
                ];

                if ($bucket['transactions'] > 0) {
                    $activeDays++;
                    $grandTransactions += $bucket['transactions'];
                    $grandUnits = Money::add($grandUnits, $bucket['units_sold'], Money::QUANTITY_SCALE);
                    $grandSubtotal = Money::add($grandSubtotal, $bucket['subtotal'], Money::MONEY_SCALE);
                    $grandDiscount = Money::add($grandDiscount, $bucket['discount'], Money::MONEY_SCALE);
                    $grandTax = Money::add($grandTax, $bucket['tax'], Money::MONEY_SCALE);
                    $grandTotal = Money::add($grandTotal, $bucket['total'], Money::MONEY_SCALE);

                    $rows[] = [
                        'date' => $dayKey,
                        'transactions' => $bucket['transactions'],
                        'units_sold' => $bucket['units_sold'],
                        'subtotal' => $bucket['subtotal'],
                        'discount' => $bucket['discount'],
                        'tax' => $bucket['tax'],
                        'total' => $bucket['total'],
                        'average_ticket' => $avg,
                    ];
                }

                $cursor = $cursor->addDay();
            }
        } else {
            ksort($byDay);
            foreach ($byDay as $dayKey => $bucket) {
                $dt = CarbonImmutable::parse($dayKey);
                $activeDays++;
                $avg = $bucket['transactions'] > 0
                    ? Money::div($bucket['total'], $bucket['transactions'], Money::MONEY_SCALE)
                    : '0.00';

                $grandTransactions += $bucket['transactions'];
                $grandUnits = Money::add($grandUnits, $bucket['units_sold'], Money::QUANTITY_SCALE);
                $grandSubtotal = Money::add($grandSubtotal, $bucket['subtotal'], Money::MONEY_SCALE);
                $grandDiscount = Money::add($grandDiscount, $bucket['discount'], Money::MONEY_SCALE);
                $grandTax = Money::add($grandTax, $bucket['tax'], Money::MONEY_SCALE);
                $grandTotal = Money::add($grandTotal, $bucket['total'], Money::MONEY_SCALE);

                $chartData[] = [
                    'date' => $dayKey,
                    'label' => $this->shortDayLabel($dt),
                    'total' => $bucket['total'],
                    'transactions' => $bucket['transactions'],
                ];

                $rows[] = [
                    'date' => $dayKey,
                    'transactions' => $bucket['transactions'],
                    'units_sold' => $bucket['units_sold'],
                    'subtotal' => $bucket['subtotal'],
                    'discount' => $bucket['discount'],
                    'tax' => $bucket['tax'],
                    'total' => $bucket['total'],
                    'average_ticket' => $avg,
                ];
            }
        }

        // Most recent active day first in table, chronological in chart
        $rows = array_reverse($rows);
        $dailyAvg = $activeDays > 0 ? Money::div($grandTotal, $activeDays, Money::MONEY_SCALE) : '0.00';
        $grandAvgTicket = $grandTransactions > 0 ? Money::div($grandTotal, $grandTransactions, Money::MONEY_SCALE) : '0.00';
        $totalUsd = $this->toUsd($grandTotal, $business);

        return [
            'summary' => [
                [
                    'key' => 'period_total',
                    'label' => 'Ventas del período',
                    'value' => $grandTotal,
                    'subvalue' => "Ref. USD \${$totalUsd}",
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
                [
                    'key' => 'active_days',
                    'label' => 'Días con operación',
                    'value' => $activeDays,
                    'subvalue' => "De {$spanDays} días en el rango",
                    'format' => 'integer',
                    'tone' => 'default',
                ],
                [
                    'key' => 'daily_average',
                    'label' => 'Promedio por día activo',
                    'value' => $dailyAvg,
                    'subvalue' => "{$grandTransactions} transacciones totales",
                    'format' => 'currency',
                    'tone' => 'success',
                ],
                [
                    'key' => 'average_ticket',
                    'label' => 'Ticket promedio',
                    'value' => $grandAvgTicket,
                    'subvalue' => 'Por transacción confirmada',
                    'format' => 'currency',
                    'tone' => 'default',
                ],
            ],
            'columns' => [
                ['key' => 'date', 'label' => 'Fecha', 'align' => 'left', 'format' => 'date'],
                ['key' => 'transactions', 'label' => 'Transacciones', 'align' => 'right', 'format' => 'integer'],
                ['key' => 'units_sold', 'label' => 'Unidades', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'discount', 'label' => 'Descuentos', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'tax', 'label' => 'Impuesto', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total', 'label' => 'Total vendido', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'average_ticket', 'label' => 'Ticket prom.', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
            'totals' => [
                'date' => 'Totales del período',
                'transactions' => $grandTransactions,
                'units_sold' => $grandUnits,
                'subtotal' => $grandSubtotal,
                'discount' => $grandDiscount,
                'tax' => $grandTax,
                'total' => $grandTotal,
                'average_ticket' => $grandAvgTicket,
            ],
            'chart' => [
                'kind' => 'period_daily',
                'data' => $chartData,
            ],
            'meta' => [
                'span_days' => $spanDays,
                'active_days' => $activeDays,
            ],
        ];
    }

    /**
     * 3. Ventas por producto — Units sold and revenue by product.
     *
     * @return array<string, mixed>
     */
    private function buildSalesByProductReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $productId
    ): array {
        $aggregated = $this->aggregateConfirmedSaleItemsByProduct($business->id, $branchId, $from, $to, $productId);

        $grandUnits = '0.0000';
        $grandDiscount = '0.00';
        $grandRevenue = '0.00';
        $totalTransactions = 0;

        foreach ($aggregated as $item) {
            $grandUnits = Money::add($grandUnits, $item['units_sold'], Money::QUANTITY_SCALE);
            $grandDiscount = Money::add($grandDiscount, $item['discount'], Money::MONEY_SCALE);
            $grandRevenue = Money::add($grandRevenue, $item['total_amount'], Money::MONEY_SCALE);
            $totalTransactions += $item['transactions'];
        }

        $rows = [];
        foreach ($aggregated as $entry) {
            $avgPrice = Money::compare($entry['units_sold'], '0', Money::QUANTITY_SCALE) > 0
                ? Money::div($entry['total_amount'], $entry['units_sold'], Money::MONEY_SCALE)
                : '0.00';
            $share = Money::compare($grandRevenue, '0', Money::MONEY_SCALE) > 0
                ? Money::round(Money::mul(Money::div($entry['total_amount'], $grandRevenue, 6), '100', 6), 1)
                : '0.0';

            $rows[] = [
                'product_id' => $entry['product_id'],
                'sku' => $entry['sku'],
                'product_name' => $entry['product_name'],
                'category_name' => $entry['category_name'],
                'unit' => $entry['unit'],
                'transactions' => $entry['transactions'],
                'units_sold' => $entry['units_sold'],
                'average_price' => $avgPrice,
                'discount' => $entry['discount'],
                'total_amount' => $entry['total_amount'],
                'share_percent' => $share,
            ];
        }

        $leader = $rows[0] ?? null;

        return [
            'summary' => [
                [
                    'key' => 'revenue',
                    'label' => 'Monto total vendido',
                    'value' => $grandRevenue,
                    'subvalue' => "Ref. USD \${$this->toUsd($grandRevenue, $business)}",
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
                [
                    'key' => 'products_count',
                    'label' => 'Productos vendidos',
                    'value' => count($rows),
                    'subvalue' => 'SKUs con rotación en período',
                    'format' => 'integer',
                    'tone' => 'default',
                ],
                [
                    'key' => 'units_sold',
                    'label' => 'Unidades base vendidas',
                    'value' => $grandUnits,
                    'subvalue' => "{$totalTransactions} apariciones en ventas",
                    'format' => 'quantity',
                    'tone' => 'success',
                ],
                [
                    'key' => 'leader',
                    'label' => 'Producto líder',
                    'value' => $leader ? $leader['sku'] : '—',
                    'subvalue' => $leader ? $leader['product_name'] : 'Sin ventas registradas',
                    'format' => 'text',
                    'tone' => 'accent',
                ],
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'product_name', 'label' => 'Producto', 'align' => 'left', 'format' => 'text'],
                ['key' => 'category_name', 'label' => 'Categoría', 'align' => 'left', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unidad', 'align' => 'center', 'format' => 'mono'],
                ['key' => 'transactions', 'label' => 'Ventas', 'align' => 'right', 'format' => 'integer'],
                ['key' => 'units_sold', 'label' => 'Unidades', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'average_price', 'label' => 'Precio prom.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'discount', 'label' => 'Descuento', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total_amount', 'label' => 'Monto vendido', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'share_percent', 'label' => 'Participación', 'align' => 'right', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => [
                'sku' => 'Totales',
                'transactions' => $totalTransactions,
                'units_sold' => $grandUnits,
                'discount' => $grandDiscount,
                'total_amount' => $grandRevenue,
                'share_percent' => count($rows) > 0 ? '100.0' : '0.0',
            ],
            'chart' => null,
            'meta' => [],
        ];
    }

    /**
     * 4. Top productos — Ranked best-selling products with bar chart.
     *
     * @return array<string, mixed>
     */
    private function buildTopProductsReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        int $limit = 20
    ): array {
        $clampedLimit = max(5, min(100, $limit));
        $aggregated = $this->aggregateConfirmedSaleItemsByProduct($business->id, $branchId, $from, $to, null);

        $allRevenue = '0.00';
        foreach ($aggregated as $item) {
            $allRevenue = Money::add($allRevenue, $item['total_amount'], Money::MONEY_SCALE);
        }

        $topSlice = array_slice($aggregated, 0, $clampedLimit);
        $topRevenue = '0.00';
        $topUnits = '0.0000';
        $top5Revenue = '0.00';

        $rows = [];
        $chartData = [];

        foreach ($topSlice as $idx => $entry) {
            $rank = $idx + 1;
            $topRevenue = Money::add($topRevenue, $entry['total_amount'], Money::MONEY_SCALE);
            $topUnits = Money::add($topUnits, $entry['units_sold'], Money::QUANTITY_SCALE);

            if ($rank <= 5) {
                $top5Revenue = Money::add($top5Revenue, $entry['total_amount'], Money::MONEY_SCALE);
            }

            $share = Money::compare($allRevenue, '0', Money::MONEY_SCALE) > 0
                ? Money::round(Money::mul(Money::div($entry['total_amount'], $allRevenue, 6), '100', 6), 1)
                : '0.0';

            $rows[] = [
                'rank' => $rank,
                'product_id' => $entry['product_id'],
                'sku' => $entry['sku'],
                'product_name' => $entry['product_name'],
                'category_name' => $entry['category_name'],
                'unit' => $entry['unit'],
                'units_sold' => $entry['units_sold'],
                'transactions' => $entry['transactions'],
                'total_amount' => $entry['total_amount'],
                'share_percent' => $share,
            ];

            if ($rank <= 10) {
                $chartData[] = [
                    'rank' => $rank,
                    'sku' => $entry['sku'],
                    'name' => mb_strlen($entry['product_name']) > 26
                        ? mb_substr($entry['product_name'], 0, 24).'…'
                        : $entry['product_name'],
                    'full_name' => $entry['product_name'],
                    'total_amount' => $entry['total_amount'],
                    'units_sold' => $entry['units_sold'],
                ];
            }
        }

        $top5Coverage = Money::compare($allRevenue, '0', Money::MONEY_SCALE) > 0
            ? Money::round(Money::mul(Money::div($top5Revenue, $allRevenue, 6), '100', 6), 1)
            : '0.0';
        $leader = $rows[0] ?? null;

        return [
            'summary' => [
                [
                    'key' => 'top_leader',
                    'label' => 'N.° 1 en ventas',
                    'value' => $leader ? $leader['total_amount'] : '0.00',
                    'subvalue' => $leader ? "{$leader['sku']} · {$leader['product_name']}" : 'Sin ventas',
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
                [
                    'key' => 'ranking_total',
                    'label' => 'Facturación del ranking',
                    'value' => $topRevenue,
                    'subvalue' => "Top {$clampedLimit} productos",
                    'format' => 'currency',
                    'tone' => 'default',
                ],
                [
                    'key' => 'ranking_units',
                    'label' => 'Unidades acumuladas',
                    'value' => $topUnits,
                    'subvalue' => 'En unidades base',
                    'format' => 'quantity',
                    'tone' => 'success',
                ],
                [
                    'key' => 'top5_coverage',
                    'label' => 'Concentración Top 5',
                    'value' => $top5Coverage,
                    'subvalue' => 'Del total de ventas confirmadas',
                    'format' => 'percent',
                    'tone' => 'accent',
                ],
            ],
            'columns' => [
                ['key' => 'rank', 'label' => '#', 'align' => 'center', 'format' => 'integer'],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'product_name', 'label' => 'Producto', 'align' => 'left', 'format' => 'text'],
                ['key' => 'category_name', 'label' => 'Categoría', 'align' => 'left', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unidad', 'align' => 'center', 'format' => 'mono'],
                ['key' => 'units_sold', 'label' => 'Unidades', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'transactions', 'label' => 'Transacciones', 'align' => 'right', 'format' => 'integer'],
                ['key' => 'total_amount', 'label' => 'Monto vendido', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'share_percent', 'label' => '% del total', 'align' => 'right', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => [
                'rank' => '',
                'sku' => 'Total Top',
                'units_sold' => $topUnits,
                'total_amount' => $topRevenue,
                'share_percent' => Money::compare($allRevenue, '0', Money::MONEY_SCALE) > 0
                    ? Money::round(Money::mul(Money::div($topRevenue, $allRevenue, 6), '100', 6), 1)
                    : '0.0',
            ],
            'chart' => [
                'kind' => 'top_products',
                'data' => $chartData,
            ],
            'meta' => [
                'limit' => $clampedLimit,
            ],
        ];
    }

    /**
     * 5. Compras — Suppliers, documents, received quantities, and total costs.
     *
     * @return array<string, mixed>
     */
    private function buildPurchasesReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $productId,
        ?string $statusFilter
    ): array {
        $validStatuses = [Purchase::STATUS_RECEIVED, Purchase::STATUS_PENDING, Purchase::STATUS_CANCELLED];

        $query = Purchase::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->whereDate('purchase_date', '>=', $from->toDateString())
            ->whereDate('purchase_date', '<=', $to->toDateString())
            ->when(
                $statusFilter !== null && in_array($statusFilter, $validStatuses, true),
                fn (Builder $q) => $q->where('status', $statusFilter)
            )
            ->when($productId !== null, fn (Builder $q) => $q->whereHas('items', fn (Builder $i) => $i->where('product_id', $productId)))
            ->with([
                'supplier:id,name',
                'branch:id,code,name',
                'receivedBy:id,name',
                'items:id,purchase_id,base_quantity',
            ])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id');

        $purchases = $query->get();

        $receivedTotal = '0.00';
        $receivedCount = 0;
        $pendingTotal = '0.00';
        $pendingCount = 0;
        $grandSubtotal = '0.00';
        $grandDiscount = '0.00';
        $grandTax = '0.00';
        $grandTotal = '0.00';
        $grandUnits = '0.0000';
        $supplierIds = [];

        $statusLabels = [
            Purchase::STATUS_RECEIVED => 'Recibida',
            Purchase::STATUS_PENDING => 'Pendiente',
            Purchase::STATUS_CANCELLED => 'Cancelada',
        ];

        $rows = [];
        foreach ($purchases as $purchase) {
            $units = '0.0000';
            foreach ($purchase->items as $item) {
                $units = Money::add($units, (string) $item->base_quantity, Money::QUANTITY_SCALE);
            }

            if ($purchase->status === Purchase::STATUS_RECEIVED) {
                $receivedCount++;
                $receivedTotal = Money::add($receivedTotal, (string) $purchase->total, Money::MONEY_SCALE);
            } elseif ($purchase->status === Purchase::STATUS_PENDING) {
                $pendingCount++;
                $pendingTotal = Money::add($pendingTotal, (string) $purchase->total, Money::MONEY_SCALE);
            }

            if ($purchase->status !== Purchase::STATUS_CANCELLED) {
                $grandUnits = Money::add($grandUnits, $units, Money::QUANTITY_SCALE);
                $grandSubtotal = Money::add($grandSubtotal, (string) $purchase->subtotal, Money::MONEY_SCALE);
                $grandDiscount = Money::add($grandDiscount, (string) $purchase->discount, Money::MONEY_SCALE);
                $grandTax = Money::add($grandTax, (string) $purchase->tax, Money::MONEY_SCALE);
                $grandTotal = Money::add($grandTotal, (string) $purchase->total, Money::MONEY_SCALE);
                $supplierIds[$purchase->supplier_id] = true;
            }

            $rows[] = [
                'id' => $purchase->id,
                'purchase_date' => $purchase->purchase_date?->toDateString(),
                'purchase_number' => $purchase->purchase_number,
                'supplier_invoice_number' => $purchase->supplier_invoice_number ?: '—',
                'supplier_name' => $purchase->supplier?->name ?? '—',
                'branch_name' => $purchase->branch?->name ?? '—',
                'status' => $purchase->status,
                'status_label' => $statusLabels[$purchase->status] ?? $purchase->status,
                'units_total' => $units,
                'subtotal' => Money::normalize((string) $purchase->subtotal, Money::MONEY_SCALE),
                'discount' => Money::normalize((string) $purchase->discount, Money::MONEY_SCALE),
                'tax' => Money::normalize((string) $purchase->tax, Money::MONEY_SCALE),
                'total' => Money::normalize((string) $purchase->total, Money::MONEY_SCALE),
                'received_by' => $purchase->receivedBy?->name ?? '—',
            ];
        }

        return [
            'summary' => [
                [
                    'key' => 'received_total',
                    'label' => 'Compras recibidas',
                    'value' => $receivedTotal,
                    'subvalue' => "Ref. USD \${$this->toUsd($receivedTotal, $business)}",
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
                [
                    'key' => 'received_count',
                    'label' => 'Órdenes recibidas',
                    'value' => $receivedCount,
                    'subvalue' => 'Ingresadas a inventario',
                    'format' => 'integer',
                    'tone' => 'success',
                ],
                [
                    'key' => 'pending_total',
                    'label' => 'Órdenes pendientes',
                    'value' => $pendingTotal,
                    'subvalue' => "{$pendingCount} orden(es) por recibir",
                    'format' => 'currency',
                    'tone' => 'warning',
                ],
                [
                    'key' => 'suppliers_count',
                    'label' => 'Proveedores activos',
                    'value' => count($supplierIds),
                    'subvalue' => 'Con compras en el período',
                    'format' => 'integer',
                    'tone' => 'default',
                ],
            ],
            'columns' => [
                ['key' => 'purchase_date', 'label' => 'Fecha', 'align' => 'left', 'format' => 'date'],
                ['key' => 'purchase_number', 'label' => 'Folio', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'supplier_invoice_number', 'label' => 'Factura prov.', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'supplier_name', 'label' => 'Proveedor', 'align' => 'left', 'format' => 'text'],
                ['key' => 'branch_name', 'label' => 'Sucursal', 'align' => 'left', 'format' => 'text'],
                ['key' => 'status_label', 'label' => 'Estado', 'align' => 'center', 'format' => 'badge'],
                ['key' => 'units_total', 'label' => 'Unidades', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'discount', 'label' => 'Descuento', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total', 'label' => 'Total', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
            'totals' => [
                'purchase_date' => 'Totales (excl. canceladas)',
                'units_total' => $grandUnits,
                'subtotal' => $grandSubtotal,
                'discount' => $grandDiscount,
                'total' => $grandTotal,
            ],
            'chart' => null,
            'meta' => [
                'received_count' => $receivedCount,
                'pending_count' => $pendingCount,
            ],
        ];
    }

    /**
     * 6. Inventario actual y valorización.
     *
     * @return array<string, mixed>
     */
    private function buildInventoryCurrentReport(
        Business $business,
        ?int $branchId,
        ?int $productId
    ): array {
        $balances = StockBalance::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($productId !== null, fn (Builder $q) => $q->where('product_id', $productId))
            ->whereHas('product', fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'product:id,sku,name,minimum_stock,sale_price,category_id,base_unit_id',
                'product.category:id,name',
                'product.baseUnit:id,abbreviation',
                'branch:id,code,name',
            ])
            ->get()
            ->sortBy(fn (StockBalance $b): string => mb_strtolower($b->product?->name ?? ''))
            ->values();

        $totalValuePrecise = '0.0000';
        $totalRetailPrecise = '0.0000';
        $totalUnits = '0.0000';
        $lowCount = 0;
        $outCount = 0;

        $rows = [];
        foreach ($balances as $balance) {
            $qty = Money::normalize((string) $balance->quantity, Money::QUANTITY_SCALE);
            $min = Money::normalize((string) ($balance->product?->minimum_stock ?? '0'), Money::QUANTITY_SCALE);
            $avgCost = Money::normalize((string) $balance->average_cost, Money::QUANTITY_SCALE);
            $salePrice = Money::normalize((string) ($balance->product?->sale_price ?? '0'), Money::MONEY_SCALE);

            $lineValuePrecise = Money::mul($qty, $avgCost, Money::QUANTITY_SCALE);
            $lineValue = Money::round($lineValuePrecise, Money::MONEY_SCALE);
            $lineRetailPrecise = Money::mul($qty, $salePrice, Money::QUANTITY_SCALE);

            $totalValuePrecise = Money::add($totalValuePrecise, $lineValuePrecise, Money::QUANTITY_SCALE);
            $totalRetailPrecise = Money::add($totalRetailPrecise, $lineRetailPrecise, Money::QUANTITY_SCALE);
            $totalUnits = Money::add($totalUnits, $qty, Money::QUANTITY_SCALE);

            if (Money::compare($qty, '0', Money::QUANTITY_SCALE) <= 0) {
                $status = 'out_of_stock';
                $statusLabel = 'Agotado';
                $outCount++;
            } elseif (Money::compare($qty, $min, Money::QUANTITY_SCALE) <= 0) {
                $status = 'low_stock';
                $statusLabel = 'Stock bajo';
                $lowCount++;
            } else {
                $status = 'ok';
                $statusLabel = 'Óptimo';
            }

            $rows[] = [
                'id' => $balance->id,
                'product_id' => $balance->product_id,
                'sku' => $balance->product?->sku ?? '',
                'product_name' => $balance->product?->name ?? 'Producto',
                'category_name' => $balance->product?->category?->name ?? 'Sin categoría',
                'branch_name' => $balance->branch?->name ?? '—',
                'unit' => $balance->product?->baseUnit?->abbreviation ?? 'UND',
                'quantity' => $qty,
                'minimum_stock' => $min,
                'average_cost' => Money::round($avgCost, Money::MONEY_SCALE),
                'sale_price' => $salePrice,
                'inventory_value' => $lineValue,
                'status' => $status,
                'status_label' => $statusLabel,
            ];
        }

        $totalValue = Money::round($totalValuePrecise, Money::MONEY_SCALE);
        $totalRetail = Money::round($totalRetailPrecise, Money::MONEY_SCALE);

        return [
            'summary' => [
                [
                    'key' => 'inventory_value',
                    'label' => 'Valor del inventario (costo)',
                    'value' => $totalValue,
                    'subvalue' => "Ref. USD \${$this->toUsd($totalValue, $business)}",
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
                [
                    'key' => 'retail_value',
                    'label' => 'Valor potencial de venta',
                    'value' => $totalRetail,
                    'subvalue' => 'Existencias × precio de venta',
                    'format' => 'currency',
                    'tone' => 'success',
                ],
                [
                    'key' => 'units_total',
                    'label' => 'Unidades en existencia',
                    'value' => $totalUnits,
                    'subvalue' => count($rows).' registros de inventario',
                    'format' => 'quantity',
                    'tone' => 'default',
                ],
                [
                    'key' => 'alerts',
                    'label' => 'Alertas de reposición',
                    'value' => $lowCount + $outCount,
                    'subvalue' => "{$outCount} agotado(s) · {$lowCount} stock bajo",
                    'format' => 'integer',
                    'tone' => ($outCount > 0) ? 'danger' : ($lowCount > 0 ? 'warning' : 'success'),
                ],
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'product_name', 'label' => 'Producto', 'align' => 'left', 'format' => 'text'],
                ['key' => 'category_name', 'label' => 'Categoría', 'align' => 'left', 'format' => 'text'],
                ['key' => 'branch_name', 'label' => 'Sucursal', 'align' => 'left', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unidad', 'align' => 'center', 'format' => 'mono'],
                ['key' => 'quantity', 'label' => 'Existencia', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'minimum_stock', 'label' => 'Stock mín.', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'average_cost', 'label' => 'Costo prom.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'sale_price', 'label' => 'Precio venta', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'inventory_value', 'label' => 'Valorización', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'status_label', 'label' => 'Estado', 'align' => 'center', 'format' => 'badge'],
            ],
            'rows' => $rows,
            'totals' => [
                'sku' => 'Totales',
                'quantity' => $totalUnits,
                'inventory_value' => $totalValue,
            ],
            'chart' => null,
            'meta' => [
                'low_stock_count' => $lowCount,
                'out_of_stock_count' => $outCount,
            ],
        ];
    }

    /**
     * 7. Productos por debajo del stock mínimo y agotados.
     *
     * @return array<string, mixed>
     */
    private function buildInventoryLowReport(
        Business $business,
        ?int $branchId,
        ?int $productId
    ): array {
        $balances = StockBalance::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($productId !== null, fn (Builder $q) => $q->where('product_id', $productId))
            ->whereHas('product', fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'product:id,sku,name,minimum_stock,purchase_cost,category_id,base_unit_id',
                'product.category:id,name',
                'product.baseUnit:id,abbreviation',
                'branch:id,code,name',
            ])
            ->get();

        $outCount = 0;
        $lowCount = 0;
        $totalDeficit = '0.0000';
        $totalRestockCost = '0.00';
        $rows = [];

        foreach ($balances as $balance) {
            $qty = Money::normalize((string) $balance->quantity, Money::QUANTITY_SCALE);
            $min = Money::normalize((string) ($balance->product?->minimum_stock ?? '0'), Money::QUANTITY_SCALE);

            $isOut = Money::compare($qty, '0', Money::QUANTITY_SCALE) <= 0;
            $isLow = ! $isOut && Money::compare($qty, $min, Money::QUANTITY_SCALE) <= 0;

            if (! $isOut && ! $isLow) {
                continue;
            }

            if ($isOut) {
                $outCount++;
            } else {
                $lowCount++;
            }

            $rawDeficit = Money::sub($min, $qty, Money::QUANTITY_SCALE);
            $deficit = Money::compare($rawDeficit, '0', Money::QUANTITY_SCALE) > 0 ? $rawDeficit : '0.0000';

            $unitCost = Money::compare((string) $balance->average_cost, '0', Money::QUANTITY_SCALE) > 0
                ? Money::normalize((string) $balance->average_cost, Money::QUANTITY_SCALE)
                : Money::normalize((string) ($balance->product?->purchase_cost ?? '0'), Money::QUANTITY_SCALE);

            $restockCost = Money::mul($deficit, $unitCost, Money::MONEY_SCALE);

            $totalDeficit = Money::add($totalDeficit, $deficit, Money::QUANTITY_SCALE);
            $totalRestockCost = Money::add($totalRestockCost, $restockCost, Money::MONEY_SCALE);

            $rows[] = [
                'id' => $balance->id,
                'product_id' => $balance->product_id,
                'sku' => $balance->product?->sku ?? '',
                'product_name' => $balance->product?->name ?? 'Producto',
                'category_name' => $balance->product?->category?->name ?? 'Sin categoría',
                'branch_name' => $balance->branch?->name ?? '—',
                'unit' => $balance->product?->baseUnit?->abbreviation ?? 'UND',
                'quantity' => $qty,
                'minimum_stock' => $min,
                'deficit' => $deficit,
                'average_cost' => Money::round($unitCost, Money::MONEY_SCALE),
                'restock_cost' => $restockCost,
                'status' => $isOut ? 'out_of_stock' : 'low_stock',
                'status_label' => $isOut ? 'Agotado' : 'Stock bajo',
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['status'] !== $b['status']) {
                return $a['status'] === 'out_of_stock' ? -1 : 1;
            }

            return Money::compare($a['quantity'], $b['quantity'], Money::QUANTITY_SCALE);
        });

        return [
            'summary' => [
                [
                    'key' => 'out_of_stock',
                    'label' => 'Productos agotados',
                    'value' => $outCount,
                    'subvalue' => 'Existencia igual o menor a cero',
                    'format' => 'integer',
                    'tone' => $outCount > 0 ? 'danger' : 'success',
                ],
                [
                    'key' => 'low_stock',
                    'label' => 'Productos con stock bajo',
                    'value' => $lowCount,
                    'subvalue' => 'Por debajo o igual al stock mínimo',
                    'format' => 'integer',
                    'tone' => $lowCount > 0 ? 'warning' : 'success',
                ],
                [
                    'key' => 'total_deficit',
                    'label' => 'Unidades por reponer',
                    'value' => $totalDeficit,
                    'subvalue' => 'Para alcanzar stock mínimo',
                    'format' => 'quantity',
                    'tone' => 'default',
                ],
                [
                    'key' => 'restock_cost',
                    'label' => 'Costo est. reposición',
                    'value' => $totalRestockCost,
                    'subvalue' => "Ref. USD \${$this->toUsd($totalRestockCost, $business)}",
                    'format' => 'currency',
                    'tone' => 'accent',
                ],
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'product_name', 'label' => 'Producto', 'align' => 'left', 'format' => 'text'],
                ['key' => 'category_name', 'label' => 'Categoría', 'align' => 'left', 'format' => 'text'],
                ['key' => 'branch_name', 'label' => 'Sucursal', 'align' => 'left', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unidad', 'align' => 'center', 'format' => 'mono'],
                ['key' => 'quantity', 'label' => 'Existencia', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'minimum_stock', 'label' => 'Stock mín.', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'deficit', 'label' => 'Faltante', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'average_cost', 'label' => 'Costo unit.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'restock_cost', 'label' => 'Reposición est.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'status_label', 'label' => 'Estado', 'align' => 'center', 'format' => 'badge'],
            ],
            'rows' => $rows,
            'totals' => [
                'sku' => 'Totales',
                'deficit' => $totalDeficit,
                'restock_cost' => $totalRestockCost,
            ],
            'chart' => null,
            'meta' => [
                'out_of_stock_count' => $outCount,
                'low_stock_count' => $lowCount,
            ],
        ];
    }

    /**
     * 8. Kardex — Historical inventory ledger summary.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function buildKardexReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        array $filters
    ): array {
        $entries = $this->kardexQueryService->getForReport($business->id, $branchId, [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'product_id' => $filters['product_id'] ?? null,
            'movement_type' => $filters['movement_type'] ?? null,
            'search' => $filters['search'] ?? null,
        ], 1000);

        $totalIn = '0.0000';
        $totalOut = '0.0000';
        $totalCost = '0.00';

        $rows = [];
        foreach ($entries as $entry) {
            $qtyIn = Money::normalize((string) $entry->quantity_in, Money::QUANTITY_SCALE);
            $qtyOut = Money::normalize((string) $entry->quantity_out, Money::QUANTITY_SCALE);
            $cost = Money::normalize((string) $entry->total_cost, Money::MONEY_SCALE);

            $totalIn = Money::add($totalIn, $qtyIn, Money::QUANTITY_SCALE);
            $totalOut = Money::add($totalOut, $qtyOut, Money::QUANTITY_SCALE);
            $totalCost = Money::add($totalCost, $cost, Money::MONEY_SCALE);

            $rows[] = [
                'id' => $entry->id,
                'movement_date' => $entry->movement_date?->toIso8601String(),
                'sku' => $entry->product?->sku ?? '',
                'product_name' => $entry->product?->name ?? 'Producto',
                'movement_type' => $entry->movement_type,
                'movement_type_label' => KardexQueryService::labelForType($entry->movement_type),
                'document_reference' => $entry->document_reference,
                'quantity_in' => $qtyIn,
                'quantity_out' => $qtyOut,
                'balance_before' => Money::normalize((string) $entry->balance_before, Money::QUANTITY_SCALE),
                'balance_after' => Money::normalize((string) $entry->balance_after, Money::QUANTITY_SCALE),
                'unit_cost' => Money::round((string) $entry->unit_cost, Money::MONEY_SCALE),
                'total_cost' => $cost,
                'user_name' => $entry->user?->name ?? '—',
                'notes' => $entry->notes ?: '—',
            ];
        }

        return [
            'summary' => [
                [
                    'key' => 'movements',
                    'label' => 'Movimientos registrados',
                    'value' => count($rows),
                    'subvalue' => 'Registro histórico inmutable',
                    'format' => 'integer',
                    'tone' => 'default',
                ],
                [
                    'key' => 'total_in',
                    'label' => 'Total entradas',
                    'value' => $totalIn,
                    'subvalue' => 'Unidades base ingresadas',
                    'format' => 'quantity',
                    'tone' => 'success',
                ],
                [
                    'key' => 'total_out',
                    'label' => 'Total salidas',
                    'value' => $totalOut,
                    'subvalue' => 'Unidades base egresadas',
                    'format' => 'quantity',
                    'tone' => 'danger',
                ],
                [
                    'key' => 'total_cost',
                    'label' => 'Costo total movilizado',
                    'value' => $totalCost,
                    'subvalue' => "Ref. USD \${$this->toUsd($totalCost, $business)}",
                    'format' => 'currency',
                    'tone' => 'primary',
                ],
            ],
            'columns' => [
                ['key' => 'movement_date', 'label' => 'Fecha y hora', 'align' => 'left', 'format' => 'datetime'],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'product_name', 'label' => 'Producto', 'align' => 'left', 'format' => 'text'],
                ['key' => 'movement_type_label', 'label' => 'Movimiento', 'align' => 'center', 'format' => 'badge'],
                ['key' => 'document_reference', 'label' => 'Referencia', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'quantity_in', 'label' => 'Entrada', 'align' => 'right', 'format' => 'signed_in'],
                ['key' => 'quantity_out', 'label' => 'Salida', 'align' => 'right', 'format' => 'signed_out'],
                ['key' => 'balance_before', 'label' => 'Saldo ant.', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'balance_after', 'label' => 'Saldo res.', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'unit_cost', 'label' => 'Costo unit.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total_cost', 'label' => 'Costo total', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'user_name', 'label' => 'Usuario', 'align' => 'left', 'format' => 'text'],
            ],
            'rows' => $rows,
            'totals' => [
                'movement_date' => 'Totales del período',
                'quantity_in' => $totalIn,
                'quantity_out' => $totalOut,
                'total_cost' => $totalCost,
            ],
            'chart' => null,
            'meta' => [
                'immutable' => true,
            ],
        ];
    }

    /**
     * 9. Utilidad estimada — Confirmed sales minus snapshot product costs and gross margin %.
     * Strictly gated by `reports.profit` permission at controller/route boundary.
     *
     * @return array<string, mixed>
     */
    private function buildEstimatedProfitReport(
        Business $business,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $productId
    ): array {
        $sales = Sale::query()
            ->where('business_id', $business->id)
            ->when($branchId !== null, fn (Builder $b) => $b->where('branch_id', $branchId))
            ->where('status', Sale::STATUS_CONFIRMED)
            ->whereBetween('sale_date', [$from, $to])
            ->with([
                'items' => function ($q) use ($productId): void {
                    $q->when($productId !== null, fn (Builder $sub) => $sub->where('product_id', $productId))
                        ->select([
                            'id',
                            'sale_id',
                            'product_id',
                            'product_name_snapshot',
                            'sku_snapshot',
                            'base_quantity',
                            'unit_cost_snapshot',
                            'discount',
                            'line_total',
                        ])
                        ->with([
                            'product:id,category_id,base_unit_id',
                            'product.category:id,name',
                            'product.baseUnit:id,abbreviation',
                        ]);
                },
            ])
            ->get(['id', 'subtotal', 'discount', 'total']);

        $grouped = [];
        foreach ($sales as $sale) {
            $saleItems = $sale->items;
            if ($saleItems->isEmpty()) {
                continue;
            }

            // Compute sale-level extra discount (beyond individual line discounts) to reconcile revenue exactly
            $saleLineSum = '0.00';
            foreach ($saleItems as $si) {
                $saleLineSum = Money::add($saleLineSum, (string) $si->line_total, Money::MONEY_SCALE);
            }

            $saleNetBeforeTax = Money::sub((string) $sale->subtotal, (string) $sale->discount, Money::MONEY_SCALE);
            $orderLevelDiscount = '0.00';
            if ($productId === null && Money::compare($saleLineSum, $saleNetBeforeTax, Money::MONEY_SCALE) > 0) {
                $orderLevelDiscount = Money::sub($saleLineSum, $saleNetBeforeTax, Money::MONEY_SCALE);
            }

            $remainingExtraDiscount = $orderLevelDiscount;
            $itemCount = $saleItems->count();

            foreach ($saleItems->values() as $idx => $item) {
                $pid = $item->product_id;
                if (! isset($grouped[$pid])) {
                    $grouped[$pid] = [
                        'product_id' => $pid,
                        'sku' => $item->sku_snapshot,
                        'product_name' => $item->product_name_snapshot,
                        'category_name' => $item->product?->category?->name ?? 'Sin categoría',
                        'unit' => $item->product?->baseUnit?->abbreviation ?? 'UND',
                        'units_sold' => '0.0000',
                        'revenue' => '0.00',
                        'cost_precise' => '0.0000',
                    ];
                }

                $allocatedDiscount = '0.00';
                if (Money::compare($orderLevelDiscount, '0', Money::MONEY_SCALE) > 0 && Money::compare($saleLineSum, '0', Money::MONEY_SCALE) > 0) {
                    if ($idx === $itemCount - 1) {
                        $allocatedDiscount = $remainingExtraDiscount;
                    } else {
                        $ratio = Money::div((string) $item->line_total, $saleLineSum, 8);
                        $allocatedDiscount = Money::mul($orderLevelDiscount, $ratio, Money::MONEY_SCALE);
                        $remainingExtraDiscount = Money::sub($remainingExtraDiscount, $allocatedDiscount, Money::MONEY_SCALE);
                    }
                }

                $netLineRevenue = Money::sub((string) $item->line_total, $allocatedDiscount, Money::MONEY_SCALE);
                $lineCostPrecise = Money::mul((string) $item->base_quantity, (string) $item->unit_cost_snapshot, Money::QUANTITY_SCALE);

                $grouped[$pid]['units_sold'] = Money::add($grouped[$pid]['units_sold'], (string) $item->base_quantity, Money::QUANTITY_SCALE);
                $grouped[$pid]['revenue'] = Money::add($grouped[$pid]['revenue'], $netLineRevenue, Money::MONEY_SCALE);
                $grouped[$pid]['cost_precise'] = Money::add($grouped[$pid]['cost_precise'], $lineCostPrecise, Money::QUANTITY_SCALE);
            }
        }

        $totalUnits = '0.0000';
        $totalRevenue = '0.00';
        $totalCost = '0.00';
        $rows = [];

        foreach ($grouped as $entry) {
            $cost = Money::round($entry['cost_precise'], Money::MONEY_SCALE);
            $profit = Money::sub($entry['revenue'], $cost, Money::MONEY_SCALE);
            $margin = Money::marginPercent($entry['revenue'], $cost, Money::MONEY_SCALE);

            $totalUnits = Money::add($totalUnits, $entry['units_sold'], Money::QUANTITY_SCALE);
            $totalRevenue = Money::add($totalRevenue, $entry['revenue'], Money::MONEY_SCALE);
            $totalCost = Money::add($totalCost, $cost, Money::MONEY_SCALE);

            $rows[] = [
                'product_id' => $entry['product_id'],
                'sku' => $entry['sku'],
                'product_name' => $entry['product_name'],
                'category_name' => $entry['category_name'],
                'unit' => $entry['unit'],
                'units_sold' => $entry['units_sold'],
                'revenue' => $entry['revenue'],
                'cost' => $cost,
                'profit' => $profit,
                'margin_percent' => $margin,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => Money::compare($b['profit'], $a['profit'], Money::MONEY_SCALE));

        $totalProfit = Money::sub($totalRevenue, $totalCost, Money::MONEY_SCALE);
        $overallMargin = Money::marginPercent($totalRevenue, $totalCost, Money::MONEY_SCALE);

        $chartData = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $chartData[] = [
                'sku' => $row['sku'],
                'name' => mb_strlen($row['product_name']) > 24
                    ? mb_substr($row['product_name'], 0, 22).'…'
                    : $row['product_name'],
                'full_name' => $row['product_name'],
                'revenue' => $row['revenue'],
                'cost' => $row['cost'],
                'profit' => $row['profit'],
                'margin_percent' => $row['margin_percent'],
            ];
        }

        return [
            'summary' => [
                [
                    'key' => 'revenue',
                    'label' => 'Ventas confirmadas',
                    'value' => $totalRevenue,
                    'subvalue' => 'Base para cálculo de utilidad',
                    'format' => 'currency',
                    'tone' => 'default',
                ],
                [
                    'key' => 'cost',
                    'label' => 'Costo snapshot vendido',
                    'value' => $totalCost,
                    'subvalue' => 'Costo histórico al vender',
                    'format' => 'currency',
                    'tone' => 'accent',
                ],
                [
                    'key' => 'profit',
                    'label' => 'Utilidad bruta estimada',
                    'value' => $totalProfit,
                    'subvalue' => "Ref. USD \${$this->toUsd($totalProfit, $business)}",
                    'format' => 'currency',
                    'tone' => Money::compare($totalProfit, '0', Money::MONEY_SCALE) >= 0 ? 'success' : 'danger',
                ],
                [
                    'key' => 'margin_percent',
                    'label' => 'Margen bruto promedio',
                    'value' => $overallMargin,
                    'subvalue' => 'Utilidad / Ventas confirmadas',
                    'format' => 'percent',
                    'tone' => 'primary',
                ],
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'format' => 'mono'],
                ['key' => 'product_name', 'label' => 'Producto', 'align' => 'left', 'format' => 'text'],
                ['key' => 'category_name', 'label' => 'Categoría', 'align' => 'left', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unidad', 'align' => 'center', 'format' => 'mono'],
                ['key' => 'units_sold', 'label' => 'Unidades', 'align' => 'right', 'format' => 'quantity'],
                ['key' => 'revenue', 'label' => 'Ventas netas', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'cost', 'label' => 'Costo est.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'profit', 'label' => 'Utilidad est.', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'margin_percent', 'label' => 'Margen %', 'align' => 'right', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => [
                'sku' => 'Totales',
                'units_sold' => $totalUnits,
                'revenue' => $totalRevenue,
                'cost' => $totalCost,
                'profit' => $totalProfit,
                'margin_percent' => $overallMargin,
            ],
            'chart' => [
                'kind' => 'estimated_profit',
                'data' => $chartData,
            ],
            'meta' => [
                'cost_basis' => 'unit_cost_snapshot',
            ],
        ];
    }

    /**
     * Aggregate confirmed sale items grouped by product_id sorted descending by revenue.
     *
     * @return list<array{product_id: int, sku: string, product_name: string, category_name: string, unit: string, units_sold: string, discount: string, total_amount: string, transactions: int}>
     */
    private function aggregateConfirmedSaleItemsByProduct(
        int $businessId,
        ?int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $productId
    ): array {
        $items = SaleItem::query()
            ->whereHas('sale', function (Builder $q) use ($businessId, $branchId, $from, $to): void {
                $q->where('business_id', $businessId)
                    ->when($branchId !== null, fn (Builder $b) => $b->where('branch_id', $branchId))
                    ->where('status', Sale::STATUS_CONFIRMED)
                    ->whereBetween('sale_date', [$from, $to]);
            })
            ->when($productId !== null, fn (Builder $q) => $q->where('product_id', $productId))
            ->with([
                'product:id,category_id,base_unit_id',
                'product.category:id,name',
                'product.baseUnit:id,abbreviation',
            ])
            ->get([
                'id',
                'sale_id',
                'product_id',
                'product_name_snapshot',
                'sku_snapshot',
                'base_quantity',
                'discount',
                'line_total',
            ]);

        $grouped = [];
        foreach ($items as $item) {
            $pid = $item->product_id;
            if (! isset($grouped[$pid])) {
                $grouped[$pid] = [
                    'product_id' => $pid,
                    'sku' => $item->sku_snapshot,
                    'product_name' => $item->product_name_snapshot,
                    'category_name' => $item->product?->category?->name ?? 'Sin categoría',
                    'unit' => $item->product?->baseUnit?->abbreviation ?? 'UND',
                    'units_sold' => '0.0000',
                    'discount' => '0.00',
                    'total_amount' => '0.00',
                    'sale_ids' => [],
                ];
            }

            $grouped[$pid]['units_sold'] = Money::add($grouped[$pid]['units_sold'], (string) $item->base_quantity, Money::QUANTITY_SCALE);
            $grouped[$pid]['discount'] = Money::add($grouped[$pid]['discount'], (string) $item->discount, Money::MONEY_SCALE);
            $grouped[$pid]['total_amount'] = Money::add($grouped[$pid]['total_amount'], (string) $item->line_total, Money::MONEY_SCALE);
            $grouped[$pid]['sale_ids'][$item->sale_id] = true;
        }

        $result = [];
        foreach ($grouped as $entry) {
            $result[] = [
                'product_id' => $entry['product_id'],
                'sku' => $entry['sku'],
                'product_name' => $entry['product_name'],
                'category_name' => $entry['category_name'],
                'unit' => $entry['unit'],
                'units_sold' => $entry['units_sold'],
                'discount' => $entry['discount'],
                'total_amount' => $entry['total_amount'],
                'transactions' => count($entry['sale_ids']),
            ];
        }

        usort($result, static function (array $a, array $b): int {
            $revCmp = Money::compare($b['total_amount'], $a['total_amount'], Money::MONEY_SCALE);
            if ($revCmp !== 0) {
                return $revCmp;
            }

            return Money::compare($b['units_sold'], $a['units_sold'], Money::QUANTITY_SCALE);
        });

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveDateRange(array $filters): array
    {
        $now = CarbonImmutable::now();
        $defaultFrom = $now->subDays(29)->startOfDay();
        $defaultTo = $now->endOfDay();

        $from = $this->parseDate($filters['from'] ?? null)?->startOfDay() ?? $defaultFrom;
        $to = $this->parseDate($filters['to'] ?? null)?->endOfDay() ?? $defaultTo;

        if ($from->gt($to)) {
            return [$to->startOfDay(), $from->endOfDay()];
        }

        return [$from, $to];
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse(trim($value));
        } catch (Throwable) {
            return null;
        }
    }

    private function toUsd(string $amount, Business $business): string
    {
        $rate = (string) ($business->exchange_rate ?: '0');
        if (Money::compare($rate, '0', 4) <= 0) {
            return '0.00';
        }

        return Money::div($amount, $rate, Money::MONEY_SCALE);
    }

    private function shortDayLabel(CarbonImmutable $date): string
    {
        $month = self::MONTHS_ES[$date->month] ?? $date->format('M');

        return sprintf('%02d %s', $date->day, $month);
    }
}
