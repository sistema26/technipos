import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Boxes,
    FolderTree,
    Layers,
    Package,
    Pencil,
    Plus,
    Power,
    Ruler,
    Search,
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
import {
    formatCurrency,
    formatPercent,
    formatQuantity,
    toNumber,
} from '@/services/format';
import { cn } from '@/services/cn';
import {
    ProductFormDrawer,
    type CategoryOptionItem,
    type ProductCatalogRow,
    type UnitOptionItem,
} from './ProductFormDrawer';

const CategoriesManager = lazy(() =>
    import('./CategoriesUnitsManager').then((m) => ({ default: m.CategoriesManager })),
);
const UnitsManager = lazy(() =>
    import('./CategoriesUnitsManager').then((m) => ({ default: m.UnitsManager })),
);

type CatalogTab = 'catalog' | 'categories' | 'units';

type ProductsPageProps = {
    products: Paginated<ProductCatalogRow>;
    categories: CategoryOptionItem[];
    units: UnitOptionItem[];
    filters: {
        search: string;
        category_id: string;
        status: string;
    };
    summary: {
        total: number;
        active: number;
        inactive: number;
        with_presentations: number;
    };
};

function getInitialTab(): CatalogTab {
    if (typeof window === 'undefined') {
        return 'catalog';
    }
    const tabParam = new URLSearchParams(window.location.search).get('tab');
    if (tabParam === 'categories' || tabParam === 'units') {
        return tabParam;
    }
    return 'catalog';
}

