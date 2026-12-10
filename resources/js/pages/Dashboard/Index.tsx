import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    ArrowRight,
    BarChart3,
    Boxes,
    Calendar,
    PackageX,
    ReceiptText,
    ShoppingBag,
    TrendingUp,
    Truck,
} from 'lucide-react';
import {
    Area,
    Bar,
    CartesianGrid,
    ComposedChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { AppLayout } from '@/layouts';
import {
    Badge,
    Button,
    EditorialTable,
    EmptyState,
    Input,
    PageHeader,
    ProductCell,
    Select,
    StatStrip,
    type BadgeVariant,
    type EditorialColumn,
    type StatStripItem,
} from '@/components';
import { usePermission } from '@/hooks/usePermission';
import { cn } from '@/services/cn';
import {
    formatCurrency,
    formatDate,
    formatDateTime,
    formatPercent,
    formatQuantity,
    toNumber,
} from '@/services/format';
import type { PageProps, StockMovementType } from '@/types';

interface DashboardPeriod {
    preset: string;
    label: string;
    from: string;
    to: string;
}

interface DashboardKpis {
    sales_total: string;
    sales_total_usd: string;
    sales_count: number;
    average_ticket: string;
    sales_discount_total: string;
    voided_sales_count: number;
    purchases_total: string | null;
    purchases_count: number | null;
    inventory_value: string | null;
    inventory_value_usd: string | null;
    inventory_units_total: string;
    tracked_skus_count: number;
    low_stock_count: number;
    out_of_stock_count: number;
}

interface TopProductItem {
    rank: number;
    product_id: number;
    name: string;
    sku: string;
    unit: string;
    units_sold: string;
    total_amount: string;
    transactions_count: number;
    share_percent: string;
}

interface DailySeriesPoint {
    date: string;
    label: string;
    sales_total: string;
    transactions: number;
    purchases_total?: string;
}

interface StockAlertItem {
    product_id: number;
    sku: string;
    name: string;
    unit: string;
    branch_id: number;
    branch_name: string;
    branch_code: string;
    quantity: string;
    minimum_stock: string;
    status: 'out_of_stock' | 'low_stock';
}

interface RecentKardexMovement {
    id: number;
    movement_date: string | null;
    movement_type: StockMovementType;
    movement_type_label: string;
    document_reference: string;
    quantity_in: string;
    quantity_out: string;
    balance_before: string;
    balance_after: string;
    unit_cost: string | null;
    total_cost: string | null;
    notes: string | null;
    product: { id: number; sku: string; name: string; unit: string } | null;
    branch: { id: number; code: string; name: string } | null;
    user: { id: number; name: string } | null;
}

interface DashboardMetricsPayload {
    period: DashboardPeriod;
    can_view_financials: boolean;
    kpis: DashboardKpis;
    top_products: TopProductItem[];
    daily_series: DailySeriesPoint[];
    stock_alerts: StockAlertItem[];
    recent_movements: RecentKardexMovement[];
}

interface DashboardPageProps extends Record<string, unknown> {
    metrics?: DashboardMetricsPayload;
    filters?: {
        period: string;
        from: string;
        to: string;
        branch_id: string;
    };
    periodPresets?: Array<{ value: string; label: string }>;
    availableBranches?: Array<{ id: number; code: string; name: string; is_main: boolean }>;
    selectedBranch?: { id: number; code: string; name: string } | null;
}

const DEFAULT_PRESETS = [
    { value: 'today', label: 'Hoy' },
    { value: 'yesterday', label: 'Ayer' },
    { value: 'last_7_days', label: 'Últimos 7 días' },
    { value: 'current_month', label: 'Mes actual' },
    { value: 'custom', label: 'Personalizado' },
];

function movementBadgeVariant(type: string): BadgeVariant {
    switch (type) {
        case 'purchase_received':
        case 'adjustment_in':
            return 'success';
        case 'sale_confirmed':
            return 'primary';
        case 'sale_return':
        case 'supplier_return':
            return 'warning';
        case 'sale_void':
        case 'adjustment_out':
            return 'danger';
        default:
            return 'neutral';
    }
}

export default function DashboardIndex() {
    const {
        business,
        branch,
        currency,
        metrics,
        filters,
        periodPresets = DEFAULT_PRESETS,
        availableBranches = [],
        selectedBranch,
    } = usePage<PageProps<DashboardPageProps>>().props;

    const { can } = usePermission();

    const symbol = currency?.symbol || 'C$';
    const currentPeriod = filters?.period ?? metrics?.period?.preset ?? 'last_7_days';
    const currentBranchId = filters?.branch_id ?? (branch?.id ? String(branch.id) : 'all');

    const [customFrom, setCustomFrom] = useState(filters?.from ?? metrics?.period?.from ?? '');
    const [customTo, setCustomTo] = useState(filters?.to ?? metrics?.period?.to ?? '');
    const [showCustomDates, setShowCustomDates] = useState(currentPeriod === 'custom');

    const kpis = metrics?.kpis;
    const canViewFinancials = metrics?.can_view_financials ?? false;
    const topProducts = metrics?.top_products ?? [];
    const stockAlerts = metrics?.stock_alerts ?? [];
    const recentMovements = metrics?.recent_movements ?? [];

    const chartData = useMemo(
        () =>
            (metrics?.daily_series ?? []).map((point) => ({
                ...point,
                salesNumeric: toNumber(point.sales_total, 0),
                purchasesNumeric: point.purchases_total !== undefined ? toNumber(point.purchases_total, 0) : 0,
            })),
        [metrics?.daily_series],
    );

    const navigateFilters = (next: {
        period?: string;
        from?: string;
        to?: string;
        branch_id?: string;
    }) => {
        const periodValue = next.period ?? currentPeriod;
        const params: Record<string, string> = {
            period: periodValue,
            branch_id: next.branch_id ?? currentBranchId,
        };
        if (periodValue === 'custom') {
            if (next.from ?? customFrom) {
                params.from = next.from ?? customFrom;
            }
            if (next.to ?? customTo) {
                params.to = next.to ?? customTo;
            }
        }
        router.get('/dashboard', params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handlePresetClick = (preset: string) => {
        if (preset === 'custom') {
            setShowCustomDates(true);
            return;
        }
        setShowCustomDates(false);
        navigateFilters({ period: preset });
    };

    const handleCustomApply = () => {
        navigateFilters({
            period: 'custom',
            from: customFrom,
            to: customTo,
        });
    };

    const statItems = useMemo<StatStripItem[]>(() => {
        if (!kpis) {
            return [];
        }

        const totalAlerts = kpis.low_stock_count + kpis.out_of_stock_count;

        if (canViewFinancials) {
            return [
                {
                    id: 'sales',
                    label: 'Ventas del período',
                    value: formatCurrency(kpis.sales_total, symbol),
                    subvalue: `Ref. USD $${formatCurrency(kpis.sales_total_usd, '').trim()}`,
                    icon: <TrendingUp className="h-4 w-4" strokeWidth={1.75} />,
                    tone: 'primary',
                },
                {
                    id: 'transactions',
                    label: 'Transacciones confirmadas',
                    value: kpis.sales_count.toLocaleString('es-NI'),
                    subvalue:
                        kpis.voided_sales_count > 0
                            ? `Ticket prom. ${formatCurrency(kpis.average_ticket, symbol)} · ${kpis.voided_sales_count} anulada(s)`
                            : `Ticket promedio ${formatCurrency(kpis.average_ticket, symbol)}`,
                    icon: <ReceiptText className="h-4 w-4" strokeWidth={1.75} />,
                    tone: 'default',
                },
                {
                    id: 'purchases',
                    label: 'Compras recibidas',
                    value: formatCurrency(kpis.purchases_total ?? '0.00', symbol),
                    subvalue: `${kpis.purchases_count ?? 0} recepción(es) en período`,
                    icon: <Truck className="h-4 w-4" strokeWidth={1.75} />,
                    tone: 'accent',
                    href: can('purchases.view') ? '/purchases' : undefined,
                },
                {
                    id: 'inventory-value',
                    label: 'Valor del inventario',
                    value: formatCurrency(kpis.inventory_value ?? '0.00', symbol),
                    subvalue: `${formatQuantity(kpis.inventory_units_total)} und · ${kpis.tracked_skus_count} registros`,
                    icon: <Boxes className="h-4 w-4" strokeWidth={1.75} />,
                    tone: 'default',
                    href: can('inventory.view') ? '/inventory' : undefined,
                },
                {
                    id: 'alerts',
                    label: 'Alertas de existencias',
                    value: totalAlerts.toLocaleString('es-NI'),
                    subvalue: `${kpis.out_of_stock_count} agotado(s) · ${kpis.low_stock_count} stock bajo`,
                    icon: <AlertTriangle className="h-4 w-4" strokeWidth={1.75} />,
                    tone:
                        kpis.out_of_stock_count > 0
                            ? 'danger'
                            : kpis.low_stock_count > 0
                              ? 'warning'
                              : 'success',
                    href: can('reports.view') ? '/reports?type=inventory_low' : undefined,
                },
            ];
        }

        // Limited operational dashboard (vendedor: sales, transactions, stock alerts — no purchase/inventory cost)
        return [
            {
                id: 'sales',
                label: 'Ventas del período',
                value: formatCurrency(kpis.sales_total, symbol),
                subvalue: `Ref. USD $${formatCurrency(kpis.sales_total_usd, '').trim()}`,
                icon: <TrendingUp className="h-4 w-4" strokeWidth={1.75} />,
                tone: 'primary',
            },
            {
                id: 'transactions',
                label: 'Transacciones confirmadas',
                value: kpis.sales_count.toLocaleString('es-NI'),
                subvalue: `Ticket promedio ${formatCurrency(kpis.average_ticket, symbol)}`,
                icon: <ReceiptText className="h-4 w-4" strokeWidth={1.75} />,
                tone: 'default',
            },
            {
                id: 'low-stock',
                label: 'Stock bajo',
                value: kpis.low_stock_count.toLocaleString('es-NI'),
                subvalue: 'Por debajo o igual al mínimo',
                icon: <AlertTriangle className="h-4 w-4" strokeWidth={1.75} />,
                tone: kpis.low_stock_count > 0 ? 'warning' : 'success',
            },
            {
                id: 'out-of-stock',
                label: 'Productos agotados',
                value: kpis.out_of_stock_count.toLocaleString('es-NI'),
                subvalue: 'Sin disponibilidad en mostrador',
                icon: <PackageX className="h-4 w-4" strokeWidth={1.75} />,
                tone: kpis.out_of_stock_count > 0 ? 'danger' : 'success',
            },
        ];
    }, [can, canViewFinancials, kpis, symbol]);

    const topProductColumns: EditorialColumn<TopProductItem>[] = [
        {
            key: 'rank',
            header: '#',
            width: '44px',
            align: 'center',
            mono: true,
            hideOnMobile: true,
            render: (row) => (
                <span className="inline-flex h-6 w-6 items-center justify-center rounded-md bg-surface-subtle text-xs font-semibold text-ink-muted">
                    {row.rank}
                </span>
            ),
        },
        {
            key: 'product',
            header: 'Producto',
            isPrimary: true,
            render: (row) => (
                <ProductCell
                    name={row.name}
                    sku={row.sku}
                    subtitle={`${row.transactions_count} venta(s)`}
                />
            ),
        },
        {
            key: 'units',
            header: 'Unidades',
            align: 'right',
            mono: true,
            mobileLabel: 'Unidades',
            render: (row) => (
                <span>
                    {formatQuantity(row.units_sold)}{' '}
                    <span className="text-xs text-ink-muted">{row.unit}</span>
                </span>
            ),
        },
        {
            key: 'total',
            header: 'Facturado',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => (
                <div className="space-y-1">
                    <div className="font-semibold text-ink">
                        {formatCurrency(row.total_amount, symbol)}
                    </div>
                    <div className="ml-auto flex items-center justify-end gap-2">
                        <div className="h-1.5 w-16 overflow-hidden rounded-full bg-surface-subtle">
                            <div
                                className="h-full rounded-full bg-primary"
                                style={{
                                    width: `${Math.min(100, Math.max(4, toNumber(row.share_percent, 0)))}%`,
                                }}
                            />
                        </div>
                        <span className="text-[11px] text-ink-muted">
                            {formatPercent(row.share_percent, 1)}
                        </span>
                    </div>
                </div>
            ),
        },
    ];

    const movementColumns: EditorialColumn<RecentKardexMovement>[] = [
        {
            key: 'date',
            header: 'Fecha y hora',
            mono: true,
            mobileLabel: 'Fecha',
            render: (row) => (
                <span className="whitespace-nowrap text-xs text-ink-muted">
                    {formatDateTime(row.movement_date)}
                </span>
            ),
        },
        {
            key: 'product',
            header: 'Producto',
            isPrimary: true,
            render: (row) => (
                <ProductCell
                    name={row.product?.name ?? 'Producto'}
                    sku={row.product?.sku}
                    subtitle={currentBranchId === 'all' ? row.branch?.name : undefined}
                />
            ),
        },
        {
            key: 'type',
            header: 'Movimiento',
            align: 'center',
            mobileLabel: 'Tipo',
            render: (row) => (
                <Badge variant={movementBadgeVariant(row.movement_type)} size="sm" dot>
                    {row.movement_type_label}
                </Badge>
            ),
        },
        {
            key: 'ref',
            header: 'Referencia',
            mono: true,
            mobileLabel: 'Doc.',
            render: (row) => (
                <span className="text-xs font-medium text-ink">{row.document_reference}</span>
            ),
        },
        {
            key: 'in',
            header: 'Entrada',
            align: 'right',
            mono: true,
            mobileLabel: 'Entrada',
            render: (row) =>
                toNumber(row.quantity_in) > 0 ? (
                    <span className="font-semibold text-success">
                        +{formatQuantity(row.quantity_in)}
                    </span>
                ) : (
                    <span className="text-ink-subtle">—</span>
                ),
        },
        {
            key: 'out',
            header: 'Salida',
            align: 'right',
            mono: true,
            mobileLabel: 'Salida',
            render: (row) =>
                toNumber(row.quantity_out) > 0 ? (
                    <span className="font-semibold text-danger">
                        -{formatQuantity(row.quantity_out)}
                    </span>
                ) : (
                    <span className="text-ink-subtle">—</span>
                ),
        },
        {
            key: 'balance',
            header: 'Saldo',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => (
                <span className="font-semibold text-ink">
                    {formatQuantity(row.balance_after)}
                </span>
            ),
        },
        {
            key: 'user',
            header: 'Responsable',
            hideOnMobile: true,
            render: (row) => (
                <span className="text-xs text-ink-muted">{row.user?.name ?? '—'}</span>
            ),
        },
    ];

    const scopeLabel = selectedBranch
        ? `${selectedBranch.name} (${selectedBranch.code})`
        : currentBranchId === 'all'
          ? 'Todas las sucursales'
          : branch?.name || 'Sucursal activa';

    const dateRangeLabel = metrics?.period
        ? `${formatDate(metrics.period.from)} — ${formatDate(metrics.period.to)}`
        : '';

    return (
        <AppLayout title="Panel Operativo">
            <div className="space-y-6">
                <PageHeader
                    title="Panel Operativo"
                    subtitle={`${business?.name ?? 'TechNiPos'} · ${scopeLabel}${dateRangeLabel ? ` · ${dateRangeLabel}` : ''}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {can('reports.view') && (
                                <Link href="/reports">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        leftIcon={<BarChart3 className="h-4 w-4" strokeWidth={1.75} />}
                                    >
                                        Reportes
                                    </Button>
                                </Link>
                            )}
                            {can('sales.create') && (
                                <Link href="/pos">
                                    <Button
                                        variant="accent"
                                        size="sm"
                                        leftIcon={<ShoppingBag className="h-4 w-4" strokeWidth={1.75} />}
                                    >
                                        Ir al POS
                                    </Button>
                                </Link>
                            )}
                        </div>
                    }
                />

                {/* Editorial Period & Branch Filter Bar */}
                <section
                    aria-label="Filtros de período y sucursal"
                    className="flex flex-col gap-3 border-y border-border bg-surface px-4 py-3 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="mr-1.5 inline-flex items-center gap-1.5 text-xs font-medium uppercase tracking-[0.06em] text-ink-muted">
                            <Calendar className="h-3.5 w-3.5" strokeWidth={1.75} />
                            Período
                        </span>
                        {periodPresets.map((preset) => {
                            const active =
                                preset.value === 'custom'
                                    ? showCustomDates || currentPeriod === 'custom'
                                    : !showCustomDates && currentPeriod === preset.value;
                            return (
                                <button
                                    key={preset.value}
                                    type="button"
                                    onClick={() => handlePresetClick(preset.value)}
                                    className={cn(
                                        'rounded-lg px-3 py-1.5 text-xs font-medium transition-colors',
                                        active
                                            ? 'bg-primary text-on-primary'
                                            : 'text-ink-muted hover:bg-surface-subtle hover:text-ink',
                                    )}
                                >
                                    {preset.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {availableBranches.length > 1 && (
                            <div className="w-56">
                                <Select
                                    size="sm"
                                    aria-label="Filtrar por sucursal"
                                    value={currentBranchId}
                                    onChange={(e) =>
                                        navigateFilters({ branch_id: e.target.value })
                                    }
                                    options={[
                                        { value: 'all', label: 'Todas las sucursales' },
                                        ...availableBranches.map((b) => ({
                                            value: String(b.id),
                                            label: `${b.name} (${b.code})`,
                                        })),
                                    ]}
                                />
                            </div>
                        )}
                    </div>
                </section>

                {/* Custom Date Range Strip */}
                {showCustomDates && (
                    <section className="flex flex-wrap items-end gap-3 border-b border-border bg-surface-subtle/60 px-4 py-3">
                        <div className="w-44">
                            <Input
                                label="Desde"
                                type="date"
                                size="sm"
                                value={customFrom}
                                onChange={(e) => setCustomFrom(e.target.value)}
                            />
                        </div>
                        <div className="w-44">
                            <Input
                                label="Hasta"
                                type="date"
                                size="sm"
                                value={customTo}
                                onChange={(e) => setCustomTo(e.target.value)}
                            />
                        </div>
                        <Button size="sm" variant="primary" onClick={handleCustomApply}>
                            Aplicar rango
                        </Button>
                    </section>
                )}

                {/* Primary Editorial KPI Strip */}
                {statItems.length > 0 && (
                    <StatStrip
                        items={statItems}
                        columns={canViewFinancials ? 5 : 4}
                    />
                )}

                {/* Daily Sales & Purchases Chart */}
                <section className="border-y border-border bg-surface">
                    <div className="flex flex-col gap-1 border-b border-border px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="font-display text-base font-semibold text-ink">
                                Evolución diaria de ventas
                            </h2>
                            <p className="text-xs text-ink-muted">
                                {canViewFinancials
                                    ? 'Facturación confirmada (Bosque) frente a compras recibidas (Terracota).'
                                    : 'Facturación diaria confirmada excluyendo ventas anuladas.'}
                            </p>
                        </div>
                        <div className="flex items-center gap-4 text-xs text-ink-muted">
                            <span className="inline-flex items-center gap-1.5">
                                <span
                                    className="h-2.5 w-2.5 rounded-sm"
                                    style={{ backgroundColor: '#193B32' }}
                                />
                                Ventas ({symbol})
                            </span>
                            {canViewFinancials && (
                                <span className="inline-flex items-center gap-1.5">
                                    <span
                                        className="h-2.5 w-2.5 rounded-sm"
                                        style={{ backgroundColor: '#D17B57' }}
                                    />
                                    Compras recibidas ({symbol})
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="px-4 py-5 sm:px-5">
                        {chartData.length === 0 ? (
                            <EmptyState
                                compact
                                icon={<BarChart3 className="h-7 w-7" strokeWidth={1.5} />}
                                title="Sin datos para graficar"
                                description="No existen ventas confirmadas en el período seleccionado."
                            />
                        ) : (
                            <div className="h-64 w-full">
                                <ResponsiveContainer width="100%" height="100%">
                                    <ComposedChart
                                        data={chartData}
                                        margin={{ top: 8, right: 12, left: 4, bottom: 0 }}
                                    >
                                        <CartesianGrid
                                            strokeDasharray="3 3"
                                            vertical={false}
                                            stroke="var(--color-border)"
                                        />
                                        <XAxis
                                            dataKey="label"
                                            tick={{ fontSize: 11, fill: 'var(--color-ink-muted)' }}
                                            axisLine={{ stroke: 'var(--color-border)' }}
                                            tickLine={false}
                                        />
                                        <YAxis
                                            tick={{ fontSize: 11, fill: 'var(--color-ink-muted)' }}
                                            axisLine={false}
                                            tickLine={false}
                                            width={72}
                                            tickFormatter={(val: number) =>
                                                `${symbol} ${val.toLocaleString('es-NI')}`
                                            }
                                        />
                                        <Tooltip
                                            cursor={{ fill: 'rgba(25, 59, 50, 0.06)' }}
                                            contentStyle={{
                                                backgroundColor: 'var(--color-surface)',
                                                borderColor: 'var(--color-border)',
                                                borderRadius: '8px',
                                                fontSize: '12px',
                                            }}
                                            formatter={(value: unknown, name: unknown) => {
                                                const num = toNumber(value as string | number, 0);
                                                const label =
                                                    name === 'salesNumeric'
                                                        ? 'Ventas confirmadas'
                                                        : 'Compras recibidas';
                                                return [formatCurrency(num, symbol), label];
                                            }}
                                            labelFormatter={(label: unknown) => `Fecha: ${String(label)}`}
                                        />
                                        <Area
                                            type="monotone"
                                            dataKey="salesNumeric"
                                            fill="#D9E5DA"
                                            fillOpacity={0.35}
                                            stroke="none"
                                            tooltipType="none"
                                        />
                                        <Bar
                                            dataKey="salesNumeric"
                                            name="salesNumeric"
                                            fill="#193B32"
                                            radius={[4, 4, 0, 0]}
                                            maxBarSize={42}
                                        />
                                        {canViewFinancials && (
                                            <Bar
                                                dataKey="purchasesNumeric"
                                                name="purchasesNumeric"
                                                fill="#D17B57"
                                                radius={[4, 4, 0, 0]}
                                                maxBarSize={26}
                                            />
                                        )}
                                    </ComposedChart>
                                </ResponsiveContainer>
                            </div>
                        )}
                    </div>
                </section>

                {/* Split Section: Top 5 Products + Stock Alerts */}
                <section className="grid grid-cols-1 border-y border-border bg-surface lg:grid-cols-12 lg:divide-x lg:divide-border">
                    {/* Top 5 Products */}
                    <div className="lg:col-span-7">
                        <div className="flex items-center justify-between border-b border-border px-5 py-3.5">
                            <div>
                                <h2 className="font-display text-base font-semibold text-ink">
                                    Top 5 productos más vendidos
                                </h2>
                                <p className="text-xs text-ink-muted">
                                    Unidades base y monto facturado en el período activo.
                                </p>
                            </div>
                            {can('reports.view') && (
                                <Link
                                    href="/reports?type=top_products"
                                    className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                >
                                    Ranking completo
                                    <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                                </Link>
                            )}
                        </div>

                        <EditorialTable
                            className="border-y-0"
                            columns={topProductColumns}
                            data={topProducts}
                            rowKey={(row) => row.product_id}
                            emptyTitle="Sin ventas en el período"
                            emptyDescription="Los productos más vendidos aparecerán al confirmar transacciones."
                        />
                    </div>

                    {/* Stock Alerts */}
                    <div className="border-t border-border lg:col-span-5 lg:border-t-0">
                        <div className="flex items-center justify-between border-b border-border px-5 py-3.5">
                            <div>
                                <h2 className="font-display text-base font-semibold text-ink">
                                    Alertas de inventario
                                </h2>
                                <p className="text-xs text-ink-muted">
                                    Artículos agotados o en nivel mínimo de reposición.
                                </p>
                            </div>
                            {can('reports.view') && (
                                <Link
                                    href="/reports?type=inventory_low"
                                    className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                >
                                    Ver reporte
                                    <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                                </Link>
                            )}
                        </div>

                        {stockAlerts.length === 0 ? (
                            <EmptyState
                                compact
                                icon={<Boxes className="h-7 w-7" strokeWidth={1.5} />}
                                title="Existencias saludables"
                                description="Todos los productos activos superan su stock mínimo configurado."
                            />
                        ) : (
                            <ul className="divide-y divide-border">
                                {stockAlerts.map((alert) => {
                                    const isOut = alert.status === 'out_of_stock';
                                    return (
                                        <li
                                            key={`${alert.branch_id}-${alert.product_id}`}
                                            className="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-surface-subtle/70"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center gap-2">
                                                    <span className="truncate text-sm font-medium text-ink">
                                                        {alert.name}
                                                    </span>
                                                    <Badge
                                                        variant={isOut ? 'danger' : 'warning'}
                                                        size="sm"
                                                        dot
                                                    >
                                                        {isOut ? 'Agotado' : 'Stock bajo'}
                                                    </Badge>
                                                </div>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-ink-muted">
                                                    <span className="font-mono-num">{alert.sku}</span>
                                                    {currentBranchId === 'all' && alert.branch_code && (
                                                        <span>· {alert.branch_name}</span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="shrink-0 text-right font-mono-num">
                                                <div
                                                    className={cn(
                                                        'text-sm font-semibold',
                                                        isOut ? 'text-danger' : 'text-warning',
                                                    )}
                                                >
                                                    {formatQuantity(alert.quantity)} {alert.unit}
                                                </div>
                                                <div className="text-[11px] text-ink-muted">
                                                    Mín: {formatQuantity(alert.minimum_stock)}
                                                </div>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </div>
                </section>

                {/* Last 10 Inventory Movements (Kardex) */}
                <section className="border-y border-border bg-surface">
                    <div className="flex items-center justify-between border-b border-border px-5 py-3.5">
                        <div>
                            <h2 className="font-display text-base font-semibold text-ink">
                                Últimos movimientos de inventario
                            </h2>
                            <p className="text-xs text-ink-muted">
                                Bitácora cronológica reciente del Kardex inmutable (últimos 10 registros).
                            </p>
                        </div>
                        {can('kardex.view') && (
                            <Link
                                href="/kardex"
                                className="inline-flex items-center gap-1.5 text-xs font-medium text-primary hover:underline"
                            >
                                <ArrowLeftRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                                Abrir Kardex completo
                            </Link>
                        )}
                    </div>

                    <EditorialTable
                        className="border-y-0"
                        columns={movementColumns}
                        data={recentMovements}
                        rowKey={(row) => row.id}
                        emptyTitle="Sin movimientos registrados"
                        emptyDescription="Cada venta confirmada, compra recibida o ajuste autorizado aparecerá aquí."
                    />
                </section>
            </div>
        </AppLayout>
    );
}
