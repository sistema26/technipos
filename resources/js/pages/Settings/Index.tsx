import { lazy, Suspense, useMemo } from 'react';
import { Link } from '@inertiajs/react';
import {
    Building2,
    FileClock,
    Palette,
    ShieldCheck,
    Store,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { AppLayout } from '@/layouts';
import { Badge, PageHeader } from '@/components';
import { cn } from '@/services/cn';
import type { SettingsPageProps, SettingsTab } from './types';

const AppearanceTab = lazy(() =>
    import('./components/AppearanceTab').then((m) => ({ default: m.AppearanceTab })),
);
const AuditTab = lazy(() =>
    import('./components/AuditTab').then((m) => ({ default: m.AuditTab })),
);
const BranchesTab = lazy(() =>
    import('./components/BranchesTab').then((m) => ({ default: m.BranchesTab })),
);
const BusinessTab = lazy(() =>
    import('./components/BusinessTab').then((m) => ({ default: m.BusinessTab })),
);
const RolesTab = lazy(() =>
    import('./components/RolesTab').then((m) => ({ default: m.RolesTab })),
);
const UsersTab = lazy(() =>
    import('./components/UsersTab').then((m) => ({ default: m.UsersTab })),
);

interface TabDefinition {
    id: SettingsTab;
    label: string;
    icon: LucideIcon;
    onlyProps: string[];
}

const ALL_TABS: TabDefinition[] = [
    {
        id: 'business',
        label: 'Negocio y Moneda',
        icon: Building2,
        onlyProps: ['activeTab', 'businessSettings'],
    },
    {
        id: 'branches',
        label: 'Sucursales',
        icon: Store,
        onlyProps: ['activeTab', 'branches'],
    },
    {
        id: 'users',
        label: 'Usuarios',
        icon: Users,
        onlyProps: ['activeTab', 'users', 'branches', 'roles'],
    },
    {
        id: 'roles',
        label: 'Roles y Permisos',
        icon: ShieldCheck,
        onlyProps: ['activeTab', 'roles', 'permissionGroups'],
    },
    {
        id: 'appearance',
        label: 'Apariencia',
        icon: Palette,
        onlyProps: ['activeTab', 'userAppearance'],
    },
    {
        id: 'audit',
        label: 'Auditoría',
        icon: FileClock,
        onlyProps: ['activeTab', 'auditLogs', 'auditFilters', 'auditFilterOptions'],
    },
];

function TabLoadingSkeleton() {
    return (
        <div className="space-y-4 py-2 animate-pulse">
            <div className="h-5 w-48 rounded bg-surface-subtle" />
            <div className="h-3 w-80 max-w-full rounded bg-surface-subtle" />
            <div className="grid grid-cols-1 gap-4 pt-2 sm:grid-cols-2">
                <div className="h-12 rounded-lg bg-surface-subtle" />
                <div className="h-12 rounded-lg bg-surface-subtle" />
            </div>
            <div className="h-40 rounded-lg bg-surface-subtle" />
        </div>
    );
}

export default function SettingsIndex({
    auth,
    branch,
    activeTab,
    allowedTabs,
    businessSettings,
    branches,
    users,
    roles,
    permissionGroups,
    userAppearance,
    auditLogs,
    auditFilters,
    auditFilterOptions,
    errors = {},
}: SettingsPageProps) {
    const visibleTabs = useMemo(
        () => ALL_TABS.filter((tab) => allowedTabs.includes(tab.id)),
        [allowedTabs],
    );

    return (
        <AppLayout title="Configuración — TechNiPos">
            <div className="space-y-6">
                <PageHeader
                    title="Configuración y Administración"
                    subtitle="Parámetros comerciales, sucursales, control de acceso RBAC, preferencias visuales y trazabilidad."
                    meta={
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="primary" mono>
                                {businessSettings.currency_code ?? 'NIO'} (
                                {businessSettings.currency_symbol ?? 'C$'})
                            </Badge>
                            {businessSettings.secondary_currency_code && (
                                <Badge variant="neutral" mono>
                                    1 {businessSettings.secondary_currency_code} ={' '}
                                    {businessSettings.exchange_rate}
                                </Badge>
                            )}
                        </div>
                    }
                />

                {/* Horizontal Editorial Tab Navigation */}
                <div className="border-b border-border overflow-x-auto">
                    <nav
                        aria-label="Secciones de configuración"
                        className="-mb-px flex min-w-max items-center gap-1"
                    >
                        {visibleTabs.map((tab) => {
                            const Icon = tab.icon;
                            const isActive = tab.id === activeTab;
                            return (
                                <Link
                                    key={tab.id}
                                    href={`/settings?tab=${tab.id}`}
                                    prefetch="hover"
                                    cacheFor="30s"
                                    preserveScroll
                                    preserveState
                                    replace
                                    only={tab.onlyProps}
                                    role="tab"
                                    aria-selected={isActive}
                                    className={cn(
                                        'inline-flex items-center gap-2 border-b-2 px-3.5 py-2.5 text-sm font-medium transition-colors whitespace-nowrap',
                                        isActive
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-ink-muted hover:border-border-strong hover:text-ink',
                                    )}
                                >
                                    <Icon className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                                    <span>{tab.label}</span>
                                </Link>
                            );
                        })}
                    </nav>
                </div>

                {/* Active Tab Content Surface */}
                <section className="rounded-lg border border-border bg-surface p-5 sm:p-6">
                    <Suspense fallback={<TabLoadingSkeleton />}>
                        {activeTab === 'business' && (
                            <BusinessTab business={businessSettings} serverErrors={errors} />
                        )}

                        {activeTab === 'branches' && (
                            <BranchesTab
                                branches={branches}
                                activeBranchId={branch?.id ?? null}
                                serverErrors={errors}
                            />
                        )}

                        {activeTab === 'users' && (
                            <UsersTab
                                users={users}
                                branches={branches}
                                roles={roles}
                                currentUserId={auth?.user?.id ?? null}
                                serverErrors={errors}
                            />
                        )}

                        {activeTab === 'roles' && (
                            <RolesTab
                                roles={roles}
                                permissionGroups={permissionGroups}
                                serverErrors={errors}
                            />
                        )}

                        {activeTab === 'appearance' && (
                            <AppearanceTab persistedAppearance={userAppearance} />
                        )}

                        {activeTab === 'audit' && (
                            <AuditTab
                                auditLogs={auditLogs}
                                filters={auditFilters}
                                filterOptions={auditFilterOptions}
                            />
                        )}
                    </Suspense>
                </section>
            </div>
        </AppLayout>
    );
}
