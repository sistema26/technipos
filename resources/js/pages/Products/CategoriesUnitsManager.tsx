import { useMemo, useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { FolderTree, Pencil, Plus, Ruler, Trash2 } from 'lucide-react';
import {
    Badge,
    Button,
    EditorialTable,
    Input,
    Modal,
    Select,
    Textarea,
    type EditorialColumn,
} from '@/components';
import { usePermission } from '@/hooks/usePermission';
import type { CategoryOptionItem, UnitOptionItem } from './ProductFormDrawer';

export interface CategoriesManagerProps {
    categories: CategoryOptionItem[];
}

export function CategoriesManager({ categories }: CategoriesManagerProps) {
    const { can } = usePermission();
    const canCreate = can('products.create');
    const canEdit = can('products.edit');

    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<CategoryOptionItem | null>(null);

    const form = useForm({
        name: '',
        parent_id: '',
        description: '',
        is_active: true,
    });

    const parentOptions = useMemo(
        () =>
            categories
                .filter((c) => c.parent_id === null && c.id !== editing?.id)
                .map((c) => ({
                    value: String(c.id),
                    label: c.name,
                })),
        [categories, editing],
    );

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        form.setData({
            name: '',
            parent_id: '',
            description: '',
            is_active: true,
        });
        setModalOpen(true);
    };

    const openEdit = (cat: CategoryOptionItem) => {
        setEditing(cat);
        form.clearErrors();
        form.setData({
            name: cat.name,
            parent_id: cat.parent_id ? String(cat.parent_id) : '',
            description: cat.description ?? '',
            is_active: Boolean(cat.is_active),
        });
        setModalOpen(true);
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (editing) {
            form.put(`/categories/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
            });
        } else {
            form.post('/categories', {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
            });
        }
    };

    const handleDelete = (cat: CategoryOptionItem) => {
        if (!window.confirm(`¿Eliminar la categoría "${cat.name}"?`)) {
            return;
        }
        router.delete(`/categories/${cat.id}`, { preserveScroll: true });
    };

    const columns: EditorialColumn<CategoryOptionItem>[] = [
        {
            key: 'name',
            header: 'Categoría',
            isPrimary: true,
            render: (row) => (
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        {row.parent && (
                            <span className="text-xs text-ink-subtle font-mono-num">↳</span>
                        )}
                        <span className="font-medium text-ink">{row.name}</span>
                        {row.parent && (
                            <Badge variant="neutral" size="sm">
                                {row.parent.name}
                            </Badge>
                        )}
                    </div>
                    {row.description && (
                        <p className="mt-0.5 truncate text-xs text-ink-muted">{row.description}</p>
                    )}
                </div>
            ),
        },
        {
            key: 'slug',
            header: 'Slug',
            mono: true,
            render: (row) => <span className="text-xs text-ink-muted">{row.slug}</span>,
        },
        {
            key: 'products_count',
            header: 'Productos',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => row.products_count ?? 0,
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            render: (row) => (
                <Badge variant={row.is_active ? 'success' : 'neutral'} dot>
                    {row.is_active ? 'Activa' : 'Inactiva'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            hideOnMobile: false,
            render: (row) =>
                canEdit ? (
                    <div className="inline-flex items-center justify-end gap-1">
                        <Button
                            size="sm"
                            variant="ghost"
                            leftIcon={<Pencil className="h-3.5 w-3.5" />}
                            onClick={() => openEdit(row)}
                        >
                            Editar
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            disabled={(row.products_count ?? 0) > 0 || (row.children_count ?? 0) > 0}
                            onClick={() => handleDelete(row)}
                            aria-label={`Eliminar ${row.name}`}
                            className="text-danger hover:bg-danger-soft"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                ) : (
                    <span className="text-xs text-ink-subtle">—</span>
                ),
        },
    ];

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="font-display text-base font-semibold text-ink">
                        Categorías y subcategorías
                    </h2>
                    <p className="text-xs text-ink-muted">
                        Organiza tu catálogo en familias principales y subcategorías para agilizar búsquedas en POS y reportes.
                    </p>
                </div>
                {canCreate && (
                    <Button
                        size="sm"
                        variant="primary"
                        leftIcon={<Plus className="h-4 w-4" />}
                        onClick={openCreate}
                    >
                        Nueva categoría
                    </Button>
                )}
            </div>

            <EditorialTable
                columns={columns}
                data={categories}
                rowKey={(row) => row.id}
                emptyIcon={<FolderTree className="h-6 w-6" />}
                emptyTitle="Sin categorías registradas"
                emptyDescription="Crea tu primera categoría para clasificar los productos del kiosco."
            />

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Editar categoría' : 'Nueva categoría'}
                description="Puedes crear una categoría principal o asignarla como subcategoría de una existente."
                size="sm"
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setModalOpen(false)} disabled={form.processing}>
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            form="technipos-category-form"
                            variant="primary"
                            loading={form.processing}
                        >
                            {editing ? 'Guardar cambios' : 'Crear categoría'}
                        </Button>
                    </>
                }
            >
                <form id="technipos-category-form" onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Nombre"
                        required
                        placeholder="Ej. Bebidas Frías"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        error={form.errors.name}
                    />
                    <Select
                        label="Categoría padre (opcional)"
                        placeholder="Categoría principal (sin padre)"
                        options={parentOptions}
                        value={form.data.parent_id}
                        onChange={(e) => form.setData('parent_id', e.target.value)}
                        error={form.errors.parent_id}
                    />
                    <Textarea
                        label="Descripción"
                        rows={2}
                        placeholder="Breve descripción opcional..."
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                        error={form.errors.description}
                    />
                    <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-ink">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(e) => form.setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded border-border accent-primary"
                        />
                        <span>Categoría activa</span>
                    </label>
                </form>
            </Modal>
        </div>
    );
}

export interface UnitsManagerProps {
    units: UnitOptionItem[];
}

export function UnitsManager({ units }: UnitsManagerProps) {
    const { can } = usePermission();
    const canCreate = can('products.create');
    const canEdit = can('products.edit');

    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<UnitOptionItem | null>(null);

    const form = useForm({
        name: '',
        abbreviation: '',
        is_active: true,
    });

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        form.setData({
            name: '',
            abbreviation: '',
            is_active: true,
        });
        setModalOpen(true);
    };

    const openEdit = (unit: UnitOptionItem) => {
        setEditing(unit);
        form.clearErrors();
        form.setData({
            name: unit.name,
            abbreviation: unit.abbreviation,
            is_active: Boolean(unit.is_active),
        });
        setModalOpen(true);
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (editing) {
            form.put(`/units/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
            });
        } else {
            form.post('/units', {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
            });
        }
    };

    const handleDelete = (unit: UnitOptionItem) => {
        if (!window.confirm(`¿Eliminar la unidad "${unit.name}" (${unit.abbreviation})?`)) {
            return;
        }
        router.delete(`/units/${unit.id}`, { preserveScroll: true });
    };

    const columns: EditorialColumn<UnitOptionItem>[] = [
        {
            key: 'name',
            header: 'Unidad',
            isPrimary: true,
            render: (row) => <span className="font-medium text-ink">{row.name}</span>,
        },
        {
            key: 'abbreviation',
            header: 'Abreviatura',
            mono: true,
            render: (row) => (
                <Badge variant="primary" mono>
                    {row.abbreviation}
                </Badge>
            ),
        },
        {
            key: 'usage',
            header: 'Uso en catálogo',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (row) => {
                const total = (row.base_products_count ?? 0) + (row.product_units_count ?? 0);
                return (
                    <span className="text-xs text-ink-muted">
                        {total} {total === 1 ? 'vínculo' : 'vínculos'}
                    </span>
                );
            },
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            render: (row) => (
                <Badge variant={row.is_active ? 'success' : 'neutral'} dot>
                    {row.is_active ? 'Activa' : 'Inactiva'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            render: (row) => {
                const inUse = (row.base_products_count ?? 0) + (row.product_units_count ?? 0) > 0;
                return canEdit ? (
                    <div className="inline-flex items-center justify-end gap-1">
                        <Button
                            size="sm"
                            variant="ghost"
                            leftIcon={<Pencil className="h-3.5 w-3.5" />}
                            onClick={() => openEdit(row)}
                        >
                            Editar
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            disabled={inUse}
                            onClick={() => handleDelete(row)}
                            aria-label={`Eliminar ${row.name}`}
                            className="text-danger hover:bg-danger-soft"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                ) : (
                    <span className="text-xs text-ink-subtle">—</span>
                );
            },
        },
    ];

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="font-display text-base font-semibold text-ink">
                        Unidades de medida
                    </h2>
                    <p className="text-xs text-ink-muted">
                        Configura unidades base (UND, BOT) y presentaciones de empaque (PAQ, CJA, BLS) para conversiones exactas.
                    </p>
                </div>
                {canCreate && (
                    <Button
                        size="sm"
                        variant="primary"
                        leftIcon={<Plus className="h-4 w-4" />}
                        onClick={openCreate}
                    >
                        Nueva unidad
                    </Button>
                )}
            </div>

            <EditorialTable
                columns={columns}
                data={units}
                rowKey={(row) => row.id}
                emptyIcon={<Ruler className="h-6 w-6" />}
                emptyTitle="Sin unidades registradas"
                emptyDescription="Agrega las unidades de medida que utiliza tu inventario."
            />

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Editar unidad' : 'Nueva unidad de medida'}
                description="Las abreviaturas se muestran en etiquetas de stock, POS y reportes."
                size="sm"
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setModalOpen(false)} disabled={form.processing}>
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            form="technipos-unit-form"
                            variant="primary"
                            loading={form.processing}
                        >
                            {editing ? 'Guardar cambios' : 'Crear unidad'}
                        </Button>
                    </>
                }
            >
                <form id="technipos-unit-form" onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Nombre de la unidad"
                        required
                        placeholder="Ej. Caja, Paquete, Docena"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        error={form.errors.name}
                    />
                    <Input
                        label="Abreviatura"
                        required
                        mono
                        maxLength={20}
                        placeholder="Ej. CJA, PAQ, DOC"
                        value={form.data.abbreviation}
                        onChange={(e) => form.setData('abbreviation', e.target.value.toUpperCase())}
                        error={form.errors.abbreviation}
                    />
                    <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-ink">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(e) => form.setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded border-border accent-primary"
                        />
                        <span>Unidad activa</span>
                    </label>
                </form>
            </Modal>
        </div>
    );
}
