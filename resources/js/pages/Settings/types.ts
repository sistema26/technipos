import type {
    AppearancePreferences,
    AuditLog,
    Branch,
    Business,
    PageProps,
    Paginated,
} from '@/types';

export type SettingsTab =
    | 'business'
    | 'branches'
    | 'users'
    | 'roles'
    | 'appearance'
    | 'audit';

export interface SettingsCapabilities {
    canManageSettings: boolean;
    canManageUsers: boolean;
    canViewAudit: boolean;
}

export interface BusinessSettingsData extends Business {
    logo_url?: string | null;
    settings?: {
        receipt_width?: '58mm' | '80mm';
        receipt_header?: string | null;
        receipt_footer?: string | null;
        require_open_cash_session?: boolean;
        auto_print_receipt?: boolean;
        [key: string]: unknown;
    } | null;
}

export interface SettingsBranch extends Branch {
    id: number;
    code: string;
    name: string;
    is_main: boolean;
    is_active: boolean;
    users_count?: number | null;
}

export interface SettingsUser {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    business_id: number | null;
    branch_id: number | null;
    branch?: {
        id: number;
        code: string | null;
        name: string;
    } | null;
    is_active: boolean;
    roles: string[];
    created_at?: string | null;
    updated_at?: string | null;
}

export interface PermissionItem {
    id: number;
    name: string;
    label: string;
    description: string;
}

export interface PermissionGroup {
    key: string;
    label: string;
    description: string;
    permissions: PermissionItem[];
}

export interface SettingsRole {
    id: number;
    name: string;
    label: string;
    description: string;
    is_system: boolean;
    users_count: number;
    permissions: string[];
}

export interface SettingsAuditLog extends AuditLog {
    auditable_label?: string | null;
    branch?: {
        id: number;
        code: string | null;
        name: string;
    } | null;
}

export interface AuditFilters {
    search: string;
    action: string;
    user_id: string;
    entity: string;
    date_from: string;
    date_to: string;
}

export interface AuditFilterOptions {
    actions: string[];
    entities: Array<{ value: string; label: string }>;
    users: Array<{ id: number; name: string; email: string }>;
}

export type SettingsPageProps = PageProps<{
    activeTab: SettingsTab;
    allowedTabs: SettingsTab[];
    capabilities: SettingsCapabilities;
    businessSettings: BusinessSettingsData;
    branches: SettingsBranch[];
    users: SettingsUser[];
    roles: SettingsRole[];
    permissionGroups: PermissionGroup[];
    userAppearance: Required<AppearancePreferences>;
    auditLogs: Paginated<SettingsAuditLog> | null;
    auditFilters: AuditFilters;
    auditFilterOptions: AuditFilterOptions;
}>;
