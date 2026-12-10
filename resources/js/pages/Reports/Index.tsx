import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    BarChart3,
    Boxes,
    Calendar,
    FileSpreadsheet,
    FileText,
    Lock,
    Package,
    ReceiptText,
    TrendingUp,
    Trophy,
    Truck,
} from 'lucide-react';
import {
    Area,
    Bar,
    BarChart,
    CartesianGrid,
    ComposedChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    EditorialTable,
    Input,
    PageHeader,
    Select,
    StatStrip,
    type BadgeVariant,
    type EditorialColumn,
    type StatStripItem,
    type StatTone,
} from '@/components';
import { usePermission } from '@/hooks/usePermission';
import { cn } from '@/services/cn';
import {
    formatCurrency,
    formatDate,
    formatDateTime,
    formatNumber,
    formatPercent,
    formatQuantity,
    toNumber,
} from '@/services/format';
import type { PageProps } from '@/types';

interface ReportTabMeta {
    type: string;
    title: string;
    short_title: string;
    subtitle: string;
    group: string;
    uses_date_range: boolean;
}

interface ReportSummaryItem {
    key: string;
    label: string;
    value: string | number;
    subvalue?: string;
    format: 'currency' | 'quantity' | 'integer' | 'percent' | 'text';
    tone?: StatTone;
}

interface ReportColumnMeta {
    key: string;
    label: string;
    align: 'left' | 'right' | 'center';
    format:
        | 'text'
        | 'mono'
        | 'datetime'
        | 'date'
        | 'currency'
        | 'quantity'
        | 'integer'
        | 'percent'
        | 'badge'
        | 'signed_in'
        | 'signed_out';
}

interface ReportChartPayload {
    kind: 'period_daily' | 'top_products' | 'estimated_profit';
    data: Array<Record<string, string | number>>;
}

interface ReportPayload {
    type: string;
    title: string;
    subtitle: string;
    period: {
        from: string;
        to: string;
        uses_date_range: boolean;
    };
    currency: {
        code: string;
        symbol: string;
        secondary_code: string;
        exchange_rate: string;
    };
    summary: ReportSummaryItem[];
    columns: ReportColumnMeta[];
    rows: Array<Record<string, unknown>>;
    totals: Record<string, string | number>;
    chart: ReportChartPayload | null;
    meta?: Record<string, unknown>;
}

interface ReportFilters {
    type: string;
    from: string;
    to: string;
    branch_id: string;
    product_id: string;
    movement_type: string;
    status: string;
    limit: string;
}

interface ReportsPageProps extends Record<string, unknown> {
    report: ReportPayload;
    availableReports: ReportTabMeta[];
    products: Array<{ id: number; sku: string; name: string; barcode: string | null }>;
    movementTypes: Array<{ value: string; label: string }>;
    availableBranches: Array<{ id: number; code: string; name: string; is_main: boolean }>;
    canExport: boolean;
    canViewProfit: boolean;
    filters: ReportFilters;
}

function tabIcon(type: string) {
    const cls = 'h-3.5 w-3.5 shrink-0';
    switch (type) {
        case 'daily_sales':
            return <ReceiptText className={cls} strokeWidth={1.75} />;
        case 'period_sales':
            return <BarChart3 className={cls} strokeWidth={1.75} />;
        case 'sales_by_product':
            return <Package className={cls} strokeWidth={1.75} />;
        case 'top_products':
            return <Trophy className={cls} strokeWidth={1.75} />;
        case 'purchases':
            return <Truck className={cls} strokeWidth={1.75} />;
        case 'inventory_current':
            return <Boxes className={cls} strokeWidth={1.75} />;
        case 'inventory_low':
            return <AlertTriangle className={cls} strokeWidth={1.75} />;
        case 'kardex':
            return <ArrowLeftRight className={cls} strokeWidth={1.75} />;
        case 'estimated_profit':
            return <TrendingUp className={cls} strokeWidth={1.75} />;
        default:
            return <BarChart3 className={cls} strokeWidth={1.75} />;
    }
}

