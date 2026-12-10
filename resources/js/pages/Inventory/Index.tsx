import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    Boxes,
    CircleOff,
    Package,
    Search,
    SlidersHorizontal,
    Wallet,
    X,
} from 'lucide-react';
import type { PageProps, Paginated } from '@/types';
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
    type StatStripItem,
} from '@/components';
import { useDebounce } from '@/hooks/useDebounce';
import { usePermission } from '@/hooks/usePermission';
import { formatCurrency, formatQuantity } from '@/services/format';
import { cn } from '@/services/cn';
import { AdjustStockDrawer, type InventoryRow } from './AdjustStockDrawer';

interface InventoryCategoryFilter {
    id: number;
    parent_id: number | null;
    name: string;
    parent_name: string | null;
}

type InventoryPageProps = {
    items: Paginated<InventoryRow>;
    stats: {
        total_skus: number;
        active_skus: number;
        inventory_value: string;
        low_stock_count: number;
        out_of_stock_count: number;
    };
    categories: InventoryCategoryFilter[];
    filters: {
        search: string;
        category_id: string;
        stock_status: string;
        active_status: string;
    };
};

export default function InventoryIndex({
    items,
    stats,
    categories,
    filters,
    branch,
    currency,
}: PageProps<InventoryPageProps>) {
    const { can } = usePermission();
    const canAdjust = can('inventory.adjust');
    const canViewKardex = can('kardex.view');
    const canViewProducts = can('products.view');

    const [search, setSearch] = useState(filters.search ?? '');
    const [categoryId, setCategoryId] = useState(filters.category_id ?? '');
    const [stockStatus, setStockStatus] = useState(filters.stock_status ?? 'all');
    const [activeStatus, setActiveStatus] = useState(filters.active_status ?? 'active');

    const [adjustDrawerOpen, setAdjustDrawerOpen] = useState(false);
    const [selectedItem, setSelectedItem] = useState<InventoryRow | null>(null);

    const debouncedSearch = useDebounce(search, 300);
    const isFirstRender = useRef(true);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        router.get(
            '/inventory',
            {
                search: debouncedSearch || undefined,
                category_id: categoryId || undefined,
                stock_status: stockStatus !== 'all' ? stockStatus : undefined,
                active_status: activeStatus !== 'active' ? activeStatus : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['items', 'filters'],
            },
        );
    }, [debouncedSearch, categoryId, stockStatus, activeStatus]);

    const categoryOptions = useMemo(
        () =>
            categories.map((cat) => ({
                value: String(cat.id),
                label: cat.parent_name ? `${cat.parent_name} / ${cat.name}` : cat.name,
            })),
        [categories],
    );

    const statItems: StatStripItem[] = useMemo(
        () => [
            {
                id: 'total-skus',
                label: 'Total SKUs',
                value: stats.total_skus,
                subvalue: `${stats.active_skus} activos en catálogo`,
                icon: <Boxes className="h-4 w-4" />,
            },
            {
                id: 'inventory-value',
                label: 'Valor inventario al costo',
                value: formatCurrency(stats.inventory_value, currency.symbol, currency.decimals),
                tone: 'primary',
                subvalue: `Sucursal ${branch?.code ?? ''}`.trim(),
                icon: <Wallet className="h-4 w-4" />,
            },
            {
                id: 'low-stock',
                label: 'Stock bajo',
                value: stats.low_stock_count,
                tone: stats.low_stock_count > 0 ? 'warning' : 'success',
                subvalue: 'En o debajo del mínimo',
                icon: <AlertTriangle className="h-4 w-4" />,
            },
            {
                id: 'out-of-stock',
                label: 'Agotados',
                value: stats.out_of_stock_count,
                tone: stats.out_of_stock_count > 0 ? 'danger' : 'success',
                subvalue: 'Sin existencias disponibles',
                icon: <CircleOff className="h-4 w-4" />,
            },
        ],
        [stats, currency, branch],
    );

    const openAdjustDrawer = (item: InventoryRow) => {
        setSelectedItem(item);
        setAdjustDrawerOpen(true);
    };

    const clearFilters = () => {
        setSearch('');
        setCategoryId('');
        setStockStatus('all');
        setActiveStatus('active');
    };

    const hasActiveFilters =
        search !== '' ||
        categoryId !== '' ||
        stockStatus !== 'all' ||
        activeStatus !== 'active';

    const columns: EditorialColumn<InventoryRow>[] = [
        {
            key: 'product',
            header: 'Producto',
            isPrimary: true,
            render: (row) => (
                <div className="flex items-center gap-3 min-w-0">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-md border border-border bg-surface-subtle">
                        {row.image_url ? (
                            <img
                                src={row.image_url}
                                alt={row.name}
                                className="h-full w-full object-cover"
                                loading="lazy"
                            />
                        ) : (
                            <Package className="h-4 w-4 text-ink-subtle" strokeWidth={1.6} />
                        )}
                    </div>
                    <div className="min-w-0">
                        <div className="flex items-center gap-2">
                            <span className="truncate font-medium text-ink">{row.name}</span>
                            {!row.is_active && (
                                <Badge variant="neutral" size="sm">
                                    Inactivo
                                </Badge>
                            )}
                        </div>
                        <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-ink-muted">
                            <span className="font-mono-num uppercase tracking-tight">
                                REF: {row.sku}
                            </span>
                            {row.category_name && (
                                <span className="truncate text-ink-subtle">
                                    · {row.category_name}
                                </span>
                            )}
                        </div>
                    </div>
                </div>
            ),
        },
        {
            key: 'quantity',
            header: 'Existencia',
            mobileLabel: 'Existencia',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => (
                <div className="inline-flex items-center justify-end gap-2">
                    <span
                        className={cn(
                            'font-semibold',
                            row.stock_status === 'out'
                                ? 'text-danger'
                                : row.stock_status === 'low'
                                  ? 'text-warning'
                                  : 'text-ink',
                        )}
                    >
                        {formatQuantity(row.quantity)}{' '}
                        <span className="text-[11px] font-normal text-ink-muted">
                            {row.unit_abbreviation}
                        </span>
                    </span>
                </div>
            ),
        },
        {
            key: 'minimum_stock',
            header: 'Mínimo',
            mobileLabel: 'Mínimo',
            align: 'right',
            mono: true,
            render: (row) => (
                <span className="text-ink-muted">
                    {formatQuantity(row.minimum_stock)} {row.unit_abbreviation}
                </span>
            ),
        },
        {
            key: 'stock_status',
            header: 'Nivel',
            mobileLabel: 'Nivel',
            align: 'center',
            render: (row) => {
                if (row.stock_status === 'out') {
                    return (
                        <Badge variant="danger" dot>
                            Agotado
                        </Badge>
                    );
                }
                if (row.stock_status === 'low') {
                    return (
                        <Badge variant="warning" dot>
                            Stock bajo
                        </Badge>
                    );
                }
                return (
                    <Badge variant="success" dot>
                        Disponible
                    </Badge>
                );
            },
        },
        {
            key: 'average_cost',
            header: 'Costo prom.',
            mobileLabel: 'Costo prom.',
            align: 'right',
            mono: true,
            render: (row) => (
                <span className="text-ink-muted">
                    {formatCurrency(row.average_cost, currency.symbol, currency.decimals)}
                </span>
            ),
        },
        {
            key: 'stock_value',
            header: 'Valor al costo',
            mobileLabel: 'Valor',
            align: 'right',
            mono: true,
            render: (row) => (
                <span className="font-medium text-ink">
                    {formatCurrency(row.stock_value, currency.symbol, currency.decimals)}
                </span>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            hideOnMobile: false,
            render: (row) => (
                <div
                    className="inline-flex items-center justify-end gap-1.5"
                    onClick={(e) => e.stopPropagation()}
                >
                    {canAdjust && (
                        <Button
                            size="sm"
                            variant="outline"
                            leftIcon={<SlidersHorizontal className="h-3.5 w-3.5" />}
                            onClick={() => openAdjustDrawer(row)}
                        >
                            Ajustar stock
                        </Button>
                    )}
                    {canViewKardex && (
                        <Link
                            href={`/kardex?product_id=${row.product_id}`}
                            title="Ver Kardex"
                            className="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-surface px-2.5 text-xs font-medium text-ink-muted transition-colors hover:bg-surface-subtle hover:text-primary"
                        >
                            <ArrowLeftRight className="h-3.5 w-3.5" />
                            <span className="hidden xl:inline">Kardex</span>
                        </Link>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Inventario">
            <div className="space-y-6">
                <PageHeader
                    title="Inventario en Vivo"
                    subtitle="Existencias reales por sucursal, alertas de reposición y ajustes auditados conectados al Kardex."
                    meta={
                        branch?.name && (
                            <Badge variant="primary" size="sm">
                                {branch.name}
                            </Badge>
                        )
                    }
                    actions={
                        <>
                            {canViewProducts && (
                                <Link
                                    href="/products"
                                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                                >
                                    <Package className="h-4 w-4 text-ink-muted" />
                                    <span>Catálogo</span>
                                </Link>
                            )}
                            {canViewKardex && (
                                <Link
                                    href="/kardex"
                                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                                >
                                    <ArrowLeftRight className="h-4 w-4 text-ink-muted" />
                                    <span>Ver Kardex</span>
                                </Link>
                            )}
                        </>
                    }
                />

                <StatStrip items={statItems} columns={4} />

                {/* Quick Filter Chips & Search */}
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {[
                                { id: 'all', label: 'Todos', count: null },
                                {
                                    id: 'low',
                                    label: 'Stock bajo',
                                    count: stats.low_stock_count,
                                },
                                {
                                    id: 'out',
                                    label: 'Agotados',
                                    count: stats.out_of_stock_count,
                                },
                                { id: 'ok', label: 'Disponible', count: null },
                            ].map((chip) => {
                                const active = stockStatus === chip.id;
                                return (
                                    <button
                                        key={chip.id}
                                        type="button"
                                        onClick={() => setStockStatus(chip.id)}
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors',
                                            active
                                                ? 'border-primary bg-primary text-primary-fg'
                                                : 'border-border bg-surface text-ink-muted hover:bg-surface-subtle hover:text-ink',
                                        )}
                                    >
                                        <span>{chip.label}</span>
                                        {chip.count !== null && (
                                            <span
                                                className={cn(
                                                    'font-mono-num text-[11px]',
                                                    active ? 'opacity-90' : 'text-ink-subtle',
                                                )}
                                            >
                                                ({chip.count})
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>

                        <div className="inline-flex items-center rounded-lg border border-border bg-surface p-0.5">
                            {[
                                { id: 'active', label: 'Activos' },
                                { id: 'inactive', label: 'Inactivos' },
                                { id: 'all', label: 'Todos' },
                            ].map((opt) => (
                                <button
                                    key={opt.id}
                                    type="button"
                                    onClick={() => setActiveStatus(opt.id)}
                                    className={cn(
                                        'rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                        activeStatus === opt.id
                                            ? 'bg-primary text-primary-fg'
                                            : 'text-ink-muted hover:text-ink',
                                    )}
                                >
                                    {opt.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <div className="flex-1">
                            <Input
                                placeholder="Buscar por nombre, SKU o código de barras..."
                                leftIcon={<Search className="h-4 w-4" />}
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                aria-label="Buscar en inventario"
                            />
                        </div>
                        <div className="sm:w-64">
                            <Select
                                placeholder="Todas las categorías"
                                options={categoryOptions}
                                value={categoryId}
                                onChange={(e) => setCategoryId(e.target.value)}
                                aria-label="Filtrar por categoría"
                            />
                        </div>
                        {hasActiveFilters && (
                            <Button
                                size="sm"
                                variant="ghost"
                                leftIcon={<X className="h-3.5 w-3.5" />}
                                onClick={clearFilters}
                            >
                                Limpiar
                            </Button>
                        )}
                    </div>
                </div>

                <EditorialTable
                    columns={columns}
                    data={items.data}
                    rowKey={(row) => row.product_id}
                    emptyIcon={<Boxes className="h-6 w-6" />}
                    emptyTitle={
                        hasActiveFilters
                            ? 'No hay existencias que coincidan con el filtro'
                            : 'No hay productos en el inventario de esta sucursal'
                    }
                    emptyDescription={
                        hasActiveFilters
                            ? 'Ajusta los filtros de stock, categoría o búsqueda para ver otros productos.'
                            : 'Crea productos en el catálogo o recibe una compra para registrar existencias.'
                    }
                    emptyAction={
                        hasActiveFilters ? (
                            <Button size="sm" variant="outline" onClick={clearFilters}>
                                Ver todo el inventario
                            </Button>
                        ) : undefined
                    }
                />

                <Pagination paginated={items} />
            </div>

            {adjustDrawerOpen && (
                <AdjustStockDrawer
                    open={adjustDrawerOpen}
                    item={selectedItem}
                    onClose={() => setAdjustDrawerOpen(false)}
                />
            )}
        </AppLayout>
    );
}
