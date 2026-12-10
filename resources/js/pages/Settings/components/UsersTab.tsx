import { useCallback, useMemo, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { z } from 'zod';
import {
    Edit3,
    KeyRound,
    Power,
    Search,
    UserPlus,
    Users as UsersIcon,
} from 'lucide-react';
import {
    Alert,
    Badge,
    Button,
    EditorialTable,
    Input,
    Modal,
    ProductCell,
    Select,
    type EditorialColumn,
} from '@/components';
import type { SettingsBranch, SettingsRole, SettingsUser } from '../types';

const createUserSchema = z
    .object({
        name: z.string().trim().min(2, 'Ingrese el nombre completo.').max(150),
        email: z.string().trim().email('Ingrese un correo electrónico válido.'),
        phone: z.string().trim().max(40).optional(),
        role: z.string().min(1, 'Seleccione un rol.'),
        password: z.string().min(8, 'La contraseña debe tener al menos 8 caracteres.'),
        password_confirmation: z.string().min(8, 'Confirme la contraseña.'),
    })
    .refine((d) => d.password === d.password_confirmation, {
        path: ['password_confirmation'],
        message: 'Las contraseñas no coinciden.',
    });

const editUserSchema = z.object({
    name: z.string().trim().min(2, 'Ingrese el nombre completo.').max(150),
    email: z.string().trim().email('Ingrese un correo electrónico válido.'),
    phone: z.string().trim().max(40).optional(),
    role: z.string().min(1, 'Seleccione un rol.'),
});

const resetPasswordSchema = z
    .object({
        password: z.string().min(8, 'La nueva contraseña debe tener al menos 8 caracteres.'),
        password_confirmation: z.string().min(8, 'Confirme la nueva contraseña.'),
    })
    .refine((d) => d.password === d.password_confirmation, {
        path: ['password_confirmation'],
        message: 'La confirmación no coincide.',
    });

interface UsersTabProps {
    users: SettingsUser[];
    branches: SettingsBranch[];
    roles: SettingsRole[];
    currentUserId: number | null;
    serverErrors?: Record<string, string>;
}

export function UsersTab({
    users,
    branches,
    roles,
    currentUserId,
    serverErrors = {},
}: UsersTabProps) {
    const [search, setSearch] = useState('');
    const [roleFilter, setRoleFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'inactive'>('all');

    // Create / Edit modal state
    const [userModalOpen, setUserModalOpen] = useState(false);
    const [editingUser, setEditingUser] = useState<SettingsUser | null>(null);
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [phone, setPhone] = useState('');
    const [role, setRole] = useState(roles[0]?.name ?? 'vendedor');
    const [branchId, setBranchId] = useState<string>(branches[0] ? String(branches[0].id) : '');
    const [isActive, setIsActive] = useState(true);
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');

    // Reset password modal state
    const [passwordModalUser, setPasswordModalUser] = useState<SettingsUser | null>(null);
    const [newPassword, setNewPassword] = useState('');
    const [newPasswordConfirmation, setNewPasswordConfirmation] = useState('');

    const [clientErrors, setClientErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const [busyUserId, setBusyUserId] = useState<number | null>(null);

    const roleLabelMap = useMemo(() => {
        const map = new Map<string, string>();
        for (const r of roles) {
            map.set(r.name, r.label);
        }
        return map;
    }, [roles]);

    const filteredUsers = useMemo(() => {
        const q = search.trim().toLowerCase();
        return users.filter((user) => {
            if (roleFilter && !user.roles.includes(roleFilter)) {
                return false;
            }
            if (statusFilter === 'active' && !user.is_active) {
                return false;
            }
            if (statusFilter === 'inactive' && user.is_active) {
                return false;
            }
            if (q) {
                const haystack = `${user.name} ${user.email} ${user.phone ?? ''} ${user.branch?.name ?? ''}`.toLowerCase();
                if (!haystack.includes(q)) {
                    return false;
                }
            }
            return true;
        });
    }, [users, search, roleFilter, statusFilter]);

    const openCreateModal = () => {
        setEditingUser(null);
        setName('');
        setEmail('');
        setPhone('');
        setRole(roles.find((r) => r.name === 'vendedor')?.name ?? roles[0]?.name ?? '');
        setBranchId(branches.find((b) => b.is_main)?.id?.toString() ?? branches[0]?.id?.toString() ?? '');
        setIsActive(true);
        setPassword('');
        setPasswordConfirmation('');
        setClientErrors({});
        setUserModalOpen(true);
    };

    const openEditModal = useCallback((target: SettingsUser) => {
        setEditingUser(target);
        setName(target.name);
        setEmail(target.email);
        setPhone(target.phone ?? '');
        setRole(target.roles[0] ?? roles[0]?.name ?? '');
        setBranchId(target.branch_id ? String(target.branch_id) : '');
        setIsActive(Boolean(target.is_active));
        setClientErrors({});
        setUserModalOpen(true);
    }, [roles]);

    const openResetPasswordModal = useCallback((target: SettingsUser) => {
        setPasswordModalUser(target);
        setNewPassword('');
        setNewPasswordConfirmation('');
        setClientErrors({});
    }, []);

    const handleUserSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientErrors({});

        if (editingUser) {
            const parsed = editUserSchema.safeParse({ name, email, phone, role });
            if (!parsed.success) {
                const next: Record<string, string> = {};
                for (const issue of parsed.error.issues) {
                    const key = String(issue.path[0] ?? 'form');
                    if (!next[key]) next[key] = issue.message;
                }
                setClientErrors(next);
                return;
            }

            setSubmitting(true);
            router.put(
                `/settings/users/${editingUser.id}`,
                {
                    name: name.trim(),
                    email: email.trim().toLowerCase(),
                    phone: phone.trim() || null,
                    role,
                    branch_id: branchId ? Number(branchId) : null,
                    is_active: isActive,
                },
                {
                    preserveScroll: true,
                    only: ['users', 'branches', 'roles', 'flash', 'errors'],
                    onSuccess: () => setUserModalOpen(false),
                    onFinish: () => setSubmitting(false),
                },
            );
            return;
        }

        const parsed = createUserSchema.safeParse({
            name,
            email,
            phone,
            role,
            password,
            password_confirmation: passwordConfirmation,
        });
        if (!parsed.success) {
            const next: Record<string, string> = {};
            for (const issue of parsed.error.issues) {
                const key = String(issue.path[0] ?? 'form');
                if (!next[key]) next[key] = issue.message;
            }
            setClientErrors(next);
            return;
        }

        setSubmitting(true);
        router.post(
            '/settings/users',
            {
                name: name.trim(),
                email: email.trim().toLowerCase(),
                phone: phone.trim() || null,
                role,
                branch_id: branchId ? Number(branchId) : null,
                is_active: isActive,
                password,
                password_confirmation: passwordConfirmation,
            },
            {
                preserveScroll: true,
                only: ['users', 'branches', 'roles', 'flash', 'errors'],
                onSuccess: () => setUserModalOpen(false),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleResetPasswordSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!passwordModalUser) return;
        setClientErrors({});

        const parsed = resetPasswordSchema.safeParse({
            password: newPassword,
            password_confirmation: newPasswordConfirmation,
        });
        if (!parsed.success) {
            const next: Record<string, string> = {};
            for (const issue of parsed.error.issues) {
                const key = String(issue.path[0] ?? 'form');
                if (!next[key]) next[key] = issue.message;
            }
            setClientErrors(next);
            return;
        }

        setSubmitting(true);
        router.patch(
            `/settings/users/${passwordModalUser.id}/password`,
            {
                password: newPassword,
                password_confirmation: newPasswordConfirmation,
            },
            {
                preserveScroll: true,
                only: ['flash', 'errors'],
                onSuccess: () => setPasswordModalUser(null),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleToggleActive = useCallback((target: SettingsUser) => {
        setBusyUserId(target.id);
        router.patch(
            `/settings/users/${target.id}/toggle`,
            {},
            {
                preserveScroll: true,
                only: ['users', 'branches', 'roles', 'flash', 'errors'],
                onFinish: () => setBusyUserId(null),
            },
        );
    }, []);

    const columns = useMemo<EditorialColumn<SettingsUser>[]>(() => [
        {
            key: 'user',
            header: 'Usuario',
            isPrimary: true,
            render: (u) => (
                <ProductCell
                    name={u.name}
                    subtitle={u.email}
                    badge={
                        u.id === currentUserId ? (
                            <Badge variant="primary" size="sm">
                                Tú
                            </Badge>
                        ) : undefined
                    }
                />
            ),
        },
        {
            key: 'role',
            header: 'Rol',
            mobileLabel: 'Rol',
            render: (u) => {
                const roleName = u.roles[0];
                return (
                    <Badge variant={roleName === 'administrador' ? 'primary' : 'info'}>
                        {roleName ? (roleLabelMap.get(roleName) ?? roleName) : 'Sin rol'}
                    </Badge>
                );
            },
        },
        {
            key: 'branch',
            header: 'Sucursal asignada',
            mobileLabel: 'Sucursal',
            render: (u) =>
                u.branch ? (
                    <span className="text-xs text-ink">
                        {u.branch.name}{' '}
                        {u.branch.code && (
                            <span className="font-mono-num text-ink-subtle">({u.branch.code})</span>
                        )}
                    </span>
                ) : (
                    <span className="text-xs text-ink-subtle">Sin asignar</span>
                ),
        },
        {
            key: 'status',
            header: 'Estado',
            align: 'center',
            mobileLabel: 'Estado',
            render: (u) => (
                <Badge variant={u.is_active ? 'success' : 'danger'} dot>
                    {u.is_active ? 'Activo' : 'Inactivo'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            render: (u) => {
                const isSelf = u.id === currentUserId;
                return (
                    <div className="flex flex-wrap items-center justify-end gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            leftIcon={<Edit3 className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            onClick={() => openEditModal(u)}
                        >
                            Editar
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            title="Restablecer contraseña"
                            leftIcon={<KeyRound className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            onClick={() => openResetPasswordModal(u)}
                        >
                            Clave
                        </Button>
                        <Button
                            type="button"
                            variant={u.is_active ? 'ghost' : 'secondary'}
                            size="sm"
                            disabled={isSelf}
                            loading={busyUserId === u.id}
                            title={
                                isSelf
                                    ? 'No puede desactivar su propia cuenta'
                                    : u.is_active
                                      ? 'Desactivar usuario'
                                      : 'Activar usuario'
                            }
                            leftIcon={<Power className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            onClick={() => handleToggleActive(u)}
                        >
                            {u.is_active ? 'Desactivar' : 'Activar'}
                        </Button>
                    </div>
                );
            },
        },
    ], [busyUserId, currentUserId, handleToggleActive, openEditModal, openResetPasswordModal, roleLabelMap]);

    const fieldError = (key: string) => clientErrors[key] ?? serverErrors[key];

    return (
        <div className="space-y-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 className="font-display text-base font-semibold text-ink">
                        Cuentas de usuario
                    </h2>
                    <p className="text-xs text-ink-muted">
                        Administre el acceso de operadores, sucursal por defecto y estado de cada
                        cuenta dentro del negocio.
                    </p>
                </div>

                <Button
                    type="button"
                    variant="primary"
                    size="sm"
                    leftIcon={<UserPlus className="h-4 w-4" strokeWidth={1.75} />}
                    onClick={openCreateModal}
                >
                    Nuevo usuario
                </Button>
            </div>

            {/* Filter Bar */}
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                <Input
                    wrapperClassName="sm:col-span-6"
                    size="sm"
                    placeholder="Buscar por nombre, correo o sucursal..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    leftIcon={<Search className="h-3.5 w-3.5" strokeWidth={1.75} />}
                />
                <Select
                    wrapperClassName="sm:col-span-3"
                    size="sm"
                    value={roleFilter}
                    onChange={(e) => setRoleFilter(e.target.value)}
                    options={[
                        { value: '', label: 'Todos los roles' },
                        ...roles.map((r) => ({ value: r.name, label: r.label })),
                    ]}
                />
                <Select
                    wrapperClassName="sm:col-span-3"
                    size="sm"
                    value={statusFilter}
                    onChange={(e) =>
                        setStatusFilter(e.target.value as 'all' | 'active' | 'inactive')
                    }
                    options={[
                        { value: 'all', label: 'Todos los estados' },
                        { value: 'active', label: 'Solo activos' },
                        { value: 'inactive', label: 'Solo inactivos' },
                    ]}
                />
            </div>

            <EditorialTable
                columns={columns}
                data={filteredUsers}
                rowKey={(u) => u.id}
                emptyIcon={<UsersIcon className="h-6 w-6" strokeWidth={1.5} />}
                emptyTitle="No se encontraron usuarios"
                emptyDescription="Ajuste los filtros de búsqueda o cree una nueva cuenta."
            />

            {/* Create / Edit User Modal */}
            {userModalOpen && (
                <Modal
                    open={userModalOpen}
                    onClose={() => !submitting && setUserModalOpen(false)}
                    title={editingUser ? `Editar usuario: ${editingUser.name}` : 'Crear nuevo usuario'}
                    description="Asigne el rol comercial y la sucursal predeterminada de operación."
                    footer={
                        <div className="flex items-center justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={submitting}
                                onClick={() => setUserModalOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                form="user-form"
                                variant="primary"
                                loading={submitting}
                            >
                                {editingUser ? 'Guardar cambios' : 'Crear usuario'}
                            </Button>
                        </div>
                    }
                >
                    <form id="user-form" onSubmit={handleUserSubmit} className="space-y-4" noValidate>
                        <Input
                            label="Nombre completo"
                            required
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            error={fieldError('name')}
                            placeholder="Carlos Mendoza"
                        />

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Input
                                type="email"
                                label="Correo electrónico"
                                required
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                error={fieldError('email')}
                                placeholder="operador@technipos.ni"
                            />
                            <Input
                                label="Teléfono"
                                mono
                                value={phone}
                                onChange={(e) => setPhone(e.target.value)}
                                error={fieldError('phone')}
                                placeholder="+505 8888-0000"
                            />
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Select
                                label="Rol comercial"
                                required
                                value={role}
                                onChange={(e) => setRole(e.target.value)}
                                error={fieldError('role')}
                                options={roles.map((r) => ({ value: r.name, label: r.label }))}
                            />
                            <Select
                                label="Sucursal por defecto"
                                value={branchId}
                                onChange={(e) => setBranchId(e.target.value)}
                                error={fieldError('branch_id')}
                                options={[
                                    { value: '', label: 'Sucursal principal (automática)' },
                                    ...branches.map((b) => ({
                                        value: String(b.id),
                                        label: `${b.name} (${b.code})${b.is_active ? '' : ' — Inactiva'}`,
                                    })),
                                ]}
                            />
                        </div>

                        {!editingUser && (
                            <div className="grid grid-cols-1 gap-4 border-t border-border pt-4 sm:grid-cols-2">
                                <Input
                                    type="password"
                                    label="Contraseña inicial"
                                    required
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    error={fieldError('password')}
                                    placeholder="Mínimo 8 caracteres"
                                />
                                <Input
                                    type="password"
                                    label="Confirmar contraseña"
                                    required
                                    value={passwordConfirmation}
                                    onChange={(e) => setPasswordConfirmation(e.target.value)}
                                    error={fieldError('password_confirmation')}
                                    placeholder="Repita la contraseña"
                                />
                            </div>
                        )}

                        <label className="flex cursor-pointer items-center gap-2.5 border-t border-border pt-3 text-sm text-ink">
                            <input
                                type="checkbox"
                                checked={isActive}
                                disabled={editingUser?.id === currentUserId}
                                onChange={(e) => setIsActive(e.target.checked)}
                                className="h-4 w-4 rounded border-border text-primary focus:ring-primary/30 disabled:opacity-50"
                            />
                            <span>Cuenta activa con permiso para iniciar sesión</span>
                        </label>
                        {fieldError('is_active') && (
                            <p className="text-xs text-danger">{fieldError('is_active')}</p>
                        )}
                    </form>
                </Modal>
            )}

            {/* Reset Password Modal */}
            {passwordModalUser && (
                <Modal
                    open
                    onClose={() => !submitting && setPasswordModalUser(null)}
                    size="sm"
                    title="Restablecer contraseña"
                    description={`Cuenta: ${passwordModalUser.name} (${passwordModalUser.email})`}
                    footer={
                        <div className="flex items-center justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={submitting}
                                onClick={() => setPasswordModalUser(null)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                form="reset-password-form"
                                variant="primary"
                                loading={submitting}
                            >
                                Actualizar contraseña
                            </Button>
                        </div>
                    }
                >
                    <form
                        id="reset-password-form"
                        onSubmit={handleResetPasswordSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <Alert variant="info">
                            Al restablecer la contraseña, se revocarán los tokens API activos de este
                            usuario y el evento quedará registrado en auditoría.
                        </Alert>

                        <Input
                            type="password"
                            label="Nueva contraseña"
                            required
                            value={newPassword}
                            onChange={(e) => setNewPassword(e.target.value)}
                            error={fieldError('password')}
                            placeholder="Mínimo 8 caracteres"
                        />

                        <Input
                            type="password"
                            label="Confirmar nueva contraseña"
                            required
                            value={newPasswordConfirmation}
                            onChange={(e) => setNewPasswordConfirmation(e.target.value)}
                            error={fieldError('password_confirmation')}
                            placeholder="Repita la contraseña"
                        />
                    </form>
                </Modal>
            )}
        </div>
    );
}