function resolveBadgeVariant(row: Record<string, unknown>, label: string): BadgeVariant {
    const status = String(row.status ?? row.movement_type ?? '').toLowerCase();
    switch (status) {
        case 'received':
        case 'ok':
        case 'purchase_received':
        case 'adjustment_in':
            return 'success';
        case 'pending':
        case 'low_stock':
        case 'sale_return':
        case 'supplier_return':
            return 'warning';
        case 'cancelled':
        case 'out_of_stock':
        case 'sale_void':
        case 'adjustment_out':
            return 'danger';
        case 'sale_confirmed':
            return 'primary';
        default:
            if (label.toLowerCase().includes('agotado')) return 'danger';
            if (label.toLowerCase().includes('bajo')) return 'warning';
            if (label.toLowerCase().includes('óptimo')) return 'success';
            return 'neutral';
    }
}

function isoDateOffset(daysAgo: number): string {
    const d = new Date();
    d.setDate(d.getDate() - daysAgo);
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function firstDayOfCurrentMonth(): string {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    return `${y}-${m}-01`;
}

export default function ReportsIndex() {
    const {
        currency,
        report,
        availableReports = [],
        products = [],
        movementTypes = [],
        availableBranches = [],
        canExport,
        canViewProfit,
        filters,
    } = usePage<PageProps<ReportsPageProps>>().props;

    const { can } = usePermission();
    const symbol = report?.currency?.symbol || currency?.symbol || 'C$';

    // Double-gate profit report and export buttons on frontend as well as backend
    const allowProfit = canViewProfit && can('reports.profit');
    const allowExport = canExport && can('reports.export');

    const visibleTabs = useMemo(
        () =>
            availableReports.filter(
                (tab) => tab.type !== 'estimated_profit' || allowProfit,
            ),
        [availableReports, allowProfit],
    );

    const activeType = filters?.type || report?.type || 'daily_sales';
    const [from, setFrom] = useState(filters?.from ?? report?.period?.from ?? '');
    const [to, setTo] = useState(filters?.to ?? report?.period?.to ?? '');
    const [branchId, setBranchId] = useState(filters?.branch_id ?? 'all');
    const [productId, setProductId] = useState(filters?.product_id ?? '');
    const [movementType, setMovementType] = useState(filters?.movement_type ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const [limit, setLimit] = useState(filters?.limit ?? '20');

    const navigateReport = (overrides?: Partial<ReportFilters>) => {
        const next: ReportFilters = {
            type: overrides?.type ?? activeType,
            from: overrides?.from ?? from,
            to: overrides?.to ?? to,
            branch_id: overrides?.branch_id ?? branchId,
            product_id: overrides?.product_id ?? productId,
            movement_type: overrides?.movement_type ?? movementType,
            status: overrides?.status ?? status,
            limit: overrides?.limit ?? limit,
        };

        const params: Record<string, string> = {
            type: next.type,
            branch_id: next.branch_id,
        };
        if (next.from) params.from = next.from;
        if (next.to) params.to = next.to;
        if (next.product_id) params.product_id = next.product_id;
        if (next.movement_type && next.type === 'kardex') params.movement_type = next.movement_type;
        if (next.status && next.type === 'purchases') params.status = next.status;
        if (next.limit && next.type === 'top_products') params.limit = next.limit;

        router.get('/reports', params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleQuickRange = (nextFrom: string, nextTo: string) => {
        setFrom(nextFrom);
        setTo(nextTo);
        navigateReport({ from: nextFrom, to: nextTo });
    };

    const buildExportUrl = (format: 'pdf' | 'excel') => {
        const params = new URLSearchParams();
        if (from) params.set('from', from);
        if (to) params.set('to', to);
        if (branchId) params.set('branch_id', branchId);
        if (productId) params.set('product_id', productId);
        if (movementType && activeType === 'kardex') params.set('movement_type', movementType);
        if (status && activeType === 'purchases') params.set('status', status);
        if (limit && activeType === 'top_products') params.set('limit', limit);
        const qs = params.toString();
        return `/reports/export/${encodeURIComponent(activeType)}/${format}${qs ? `?${qs}` : ''}`;
    };

    const formatSummaryValue = (item: ReportSummaryItem): string => {
        switch (item.format) {
            case 'currency':
                return formatCurrency(item.value, symbol);
            case 'quantity':
                return formatQuantity(item.value);
            case 'integer':
                return formatNumber(item.value, 0);
            case 'percent':
                return formatPercent(item.value, 1);
            default:
                return String(item.value ?? '—');
        }
    };

    const statItems = useMemo<StatStripItem[]>(
        () =>
            (report?.summary ?? []).map((item) => ({
                id: item.key,
                label: item.label,
                value: formatSummaryValue(item),
                subvalue: item.subvalue,
                tone: item.tone ?? 'default',
                mono: item.format !== 'text',
            })),
        [report?.summary, symbol],
    );

    const tableColumns = useMemo<EditorialColumn<Record<string, unknown>>[]>(() => {
        const cols = report?.columns ?? [];
        return cols.map((col, idx) => {
            const isMono = [
                'mono',
                'currency',
                'quantity',
                'integer',
                'percent',
                'datetime',
                'date',
                'signed_in',
                'signed_out',
            ].includes(col.format);

            return {
                key: col.key,
                header: col.label,
                align: col.align,
                mono: isMono,
                isPrimary: col.key === 'product_name' || (idx === 0 && !cols.some((c) => c.key === 'product_name')),
                isPrimaryMetric:
                    col.key === 'total' ||
                    col.key === 'total_amount' ||
                    col.key === 'inventory_value' ||
                    col.key === 'profit' ||
                    col.key === 'restock_cost' ||
                    col.key === 'balance_after',
                mobileLabel: col.label,
                render: (row) => {
                    const raw = row[col.key];
                    if (raw === null || raw === undefined || raw === '') {
                        return <span className="text-ink-subtle">—</span>;
                    }

                    switch (col.format) {
                        case 'currency':
                            return (
                                <span
                                    className={cn(
                                        'whitespace-nowrap',
                                        col.key === 'profit' &&
                                            (toNumber(raw as string) >= 0
                                                ? 'font-semibold text-success'
                                                : 'font-semibold text-danger'),
                                        (col.key === 'total' ||
                                            col.key === 'total_amount' ||
                                            col.key === 'inventory_value') &&
                                            'font-semibold text-ink',
                                    )}
                                >
                                    {formatCurrency(raw as string | number, symbol)}
                                </span>
                            );
                        case 'quantity':
                            return (
                                <span className="whitespace-nowrap">
                                    {formatQuantity(raw as string | number)}
                                </span>
                            );
                        case 'signed_in':
                            return toNumber(raw as string) > 0 ? (
                                <span className="whitespace-nowrap font-semibold text-success">
                                    +{formatQuantity(raw as string)}
                                </span>
                            ) : (
                                <span className="text-ink-subtle">—</span>
                            );
                        case 'signed_out':
                            return toNumber(raw as string) > 0 ? (
                                <span className="whitespace-nowrap font-semibold text-danger">
                                    -{formatQuantity(raw as string)}
                                </span>
                            ) : (
                                <span className="text-ink-subtle">—</span>
                            );
                        case 'integer':
                            return (
                                <span className="whitespace-nowrap">
                                    {formatNumber(raw as string | number, 0)}
                                </span>
                            );
                        case 'percent':
                            return (
                                <span className="whitespace-nowrap">
                                    {formatPercent(raw as string | number, 1)}
                                </span>
                            );
                        case 'datetime':
                            return (
                                <span className="whitespace-nowrap text-xs text-ink-muted">
                                    {formatDateTime(String(raw))}
                                </span>
                            );
                        case 'date':
                            return (
                                <span className="whitespace-nowrap text-xs text-ink-muted">
                                    {formatDate(String(raw))}
                                </span>
                            );
                        case 'mono':
                            return (
                                <span className="whitespace-nowrap text-xs font-medium text-ink">
                                    {String(raw)}
                                </span>
                            );
                        case 'badge': {
                            const label = String(raw);
                            return (
                                <Badge variant={resolveBadgeVariant(row, label)} size="sm" dot>
                                    {label}
                                </Badge>
                            );
                        }
                        default:
                            return (
                                <span
                                    className={cn(
                                        col.key === 'product_name' && 'font-medium text-ink',
                                    )}
                                >
                                    {String(raw)}
                                </span>
                            );
                    }
                },
            };
        });
    }, [report?.columns, symbol]);

    const supportsProductFilter = [
        'daily_sales',
        'sales_by_product',
        'purchases',
        'inventory_current',
        'inventory_low',
        'kardex',
        'estimated_profit',
    ].includes(activeType);

    const chartData = useMemo(() => {
        if (!report?.chart?.data) {
            return [];
        }
        return report.chart.data.map((d) => ({
            ...d,
            totalNum: toNumber(d.total ?? d.total_amount ?? d.revenue, 0),
            profitNum: toNumber(d.profit, 0),
            costNum: toNumber(d.cost, 0),
            txNum: toNumber(d.transactions, 0),
        }));
    }, [report?.chart]);

    const totalsEntries = useMemo(() => {
        if (!report?.totals || Object.keys(report.totals).length === 0) {
            return [];
        }
        return report.columns
            .filter(
                (col) =>
                    report.totals[col.key] !== undefined &&
                    report.totals[col.key] !== '' &&
                    ['currency', 'quantity', 'integer', 'percent', 'signed_in', 'signed_out'].includes(
                        col.format,
                    ),
            )
            .map((col) => {
                const raw = report.totals[col.key];
                let formatted = String(raw);
                if (col.format === 'currency') formatted = formatCurrency(raw, symbol);
                else if (col.format === 'quantity') formatted = formatQuantity(raw);
                else if (col.format === 'signed_in') formatted = `+${formatQuantity(raw)}`;
                else if (col.format === 'signed_out') formatted = `-${formatQuantity(raw)}`;
                else if (col.format === 'integer') formatted = formatNumber(raw, 0);
                else if (col.format === 'percent') formatted = formatPercent(raw, 1);

                return {
                    key: col.key,
                    label: col.label,
                    value: formatted,
                };
            });
    }, [report?.columns, report?.totals, symbol]);

    return (
        <AppLayout title="Reportes Comerciales">
            <div className="space-y-5">
                <PageHeader
                    title="Reportes Comerciales"
                    subtitle={report?.subtitle || 'Análisis de ventas, compras, inventario, Kardex y rentabilidad.'}
                    actions={
                        allowExport ? (
                            <div className="flex flex-wrap items-center gap-2">
                                <a href={buildExportUrl('pdf')}>
                                    <Button
                                        variant="primary"
                                        size="sm"
                                        leftIcon={<FileText className="h-4 w-4" strokeWidth={1.75} />}
                                    >
                                        Exportar PDF
                                    </Button>
                                </a>
                                <a href={buildExportUrl('excel')}>
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        leftIcon={<FileSpreadsheet className="h-4 w-4" strokeWidth={1.75} />}
                                    >
                                        Exportar Excel
                                    </Button>
                                </a>
                            </div>
                        ) : undefined
                    }
                />

                {/* Editorial Report Tabs (All 9 PRD Reports; estimated_profit gated by reports.profit) */}
                <nav
                    aria-label="Catálogo de reportes"
                    className="overflow-x-auto border-y border-border bg-surface"
                >
                    <div className="flex min-w-max items-center divide-x divide-border">
                        {visibleTabs.map((tab) => {
                            const isActive = tab.type === activeType;
                            return (
                                <button
                                    key={tab.type}
                                    type="button"
                                    onClick={() => navigateReport({ type: tab.type })}
                                    className={cn(
                                        'inline-flex items-center gap-2 border-b-2 px-4 py-3 text-xs font-medium whitespace-nowrap transition-colors',
                                        isActive
                                            ? 'border-primary bg-secondary-soft/50 text-primary font-semibold'
                                            : 'border-transparent text-ink-muted hover:bg-surface-subtle hover:text-ink',
                                    )}
                                >
                                    {tabIcon(tab.type)}
                                    <span>{tab.short_title}</span>
                                </button>
                            );
                        })}
                    </div>
                </nav>

                {/* Filter Controls Strip */}
                <section
                    aria-label="Filtros del reporte"
                    className="border-y border-border bg-surface px-4 py-4 space-y-3"
                >
                    {report?.period?.uses_date_range && (
                        <div className="flex flex-wrap items-center gap-1.5 border-b border-border/70 pb-3">
                            <span className="mr-1.5 inline-flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-muted">
                                <Calendar className="h-3.5 w-3.5" strokeWidth={1.75} />
                                Rango rápido
                            </span>
                            {[
                                { label: 'Hoy', from: isoDateOffset(0), to: isoDateOffset(0) },
                                { label: 'Últimos 7 días', from: isoDateOffset(6), to: isoDateOffset(0) },
                                { label: 'Últimos 30 días', from: isoDateOffset(29), to: isoDateOffset(0) },
                                { label: 'Mes actual', from: firstDayOfCurrentMonth(), to: isoDateOffset(0) },
                            ].map((preset) => {
                                const selected = from === preset.from && to === preset.to;
                                return (
                                    <button
                                        key={preset.label}
                                        type="button"
                                        onClick={() => handleQuickRange(preset.from, preset.to)}
                                        className={cn(
                                            'rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
                                            selected
                                                ? 'bg-primary text-on-primary'
                                                : 'bg-surface-subtle text-ink-muted hover:text-ink',
                                        )}
                                    >
                                        {preset.label}
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        {report?.period?.uses_date_range && (
                            <>
                                <div>
                                    <Input
                                        label="Desde"
                                        type="date"
                                        size="sm"
                                        value={from}
                                        onChange={(e) => setFrom(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Input
                                        label="Hasta"
                                        type="date"
                                        size="sm"
                                        value={to}
                                        onChange={(e) => setTo(e.target.value)}
                                    />
                                </div>
                            </>
                        )}

                        <div>
                            <Select
                                label="Sucursal"
                                size="sm"
                                value={branchId}
                                onChange={(e) => {
                                    setBranchId(e.target.value);
                                    navigateReport({ branch_id: e.target.value });
                                }}
                                options={[
                                    { value: 'all', label: 'Todas las sucursales' },
                                    ...availableBranches.map((b) => ({
                                        value: String(b.id),
                                        label: `${b.name} (${b.code})`,
                                    })),
                                ]}
                            />
                        </div>

                        {supportsProductFilter && (
                            <div className="lg:col-span-2">
                                <Select
                                    label="Producto"
                                    size="sm"
                                    value={productId}
                                    onChange={(e) => {
                                        setProductId(e.target.value);
                                        navigateReport({ product_id: e.target.value });
                                    }}
                                    options={[
                                        { value: '', label: 'Todos los productos' },
                                        ...products.map((p) => ({
                                            value: String(p.id),
                                            label: `${p.sku} · ${p.name}`,
                                        })),
                                    ]}
                                />
                            </div>
                        )}

                        {activeType === 'kardex' && (
                            <div>
                                <Select
                                    label="Tipo de movimiento"
                                    size="sm"
                                    value={movementType}
                                    onChange={(e) => {
                                        setMovementType(e.target.value);
                                        navigateReport({ movement_type: e.target.value });
                                    }}
                                    options={[
                                        { value: '', label: 'Todos' },
                                        ...movementTypes.map((m) => ({
                                            value: m.value,
                                            label: m.label,
                                        })),
                                    ]}
                                />
                            </div>
                        )}

                        {activeType === 'purchases' && (
                            <div>
                                <Select
                                    label="Estado de orden"
                                    size="sm"
                                    value={status}
                                    onChange={(e) => {
                                        setStatus(e.target.value);
                                        navigateReport({ status: e.target.value });
                                    }}
                                    options={[
                                        { value: '', label: 'Todos los estados' },
                                        { value: 'received', label: 'Recibidas' },
                                        { value: 'pending', label: 'Pendientes' },
                                        { value: 'cancelled', label: 'Canceladas' },
                                    ]}
                                />
                            </div>
                        )}

                        {activeType === 'top_products' && (
                            <div>
                                <Select
                                    label="Tamaño del ranking"
                                    size="sm"
                                    value={limit}
                                    onChange={(e) => {
                                        setLimit(e.target.value);
                                        navigateReport({ limit: e.target.value });
                                    }}
                                    options={[
                                        { value: '10', label: 'Top 10 productos' },
                                        { value: '20', label: 'Top 20 productos' },
                                        { value: '50', label: 'Top 50 productos' },
                                    ]}
                                />
                            </div>
                        )}

                        <div className="flex items-end">
                            <Button
                                variant="primary"
                                size="sm"
                                fullWidth
                                onClick={() => navigateReport()}
                            >
                                Actualizar reporte
                            </Button>
                        </div>
                    </div>
                </section>

                {/* Context Alert for Immutability or Profit Basis */}
                {activeType === 'kardex' && (
                    <Alert variant="info">
                        <div className="flex items-center gap-2 text-xs">
                            <Lock className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                            <span>
                                Registro histórico inmutable — resumen exportable de movimientos autorizados.
                            </span>
                        </div>
                    </Alert>
                )}

                {activeType === 'estimated_profit' && (
                    <Alert variant="neutral" title="Base de cálculo de utilidad estimada">
                        Calculada sobre ventas confirmadas (excluyendo anulaciones) menos el costo unitario histórico registrado en cada línea vendida (`unit_cost_snapshot`).
                    </Alert>
                )}

                {/* Report KPI Summary Strip */}
                {statItems.length > 0 && <StatStrip items={statItems} columns={4} />}

                {/* Visual Recharts Panel for Visual Reports */}
                {report?.chart && chartData.length > 0 && (
                    <section className="border-y border-border bg-surface">
                        <div className="flex flex-col gap-1 border-b border-border px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <h2 className="font-display text-sm font-semibold text-ink">
                                {report.chart.kind === 'period_daily' &&
                                    'Comparación diaria de facturación'}
                                {report.chart.kind === 'top_products' &&
                                    'Top 10 productos por monto vendido'}
                                {report.chart.kind === 'estimated_profit' &&
                                    'Ventas netas vs. utilidad bruta estimada por producto'}
                            </h2>
                            <div className="flex items-center gap-4 text-xs text-ink-muted">
                                <span className="inline-flex items-center gap-1.5">
                                    <span
                                        className="h-2.5 w-2.5 rounded-sm"
                                        style={{ backgroundColor: '#193B32' }}
                                    />
                                    {report.chart.kind === 'estimated_profit'
                                        ? `Ventas (${symbol})`
                                        : `Facturación (${symbol})`}
                                </span>
                                {report.chart.kind === 'estimated_profit' && (
                                    <span className="inline-flex items-center gap-1.5">
                                        <span
                                            className="h-2.5 w-2.5 rounded-sm"
                                            style={{ backgroundColor: '#D17B57' }}
                                        />
                                        Utilidad ({symbol})
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="px-4 py-5 sm:px-5">
                            {report.chart.kind === 'period_daily' ? (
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
                                                width={76}
                                                tickFormatter={(v: number) =>
                                                    `${symbol} ${v.toLocaleString('es-NI')}`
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
                                                formatter={(value: unknown) => [
                                                    formatCurrency(value as string | number, symbol),
                                                    'Ventas del día',
                                                ]}
                                            />
                                            <Area
                                                type="monotone"
                                                dataKey="totalNum"
                                                fill="#D9E5DA"
                                                fillOpacity={0.35}
                                                stroke="none"
                                                tooltipType="none"
                                            />
                                            <Bar
                                                dataKey="totalNum"
                                                fill="#193B32"
                                                radius={[4, 4, 0, 0]}
                                                maxBarSize={42}
                                            />
                                        </ComposedChart>
                                    </ResponsiveContainer>
                                </div>
                            ) : (
                                <div className="h-72 w-full">
                                    <ResponsiveContainer width="100%" height="100%">
                                        <BarChart
                                            data={chartData}
                                            layout="vertical"
                                            margin={{ top: 4, right: 16, left: 16, bottom: 4 }}
                                        >
                                            <CartesianGrid
                                                strokeDasharray="3 3"
                                                horizontal={false}
                                                stroke="var(--color-border)"
                                            />
                                            <XAxis
                                                type="number"
                                                tick={{ fontSize: 11, fill: 'var(--color-ink-muted)' }}
                                                axisLine={{ stroke: 'var(--color-border)' }}
                                                tickLine={false}
                                                tickFormatter={(v: number) =>
                                                    `${symbol} ${v.toLocaleString('es-NI')}`
                                                }
                                            />
                                            <YAxis
                                                type="category"
                                                dataKey="name"
                                                width={160}
                                                tick={{ fontSize: 11, fill: 'var(--color-ink)' }}
                                                axisLine={false}
                                                tickLine={false}
                                            />
                                            <Tooltip
                                                cursor={{ fill: 'rgba(25, 59, 50, 0.06)' }}
                                                contentStyle={{
                                                    backgroundColor: 'var(--color-surface)',
                                                    borderColor: 'var(--color-border)',
                                                    borderRadius: '8px',
                                                    fontSize: '12px',
                                                }}
                                                formatter={(value: unknown, name: unknown) => [
                                                    formatCurrency(value as string | number, symbol),
                                                    name === 'profitNum'
                                                        ? 'Utilidad estimada'
                                                        : 'Ventas netas',
                                                ]}
                                            />
                                            <Bar
                                                dataKey="totalNum"
                                                name="totalNum"
                                                fill="#193B32"
                                                radius={[0, 4, 4, 0]}
                                                maxBarSize={18}
                                            />
                                            {report.chart.kind === 'estimated_profit' && (
                                                <Bar
                                                    dataKey="profitNum"
                                                    name="profitNum"
                                                    fill="#D17B57"
                                                    radius={[0, 4, 4, 0]}
                                                    maxBarSize={18}
                                                />
                                            )}
                                        </BarChart>
                                    </ResponsiveContainer>
                                </div>
                            )}
                        </div>
                    </section>
                )}

                {/* Report Data Table */}
                <section aria-label={`Tabla del reporte ${report?.title ?? ''}`}>
                    <EditorialTable
                        columns={tableColumns}
                        data={report?.rows ?? []}
                        rowKey={(row, idx) => String(row.id ?? row.product_id ?? row.date ?? idx)}
                        emptyTitle="Sin registros para este reporte"
                        emptyDescription="Ajusta el rango de fechas, la sucursal o los filtros para consultar otros resultados."
                        footer={
                            totalsEntries.length > 0 ? (
                                <div className="flex flex-wrap items-center justify-between gap-4 text-xs">
                                    <span className="font-semibold uppercase tracking-[0.06em] text-ink-muted">
                                        Totales ({report?.rows?.length ?? 0} registro(s))
                                    </span>
                                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                                        {totalsEntries.map((entry) => (
                                            <div key={entry.key} className="flex items-baseline gap-1.5">
                                                <span className="text-ink-muted">{entry.label}:</span>
                                                <span className="font-mono-num font-semibold text-primary">
                                                    {entry.value}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : undefined
                        }
                    />
                </section>
            </div>
        </AppLayout>
    );
}
