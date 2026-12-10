import { useState, type FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Eye,
    Filter,
    ReceiptText,
    RotateCcw,
    Search,
    ShoppingBag,
} from 'lucide-react';
import type { PageProps, Paginated, PaymentMethod, Sale, SaleStatus } from '@/types';
import { AppLayout } from '@/layouts';
import {
    Badge,
    Button,
    EditorialTable,
    Input,
    PageHeader,
    Pagination,
    Select,
    StatStrip,
    type EditorialColumn,
} from '@/components';
import { formatCurrency, formatDateTime } from '@/services/format';
import { usePermission } from '@/hooks/usePermission';
import { decConvertToUsd } from './posDecimal';

interface SalesSummary {
    confirmed_total: string;
    discounts_total: string;
    average_ticket: string;
    confirmed_count: number;
    returned_count: number;
    voided_count: number;
    total_count: number;
}

interface SalesFilters {
    search: string;
    status: string;
    payment_method: string;
    date_from: string;
    date_to: string;
    branch_id: string;
}

interface SalesIndexProps extends Record<string, unknown> {
    sales: Paginated<Sale>;
    summary: SalesSummary;
    filters: SalesFilters;
}

const STATUS_BADGE_MAP: Record<
    SaleStatus,
    { label: string; variant: 'success' | 'danger' | 'warning' }
> = {
    confirmed: { label: 'Confirmada', variant: 'success' },
    voided: { label: 'Anulada', variant: 'danger' },
    returned: { label: 'Devuelta', variant: 'warning' },
};

const PAYMENT_LABELS: Record<PaymentMethod, string> = {
    cash: 'Efectivo',
    transfer: 'Transferencia',
    card: 'Tarjeta',
    other: 'Otro',
};

const STATUS_OPTIONS = [
    { value: '', label: 'Todos los estados' },
    { value: 'confirmed', label: 'Confirmada' },
    { value: 'returned', label: 'Devuelta' },
    { value: 'voided', label: 'Anulada' },
];

const PAYMENT_OPTIONS = [
    { value: '', label: 'Todos los pagos' },
    { value: 'cash', label: 'Efectivo' },
    { value: 'transfer', label: 'Transferencia' },
    { value: 'card', label: 'Tarjeta' },
    { value: 'other', label: 'Otro' },
];

