import { useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    ChevronDown,
    FileSpreadsheet,
    FileText,
    Lock,
    RotateCcw,
    Search,
    X,
} from 'lucide-react';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    EditorialTable,
    Input,
    PageHeader,
    Pagination,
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
    formatDateTime,
    formatQuantity,
    toNumber,
} from '@/services/format';
import type { KardexEntry, PageProps, Paginated } from '@/types';

interface MovementTypeOption {
    value: string;
    label: string;
    direction: string;
    tone: string;
}

interface ProductOption {
    id: number;
    sku: string;
    name: string;
    barcode: string | null;
}

interface BranchOption {
    id: number;
    code: string;
    name: string;
    is_main: boolean;
}

interface KardexSummary {
    total_movements: number;
    total_in: string;
    total_out: string;
    total_cost: string;
}

interface KardexFilters {
    product_id: string;
    movement_type: string;
    from: string;
    to: string;
    search: string;
    branch_id: string;
}

interface KardexPageProps extends Record<string, unknown> {
    entries: Paginated<KardexEntry>;
    summary: KardexSummary;
    movementTypes: MovementTypeOption[];
    products: ProductOption[];
    availableBranches: BranchOption[];
    filters: KardexFilters;
}

function badgeVariantForMovement(type: string): BadgeVariant {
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

export default function KardexIndex() {
    const {
        currency,
        entries,
        summary,
        movementTypes = [],
        products = [],
        availableBranches = [],
        filters,
    } = usePage<PageProps<KardexPageProps>>().props;

    const { can } = usePermission();
    const symbol = currency?.symbol || 'C$';

    const [productId, setProductId] = useState(filters?.product_id ?? '');
    const [movementType, setMovementType] = useState(filters?.movement_type ?? '');
    const [from, setFrom] = useState(filters?.from ?? '');
    const [to, setTo] = useState(filters?.to ?? '');
    const [search, setSearch] = useState(filters?.search ?? '');
    const [branchId, setBranchId] = useState(filters?.branch_id ?? 'all');

    // Searchable product combobox state
    const [productQuery, setProductQuery] = useState('');
    const [productDropdownOpen, setProductDropdownOpen] = useState(false);
    const comboboxRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const handleClickOutside = (event: MouseEvent) => {
            if (comboboxRef.current && !comboboxRef.current.contains(event.target as Node)) {
                setProductDropdownOpen(false);
            }
        };
        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    const selectedProduct = useMemo(
        () => products.find((p) => String(p.id) === productId) ?? null,
        [products, productId],
    );

    const filteredProducts = useMemo(() => {
        const q = productQuery.trim().toLowerCase();
        if (!q) {
            return products.slice(0, 40);
        }
        return products
            .filter(
                (p) =>
                    p.name.toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q) ||
                    (p.barcode && p.barcode.toLowerCase().includes(q)),
            )
            .slice(0, 40);
    }, [products, productQuery]);

    const movementLabelMap = useMemo(() => {
        const map: Record<string, string> = {};
        for (const item of movementTypes) {
            map[item.value] = item.label;
        }
        return map;
    }, [movementTypes]);

    const applyFilters = (overrides?: Partial<KardexFilters>) => {
        const next: KardexFilters = {
            product_id: overrides?.product_id ?? productId,
            movement_type: overrides?.movement_type ?? movementType,
            from: overrides?.from ?? from,
            to: overrides?.to ?? to,
            search: overrides?.search ?? search,
            branch_id: overrides?.branch_id ?? branchId,
        };

        const params: Record<string, string> = {};
        if (next.product_id) params.product_id = next.product_id;
        if (next.movement_type) params.movement_type = next.movement_type;
        if (next.from) params.from = next.from;
        if (next.to) params.to = next.to;
        if (next.search.trim()) params.search = next.search.trim();
        if (next.branch_id) params.branch_id = next.branch_id;

        router.get('/kardex', params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleClearFilters = () => {
        setProductId('');
        setMovementType('');
        setFrom('');
        setTo('');
        setSearch('');
        setProductQuery('');
        router.get(
            '/kardex',
            { branch_id: branchId },
            { preserveState: true, preserveScroll: true },
        );
    };

    const buildExportUrl = (format: 'pdf' | 'excel') => {
        const params = new URLSearchParams();
        if (productId) params.set('product_id', productId);
        if (movementType) params.set('movement_type', movementType);
        if (from) params.set('from', from);
        if (to) params.set('to', to);
        if (search.trim()) params.set('search', search.trim());
        if (branchId) params.set('branch_id', branchId);
        const qs = params.toString();
        return `/reports/export/kardex/${format}${qs ? `?${qs}` : ''}`;
    };

    const statItems = useMemo<StatStripItem[]>(
        () => [
            {
                id: 'movements',
                label: 'Movimientos filtrados',
                value: (summary?.total_movements ?? 0).toLocaleString('es-NI'),
                subvalue: 'Registros cronológicos auditables',
                icon: <ArrowLeftRight className="h-4 w-4" strokeWidth={1.75} />,
            },
            {
                id: 'total-in',
                label: 'Entradas acumuladas',
                value: `+${formatQuantity(summary?.total_in ?? '0')}`,
                subvalue: 'Unidades base ingresadas',
                icon: <ArrowDownLeft className="h-4 w-4" strokeWidth={1.75} />,
                tone: 'success',
            },
            {
                id: 'total-out',
                label: 'Salidas acumuladas',
                value: `-${formatQuantity(summary?.total_out ?? '0')}`,
                subvalue: 'Unidades base egresadas',
                icon: <ArrowUpRight className="h-4 w-4" strokeWidth={1.75} />,
                tone: 'danger',
            },
            {
                id: 'total-cost',
                label: 'Costo total movilizado',
                value: formatCurrency(summary?.total_cost ?? '0.00', symbol),
                subvalue: 'Valorizado al costo unitario de cada movimiento',
                tone: 'primary',
            },
        ],
        [summary, symbol],
    );

    const columns: EditorialColumn<KardexEntry>[] = [
        {
            key: 'movement_date',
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
                    subtitle={branchId === 'all' ? row.branch?.name : row.product?.base_unit?.abbreviation}
                />
            ),
        },
        {
            key: 'movement_type',
            header: 'Tipo de movimiento',
            align: 'center',
            mobileLabel: 'Tipo',
            render: (row) => (
                <Badge variant={badgeVariantForMovement(row.movement_type)} size="sm" dot>
                    {movementLabelMap[row.movement_type] ?? row.movement_type}
                </Badge>
            ),
        },
        {
            key: 'document_reference',
            header: 'Documento',
            mono: true,
            mobileLabel: 'Ref.',
            render: (row) => (
                <span className="whitespace-nowrap text-xs font-medium text-ink">
                    {row.document_reference}
                </span>
            ),
        },
        {
            key: 'quantity_in',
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
            key: 'quantity_out',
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
            key: 'balance_before',
            header: 'Exist. anterior',
            align: 'right',
            mono: true,
            mobileLabel: 'Ant.',
            render: (row) => (
                <span className="text-ink-muted">{formatQuantity(row.balance_before)}</span>
            ),
        },
        {
            key: 'balance_after',
            header: 'Exist. resultante',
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
            key: 'unit_cost',
            header: 'Costo unit.',
            align: 'right',
            mono: true,
            mobileLabel: 'Costo',
            render: (row) => (
                <span className="whitespace-nowrap text-xs">
                    {formatCurrency(row.unit_cost, symbol, 2)}
                </span>
            ),
        },
        {
            key: 'user',
            header: 'Responsable',
            mobileLabel: 'Usuario',
            render: (row) => (
                <span className="whitespace-nowrap text-xs text-ink-muted">
                    {row.user?.name ?? '—'}
                </span>
            ),
        },
        {
            key: 'notes',
            header: 'Observaciones',
            hideOnMobile: true,
            render: (row) => (
                <span
                    title={row.notes ?? undefined}
                    className="block max-w-[200px] truncate text-xs text-ink-muted"
                >
                    {row.notes || '—'}
                </span>
            ),
        },
    ];

    const hasActiveFilters = Boolean(productId || movementType || from || to || search.trim());

    return (
        <AppLayout title="Kardex de Inventario">
            <div className="space-y-5">
                <PageHeader
                    title="Kardex de Inventario"
                    subtitle="Libro histórico de entradas, salidas, existencias y costos unitarios por producto."
                    actions={
                        can('reports.export') ? (
                            <div className="flex flex-wrap items-center gap-2">
                                <a href={buildExportUrl('pdf')}>
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        leftIcon={<FileText className="h-4 w-4" strokeWidth={1.75} />}
                                    >
                                        Exportar PDF
                                    </Button>
                                </a>
                                <a href={buildExportUrl('excel')}>
                                    <Button
                                        variant="outline"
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

                {/* Explicit Ledger Immutability Notice — Zero Edit/Delete Controls */}
                <Alert variant="info" title="Trazabilidad garantizada">
                    <div className="flex items-center gap-2 text-xs sm:text-sm">
                        <Lock className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                        <span>
                            Registro histórico inmutable — las correcciones se realizan mediante ajustes autorizados o anulaciones.
                        </span>
                    </div>
                </Alert>

                {/* Filter Strip */}
                <section
                    aria-label="Filtros de Kardex"
                    className="border-y border-border bg-surface px-4 py-4"
                >
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-6">
                        {/* Searchable Product Selector */}
                        <div ref={comboboxRef} className="relative lg:col-span-2">
                            <label className="mb-1.5 block text-xs font-medium text-ink">
                                Producto
                            </label>
                            <div className="relative">
                                <button
                                    type="button"
                                    onClick={() => setProductDropdownOpen((prev) => !prev)}
                                    className={cn(
                                        'flex h-8 w-full items-center justify-between gap-2 rounded-lg border border-border bg-surface px-2.5 text-left text-xs text-ink transition-colors',
                                        'hover:border-border-strong focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20',
                                    )}
                                >
                                    <span className="truncate">
                                        {selectedProduct
                                            ? `${selectedProduct.sku} · ${selectedProduct.name}`
                                            : 'Todos los productos'}
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1 text-ink-muted">
                                        {selectedProduct && (
                                            <span
                                                role="button"
                                                tabIndex={0}
                                                aria-label="Limpiar producto"
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    setProductId('');
                                                    setProductQuery('');
                                                    applyFilters({ product_id: '' });
                                                }}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter' || e.key === ' ') {
                                                        e.preventDefault();
                                                        e.stopPropagation();
                                                        setProductId('');
                                                        setProductQuery('');
                                                        applyFilters({ product_id: '' });
                                                    }
                                                }}
                                                className="rounded p-0.5 hover:bg-surface-subtle hover:text-ink"
                                            >
                                                <X className="h-3.5 w-3.5" />
                                            </span>
                                        )}
                                        <ChevronDown className="h-3.5 w-3.5" />
                                    </span>
                                </button>

                                {productDropdownOpen && (
                                    <div className="absolute left-0 right-0 z-30 mt-1 overflow-hidden rounded-lg border border-border bg-surface shadow-lg">
                                        <div className="border-b border-border p-2">
                                            <div className="relative">
                                                <Search className="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-muted" />
                                                <input
                                                    type="text"
                                                    autoFocus
                                                    value={productQuery}
                                                    onChange={(e) => setProductQuery(e.target.value)}
                                                    placeholder="Buscar por nombre, SKU o código..."
                                                    className="h-8 w-full rounded-md border border-border bg-surface-subtle pl-8 pr-2.5 text-xs text-ink placeholder:text-ink-subtle focus:border-primary focus:outline-none"
                                                />
                                            </div>
                                        </div>
                                        <ul className="max-h-56 overflow-y-auto divide-y divide-border/60 text-xs">
                                            <li>
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setProductId('');
                                                        setProductDropdownOpen(false);
                                                        applyFilters({ product_id: '' });
                                                    }}
                                                    className={cn(
                                                        'flex w-full items-center justify-between px-3 py-2 text-left transition-colors hover:bg-surface-subtle',
                                                        !productId && 'bg-secondary-soft/60 font-medium text-primary',
                                                    )}
                                                >
                                                    <span>Todos los productos</span>
                                                </button>
                                            </li>
                                            {filteredProducts.length === 0 ? (
                                                <li className="px-3 py-3 text-center text-ink-muted">
                                                    Sin coincidencias
                                                </li>
                                            ) : (
                                                filteredProducts.map((prod) => (
                                                    <li key={prod.id}>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                const nextId = String(prod.id);
                                                                setProductId(nextId);
                                                                setProductDropdownOpen(false);
                                                                applyFilters({ product_id: nextId });
                                                            }}
                                                            className={cn(
                                                                'flex w-full items-center justify-between gap-2 px-3 py-2 text-left transition-colors hover:bg-surface-subtle',
                                                                String(prod.id) === productId &&
                                                                    'bg-secondary-soft/60 font-medium text-primary',
                                                            )}
                                                        >
                                                            <span className="truncate text-ink">{prod.name}</span>
                                                            <span className="shrink-0 font-mono-num text-[11px] text-ink-muted">
                                                                {prod.sku}
                                                            </span>
                                                        </button>
                                                    </li>
                                                ))
                                            )}
                                        </ul>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Movement Type */}
                        <div>
                            <Select
                                label="Tipo de movimiento"
                                size="sm"
                                value={movementType}
                                onChange={(e) => {
                                    setMovementType(e.target.value);
                                    applyFilters({ movement_type: e.target.value });
                                }}
                                options={[
                                    { value: '', label: 'Todos los tipos' },
                                    ...movementTypes.map((m) => ({
                                        value: m.value,
                                        label: m.label,
                                    })),
                                ]}
                            />
                        </div>

                        {/* Branch */}
                        <div>
                            <Select
                                label="Sucursal"
                                size="sm"
                                value={branchId}
                                onChange={(e) => {
                                    setBranchId(e.target.value);
                                    applyFilters({ branch_id: e.target.value });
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

                        {/* Date From */}
                        <div>
                            <Input
                                label="Desde"
                                type="date"
                                size="sm"
                                value={from}
                                onChange={(e) => setFrom(e.target.value)}
                            />
                        </div>

                        {/* Date To */}
                        <div>
                            <Input
                                label="Hasta"
                                type="date"
                                size="sm"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="mt-3 flex flex-col gap-2 border-t border-border/70 pt-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="w-full sm:max-w-sm">
                            <Input
                                size="sm"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        applyFilters();
                                    }
                                }}
                                placeholder="Buscar por folio, SKU o observación..."
                                leftIcon={<Search className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            {hasActiveFilters && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={handleClearFilters}
                                    leftIcon={<RotateCcw className="h-3.5 w-3.5" strokeWidth={1.75} />}
                                >
                                    Limpiar
                                </Button>
                            )}
                            <Button variant="primary" size="sm" onClick={() => applyFilters()}>
                                Aplicar filtros
                            </Button>
                        </div>
                    </div>
                </section>

                {/* Filtered Period KPI Strip */}
                <StatStrip items={statItems} columns={4} />

                {/* Immutable Ledger Table */}
                <section aria-label="Listado inmutable de movimientos de Kardex">
                    <EditorialTable
                        columns={columns}
                        data={entries?.data ?? []}
                        rowKey={(row) => row.id}
                        emptyTitle="No se encontraron movimientos"
                        emptyDescription="Ajusta los filtros de producto, tipo de movimiento o fechas para consultar el historial."
                        emptyAction={
                            hasActiveFilters ? (
                                <Button variant="outline" size="sm" onClick={handleClearFilters}>
                                    Restablecer filtros
                                </Button>
                            ) : undefined
                        }
                    />

                    {entries && entries.total > 0 && (
                        <div className="mt-3">
                            <Pagination paginated={entries} />
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
