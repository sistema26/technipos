import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    Search,
    ShoppingCart,
    Trash2,
    UserRound,
    X,
} from 'lucide-react';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    Drawer,
    EditorialTable,
    Input,
    Modal,
    PageHeader,
    Pagination,
    ProductCell,
    Select,
    StatStrip,
    Textarea,
    type EditorialColumn,
    type StatStripItem,
} from '@/components';
import { useDebounce } from '@/hooks/useDebounce';
import { usePermission } from '@/hooks/usePermission';
import { formatCurrency } from '@/services/format';
import type { PageProps, Paginated, Supplier } from '@/types';

interface SupplierRow extends Supplier {
    purchases_count: number;
    received_purchases_count: number;
    pending_purchases_count: number;
    received_purchases_total: string;
    total_purchases_amount: string;
}

interface SuppliersSummary {
    total_suppliers: number;
    active_suppliers: number;
    inactive_suppliers: number;
    total_purchases_count: number;
    received_purchases_volume: string;
}

interface SuppliersIndexProps {
    suppliers: Paginated<SupplierRow>;
    filters: {
        search: string;
        status: string;
    };
    summary: SuppliersSummary;
    canManage: boolean;
    [key: string]: unknown;
}

interface SupplierFormData {
    name: string;
    contact_name: string;
    phone: string;
    email: string;
    tax_id: string;
    address: string;
    notes: string;
    is_active: boolean;
}

const EMPTY_FORM: SupplierFormData = {
    name: '',
    contact_name: '',
    phone: '',
    email: '',
    tax_id: '',
    address: '',
    notes: '',
    is_active: true,
};

