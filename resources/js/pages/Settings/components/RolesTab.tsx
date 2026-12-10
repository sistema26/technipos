import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import {
    CheckSquare,
    Plus,
    RotateCcw,
    Save,
    Shield,
    Square,
    Users,
} from 'lucide-react';
import { Alert, Badge, Button, Input, Modal } from '@/components';
import type { PermissionGroup, SettingsRole } from '../types';

interface RolesTabProps {
    roles: SettingsRole[];
    permissionGroups: PermissionGroup[];
    serverErrors?: Record<string, string>;
}

export function RolesTab({ roles, permissionGroups, serverErrors = {} }: RolesTabProps) {
    const [selectedRoleId, setSelectedRoleId] = useState<number | null>(roles[0]?.id ?? null);
    const [selectedPermissions, setSelectedPermissions] = useState<string[]>(
        roles[0]?.permissions ?? [],
    );
    const [saving, setSaving] = useState(false);

    // Create custom role modal
    const [createModalOpen, setCreateModalOpen] = useState(false);
    const [newRoleName, setNewRoleName] = useState('');
    const [newRoleError, setNewRoleError] = useState<string | null>(null);
    const [creatingRole, setCreatingRole] = useState(false);

    const activeRole = useMemo(
        () => roles.find((r) => r.id === selectedRoleId) ?? roles[0] ?? null,
        [roles, selectedRoleId],
    );

    const totalPermissionCount = useMemo(
        () => permissionGroups.reduce((acc, g) => acc + g.permissions.length, 0),
        [permissionGroups],
    );

    // Sync local draft permissions when switching roles or receiving updated props from server
    useEffect(() => {
        if (activeRole) {
            setSelectedRoleId(activeRole.id);
            setSelectedPermissions([...activeRole.permissions].sort());
        }
    }, [activeRole?.id, activeRole?.permissions.join(',')]);

    const selectedPermissionSet = useMemo(
        () => new Set(selectedPermissions),
        [selectedPermissions],
    );

    const isDirty = useMemo(() => {
        if (!activeRole) return false;
        const original = [...activeRole.permissions].sort().join(',');
        const draft = [...selectedPermissions].sort().join(',');
        return original !== draft;
    }, [activeRole, selectedPermissions]);

    const togglePermission = (permName: string) => {
        setSelectedPermissions((prev) =>
            prev.includes(permName)
                ? prev.filter((p) => p !== permName)
                : [...prev, permName].sort(),
        );
    };

    const toggleGroup = (group: PermissionGroup) => {
        const groupPermNames = group.permissions.map((p) => p.name);
        const allSelected = groupPermNames.every((name) => selectedPermissionSet.has(name));

        setSelectedPermissions((prev) => {
            if (allSelected) {
                const toRemove = new Set(groupPermNames);
                return prev.filter((name) => !toRemove.has(name));
            }
            const merged = new Set([...prev, ...groupPermNames]);
            return Array.from(merged).sort();
        });
    };

    const handleReset = () => {
        if (activeRole) {
            setSelectedPermissions([...activeRole.permissions].sort());
        }
    };

    const handleSavePermissions = () => {
        if (!activeRole) return;
        setSaving(true);
        router.put(
            `/settings/roles/${activeRole.id}/permissions`,
            { permissions: selectedPermissions },
            {
                preserveScroll: true,
                only: ['roles', 'permissionGroups', 'auth', 'allowedTabs', 'flash', 'errors'],
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleCreateRole = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setNewRoleError(null);

        const trimmed = newRoleName.trim();
        if (trimmed.length < 3) {
            setNewRoleError('Ingrese un nombre de al menos 3 caracteres.');
            return;
        }

        setCreatingRole(true);
        router.post(
            '/settings/roles',
            { name: trimmed, permissions: ['dashboard.view_limited'] },
            {
                preserveScroll: true,
                only: ['roles', 'permissionGroups', 'flash', 'errors'],
                onSuccess: () => {
                    setCreateModalOpen(false);
                    setNewRoleName('');
                },
                onFinish: () => setCreatingRole(false),
            },
        );
    };

    return (
        <div className="space-y-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 className="font-display text-base font-semibold text-ink">
                        Roles y matriz dinámica de permisos
                    </h2>
                    <p className="text-xs text-ink-muted">
                        Los permisos se evalúan dinámicamente desde la base de datos en cada acción
                        del sistema (RBAC).
                    </p>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    leftIcon={<Plus className="h-4 w-4" strokeWidth={1.75} />}
                    onClick={() => {
                        setNewRoleName('');
                        setNewRoleError(null);
                        setCreateModalOpen(true);
                    }}
                >
                    Nuevo rol
                </Button>
            </div>

            {serverErrors.permissions && (
                <Alert variant="danger" title="No se pudieron actualizar los permisos">
                    {serverErrors.permissions}
                </Alert>
            )}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {/* Role selector rail */}
                <aside className="space-y-2 lg:col-span-4">
                    <p className="text-[11px] font-semibold uppercase tracking-[0.07em] text-ink-subtle">
                        Roles configurados ({roles.length})
                    </p>

                    <div className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface">
                        {roles.map((role) => {
                            const selected = activeRole?.id === role.id;
                            return (
                                <button
                                    key={role.id}
                                    type="button"
                                    onClick={() => setSelectedRoleId(role.id)}
                                    className={`flex w-full items-start justify-between gap-3 px-4 py-3 text-left transition-colors ${
                                        selected
                                            ? 'bg-primary-soft/60 border-l-2 border-l-primary'
                                            : 'hover:bg-surface-subtle'
                                    }`}
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <div className="flex items-center gap-2">
                                            <Shield
                                                className={`h-4 w-4 shrink-0 ${
                                                    selected ? 'text-primary' : 'text-ink-muted'
                                                }`}
                                                strokeWidth={1.75}
                                            />
                                            <span className="truncate text-sm font-semibold text-ink">
                                                {role.label}
                                            </span>
                                        </div>
                                        <p className="line-clamp-2 text-xs text-ink-muted">
                                            {role.description}
                                        </p>
                                        <div className="flex items-center gap-3 pt-1 text-[11px] text-ink-subtle">
                                            <span className="inline-flex items-center gap-1 font-mono-num">
                                                <Users className="h-3 w-3" strokeWidth={1.75} />
                                                {role.users_count}{' '}
                                                {role.users_count === 1 ? 'usuario' : 'usuarios'}
                                            </span>
                                            <span className="font-mono-num">{role.name}</span>
                                        </div>
                                    </div>

                                    <Badge
                                        variant={selected ? 'primary' : 'neutral'}
                                        size="sm"
                                        mono
                                    >
                                        {role.permissions.length}/{totalPermissionCount}
                                    </Badge>
                                </button>
                            );
                        })}
                    </div>
                </aside>

                {/* Dynamic Permission Matrix */}
                <div className="space-y-4 lg:col-span-8">
                    {activeRole && (
                        <>
                            <div className="flex flex-col gap-3 rounded-lg border border-border bg-surface-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="space-y-0.5">
                                    <div className="flex items-center gap-2">
                                        <h3 className="font-display text-sm font-bold text-ink">
                                            Permisos de {activeRole.label}
                                        </h3>
                                        <Badge variant="neutral" size="sm" mono>
                                            {selectedPermissions.length} / {totalPermissionCount}
                                        </Badge>
                                        {isDirty && (
                                            <Badge variant="warning" size="sm">
                                                Cambios sin guardar
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-xs text-ink-muted">
                                        Marque o desmarque permisos por módulo. Los cambios aplican
                                        inmediatamente y se registran en auditoría.
                                    </p>
                                </div>

                                <div className="flex items-center gap-2 shrink-0">
                                    {isDirty && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled={saving}
                                            leftIcon={
                                                <RotateCcw className="h-3.5 w-3.5" strokeWidth={1.75} />
                                            }
                                            onClick={handleReset}
                                        >
                                            Descartar
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        variant="primary"
                                        size="sm"
                                        disabled={!isDirty}
                                        loading={saving}
                                        leftIcon={<Save className="h-3.5 w-3.5" strokeWidth={1.75} />}
                                        onClick={handleSavePermissions}
                                    >
                                        Guardar permisos
                                    </Button>
                                </div>
                            </div>

                            <div className="divide-y divide-border rounded-lg border border-border bg-surface">
                                {permissionGroups.map((group) => {
                                    const selectedCount = group.permissions.filter((p) =>
                                        selectedPermissionSet.has(p.name),
                                    ).length;
                                    const allSelected =
                                        group.permissions.length > 0 &&
                                        selectedCount === group.permissions.length;

                                    return (
                                        <div key={group.key} className="p-4 space-y-3">
                                            <div className="flex items-center justify-between gap-3">
                                                <div>
                                                    <h4 className="text-sm font-semibold text-ink">
                                                        {group.label}
                                                    </h4>
                                                    <p className="text-xs text-ink-muted">
                                                        {group.description}
                                                    </p>
                                                </div>

                                                <button
                                                    type="button"
                                                    onClick={() => toggleGroup(group)}
                                                    className="inline-flex shrink-0 items-center gap-1.5 rounded-md border border-border px-2.5 py-1 text-xs font-medium text-ink-muted transition-colors hover:border-border-strong hover:text-ink"
                                                >
                                                    {allSelected ? (
                                                        <CheckSquare
                                                            className="h-3.5 w-3.5 text-primary"
                                                            strokeWidth={1.75}
                                                        />
                                                    ) : (
                                                        <Square
                                                            className="h-3.5 w-3.5"
                                                            strokeWidth={1.75}
                                                        />
                                                    )}
                                                    <span>
                                                        {allSelected
                                                            ? 'Quitar módulo'
                                                            : 'Marcar todo'}
                                                    </span>
                                                    <span className="font-mono-num text-[11px] text-ink-subtle">
                                                        ({selectedCount}/{group.permissions.length})
                                                    </span>
                                                </button>
                                            </div>

                                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                {group.permissions.map((perm) => {
                                                    const checked = selectedPermissionSet.has(
                                                        perm.name,
                                                    );
                                                    return (
                                                        <label
                                                            key={perm.name}
                                                            className={`flex cursor-pointer items-start gap-2.5 rounded-md border p-2.5 transition-colors ${
                                                                checked
                                                                    ? 'border-primary/40 bg-primary-soft/35'
                                                                    : 'border-border bg-surface hover:bg-surface-subtle'
                                                            }`}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                checked={checked}
                                                                onChange={() =>
                                                                    togglePermission(perm.name)
                                                                }
                                                                className="mt-0.5 h-4 w-4 shrink-0 rounded border-border text-primary focus:ring-primary/30"
                                                            />
                                                            <div className="min-w-0">
                                                                <p className="text-xs font-medium text-ink leading-snug">
                                                                    {perm.label}
                                                                </p>
                                                                <p className="mt-0.5 text-[11px] text-ink-muted leading-snug">
                                                                    {perm.description}
                                                                </p>
                                                                <p className="mt-1 font-mono-num text-[10px] text-ink-subtle">
                                                                    {perm.name}
                                                                </p>
                                                            </div>
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </div>
            </div>

            {createModalOpen && (
                <Modal
                    open={createModalOpen}
                    onClose={() => !creatingRole && setCreateModalOpen(false)}
                    size="sm"
                    title="Crear rol personalizado"
                    description="Luego podrá asignar permisos granulares desde la matriz."
                    footer={
                        <div className="flex items-center justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={creatingRole}
                                onClick={() => setCreateModalOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                form="create-role-form"
                                variant="primary"
                                loading={creatingRole}
                            >
                                Crear rol
                            </Button>
                        </div>
                    }
                >
                    <form
                        id="create-role-form"
                        onSubmit={handleCreateRole}
                        className="space-y-4"
                        noValidate
                    >
                        <Input
                            label="Nombre del rol"
                            required
                            value={newRoleName}
                            onChange={(e) => setNewRoleName(e.target.value)}
                            error={newRoleError ?? serverErrors.name}
                            placeholder="Ej. bodeguero, cajero_nocturno"
                            hint="Se normalizará automáticamente a identificador interno sin espacios."
                        />
                    </form>
                </Modal>
            )}
        </div>
    );
}
