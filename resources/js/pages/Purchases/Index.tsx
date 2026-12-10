import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    Eye,
    PackageCheck,
    Plus,
    Search,
    Truck,
    X,
    XCircle,
} from 'lucide-react';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    EditorialTable,
    Input,
    Modal,
    PageHeader,
    Pagination,
    Select,
    StatStrip,
    Textarea,
    type BadgeVariant,
    type EditorialColumn,
    type StatStripItem,
} from '@/components';
import { useDebounce } from '@/hooks/useDebounce';
import { usePermission } from '@/hooks/usePermission';
import { cn } from '@/services/cn';
import { formatCurrency, formatDate } from '@/services/format';
import type { PageProps, Paginated, Purchase, PurchaseStatus } from '@/types';

interface SupplierOption {
    id: number;
    name: string;
    is_active: boolean;
}

interface PurchasesSummary {
    total_count: number;
    pending_count: number;
    pending_total: string;
    received_count: number;
    received_total: string;
    cancelled_count: number;
}

interface PurchasesIndexProps {
    purchases: Paginated<Purchase>;
    suppliers: SupplierOption[];
    summary: PurchasesSummary;
    filters: {
        status: string;
        supplier_id: string;
        search: string;
        date_from: string;
        date_to: string;
    };
    [key: string]: unknown;
}

const STATUS_META: Record<PurchaseStatus, { label: string; variant: BadgeVariant }> = {
    pending: { label: 'Pendiente', variant: 'warning' },
    received: { label: 'Recibida', variant: 'success' },
    cancelled: { label: 'Cancelada', variant: 'danger' },
};

const STATUS_TABS: Array<{ value: string; label: string }> = [
    { value: '', label: 'Todas' },
    { value: 'pending', label: 'Pendientes' },
    { value: 'received', label: 'Recibidas' },
    { value: 'cancelled', label: 'Canceladas' },
];