export default function ProductsIndex({
    products,
    categories,
    units,
    filters,
    summary,
    branch,
    currency,
}: PageProps<ProductsPageProps>) {
    const { can } = usePermission();
    const canCreate = can('products.create');
    const canEdit = can('products.edit');
    const canViewKardex = can('kardex.view');

    const [activeTab, setActiveTab] = useState<CatalogTab>(getInitialTab);
    const [search, setSearch] = useState(filters.search ?? '');
    const [categoryFilter, setCategoryFilter] = useState(filters.category_id ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.status ?? 'all');

    const [drawerOpen, setDrawerOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<ProductCatalogRow | null>(null);
    const [busyProductId, setBusyProductId] = useState<number | null>(null);

    const debouncedSearch = useDebounce(search, 300);
    const isFirstRender = useRef(true);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        router.get(
            '/products',
            {
                search: debouncedSearch || undefined,
                category_id: categoryFilter || undefined,
                status: statusFilter !== 'all' ? statusFilter : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['products', 'filters'],
            },
        );
    }, [debouncedSearch, categoryFilter, statusFilter]);

    const categoryFilterOptions = useMemo(
        () =>
            categories.map((cat) => ({
                value: String(cat.id),
                label: cat.parent ? `${cat.parent.name} / ${cat.name}` : cat.name,
            })),
        [categories],
    );

    const statItems: StatStripItem[] = useMemo(
        () => [
            {
                id: 'total-products',
                label: 'Catálogo total',
                value: summary.total,
                subvalue: 'SKUs registrados en el negocio',
                icon: <Package className="h-4 w-4" />,
            },
            {
                id: 'active-products',
                label: 'Activos',
                value: summary.active,
                tone: 'success',
                subvalue: 'Disponibles para operación',
            },
            {
                id: 'inactive-products',
                label: 'Inactivos',
                value: summary.inactive,
                tone: summary.inactive > 0 ? 'warning' : 'default',
                subvalue: 'Pausados del catálogo',
            },
            {
                id: 'with-presentations',
                label: 'Con presentaciones',
                value: summary.with_presentations,
                tone: 'primary',
                subvalue: 'Cajas, paquetes o conversiones',
                icon: <Layers className="h-4 w-4" />,
            },
        ],
        [summary],
    );

    const openCreateDrawer = useCallback(() => {
        setEditingProduct(null);
        setDrawerOpen(true);
    }, []);

    const openEditDrawer = useCallback((product: ProductCatalogRow) => {
        setEditingProduct(product);
        setDrawerOpen(true);
    }, []);

    const handleToggleStatus = useCallback((product: ProductCatalogRow) => {
        setBusyProductId(product.id);
        router.patch(
            `/products/${product.id}/toggle`,
            {},
            {
                preserveScroll: true,
                only: ['products', 'summary', 'flash', 'errors'],
                onFinish: () => setBusyProductId(null),
            },
        );
    }, []);

    const clearFilters = () => {
        setSearch('');
        setCategoryFilter('');
        setStatusFilter('all');
    };

    const hasActiveFilters = search !== '' || categoryFilter !== '' || statusFilter !== 'all';

    const columns = useMemo<EditorialColumn<ProductCatalogRow>[]>(() => [
        {
            key: 'product',
            header: 'Producto',
            isPrimary: true,
            render: (row) => {
                const presentationCount = (row.product_units ?? row.units ?? []).length;
                return (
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
                                {presentationCount > 0 && (
                                    <Badge variant="info" size="sm" mono>
                                        +{presentationCount} pres.
                                    </Badge>
                                )}
                            </div>
                            <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-ink-muted">
                                <span className="font-mono-num uppercase tracking-tight">
                                    REF: {row.sku}
                                </span>
                                {row.barcode && (
                                    <span className="font-mono-num text-ink-subtle">
                                        · {row.barcode}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                );
            },
        },
        {
            key: 'category',
            header: 'Categoría',
            mobileLabel: 'Categoría',
            render: (row) =>
                row.category ? (
                    <div className="min-w-0 text-xs">
                        {row.category.parent && (
                            <span className="text-ink-subtle">{row.category.parent.name} / </span>
                        )}
                        <span className="text-ink">{row.category.name}</span>
                    </div>
                ) : (
                    <span className="text-xs text-ink-subtle">Sin categoría</span>
                ),
        },
        {
            key: 'stock',
            header: `Stock (${branch?.code ?? 'Sucursal'})`,
            mobileLabel: 'Stock',
            align: 'right',
            mono: true,
            render: (row) => {
                const qty = toNumber(row.current_stock, 0);
                const min = toNumber(row.minimum_stock, 0);
                const isOut = qty <= 0;
                const isLow = !isOut && min > 0 && qty <= min;
                const unitAbbr = row.base_unit?.abbreviation ?? 'UND';

                return (
                    <div className="inline-flex items-baseline justify-end gap-1">
                        <span
                            className={cn(
                                'font-semibold',
                                isOut
                                    ? 'text-danger'
                                    : isLow
                                      ? 'text-warning'
                                      : 'text-ink',
                            )}
                        >
                            {formatQuantity(row.current_stock)}
                        </span>
                        <span className="text-[11px] text-ink-muted">{unitAbbr}</span>
                    </div>
                );
            },
        },
        {
            key: 'cost',
            header: 'Costo',
            mobileLabel: 'Costo',
            align: 'right',
            mono: true,
            render: (row) => (
                <span className="text-ink-muted">
                    {formatCurrency(row.purchase_cost, currency.symbol, currency.decimals)}
                </span>
            ),
        },
        {
            key: 'price',
            header: 'Precio venta',
            mobileLabel: 'Precio',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => (
                <span className="font-semibold text-ink">
                    {formatCurrency(row.sale_price, currency.symbol, currency.decimals)}
                </span>
            ),
        },
        {
            key: 'margin',
            header: 'Margen',
            mobileLabel: 'Margen',
            align: 'right',
            mono: true,
            render: (row) => {
                const marginVal = toNumber(row.margin_percent, 0);
                const variant =
                    marginVal >= 20 ? 'success' : marginVal > 0 ? 'warning' : 'danger';
                return (
                    <Badge variant={variant} size="sm" mono>
                        {formatPercent(row.margin_percent ?? 0, 1)}
                    </Badge>
                );
            },
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            render: (row) => (
                <Badge variant={row.is_active ? 'success' : 'neutral'} dot>
                    {row.is_active ? 'Activo' : 'Inactivo'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            hideOnMobile: true,
            render: (row) => (
                <div
                    className="inline-flex items-center justify-end gap-1"
                    onClick={(e) => e.stopPropagation()}
                >
                    {canEdit && (
                        <>
                            <Button
                                size="sm"
                                variant="ghost"
                                leftIcon={<Pencil className="h-3.5 w-3.5" />}
                                onClick={() => openEditDrawer(row)}
                            >
                                Editar
                            </Button>
                            <button
                                type="button"
                                disabled={busyProductId === row.id}
                                onClick={() => handleToggleStatus(row)}
                                title={row.is_active ? 'Desactivar producto' : 'Activar producto'}
                                aria-label={row.is_active ? 'Desactivar producto' : 'Activar producto'}
                                className={cn(
                                    'inline-flex h-8 w-8 items-center justify-center rounded-md transition-colors disabled:opacity-40 disabled:cursor-wait',
                                    row.is_active
                                        ? 'text-ink-muted hover:bg-warning-soft hover:text-warning'
                                        : 'text-ink-muted hover:bg-success-soft hover:text-success',
                                )}
                            >
                                <Power className="h-3.5 w-3.5" />
                            </button>
                        </>
                    )}
                    {canViewKardex && (
                        <Link
                            href={`/kardex?product_id=${row.id}`}
                            prefetch="hover"
                            cacheFor="30s"
                            title="Ver Kardex del producto"
                            aria-label={`Ver Kardex de ${row.name}`}
                            className="inline-flex h-8 w-8 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-surface-hover hover:text-primary"
                        >
                            <ArrowLeftRight className="h-3.5 w-3.5" />
                        </Link>
                    )}
                </div>
            ),
        },
    ], [
        branch?.code,
        busyProductId,
        canEdit,
        canViewKardex,
        currency.decimals,
        currency.symbol,
        handleToggleStatus,
        openEditDrawer,
    ]);

    return (
        <AppLayout title="Productos y Catálogo">
            <div className="space-y-6">
                <PageHeader
                    title="Productos y Catálogo"
                    subtitle="Administra artículos, precios de venta, márgenes, categorías y presentaciones de empaque."
                    meta={
                        branch?.name && (
                            <Badge variant="primary" size="sm">
                                {branch.name}
                            </Badge>
                        )
                    }
                    actions={
                        <>
                            <Link
                                href="/inventory"
                                prefetch="hover"
                                cacheFor="30s"
                                className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                            >
                                <Boxes className="h-4 w-4 text-ink-muted" />
                                <span>Inventario</span>
                            </Link>
                            {canCreate && activeTab === 'catalog' && (
                                <Button
                                    variant="primary"
                                    leftIcon={<Plus className="h-4 w-4" />}
                                    onClick={openCreateDrawer}
                                >
                                    Nuevo producto
                                </Button>
                            )}
                        </>
                    }
                />

                {/* Editorial Underline Tabs */}
                <div
                    role="tablist"
                    aria-label="Secciones de catálogo"
                    className="flex flex-wrap items-center gap-1 border-b border-border"
                >
                    {[
                        {
                            id: 'catalog' as const,
                            label: 'Catálogo',
                            count: summary.total,
                            icon: Package,
                        },
                        {
                            id: 'categories' as const,
                            label: 'Categorías',
                            count: categories.length,
                            icon: FolderTree,
                        },
                        {
                            id: 'units' as const,
                            label: 'Unidades',
                            count: units.length,
                            icon: Ruler,
                        },
                    ].map((tab) => {
                        const Icon = tab.icon;
                        const active = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => setActiveTab(tab.id)}
                                className={cn(
                                    'relative -mb-px inline-flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                                    active
                                        ? 'border-primary text-primary'
                                        : 'border-transparent text-ink-muted hover:text-ink',
                                )}
                            >
                                <Icon className="h-4 w-4" strokeWidth={1.75} />
                                <span>{tab.label}</span>
                                <span
                                    className={cn(
                                        'rounded-full px-1.5 py-0.5 font-mono-num text-[11px]',
                                        active
                                            ? 'bg-primary/10 text-primary'
                                            : 'bg-surface-subtle text-ink-muted',
                                    )}
                                >
                                    {tab.count}
                                </span>
                            </button>
                        );
                    })}
                </div>

                {activeTab === 'catalog' && (
                    <div className="space-y-5">
                        <StatStrip items={statItems} columns={4} />

                        {/* Filter Toolbar */}
                        <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                            <div className="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                                <div className="lg:col-span-5">
                                    <Input
                                        placeholder="Buscar por nombre, SKU o código de barras..."
                                        leftIcon={<Search className="h-4 w-4" />}
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        aria-label="Buscar productos"
                                    />
                                </div>
                                <div className="lg:col-span-4">
                                    <Select
                                        placeholder="Todas las categorías"
                                        options={categoryFilterOptions}
                                        value={categoryFilter}
                                        onChange={(e) => setCategoryFilter(e.target.value)}
                                        aria-label="Filtrar por categoría"
                                    />
                                </div>
                                <div className="lg:col-span-3">
                                    <div className="flex h-10 items-center rounded-lg border border-border bg-surface p-0.5">
                                        {[
                                            { id: 'all', label: 'Todos' },
                                            { id: 'active', label: 'Activos' },
                                            { id: 'inactive', label: 'Inactivos' },
                                        ].map((opt) => (
                                            <button
                                                key={opt.id}
                                                type="button"
                                                onClick={() => setStatusFilter(opt.id)}
                                                className={cn(
                                                    'flex-1 rounded-md py-1.5 text-xs font-medium transition-colors',
                                                    statusFilter === opt.id
                                                        ? 'bg-primary text-primary-fg'
                                                        : 'text-ink-muted hover:text-ink',
                                                )}
                                            >
                                                {opt.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            {hasActiveFilters && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    leftIcon={<X className="h-3.5 w-3.5" />}
                                    onClick={clearFilters}
                                >
                                    Limpiar filtros
                                </Button>
                            )}
                        </div>

                        <EditorialTable
                            columns={columns}
                            data={products.data}
                            rowKey={(row) => row.id}
                            onRowClick={canEdit ? openEditDrawer : undefined}
                            emptyIcon={<Package className="h-6 w-6" />}
                            emptyTitle={
                                hasActiveFilters
                                    ? 'Sin productos que coincidan con tu búsqueda'
                                    : 'Tu catálogo aún no tiene productos'
                            }
                            emptyDescription={
                                hasActiveFilters
                                    ? 'Prueba ajustando el término de búsqueda, categoría o filtro de estado.'
                                    : 'Agrega el primer producto del negocio con su precio, costo y unidad base.'
                            }
                            emptyAction={
                                hasActiveFilters ? (
                                    <Button variant="outline" size="sm" onClick={clearFilters}>
                                        Limpiar filtros
                                    </Button>
                                ) : canCreate ? (
                                    <Button
                                        variant="primary"
                                        size="sm"
                                        leftIcon={<Plus className="h-4 w-4" />}
                                        onClick={openCreateDrawer}
                                    >
                                        Nuevo producto
                                    </Button>
                                ) : undefined
                            }
                        />

                        <Pagination paginated={products} />
                    </div>
                )}

                {activeTab === 'categories' && (
                    <Suspense
                        fallback={
                            <div className="h-64 animate-pulse rounded-lg border border-border bg-surface-subtle" />
                        }
                    >
                        <CategoriesManager categories={categories} />
                    </Suspense>
                )}

                {activeTab === 'units' && (
                    <Suspense
                        fallback={
                            <div className="h-64 animate-pulse rounded-lg border border-border bg-surface-subtle" />
                        }
                    >
                        <UnitsManager units={units} />
                    </Suspense>
                )}
            </div>

            {drawerOpen && (
                <ProductFormDrawer
                    open={drawerOpen}
                    product={editingProduct}
                    categories={categories}
                    units={units}
                    onClose={() => setDrawerOpen(false)}
                />
            )}
        </AppLayout>
    );
}
