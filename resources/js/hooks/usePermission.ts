import { useCallback, useMemo } from 'react';
import { usePage } from '@inertiajs/react';
import type { SharedPageProps } from '@/types';

export interface UsePermissionResult {
    roles: string[];
    permissions: string[];
    can: (permission: string) => boolean;
    canAny: (permissions: readonly string[]) => boolean;
    canAll: (permissions: readonly string[]) => boolean;
    hasRole: (role: string) => boolean;
    hasAnyRole: (roles: readonly string[]) => boolean;
}

export function usePermission(): UsePermissionResult {
    const { auth } = usePage<SharedPageProps>().props;

    const roles = useMemo(() => auth?.roles ?? [], [auth?.roles]);
    const permissions = useMemo(() => auth?.permissions ?? [], [auth?.permissions]);

    const roleSet = useMemo(() => new Set(roles), [roles]);
    const permissionSet = useMemo(() => new Set(permissions), [permissions]);

    const hasRole = useCallback((role: string): boolean => roleSet.has(role), [roleSet]);

    const hasAnyRole = useCallback(
        (targetRoles: readonly string[]): boolean => targetRoles.some((role) => roleSet.has(role)),
        [roleSet],
    );

    const can = useCallback(
        (permission: string): boolean => {
            if (permissionSet.has('*') || permissionSet.has(permission)) {
                return true;
            }
            return false;
        },
        [permissionSet],
    );

    const canAny = useCallback(
        (targetPermissions: readonly string[]): boolean => {
            if (targetPermissions.length === 0) {
                return true;
            }
            if (permissionSet.has('*')) {
                return true;
            }
            return targetPermissions.some((perm) => permissionSet.has(perm));
        },
        [permissionSet],
    );

    const canAll = useCallback(
        (targetPermissions: readonly string[]): boolean => {
            if (permissionSet.has('*')) {
                return true;
            }
            return targetPermissions.every((perm) => permissionSet.has(perm));
        },
        [permissionSet],
    );

    return {
        roles,
        permissions,
        can,
        canAny,
        canAll,
        hasRole,
        hasAnyRole,
    };
}
