import { useMemo } from 'react';
import { router } from '@inertiajs/react';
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
import { AppearanceTab } from './components/AppearanceTab';
import { AuditTab } from './components/AuditTab';
import { BranchesTab } from './components/BranchesTab';
import { BusinessTab } from './components/BusinessTab';
import { RolesTab } from './components/RolesTab';
import { UsersTab } from './components/UsersTab';
import type { SettingsPageProps, SettingsTab } from './types';

interface TabDefinition {
    id: SettingsTab;
    label: string;
    icon: LucideIcon;
}

const ALL_TABS: TabDefinition[] = [
    { id: 'business', label: 'Negocio y Moneda', icon: Building2 },
    { id: 'branches', label: 'Sucursales', icon: Store },
    { id: 'users', label: 'Usuarios', icon: Users },
    { id: 'roles', label: 'Roles y Permisos', icon: ShieldCheck },
    { id: 'appearance', label: 'Apariencia', icon: Palette },
    { id: 'audit', label: 'Auditoría', icon: FileClock },
];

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

    const handleTabChange = (nextTab: SettingsTab) => {
        if (nextTab === activeTab) {
            return;
        }
        router.get(
            '/settings',
            { tab: nextTab },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    };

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
                                <button
                                    key={tab.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={isActive}
                                    onClick={() => handleTabChange(tab.id)}
                                    className={cn(
                                        'inline-flex items-center gap-2 border-b-2 px-3.5 py-2.5 text-sm font-medium transition-colors whitespace-nowrap',
                                        isActive
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-ink-muted hover:border-border-strong hover:text-ink',
                                    )}
                                >
                                    <Icon className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                                    <span>{tab.label}</span>
                                </button>
                            );
                        })}
                    </nav>
                </div>

                {/* Active Tab Content Surface */}
                <section className="rounded-lg border border-border bg-surface p-5 sm:p-6">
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
                </section>
            </div>
        </AppLayout>
    );
}