export default function SalesIndex() {
    const page = usePage<PageProps<SalesIndexProps>>();
    const { sales, summary, filters, currency, branch, branches = [] } = page.props;
    const { can } = usePermission();

    const symbol = currency.symbol || 'C$';
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [paymentMethod, setPaymentMethod] = useState(filters.payment_method ?? '');
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const [branchId, setBranchId] = useState(filters.branch_id ?? '');

    const usdTotal =
        currency.secondary_code && currency.exchange_rate
            ? decConvertToUsd(summary.confirmed_total, currency.exchange_rate)
            : null;

    const applyFilters = (e?: FormEvent) => {
        e?.preventDefault();
        const params: Record<string, string> = {};
        if (search.trim()) params.search = search.trim();
        if (status) params.status = status;
        if (paymentMethod) params.payment_method = paymentMethod;
        if (dateFrom) params.date_from = dateFrom;
        if (dateTo) params.date_to = dateTo;
        if (branchId) params.branch_id = branchId;

        router.get('/sales', params, {
            preserveState: true,
            preserveScroll: true,
            only: ['sales', 'summary', 'filters'],
        });
    };

    const resetFilters = () => {
        setSearch('');
        setStatus('');
        setPaymentMethod('');
        setDateFrom('');
        setDateTo('');
        setBranchId('');
        router.get(
            '/sales',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                only: ['sales', 'summary', 'filters'],
            },
        );
    };

    const hasActiveFilters = Boolean(
        filters.search ||
            filters.status ||
            filters.payment_method ||
            filters.date_from ||
            filters.date_to ||
            filters.branch_id,
    );

    const branchOptions = [
        { value: '', label: `Sucursal activa (${branch.name})` },
        { value: 'all', label: 'Todas las sucursales' },
        ...branches
            .filter((b) => b.id !== null)
            .map((b) => ({ value: String(b.id), label: `${b.name}${b.code ? ` (${b.code})` : ''}` })),
    ];

    const columns: EditorialColumn<Sale>[] = [
        {
            key: 'sale_number',
            header: 'Comprobante',
            isPrimary: true,
            render: (sale) => (
                <div className="min-w-0">
                    <Link
                        href={`/sales/${sale.id}`}
                        prefetch="hover"
                        cacheFor="30s"
                        className="font-mono-num text-sm font-semibold text-primary hover:underline"
                        onClick={(e) => e.stopPropagation()}
                    >
                        {sale.sale_number}
                    </Link>
                    <p className="text-xs text-ink-muted truncate">
                        {sale.customer_name || 'Consumidor Final'}
                    </p>
                </div>
            ),
        },
        {
            key: 'sale_date',
            header: 'Fecha y hora',
            mono: true,
            mobileLabel: 'Fecha',
            render: (sale) => (
                <span className="text-xs text-ink">
                    {formatDateTime(sale.sale_date, currency.locale)}
                </span>
            ),
        },
        {
            key: 'user',
            header: 'Cajero',
            mobileLabel: 'Cajero',
            render: (sale) => (
                <div className="min-w-0">
                    <p className="text-xs font-medium text-ink truncate">
                        {sale.user?.name ?? 'Operador'}
                    </p>
                    {sale.branch?.name && (
                        <p className="text-[11px] text-ink-muted truncate">{sale.branch.name}</p>
                    )}
                </div>
            ),
        },
        {
            key: 'payments',
            header: 'Forma de pago',
            mobileLabel: 'Pago',
            render: (sale) => {
                const methods = Array.from(
                    new Set((sale.payments ?? []).map((p) => p.method)),
                );
                if (methods.length === 0) {
                    return <span className="text-xs text-ink-muted">—</span>;
                }
                if (methods.length > 1) {
                    return (
                        <Badge variant="info" size="sm">
                            Mixto ({methods.map((m) => PAYMENT_LABELS[m] ?? m).join(' + ')})
                        </Badge>
                    );
                }
                const only = methods[0];
                return (
                    <Badge variant="neutral" size="sm">
                        {only ? (PAYMENT_LABELS[only] ?? only) : '—'}
                    </Badge>
                );
            },
        },
        {
            key: 'items_count',
            header: 'Ítems',
            align: 'right',
            mono: true,
            hideOnMobile: true,
            render: (sale) => (
                <span className="text-xs text-ink-muted">{sale.items_count ?? 0}</span>
            ),
        },
        {
            key: 'total',
            header: 'Total',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (sale) => (
                <div className="text-right">
                    <p
                        className={
                            sale.status === 'voided'
                                ? 'text-sm font-semibold text-ink-muted line-through'
                                : 'text-sm font-bold text-ink'
                        }
                    >
                        {formatCurrency(sale.total, symbol)}
                    </p>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            render: (sale) => {
                const badge = STATUS_BADGE_MAP[sale.status] ?? {
                    label: sale.status,
                    variant: 'neutral' as const,
                };
                return (
                    <Badge variant={badge.variant} size="sm" dot>
                        {badge.label}
                    </Badge>
                );
            },
        },
        {
            key: 'actions',
            header: '',
            align: 'right',
            hideOnMobile: true,
            render: (sale) => (
                <Link
                    href={`/sales/${sale.id}`}
                    onClick={(e) => e.stopPropagation()}
                    className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-primary hover:bg-primary-soft transition-colors"
                >
                    <Eye className="h-3.5 w-3.5" />
                    Detalle
                </Link>
            ),
        },
    ];

    return (
        <AppLayout title="Historial de Ventas">
            <div className="space-y-6">
                <PageHeader
                    title="Historial de Ventas"
                    subtitle="Consulte comprobantes emitidos, filtre por período o forma de pago, reimprima tickets y gestione anulaciones o devoluciones."
                    actions={
                        can('sales.create') && (
                            <Link href="/pos">
                                <Button
                                    type="button"
                                    variant="accent"
                                    leftIcon={<ShoppingBag className="h-4 w-4" />}
                                >
                                    Nueva venta POS
                                </Button>
                            </Link>
                        )
                    }
                />

                <StatStrip
                    columns={4}
                    items={[
                        {
                            id: 'confirmed-total',
                            label: 'Ventas netas (filtro)',
                            value: formatCurrency(summary.confirmed_total, symbol),
                            subvalue: usdTotal ? `≈ $${usdTotal} ${currency.secondary_code}` : undefined,
                            tone: 'primary',
                        },
                        {
                            id: 'active-count',
                            label: 'Transacciones activas',
                            value: String(summary.confirmed_count + summary.returned_count),
                            subvalue:
                                summary.returned_count > 0
                                    ? `${summary.returned_count} con devolución`
                                    : 'Confirmadas en período',
                        },
                        {
                            id: 'avg-ticket',
                            label: 'Ticket promedio',
                            value: formatCurrency(summary.average_ticket, symbol),
                            subvalue: 'Promedio por venta activa',
                        },
                        {
                            id: 'voided-count',
                            label: 'Anuladas',
                            value: String(summary.voided_count),
                            subvalue: 'Excluidas del ingreso neto',
                            tone: summary.voided_count > 0 ? 'danger' : 'default',
                        },
                    ]}
                />

                {/* Editorial Filter Bar */}
                <form
                    onSubmit={applyFilters}
                    className="rounded-xl border border-border bg-surface p-4 space-y-3"
                >
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                        <div className="lg:col-span-2">
                            <Input
                                label="Buscar comprobante o cliente"
                                placeholder="VTA-001-000001 o nombre..."
                                size="sm"
                                leftIcon={<Search className="h-3.5 w-3.5" />}
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>
                        <Select
                            label="Estado"
                            size="sm"
                            options={STATUS_OPTIONS}
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                        />
                        <Select
                            label="Método de pago"
                            size="sm"
                            options={PAYMENT_OPTIONS}
                            value={paymentMethod}
                            onChange={(e) => setPaymentMethod(e.target.value)}
                        />
                        <Input
                            label="Desde"
                            type="date"
                            size="sm"
                            value={dateFrom}
                            onChange={(e) => setDateFrom(e.target.value)}
                        />
                        <Input
                            label="Hasta"
                            type="date"
                            size="sm"
                            value={dateTo}
                            onChange={(e) => setDateTo(e.target.value)}
                        />
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border">
                        <div className="w-full sm:w-64">
                            {branches.length > 1 && (
                                <Select
                                    size="sm"
                                    options={branchOptions}
                                    value={branchId}
                                    onChange={(e) => setBranchId(e.target.value)}
                                />
                            )}
                        </div>
                        <div className="flex items-center gap-2 ml-auto">
                            {hasActiveFilters && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    leftIcon={<RotateCcw className="h-3.5 w-3.5" />}
                                    onClick={resetFilters}
                                >
                                    Limpiar
                                </Button>
                            )}
                            <Button
                                type="submit"
                                variant="primary"
                                size="sm"
                                leftIcon={<Filter className="h-3.5 w-3.5" />}
                            >
                                Filtrar ventas
                            </Button>
                        </div>
                    </div>
                </form>

                {/* Sales Editorial Table */}
                <div className="space-y-4">
                    <EditorialTable<Sale>
                        columns={columns}
                        data={sales.data}
                        rowKey={(sale) => sale.id}
                        onRowClick={(sale) => router.visit(`/sales/${sale.id}`)}
                        emptyIcon={<ReceiptText className="h-6 w-6" />}
                        emptyTitle="No se encontraron ventas"
                        emptyDescription={
                            hasActiveFilters
                                ? 'No hay ventas que coincidan con los filtros seleccionados.'
                                : 'Las ventas registradas en el Punto de Venta aparecerán aquí.'
                        }
                        emptyAction={
                            hasActiveFilters ? (
                                <Button type="button" variant="outline" size="sm" onClick={resetFilters}>
                                    Quitar filtros
                                </Button>
                            ) : (
                                can('sales.create') && (
                                    <Link href="/pos">
                                        <Button type="button" variant="primary" size="sm">
                                            Ir al POS
                                        </Button>
                                    </Link>
                                )
                            )
                        }
                    />

                    <Pagination paginated={sales} />
                </div>
            </div>
        </AppLayout>
    );
}