export default function SuppliersIndex({
    suppliers,
    filters,
    summary,
    canManage,
}: SuppliersIndexProps) {
    const { currency } = usePage<PageProps>().props;
    const { can } = usePermission();
    const allowManage = canManage || can('suppliers.manage');
    const allowCreatePurchase = can('purchases.create');

    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const debouncedSearch = useDebounce(search, 300);
    const isInitialMount = useRef(true);

    const [drawerOpen, setDrawerOpen] = useState(false);
    const [editingSupplier, setEditingSupplier] = useState<SupplierRow | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<SupplierRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const form = useForm<SupplierFormData>(EMPTY_FORM);

    useEffect(() => {
        if (isInitialMount.current) {
            isInitialMount.current = false;
            return;
        }

        router.get(
            '/suppliers',
            {
                search: debouncedSearch || undefined,
                status: status !== 'all' ? status : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }, [debouncedSearch, status]);

    const openCreateDrawer = () => {
        setEditingSupplier(null);
        form.reset();
        form.clearErrors();
        form.setData({ ...EMPTY_FORM });
        setDrawerOpen(true);
    };

    const openEditDrawer = (supplier: SupplierRow) => {
        setEditingSupplier(supplier);
        form.clearErrors();
        form.setData({
            name: supplier.name,
            contact_name: supplier.contact_name ?? '',
            phone: supplier.phone ?? '',
            email: supplier.email ?? '',
            tax_id: supplier.tax_id ?? '',
            address: supplier.address ?? '',
            notes: supplier.notes ?? '',
            is_active: supplier.is_active,
        });
        setDrawerOpen(true);
    };

    const closeDrawer = () => {
        setDrawerOpen(false);
        setEditingSupplier(null);
        form.clearErrors();
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (editingSupplier) {
            form.put(`/suppliers/${editingSupplier.id}`, {
                preserveScroll: true,
                onSuccess: () => closeDrawer(),
            });
        } else {
            form.post('/suppliers', {
                preserveScroll: true,
                onSuccess: () => closeDrawer(),
            });
        }
    };

    const handleConfirmDelete = () => {
        if (!deleteTarget) {
            return;
        }
        setDeleting(true);
        router.delete(`/suppliers/${deleteTarget.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
                if (editingSupplier?.id === deleteTarget.id) {
                    closeDrawer();
                }
            },
        });
    };

    const clearFilters = () => {
        setSearch('');
        setStatus('all');
    };

    const hasActiveFilters = search.trim() !== '' || status !== 'all';

    const stats: StatStripItem[] = [
        {
            id: 'total',
            label: 'Total proveedores',
            value: summary.total_suppliers,
            subvalue: `${summary.inactive_suppliers} inactivos`,
            icon: <Building2 className="h-4 w-4" strokeWidth={1.75} />,
        },
        {
            id: 'active',
            label: 'Proveedores activos',
            value: summary.active_suppliers,
            tone: 'success',
            subvalue: 'Disponibles para órdenes',
            icon: <CheckCircle2 className="h-4 w-4" strokeWidth={1.75} />,
        },
        {
            id: 'orders',
            label: 'Órdenes vigentes',
            value: summary.total_purchases_count,
            subvalue: 'Pendientes y recibidas',
            icon: <ShoppingCart className="h-4 w-4" strokeWidth={1.75} />,
        },
        {
            id: 'volume',
            label: 'Volumen recibido',
            value: formatCurrency(summary.received_purchases_volume, currency.symbol, currency.decimals),
            tone: 'primary',
            subvalue: 'Total de compras ingresadas',
        },
    ];

    const columns: EditorialColumn<SupplierRow>[] = [
        {
            key: 'name',
            header: 'Proveedor',
            isPrimary: true,
            render: (row) => (
                <ProductCell
                    name={row.name}
                    sku={row.tax_id ? `RUC ${row.tax_id}` : undefined}
                    subtitle={
                        row.address ? (
                            <span className="inline-flex items-center gap-1">
                                <MapPin className="h-3 w-3 shrink-0" strokeWidth={1.75} />
                                <span className="truncate max-w-[260px]">{row.address}</span>
                            </span>
                        ) : undefined
                    }
                />
            ),
        },
        {
            key: 'contact',
            header: 'Contacto',
            mobileLabel: 'Contacto',
            render: (row) => (
                <div className="space-y-0.5 text-xs">
                    {row.contact_name ? (
                        <div className="flex items-center gap-1.5 font-medium text-ink">
                            <UserRound className="h-3.5 w-3.5 text-ink-muted shrink-0" strokeWidth={1.75} />
                            <span>{row.contact_name}</span>
                        </div>
                    ) : (
                        <span className="text-ink-subtle">Sin contacto</span>
                    )}
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-ink-muted">
                        {row.phone && (
                            <span className="inline-flex items-center gap-1 font-mono-num">
                                <Phone className="h-3 w-3" strokeWidth={1.75} />
                                {row.phone}
                            </span>
                        )}
                        {row.email && (
                            <span className="inline-flex items-center gap-1 truncate max-w-[200px]">
                                <Mail className="h-3 w-3" strokeWidth={1.75} />
                                {row.email}
                            </span>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'purchases_count',
            header: 'Órdenes',
            align: 'right',
            mono: true,
            mobileLabel: 'Órdenes',
            render: (row) => (
                <div className="text-right">
                    <div className="font-mono-num font-medium text-ink">{row.purchases_count}</div>
                    {row.pending_purchases_count > 0 && (
                        <div className="text-[11px] text-warning">
                            {row.pending_purchases_count} pend.
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'received_total',
            header: 'Total recibido',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => (
                <div className="text-right">
                    <div className="font-mono-num font-semibold text-ink">
                        {formatCurrency(row.received_purchases_total, currency.symbol, currency.decimals)}
                    </div>
                    <div className="text-[11px] text-ink-muted">
                        {row.received_purchases_count}{' '}
                        {row.received_purchases_count === 1 ? 'recibida' : 'recibidas'}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            mobileLabel: 'Estado',
            render: (row) => (
                <Badge variant={row.is_active ? 'success' : 'neutral'} dot size="sm">
                    {row.is_active ? 'Activo' : 'Inactivo'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            hideOnMobile: false,
            render: (row) => (
                <div
                    className="flex items-center justify-end gap-1.5"
                    onClick={(e) => e.stopPropagation()}
                >
                    {allowCreatePurchase && row.is_active && (
                        <Link
                            href={`/purchases/create?supplier_id=${row.id}`}
                            className="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-surface px-2.5 text-xs font-medium text-ink transition-colors hover:bg-surface-subtle hover:border-border-strong"
                            title="Crear orden de compra con este proveedor"
                        >
                            <ShoppingCart className="h-3.5 w-3.5 text-primary" strokeWidth={1.75} />
                            <span className="hidden lg:inline">Comprar</span>
                        </Link>
                    )}
                    {allowManage && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => openEditDrawer(row)}
                            leftIcon={<Pencil className="h-3.5 w-3.5" strokeWidth={1.75} />}
                        >
                            Editar
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Proveedores">
            <div className="space-y-6">
                <PageHeader
                    title="Proveedores"
                    subtitle="Directorio de distribuidores, contactos comerciales y resumen de abastecimiento."
                    breadcrumbs={[
                        { label: 'Inicio', href: '/dashboard' },
                        { label: 'Compras', href: '/purchases' },
                        { label: 'Proveedores' },
                    ]}
                    actions={
                        <>
                            <Link
                                href="/purchases"
                                className="inline-flex h-[var(--control-h-md)] min-h-10 items-center justify-center rounded-lg border border-border bg-surface px-4 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                            >
                                Ver compras
                            </Link>
                            {allowManage && (
                                <Button
                                    variant="primary"
                                    leftIcon={<Plus className="h-4 w-4" strokeWidth={1.75} />}
                                    onClick={openCreateDrawer}
                                >
                                    Nuevo proveedor
                                </Button>
                            )}
                        </>
                    }
                />

                <StatStrip items={stats} columns={4} />

                {/* Filter Bar */}
                <section
                    aria-label="Filtros de proveedores"
                    className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
                >
                    <div className="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-12">
                        <div className="sm:col-span-7 lg:col-span-6">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por nombre, contacto, teléfono, correo o RUC..."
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
                        <div className="sm:col-span-5 lg:col-span-3">
                            <Select
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                                aria-label="Filtrar por estado"
                                options={[
                                    { value: 'all', label: 'Todos los estados' },
                                    { value: 'active', label: 'Solo activos' },
                                    { value: 'inactive', label: 'Solo inactivos' },
                                ]}
                            />
                        </div>
                    </div>

                    {hasActiveFilters && (
                        <Button variant="ghost" size="sm" onClick={clearFilters}>
                            Limpiar filtros
                        </Button>
                    )}
                </section>

                {/* Suppliers Editorial Table */}
                <EditorialTable<SupplierRow>
                    columns={columns}
                    data={suppliers.data}
                    rowKey={(row) => row.id}
                    onRowClick={allowManage ? (row) => openEditDrawer(row) : undefined}
                    emptyTitle={
                        hasActiveFilters
                            ? 'No se encontraron proveedores'
                            : 'Aún no hay proveedores registrados'
                    }
                    emptyDescription={
                        hasActiveFilters
                            ? 'Prueba ajustando el término de búsqueda o el filtro de estado.'
                            : 'Registra tus distribuidores para emitir órdenes de compra y controlar costos.'
                    }
                    emptyAction={
                        hasActiveFilters ? (
                            <Button variant="outline" size="sm" onClick={clearFilters}>
                                Limpiar filtros
                            </Button>
                        ) : allowManage ? (
                            <Button
                                variant="primary"
                                size="sm"
                                leftIcon={<Plus className="h-4 w-4" />}
                                onClick={openCreateDrawer}
                            >
                                Registrar primer proveedor
                            </Button>
                        ) : undefined
                    }
                />

                <Pagination paginated={suppliers} />
            </div>

            {/* Create / Edit Supplier Drawer */}
            <Drawer
                open={drawerOpen}
                onClose={closeDrawer}
                title={editingSupplier ? 'Editar proveedor' : 'Nuevo proveedor'}
                description={
                    editingSupplier
                        ? 'Actualiza los datos de contacto, identificación fiscal o estado del distribuidor.'
                        : 'Registra un distribuidor para asociarlo a nuevas órdenes de compra.'
                }
                size="md"
                footer={
                    <div className="flex w-full items-center justify-between gap-2">
                        <div>
                            {editingSupplier && editingSupplier.purchases_count === 0 && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="text-danger hover:bg-danger-soft"
                                    leftIcon={<Trash2 className="h-3.5 w-3.5" />}
                                    onClick={() => setDeleteTarget(editingSupplier)}
                                >
                                    Eliminar
                                </Button>
                            )}
                        </div>
                        <div className="flex items-center gap-2">
                            <Button variant="outline" onClick={closeDrawer} disabled={form.processing}>
                                Cancelar
                            </Button>
                            <Button
                                variant="primary"
                                type="submit"
                                form="supplier-drawer-form"
                                loading={form.processing}
                            >
                                {editingSupplier ? 'Guardar cambios' : 'Crear proveedor'}
                            </Button>
                        </div>
                    </div>
                }
            >
                <form id="supplier-drawer-form" onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Nombre o razón social"
                        required
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        error={form.errors.name}
                        placeholder="Ej. Distribuidora FEMSA Nicaragua S.A."
                    />

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Input
                            label="RUC / Identificación fiscal"
                            mono
                            value={form.data.tax_id}
                            onChange={(e) => form.setData('tax_id', e.target.value)}
                            error={form.errors.tax_id}
                            placeholder="Ej. J0310000112233"
                        />

                        <Input
                            label="Persona de contacto"
                            value={form.data.contact_name}
                            onChange={(e) => form.setData('contact_name', e.target.value)}
                            error={form.errors.contact_name}
                            placeholder="Ej. Roberto Castillo"
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Input
                            label="Teléfono"
                            mono
                            value={form.data.phone}
                            onChange={(e) => form.setData('phone', e.target.value)}
                            error={form.errors.phone}
                            placeholder="+505 2255-7400"
                        />

                        <Input
                            label="Correo electrónico"
                            type="email"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            error={form.errors.email}
                            placeholder="pedidos@distribuidora.ni"
                        />
                    </div>

                    <Input
                        label="Dirección"
                        value={form.data.address}
                        onChange={(e) => form.setData('address', e.target.value)}
                        error={form.errors.address}
                        placeholder="Carretera Norte Km 4.5, Managua"
                    />

                    <Textarea
                        label="Notas comerciales"
                        rows={3}
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                        error={form.errors.notes}
                        placeholder="Días de entrega, condiciones de crédito, monto mínimo..."
                    />

                    <div className="flex items-center justify-between rounded-lg border border-border bg-surface-subtle px-3.5 py-3">
                        <div>
                            <p className="text-sm font-medium text-ink">Proveedor activo</p>
                            <p className="text-xs text-ink-muted">
                                Solo los proveedores activos aparecen disponibles al crear compras.
                            </p>
                        </div>
                        <label className="relative inline-flex cursor-pointer items-center">
                            <input
                                type="checkbox"
                                className="h-4 w-4 rounded border-border accent-primary"
                                checked={form.data.is_active}
                                onChange={(e) => form.setData('is_active', e.target.checked)}
                            />
                        </label>
                    </div>

                    {editingSupplier && editingSupplier.purchases_count > 0 && (
                        <Alert variant="neutral" title="Historial vinculado">
                            Este proveedor cuenta con{' '}
                            <span className="font-mono-num font-semibold">
                                {editingSupplier.purchases_count}
                            </span>{' '}
                            órdenes registradas. Para preservar la trazabilidad contable, desactívalo en lugar de eliminarlo.
                        </Alert>
                    )}
                </form>
            </Drawer>

            {/* Delete Confirmation Modal */}
            <Modal
                open={Boolean(deleteTarget)}
                onClose={() => !deleting && setDeleteTarget(null)}
                preventClose={deleting}
                size="sm"
                title="Eliminar proveedor"
                description="Esta acción eliminará el proveedor de forma permanente."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setDeleteTarget(null)}
                            disabled={deleting}
                        >
                            Cancelar
                        </Button>
                        <Button
                            variant="danger"
                            loading={deleting}
                            onClick={handleConfirmDelete}
                        >
                            Sí, eliminar
                        </Button>
                    </>
                }
            >
                <p className="text-sm text-ink">
                    ¿Confirmas que deseas eliminar al proveedor{' '}
                    <span className="font-semibold">{deleteTarget?.name}</span>?
                </p>
            </Modal>
        </AppLayout>
    );
}
