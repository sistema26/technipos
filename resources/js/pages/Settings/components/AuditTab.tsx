import { useMemo, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import {
    Eye,
    FileClock,
    Filter,
    Globe,
    RotateCcw,
    Search,
    User as UserIcon,
} from 'lucide-react';
import {
    Badge,
    Button,
    Drawer,
    EditorialTable,
    Input,
    Pagination,
    Select,
    type BadgeVariant,
    type EditorialColumn,
} from '@/components';
import { formatDateTime } from '@/services/format';
import type { Paginated } from '@/types';
import type { AuditFilterOptions, AuditFilters, SettingsAuditLog } from '../types';

interface AuditTabProps {
    auditLogs: Paginated<SettingsAuditLog> | null;
    filters: AuditFilters;
    filterOptions: AuditFilterOptions;
}

function actionBadgeVariant(action: string): BadgeVariant {
    if (action.includes('login')) return 'info';
    if (action.includes('logout')) return 'neutral';
    if (action.includes('created') || action.includes('activated')) return 'success';
    if (action.includes('deactivated') || action.includes('void') || action.includes('deleted')) {
        return 'danger';
    }
    if (action.includes('password') || action.includes('permissions')) return 'warning';
    return 'primary';
}

function formatDiffValue(val: unknown): string {
    if (val === null || val === undefined) return '—';
    if (typeof val === 'boolean') return val ? 'Sí' : 'No';
    if (typeof val === 'string' || typeof val === 'number') return String(val);
    try {
        return JSON.stringify(val, null, 2);
    } catch {
        return String(val);
    }
}

export function AuditTab({ auditLogs, filters, filterOptions }: AuditTabProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [action, setAction] = useState(filters.action ?? '');
    const [userId, setUserId] = useState(filters.user_id ?? '');
    const [entity, setEntity] = useState(filters.entity ?? '');
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const [inspectingLog, setInspectingLog] = useState<SettingsAuditLog | null>(null);

    const applyFilters = (overrides: Record<string, string | number | undefined> = {}) => {
        const query: Record<string, string | number> = { tab: 'audit' };
        const merged = {
            audit_search: search.trim(),
            audit_action: action,
            audit_user_id: userId,
            audit_entity: entity,
            audit_date_from: dateFrom,
            audit_date_to: dateTo,
            ...overrides,
        };

        for (const [k, v] of Object.entries(merged)) {
            if (v !== undefined && v !== null && String(v).trim() !== '') {
                query[k] = v;
            }
        }

        router.get('/settings', query, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            only: ['auditLogs', 'auditFilters'],
        });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        applyFilters({ audit_page: 1 });
    };

    const handleClear = () => {
        setSearch('');
        setAction('');
        setUserId('');
        setEntity('');
        setDateFrom('');
        setDateTo('');
        router.get(
            '/settings',
            { tab: 'audit' },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
                only: ['auditLogs', 'auditFilters'],
            },
        );
    };

    const diffRows = useMemo(() => {
        if (!inspectingLog) return [];
        const oldObj = inspectingLog.old_values ?? {};
        const newObj = inspectingLog.new_values ?? {};
        const allKeys = Array.from(new Set([...Object.keys(oldObj), ...Object.keys(newObj)]));

        return allKeys.map((key) => {
            const oldVal = formatDiffValue(oldObj[key]);
            const newVal = formatDiffValue(newObj[key]);
            const changed = oldVal !== newVal;
            return { key, oldVal, newVal, changed };
        });
    }, [inspectingLog]);

    const columns: EditorialColumn<SettingsAuditLog>[] = [
        {
            key: 'created_at',
            header: 'Fecha y hora',
            mono: true,
            width: '165px',
            mobileLabel: 'Fecha',
            render: (log) => (
                <span className="font-mono-num text-xs text-ink-muted whitespace-nowrap">
                    {formatDateTime(log.created_at)}
                </span>
            ),
        },
        {
            key: 'action',
            header: 'Acción',
            isPrimary: true,
            render: (log) => (
                <div className="space-y-1">
                    <Badge variant={actionBadgeVariant(log.action)} mono size="sm">
                        {log.action}
                    </Badge>
                    {log.branch && (
                        <p className="text-[11px] text-ink-subtle">
                            {log.branch.name}{' '}
                            {log.branch.code && (
                                <span className="font-mono-num">({log.branch.code})</span>
                            )}
                        </p>
                    )}
                </div>
            ),
        },
        {
            key: 'user',
            header: 'Usuario',
            mobileLabel: 'Usuario',
            render: (log) =>
                log.user ? (
                    <div className="min-w-0">
                        <p className="truncate text-xs font-medium text-ink">{log.user.name}</p>
                        <p className="truncate font-mono-num text-[11px] text-ink-muted">
                            {log.user.email}
                        </p>
                    </div>
                ) : (
                    <span className="text-xs text-ink-subtle">Sistema</span>
                ),
        },
        {
            key: 'entity',
            header: 'Entidad',
            mono: true,
            mobileLabel: 'Entidad',
            render: (log) =>
                log.auditable_label ? (
                    <span className="font-mono-num text-xs text-ink">
                        {log.auditable_label}
                        {log.auditable_id ? ` #${log.auditable_id}` : ''}
                    </span>
                ) : (
                    <span className="text-xs text-ink-subtle">—</span>
                ),
        },
        {
            key: 'ip',
            header: 'IP',
            mono: true,
            mobileLabel: 'IP',
            render: (log) => (
                <span className="font-mono-num text-xs text-ink-muted">
                    {log.ip_address || '—'}
                </span>
            ),
        },
        {
            key: 'diff',
            header: 'Detalle',
            align: 'right',
            render: (log) => {
                const hasDiff =
                    (log.old_values && Object.keys(log.old_values).length > 0) ||
                    (log.new_values && Object.keys(log.new_values).length > 0);
                return (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        leftIcon={<Eye className="h-3.5 w-3.5" strokeWidth={1.75} />}
                        onClick={() => setInspectingLog(log)}
                    >
                        {hasDiff ? 'Ver diff' : 'Ver'}
                    </Button>
                );
            },
        },
    ];

    const hasActiveFilters = Boolean(
        filters.search ||
            filters.action ||
            filters.user_id ||
            filters.entity ||
            filters.date_from ||
            filters.date_to,
    );

    return (
        <div className="space-y-5">
            <div>
                <h2 className="font-display text-base font-semibold text-ink">
                    Bitácora inmutable de auditoría
                </h2>
                <p className="text-xs text-ink-muted">
                    Registro cronológico de inicios de sesión, cambios de configuración, permisos,
                    sucursales y operaciones críticas.
                </p>
            </div>

            {/* Filter Form */}
            <form
                onSubmit={handleSubmit}
                className="rounded-lg border border-border bg-surface-subtle p-4 space-y-3"
            >
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <Input
                        wrapperClassName="lg:col-span-2"
                        size="sm"
                        label="Búsqueda"
                        placeholder="Acción, usuario o IP..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        leftIcon={<Search className="h-3.5 w-3.5" strokeWidth={1.75} />}
                    />

                    <Select
                        size="sm"
                        label="Acción"
                        value={action}
                        onChange={(e) => setAction(e.target.value)}
                        options={[
                            { value: '', label: 'Todas las acciones' },
                            ...filterOptions.actions.map((a) => ({ value: a, label: a })),
                        ]}
                    />

                    <Select
                        size="sm"
                        label="Usuario"
                        value={userId}
                        onChange={(e) => setUserId(e.target.value)}
                        options={[
                            { value: '', label: 'Todos los usuarios' },
                            ...filterOptions.users.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            })),
                        ]}
                    />

                    <Select
                        size="sm"
                        label="Entidad"
                        value={entity}
                        onChange={(e) => setEntity(e.target.value)}
                        options={[
                            { value: '', label: 'Todas las entidades' },
                            ...filterOptions.entities.map((ent) => ({
                                value: ent.value,
                                label: ent.label,
                            })),
                        ]}
                    />

                    <div className="grid grid-cols-2 gap-2">
                        <Input
                            type="date"
                            size="sm"
                            label="Desde"
                            value={dateFrom}
                            onChange={(e) => setDateFrom(e.target.value)}
                        />
                        <Input
                            type="date"
                            size="sm"
                            label="Hasta"
                            value={dateTo}
                            onChange={(e) => setDateTo(e.target.value)}
                        />
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-end gap-2 pt-1">
                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            leftIcon={<RotateCcw className="h-3.5 w-3.5" strokeWidth={1.75} />}
                            onClick={handleClear}
                        >
                            Limpiar filtros
                        </Button>
                    )}
                    <Button
                        type="submit"
                        variant="primary"
                        size="sm"
                        leftIcon={<Filter className="h-3.5 w-3.5" strokeWidth={1.75} />}
                    >
                        Aplicar filtros
                    </Button>
                </div>
            </form>

            <EditorialTable
                columns={columns}
                data={auditLogs?.data ?? []}
                rowKey={(row) => row.id}
                emptyIcon={<FileClock className="h-6 w-6" strokeWidth={1.5} />}
                emptyTitle="Sin eventos de auditoría"
                emptyDescription="No se encontraron registros que coincidan con los filtros actuales."
            />

            {auditLogs && (
                <Pagination
                    paginated={auditLogs}
                    onPageChange={(page) => applyFilters({ audit_page: page })}
                />
            )}

            {/* Diff Inspector Drawer */}
            {inspectingLog && (
                <Drawer
                    open
                    onClose={() => setInspectingLog(null)}
                    side="right"
                    size="lg"
                    title={`Evento #${inspectingLog.id}`}
                    description={inspectingLog.action}
                >
                {inspectingLog && (
                    <div className="space-y-5">
                        <div className="grid grid-cols-1 gap-3 rounded-lg border border-border bg-surface-subtle p-3.5 text-xs sm:grid-cols-2">
                            <div className="space-y-0.5">
                                <p className="text-[11px] uppercase tracking-wide text-ink-subtle">
                                    Fecha y hora
                                </p>
                                <p className="font-mono-num font-medium text-ink">
                                    {formatDateTime(inspectingLog.created_at)}
                                </p>
                            </div>
                            <div className="space-y-0.5">
                                <p className="text-[11px] uppercase tracking-wide text-ink-subtle">
                                    Usuario
                                </p>
                                <p className="inline-flex items-center gap-1.5 font-medium text-ink">
                                    <UserIcon className="h-3.5 w-3.5 text-primary" strokeWidth={1.75} />
                                    {inspectingLog.user
                                        ? `${inspectingLog.user.name} (${inspectingLog.user.email})`
                                        : 'Sistema'}
                                </p>
                            </div>
                            <div className="space-y-0.5">
                                <p className="text-[11px] uppercase tracking-wide text-ink-subtle">
                                    Entidad afectada
                                </p>
                                <p className="font-mono-num font-medium text-ink">
                                    {inspectingLog.auditable_label
                                        ? `${inspectingLog.auditable_label} #${inspectingLog.auditable_id ?? ''}`
                                        : '—'}
                                </p>
                            </div>
                            <div className="space-y-0.5">
                                <p className="text-[11px] uppercase tracking-wide text-ink-subtle">
                                    Dirección IP
                                </p>
                                <p className="inline-flex items-center gap-1.5 font-mono-num font-medium text-ink">
                                    <Globe className="h-3.5 w-3.5 text-ink-muted" strokeWidth={1.75} />
                                    {inspectingLog.ip_address || '—'}
                                </p>
                            </div>
                            {inspectingLog.user_agent && (
                                <div className="sm:col-span-2 space-y-0.5 border-t border-border pt-2">
                                    <p className="text-[11px] uppercase tracking-wide text-ink-subtle">
                                        Agente de usuario
                                    </p>
                                    <p className="break-all font-mono-num text-[11px] text-ink-muted">
                                        {inspectingLog.user_agent}
                                    </p>
                                </div>
                            )}
                        </div>

                        <div className="space-y-2.5">
                            <h3 className="font-display text-sm font-semibold text-ink">
                                Comparativa de valores (Antes vs. Después)
                            </h3>

                            {diffRows.length === 0 ? (
                                <p className="rounded-lg border border-border bg-surface-subtle p-4 text-xs text-ink-muted">
                                    Este evento no registró cambios de atributos adicionales.
                                </p>
                            ) : (
                                <div className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface">
                                    {diffRows.map((row) => (
                                        <div key={row.key} className="p-3 space-y-2">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-mono-num text-xs font-semibold text-ink">
                                                    {row.key}
                                                </span>
                                                {row.changed && (
                                                    <Badge variant="warning" size="sm">
                                                        Modificado
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                <div className="rounded border border-border bg-surface-subtle p-2">
                                                    <p className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-ink-subtle">
                                                        Anterior
                                                    </p>
                                                    <pre className="whitespace-pre-wrap break-words font-mono-num text-[11px] text-ink-muted">
                                                        {row.oldVal}
                                                    </pre>
                                                </div>
                                                <div className="rounded border border-primary/25 bg-primary-soft/25 p-2">
                                                    <p className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-primary">
                                                        Nuevo
                                                    </p>
                                                    <pre className="whitespace-pre-wrap break-words font-mono-num text-[11px] text-ink">
                                                        {row.newVal}
                                                    </pre>
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </Drawer>
            )}
        </div>
    );
}
