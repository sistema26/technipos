import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { z } from 'zod';
import {
    CheckCircle2,
    Edit3,
    MapPin,
    Plus,
    Power,
    Star,
    Store,
} from 'lucide-react';
import {
    Badge,
    Button,
    EditorialTable,
    Input,
    Modal,
    ProductCell,
    type EditorialColumn,
} from '@/components';
import type { SettingsBranch } from '../types';

const branchSchema = z.object({
    code: z
        .string()
        .trim()
        .min(2, 'Ingrese un código de al menos 2 caracteres.')
        .max(30)
        .regex(/^[A-Za-z0-9\-_]+$/, 'Solo letras, números y guiones.'),
    name: z.string().trim().min(2, 'El nombre de la sucursal es obligatorio.').max(150),
    address: z.string().trim().max(255).optional(),
    phone: z.string().trim().max(40).optional(),
    is_main: z.boolean(),
    is_active: z.boolean(),
});

interface BranchesTabProps {
    branches: SettingsBranch[];
    activeBranchId: number | null;
    serverErrors?: Record<string, string>;
}

export function BranchesTab({
    branches,
    activeBranchId,
    serverErrors = {},
}: BranchesTabProps) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editingBranch, setEditingBranch] = useState<SettingsBranch | null>(null);
    const [code, setCode] = useState('');
    const [name, setName] = useState('');
    const [address, setAddress] = useState('');
    const [phone, setPhone] = useState('');
    const [isMain, setIsMain] = useState(false);
    const [isActive, setIsActive] = useState(true);
    const [clientErrors, setClientErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const [busyBranchId, setBusyBranchId] = useState<number | null>(null);

    const openCreate = () => {
        setEditingBranch(null);
        setCode(`KIO-00${branches.length + 1}`);
        setName('');
        setAddress('');
        setPhone('');
        setIsMain(false);
        setIsActive(true);
        setClientErrors({});
        setModalOpen(true);
    };

    const openEdit = (branch: SettingsBranch) => {
        setEditingBranch(branch);
        setCode(branch.code ?? '');
        setName(branch.name);
        setAddress(branch.address ?? '');
        setPhone(branch.phone ?? '');
        setIsMain(Boolean(branch.is_main));
        setIsActive(Boolean(branch.is_active));
        setClientErrors({});
        setModalOpen(true);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientErrors({});

        const payload = {
            code: code.trim().toUpperCase(),
            name: name.trim(),
            address: address.trim(),
            phone: phone.trim(),
            is_main: isMain,
            is_active: isMain ? true : isActive,
        };

        const parsed = branchSchema.safeParse(payload);
        if (!parsed.success) {
            const nextErrors: Record<string, string> = {};
            for (const issue of parsed.error.issues) {
                const field = String(issue.path[0] ?? 'form');
                if (!nextErrors[field]) {
                    nextErrors[field] = issue.message;
                }
            }
            setClientErrors(nextErrors);
            return;
        }

        setSubmitting(true);

        if (editingBranch) {
            router.put(`/settings/branches/${editingBranch.id}`, payload, {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
                onFinish: () => setSubmitting(false),
            });
        } else {
            router.post('/settings/branches', payload, {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
                onFinish: () => setSubmitting(false),
            });
        }
    };

    const handleToggleActive = (branch: SettingsBranch) => {
        setBusyBranchId(branch.id);
        router.patch(
            `/settings/branches/${branch.id}/toggle`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyBranchId(null),
            },
        );
    };

    const handleSwitchBranch = (branch: SettingsBranch) => {
        if (!branch.is_active || branch.id === activeBranchId) {
            return;
        }
        setBusyBranchId(branch.id);
        router.post(
            '/branch/switch',
            { branch_id: branch.id },
            {
                preserveScroll: true,
                onFinish: () => setBusyBranchId(null),
            },
        );
    };

    const columns: EditorialColumn<SettingsBranch>[] = [
        {
            key: 'name',
            header: 'Sucursal / Kiosco',
            isPrimary: true,
            render: (branch) => (
                <ProductCell
                    name={branch.name}
                    sku={branch.code}
                    subtitle={branch.address || 'Sin dirección registrada'}
                    badge={
                        <div className="flex items-center gap-1.5">
                            {branch.is_main && (
                                <Badge variant="primary" size="sm">
                                    Principal
                                </Badge>
                            )}
                            {branch.id === activeBranchId && (
                                <Badge variant="accent" size="sm">
                                    En uso
                                </Badge>
                            )}
                        </div>
                    }
                />
            ),
        },
        {
            key: 'phone',
            header: 'Teléfono',
            mono: true,
            mobileLabel: 'Tel.',
            render: (branch) => (
                <span className="text-xs text-ink-muted">{branch.phone || '—'}</span>
            ),
        },
        {
            key: 'users_count',
            header: 'Usuarios',
            align: 'right',
            mono: true,
            mobileLabel: 'Usuarios',
            render: (branch) => (
                <span className="font-mono-num text-sm text-ink">
                    {branch.users_count ?? 0}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            mobileLabel: 'Estado',
            render: (branch) => (
                <Badge variant={branch.is_active ? 'success' : 'neutral'} dot>
                    {branch.is_active ? 'Activa' : 'Inactiva'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            hideOnMobile: false,
            render: (branch) => (
                <div className="flex flex-wrap items-center justify-end gap-1.5">
                    {branch.is_active && branch.id !== activeBranchId && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            loading={busyBranchId === branch.id}
                            leftIcon={<MapPin className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            onClick={() => handleSwitchBranch(branch)}
                        >
                            Usar
                        </Button>
                    )}

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        leftIcon={<Edit3 className="h-3.5 w-3.5" strokeWidth={1.75} />}
                        onClick={() => openEdit(branch)}
                    >
                        Editar
                    </Button>

                    <Button
                        type="button"
                        variant={branch.is_active ? 'ghost' : 'secondary'}
                        size="sm"
                        disabled={branch.is_main && branch.is_active}
                        loading={busyBranchId === branch.id}
                        title={
                            branch.is_main && branch.is_active
                                ? 'La sucursal principal no puede desactivarse'
                                : branch.is_active
                                  ? 'Desactivar sucursal'
                                  : 'Activar sucursal'
                        }
                        leftIcon={<Power className="h-3.5 w-3.5" strokeWidth={1.75} />}
                        onClick={() => handleToggleActive(branch)}
                    >
                        {branch.is_active ? 'Desactivar' : 'Activar'}
                    </Button>
                </div>
            ),
        },
    ];

    const fieldError = (key: string) => clientErrors[key] ?? serverErrors[key];

    return (
        <div className="space-y-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 className="font-display text-base font-semibold text-ink">
                        Sucursales y kioscos
                    </h2>
                    <p className="text-xs text-ink-muted">
                        Cada sucursal mantiene su propio inventario, sesiones de caja y Kardex
                        independiente dentro del negocio.
                    </p>
                </div>

                <Button
                    type="button"
                    variant="primary"
                    size="sm"
                    leftIcon={<Plus className="h-4 w-4" strokeWidth={1.75} />}
                    onClick={openCreate}
                >
                    Nueva sucursal
                </Button>
            </div>

            <EditorialTable
                columns={columns}
                data={branches}
                rowKey={(b) => b.id}
                emptyIcon={<Store className="h-6 w-6" strokeWidth={1.5} />}
                emptyTitle="No hay sucursales registradas"
                emptyDescription="Cree su primera sucursal o kiosco para comenzar a operar."
                emptyAction={
                    <Button type="button" variant="primary" size="sm" onClick={openCreate}>
                        Crear sucursal
                    </Button>
                }
            />

            <Modal
                open={modalOpen}
                onClose={() => !submitting && setModalOpen(false)}
                title={editingBranch ? `Editar sucursal ${editingBranch.code}` : 'Nueva sucursal'}
                description="Defina el código interno, ubicación y si operará como sucursal principal."
                footer={
                    <div className="flex items-center justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={submitting}
                            onClick={() => setModalOpen(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            form="branch-form"
                            variant="primary"
                            loading={submitting}
                            leftIcon={<CheckCircle2 className="h-4 w-4" strokeWidth={1.75} />}
                        >
                            {editingBranch ? 'Guardar cambios' : 'Crear sucursal'}
                        </Button>
                    </div>
                }
            >
                <form id="branch-form" onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Input
                            label="Código"
                            mono
                            required
                            value={code}
                            onChange={(e) => setCode(e.target.value.toUpperCase())}
                            error={fieldError('code')}
                            placeholder="KIO-003"
                        />
                        <Input
                            label="Nombre de sucursal"
                            required
                            wrapperClassName="sm:col-span-2"
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            error={fieldError('name')}
                            placeholder="Kiosco Plaza Inter"
                        />
                    </div>

                    <Input
                        label="Dirección"
                        value={address}
                        onChange={(e) => setAddress(e.target.value)}
                        error={fieldError('address')}
                        placeholder="Centro Comercial, Módulo PB-10, Managua"
                    />

                    <Input
                        label="Teléfono"
                        mono
                        value={phone}
                        onChange={(e) => setPhone(e.target.value)}
                        error={fieldError('phone')}
                        placeholder="+505 2270-0000"
                    />

                    <div className="space-y-2.5 border-t border-border pt-3">
                        <label className="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                            <input
                                type="checkbox"
                                checked={isMain}
                                onChange={(e) => {
                                    setIsMain(e.target.checked);
                                    if (e.target.checked) {
                                        setIsActive(true);
                                    }
                                }}
                                className="h-4 w-4 rounded border-border text-primary focus:ring-primary/30"
                            />
                            <Star className="h-4 w-4 text-primary" strokeWidth={1.75} />
                            <span>Designar como sucursal principal del negocio</span>
                        </label>

                        <label className="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                            <input
                                type="checkbox"
                                checked={isMain ? true : isActive}
                                disabled={isMain}
                                onChange={(e) => setIsActive(e.target.checked)}
                                className="h-4 w-4 rounded border-border text-primary focus:ring-primary/30 disabled:opacity-50"
                            />
                            <span>Sucursal activa para ventas e inventario</span>
                        </label>
                        {fieldError('is_active') && (
                            <p className="text-xs text-danger">{fieldError('is_active')}</p>
                        )}
                    </div>
                </form>
            </Modal>
        </div>
    );
}