export default function PurchasesIndex({
    purchases,
    suppliers,
    summary,
    filters,
}: PurchasesIndexProps) {
    const { currency } = usePage<PageProps>().props;
    const { can, canAny } = usePermission();

    const canCreate = can('purchases.create');
    const canReceive = can('purchases.receive');
    const canViewSuppliers = canAny(['suppliers.manage', 'purchases.view']);

    const [status, setStatus] = useState(filters.status ?? '');
    const [supplierId, setSupplierId] = useState(filters.supplier_id ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const debouncedSearch = useDebounce(search, 300);
    const isInitialMount = useRef(true);

    // Quick Receive Modal State
    const [receiveTarget, setReceiveTarget] = useState<Purchase | null>(null);
    const [receiveInvoice, setReceiveInvoice] = useState('');
    const [receiveNotes, setReceiveNotes] = useState('');
    const [receiving, setReceiving] = useState(false);

    useEffect(() => {
        if (isInitialMount.current) {
            isInitialMount.current = false;
            return;
        }

        router.get(
            '/purchases',
            {
                status: status || undefined,
                supplier_id: supplierId || undefined,
                search: debouncedSearch || undefined,
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }, [status, supplierId, debouncedSearch, dateFrom, dateTo]);

    const openQuickReceive = (purchase: Purchase) => {
        setReceiveTarget(purchase);
        setReceiveInvoice(purchase.supplier_invoice_number ?? '');
        setReceiveNotes('');
    };

    const handleConfirmReceive = () => {
        if (!receiveTarget) {
            return;
        }
        setReceiving(true);
        router.post(
            `/purchases/${receiveTarget.id}/receive`,
            {
                supplier_invoice_number: receiveInvoice.trim() || undefined,
                notes: receiveNotes.trim() || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReceiveTarget(null);
                    setReceiveInvoice('');
                    setReceiveNotes('');
                },
                onFinish: () => {
                    setReceiving(false);
                },
            },
        );
    };

    const clearFilters = () => {
        setStatus('');
        setSupplierId('');
        setSearch('');
        setDateFrom('');
        setDateTo('');
    };

    const hasActiveFilters = Boolean(status || supplierId || search.trim() || dateFrom || dateTo);

    const stats: StatStripItem[] = [
        {
            id: 'pending',
            label: 'Pendientes de recibir',
            value: summary.pending_count,
            tone: summary.pending_count > 0 ? 'warning' : 'default',
            subvalue: `Por ingresar: ${formatCurrency(summary.pending_total, currency.symbol, currency.decimals)}`,
            icon: <Clock className="h-4 w-4" strokeWidth={1.75} />,
        },
        {
            id: 'received',
            label: 'Compras recibidas',
            value: summary.received_count,
            tone: 'success',
            subvalue: 'Ingresadas a stock y Kardex',
            icon: <CheckCircle2 className="h-4 w-4" strokeWidth={1.75} />,
        },
        {
            id: 'cancelled',
            label: 'Órdenes canceladas',
            value: summary.cancelled_count,
            subvalue: 'Sin movimiento de inventario',
            icon: <XCircle className="h-4 w-4" strokeWidth={1.75} />,
        },
        {
            id: 'received_total',
            label: 'Inversión recibida',
            value: formatCurrency(summary.received_total, currency.symbol, currency.decimals),
            tone: 'primary',
            subvalue: `${summary.total_count} órdenes en historial`,
            icon: <Truck className="h-4 w-4" strokeWidth={1.75} />,
        },
    ];

    const columns: EditorialColumn<Purchase>[] = [
        {
            key: 'purchase_number',
            header: 'Orden / Factura',
            isPrimary: true,
            render: (row) => (
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        <span className="font-mono-num font-semibold text-ink">
                            {row.purchase_number}
                        </span>
                        {row.branch?.code && (
                            <span className="rounded bg-surface-subtle px-1.5 py-0.5 font-mono-num text-[10px] font-medium text-ink-muted border border-border">
                                {row.branch.code}
                            </span>
                        )}
                    </div>
                    <div className="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-ink-muted">
                        <span>
                            {row.supplier_invoice_number
                                ? `Factura: ${row.supplier_invoice_number}`
                                : 'Sin factura asignada'}
                        </span>
                        {row.items_count !== undefined && (
                            <span className="font-mono-num">
                                · {row.items_count} {row.items_count === 1 ? 'línea' : 'líneas'}
                            </span>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'supplier',
            header: 'Proveedor',
            mobileLabel: 'Proveedor',
            render: (row) => (
                <div className="min-w-0">
                    <div className="truncate font-medium text-ink max-w-[240px]">
                        {row.supplier?.name ?? '—'}
                    </div>
                    {row.user?.name && (
                        <div className="text-xs text-ink-muted">Creada por {row.user.name}</div>
                    )}
                </div>
            ),
        },
        {
            key: 'purchase_date',
            header: 'Fecha',
            mobileLabel: 'Fecha',
            render: (row) => (
                <div className="text-xs">
                    <div className="font-medium text-ink">{formatDate(row.purchase_date)}</div>
                    {row.received_at && (
                        <div className="text-ink-muted">
                            Recibida {formatDate(row.received_at)}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            mobileLabel: 'Estado',
            render: (row) => {
                const meta = STATUS_META[row.status] ?? { label: row.status, variant: 'neutral' };
                return (
                    <Badge variant={meta.variant} dot size="sm">
                        {meta.label}
                    </Badge>
                );
            },
        },
        {
            key: 'total',
            header: 'Total',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => (
                <div className="text-right">
                    <div className="font-mono-num font-semibold text-ink">
                        {formatCurrency(row.total, currency.symbol, currency.decimals)}
                    </div>
                    {Number(row.discount) > 0 && (
                        <div className="font-mono-num text-[11px] text-ink-muted">
                            Desc. {formatCurrency(row.discount, currency.symbol, currency.decimals)}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            render: (row) => (
                <div
                    className="flex items-center justify-end gap-1.5"
                    onClick={(e) => e.stopPropagation()}
                >
                    {row.status === 'pending' && canReceive && (
                        <Button
                            variant="primary"
                            size="sm"
                            leftIcon={<PackageCheck className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            onClick={() => openQuickReceive(row)}
                        >
                            Recibir
                        </Button>
                    )}
                    <Link
                        href={`/purchases/${row.id}`}
                        className="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-surface px-2.5 text-xs font-medium text-ink transition-colors hover:bg-surface-subtle"
                    >
                        <Eye className="h-3.5 w-3.5 text-ink-muted" strokeWidth={1.75} />
                        <span>Detalle</span>
                    </Link>
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Compras">
            <div className="space-y-6">
                <PageHeader
                    title="Compras y Abastecimiento"
                    subtitle="Controla órdenes a proveedores y confirma recepciones para ingresar mercadería al inventario."
                    breadcrumbs={[
                        { label: 'Inicio', href: '/dashboard' },
                        { label: 'Compras' },
                    ]}
                    actions={
                        <>
                            {canViewSuppliers && (
                                <Link
                                    href="/suppliers"
                                    className="inline-flex h-[var(--control-h-md)] min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-4 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                                >
                                    <Building2 className="h-4 w-4 text-ink-muted" strokeWidth={1.75} />
                                    <span>Proveedores</span>
                                </Link>
                            )}
                            {canCreate && (
                                <Link
                                    href="/purchases/create"
                                    className="inline-flex h-[var(--control-h-md)] min-h-10 items-center gap-2 rounded-lg bg-primary px-4 text-sm font-medium text-primary-fg transition-colors hover:bg-primary-hover"
                                >
                                    <Plus className="h-4 w-4" strokeWidth={1.75} />
                                    <span>Nueva compra</span>
                                </Link>
                            )}
                        </>
                    }
                />

                <StatStrip items={stats} columns={4} />

                {/* Status Tabs + Filter Controls */}
                <section aria-label="Filtros de compras" className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                        <div className="inline-flex flex-wrap items-center gap-1 rounded-lg border border-border bg-surface-subtle p-1">
                            {STATUS_TABS.map((tab) => {
                                const active = status === tab.value;
                                return (
                                    <button
                                        key={tab.value || 'all'}
                                        type="button"
                                        onClick={() => setStatus(tab.value)}
                                        className={cn(
                                            'rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                                            active
                                                ? 'bg-primary text-primary-fg'
                                                : 'text-ink-muted hover:bg-surface hover:text-ink',
                                        )}
                                    >
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>

                        {hasActiveFilters && (
                            <Button variant="ghost" size="sm" onClick={clearFilters}>
                                Limpiar filtros
                            </Button>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                        <div className="lg:col-span-4">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por N° orden, factura o proveedor..."
                                leftIcon={<Search className="h-4 w-4" strokeWidth={1.75} />}
                                rightIcon={
                                    search ? (
                                        <button
                                            type="button"
                                            onClick={() => setSearch('')}
                                            className="text-ink-muted hover:text-ink"
                                            aria-label="Limpiar búsqueda"
                                        >
                                            <X className="h-3.5 w-3.5" />
                                        </button>
                                    ) : undefined
                                }
                            />
                        </div>

                        <div className="lg:col-span-4">
                            <Select
                                value={supplierId}
                                onChange={(e) => setSupplierId(e.target.value)}
                                aria-label="Filtrar por proveedor"
                                options={[
                                    { value: '', label: 'Todos los proveedores' },
                                    ...suppliers.map((s) => ({
                                        value: String(s.id),
                                        label: s.is_active ? s.name : `${s.name} (Inactivo)`,
                                    })),
                                ]}
                            />
                        </div>

                        <div className="lg:col-span-2">
                            <Input
                                type="date"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                                aria-label="Fecha desde"
                                leftIcon={<Calendar className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            />
                        </div>

                        <div className="lg:col-span-2">
                            <Input
                                type="date"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                                aria-label="Fecha hasta"
                                leftIcon={<Calendar className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            />
                        </div>
                    </div>
                </section>

                {/* Purchases Table */}
                <EditorialTable<Purchase>
                    columns={columns}
                    data={purchases.data}
                    rowKey={(row) => row.id}
                    onRowClick={(row) => router.visit(`/purchases/${row.id}`)}
                    emptyTitle={
                        hasActiveFilters
                            ? 'Sin compras para estos filtros'
                            : 'No hay órdenes de compra registradas'
                    }
                    emptyDescription={
                        hasActiveFilters
                            ? 'Modifica el estado, proveedor o rango de fechas para ver más resultados.'
                            : 'Crea una nueva orden de compra para abastecer el inventario de tu sucursal.'
                    }
                    emptyAction={
                        hasActiveFilters ? (
                            <Button variant="outline" size="sm" onClick={clearFilters}>
                                Limpiar filtros
                            </Button>
                        ) : canCreate ? (
                            <Link
                                href="/purchases/create"
                                className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-fg hover:bg-primary-hover"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Nueva orden de compra
                            </Link>
                        ) : undefined
                    }
                />

                <Pagination paginated={purchases} />
            </div>

            {/* Quick Reception Confirmation Modal */}
            <Modal
                open={Boolean(receiveTarget)}
                onClose={() => !receiving && setReceiveTarget(null)}
                preventClose={receiving}
                size="md"
                title={`Confirmar recepción ${receiveTarget?.purchase_number ?? ''}`}
                description="Al confirmar, las cantidades en unidad base ingresarán al inventario y se registrarán en el Kardex inmutable."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setReceiveTarget(null)}
                            disabled={receiving}
                        >
                            Cancelar
                        </Button>
                        <Button
                            variant="primary"
                            loading={receiving}
                            leftIcon={<PackageCheck className="h-4 w-4" />}
                            onClick={handleConfirmReceive}
                        >
                            Confirmar e Ingresar a Inventario
                        </Button>
                    </>
                }
            >
                {receiveTarget && (
                    <div className="space-y-4">
                        <Alert variant="warning" title="Operación irreversible en inventario">
                            Se incrementará el stock de{' '}
                            <span className="font-mono-num font-semibold">
                                {receiveTarget.items_count ?? 0}
                            </span>{' '}
                            líneas en la sucursal{' '}
                            <span className="font-semibold">
                                {receiveTarget.branch?.name ?? 'actual'}
                            </span>{' '}
                            y se recalculará el costo promedio ponderado por unidad base.
                        </Alert>

                        <div className="grid grid-cols-2 gap-3 rounded-lg border border-border bg-surface-subtle p-3 text-xs">
                            <div>
                                <span className="text-ink-muted">Proveedor</span>
                                <p className="mt-0.5 font-medium text-ink">
                                    {receiveTarget.supplier?.name ?? '—'}
                                </p>
                            </div>
                            <div className="text-right">
                                <span className="text-ink-muted">Total orden</span>
                                <p className="mt-0.5 font-mono-num text-sm font-semibold text-ink">
                                    {formatCurrency(
                                        receiveTarget.total,
                                        currency.symbol,
                                        currency.decimals,
                                    )}
                                </p>
                            </div>
                        </div>

                        <Input
                            label="N° Factura del proveedor (opcional)"
                            mono
                            value={receiveInvoice}
                            onChange={(e) => setReceiveInvoice(e.target.value)}
                            placeholder="Ej. FEMSA-905120"
                            hint="Si la factura llegó con el camión, regístrala aquí para trazabilidad."
                        />

                        <Textarea
                            label="Notas de recepción (opcional)"
                            rows={2}
                            value={receiveNotes}
                            onChange={(e) => setReceiveNotes(e.target.value)}
                            placeholder="Ej. Mercadería verificada completa y en buen estado."
                        />
                    </div>
                )}
            </Modal>
        </AppLayout>
    );
}
