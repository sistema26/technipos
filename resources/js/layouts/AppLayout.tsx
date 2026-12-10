import { useMemo, useState, type ReactNode } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BarChart3,
    Boxes,
    Building2,
    ChevronDown,
    LogOut,
    LayoutDashboard,
    MapPin,
    Menu,
    Moon,
    Package,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    ReceiptText,
    Search,
    ShoppingBag,
    SlidersHorizontal,
    Store,
    Sun,
    Truck,
    User as UserIcon,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { SharedPageProps } from '@/types';
import { cn } from '@/services/cn';
import { useAppearance } from '@/hooks/useAppearance';
import { usePermission } from '@/hooks/usePermission';
import { useKeyboardShortcuts } from '@/hooks/useKeyboardShortcuts';
import { Drawer } from '@/components/ui/Drawer';
import { Button } from '@/components/ui/Button';
import { ToastContainer } from '@/components/feedback/ToastContainer';
import { CommandPalette, type CommandItem } from '@/components/navigation/CommandPalette';

export interface NavItem {
    id: string;
    label: string;
    shortLabel: string;
    href: string;
    icon: LucideIcon;
    permissions: string[];
    section: 'operacion' | 'catalogo' | 'analisis';
    keywords?: string[];
}

const ALL_NAV_ITEMS: NavItem[] = [
    {
        id: 'dashboard',
        label: 'Dashboard',
        shortLabel: 'Inicio',
        href: '/dashboard',
        icon: LayoutDashboard,
        permissions: ['dashboard.view', 'dashboard.view_limited'],
        section: 'operacion',
        keywords: ['inicio', 'resumen', 'kpi', 'panel'],
    },
    {
        id: 'pos',
        label: 'Ventas POS',
        shortLabel: 'POS',
        href: '/pos',
        icon: ShoppingBag,
        permissions: ['sales.create', 'pos.access'],
        section: 'operacion',
        keywords: ['caja', 'cobrar', 'vender', 'nueva venta', 'ticket'],
    },
    {
        id: 'sales',
        label: 'Historial de Ventas',
        shortLabel: 'Ventas',
        href: '/sales',
        icon: ReceiptText,
        permissions: ['sales.view'],
        section: 'operacion',
        keywords: ['facturas', 'recibos', 'anulaciones', 'devoluciones'],
    },
    {
        id: 'products',
        label: 'Productos',
        shortLabel: 'Productos',
        href: '/products',
        icon: Package,
        permissions: ['products.view'],
        section: 'catalogo',
        keywords: ['catalogo', 'sku', 'precios', 'categorias', 'unidades'],
    },
    {
        id: 'inventory',
        label: 'Inventario',
        shortLabel: 'Inventario',
        href: '/inventory',
        icon: Boxes,
        permissions: ['inventory.view', 'products.view'],
        section: 'catalogo',
        keywords: ['stock', 'existencias', 'ajustes', 'minimo'],
    },
    {
        id: 'purchases',
        label: 'Compras',
        shortLabel: 'Compras',
        href: '/purchases',
        icon: Truck,
        permissions: ['purchases.view'],
        section: 'catalogo',
        keywords: ['ordenes', 'recepcion', 'abastecimiento'],
    },
    {
        id: 'suppliers',
        label: 'Proveedores',
        shortLabel: 'Proveedores',
        href: '/suppliers',
        icon: Building2,
        permissions: ['suppliers.manage', 'purchases.view'],
        section: 'catalogo',
        keywords: ['distribuidores', 'contactos'],
    },
    {
        id: 'kardex',
        label: 'Kardex',
        shortLabel: 'Kardex',
        href: '/kardex',
        icon: ArrowLeftRight,
        permissions: ['kardex.view'],
        section: 'analisis',
        keywords: ['movimientos', 'trazabilidad', 'historial', 'saldos'],
    },
    {
        id: 'reports',
        label: 'Reportes',
        shortLabel: 'Reportes',
        href: '/reports',
        icon: BarChart3,
        permissions: ['reports.view', 'reports.operational', 'reports.financial'],
        section: 'analisis',
        keywords: ['exportar', 'pdf', 'utilidad', 'margen', 'cierres'],
    },
    {
        id: 'settings',
        label: 'Configuración',
        shortLabel: 'Ajustes',
        href: '/settings',
        icon: SlidersHorizontal,
        permissions: ['settings.manage', 'users.manage'],
        section: 'analisis',
        keywords: ['usuarios', 'roles', 'negocio', 'sucursales', 'apariencia', 'tema'],
    },
];

const SECTION_LABELS: Record<NavItem['section'], string> = {
    operacion: 'Operación',
    catalogo: 'Mercadería',
    analisis: 'Control',
};

export interface AppLayoutProps {
    title?: string;
    children: ReactNode;
    /** Disable outer max-width & padding (ideal for full-viewport POS workspace). */
    fullWidth?: boolean;
    /** Hide mobile bottom navigation bar on focused fullscreen flows. */
    hideBottomNav?: boolean;
    /** Optional right-side header action slot inserted before quick sale CTA. */
    headerActions?: ReactNode;
    /** Optional callback when switching branch (defaults to POST /branch/switch). */
    onBranchChange?: (branchId: number) => void;
}

function isRouteActive(currentUrl: string, itemHref: string): boolean {
    const cleanCurrent = currentUrl.split('?')[0] ?? '/';
    if (itemHref === '/dashboard') {
        return cleanCurrent === '/' || cleanCurrent === '/dashboard';
    }
    return cleanCurrent === itemHref || cleanCurrent.startsWith(`${itemHref}/`);
}

function formatRoleLabel(role?: string): string {
    if (!role) {
        return 'Operador';
    }
    const map: Record<string, string> = {
        administrador: 'Administrador',
        admin: 'Administrador',
        encargado: 'Encargado de Kiosco',
        kiosk_manager: 'Encargado de Kiosco',
        vendedor: 'Vendedor',
        seller: 'Vendedor',
        supervisor: 'Supervisor',
    };
    return map[role.toLowerCase()] ?? role;
}

export function AppLayout({
    title,
    children,
    fullWidth = false,
    hideBottomNav = false,
    headerActions,
    onBranchChange,
}: AppLayoutProps) {
    const page = usePage<SharedPageProps>();
    const { auth, business, branch, branches = [] } = page.props;
    const { appearance, resolvedTheme, toggleTheme, setSidebarCollapsed } = useAppearance();
    const { canAny, hasAnyRole, permissions } = usePermission();

    const [moreDrawerOpen, setMoreDrawerOpen] = useState(false);
    const [tabletDrawerOpen, setTabletDrawerOpen] = useState(false);
    const [commandOpen, setCommandOpen] = useState(false);
    const [userMenuOpen, setUserMenuOpen] = useState(false);

    const sidebarCollapsed = appearance.sidebar_collapsed;

    const visibleNavItems = useMemo(() => {
        // When permissions are empty (e.g. unauthenticated preview or unscoped admin), allow sensible visibility
        const isUnrestrictedAdmin =
            permissions.length === 0 && hasAnyRole(['administrador', 'admin']);
        const isGuestPreview = !auth?.user && permissions.length === 0;

        return ALL_NAV_ITEMS.filter((item) => {
            if (isUnrestrictedAdmin || isGuestPreview) {
                return true;
            }
            if (item.id === 'dashboard' && auth?.user) {
                return true;
            }
            return canAny(item.permissions);
        });
    }, [auth?.user, canAny, hasAnyRole, permissions.length]);

    const canCreateSale = useMemo(
        () => visibleNavItems.some((item) => item.id === 'pos'),
        [visibleNavItems],
    );

    const canSearchProducts = useMemo(
        () => visibleNavItems.some((item) => item.id === 'products'),
        [visibleNavItems],
    );

    const canSearchSales = useMemo(
        () => visibleNavItems.some((item) => item.id === 'sales'),
        [visibleNavItems],
    );

    const commandItems = useMemo<CommandItem[]>(
        () =>
            visibleNavItems.map((item) => ({
                id: item.id,
                label: item.label,
                href: item.href,
                icon: item.icon,
                keywords: item.keywords,
            })),
        [visibleNavItems],
    );

    useKeyboardShortcuts([
        {
            combo: 'mod+k',
            allowInInputs: true,
            handler: () => setCommandOpen((open) => !open),
        },
        {
            combo: '/',
            allowInInputs: false,
            handler: () => setCommandOpen(true),
        },
    ]);

    const handleBranchSelect = (nextBranchId: number) => {
        if (!Number.isFinite(nextBranchId) || nextBranchId === branch?.id) {
            return;
        }
        if (onBranchChange) {
            onBranchChange(nextBranchId);
            return;
        }
        router.post(
            '/branch/switch',
            { branch_id: nextBranchId },
            { preserveScroll: true },
        );
    };

    const handleLogout = () => {
        setUserMenuOpen(false);
        setMoreDrawerOpen(false);
        setTabletDrawerOpen(false);
        router.post('/logout');
    };

    // Mobile Bottom Nav slots: Dashboard, POS (highlighted), Inventario, Compras, Más
    const mobileBottomItems = useMemo(() => {
        const bottomNavIds = ['dashboard', 'pos', 'inventory', 'purchases'] as const;
        return bottomNavIds
            .map((id) => visibleNavItems.find((item) => item.id === id))
            .filter((item): item is NavItem => Boolean(item));
    }, [visibleNavItems]);

    const secondaryDrawerItems = useMemo(
        () =>
            visibleNavItems.filter(
                (item) => !mobileBottomItems.some((primary) => primary.id === item.id),
            ),
        [visibleNavItems, mobileBottomItems],
    );

    const groupedNav = useMemo(() => {
        const order: NavItem['section'][] = ['operacion', 'catalogo', 'analisis'];
        return order
            .map((section) => ({
                section,
                label: SECTION_LABELS[section],
                items: visibleNavItems.filter((item) => item.section === section),
            }))
            .filter((group) => group.items.length > 0);
    }, [visibleNavItems]);

    const userInitials = useMemo(() => {
        const name = auth?.user?.name?.trim();
        if (!name) {
            return 'TN';
        }
        const parts = name.split(/\s+/);
        return ((parts[0]?.[0] ?? '') + (parts[1]?.[0] ?? parts[0]?.[1] ?? '')).toUpperCase();
    }, [auth?.user?.name]);

    const activeBranchLabel = branch?.name ?? 'Sucursal Principal';
    const activeBusinessName = business?.name ?? 'TechNiPos';

    const renderFullNavList = (onNavigate?: () => void) => (
        <nav aria-label="Navegación principal" className="flex-1 overflow-y-auto px-3 py-3 space-y-5">
            {groupedNav.map((group) => (
                <div key={group.section} className="space-y-1">
                    <p className="px-2.5 text-[11px] font-semibold uppercase tracking-[0.07em] text-ink-subtle">
                        {group.label}
                    </p>
                    <ul className="space-y-0.5">
                        {group.items.map((item) => {
                            const Icon = item.icon;
                            const active = isRouteActive(page.url, item.href);
                            return (
                                <li key={item.id}>
                                    <Link
                                        href={item.href}
                                        prefetch="hover"
                                        cacheFor="30s"
                                        onClick={onNavigate}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'flex min-h-10 items-center gap-3 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors',
                                            active
                                                ? 'bg-primary text-primary-fg'
                                                : 'text-ink-muted hover:bg-surface-hover hover:text-ink',
                                        )}
                                    >
                                        <Icon
                                            className="h-[19px] w-[19px] shrink-0"
                                            strokeWidth={1.75}
                                            aria-hidden="true"
                                        />
                                        <span className="truncate">{item.label}</span>
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );

    const renderBranchSelector = (compact = false) => {
        if (branches.length <= 1) {
            return (
                <div
                    className={cn(
                        'flex items-center gap-2 rounded-md border border-border bg-surface-subtle px-2.5 py-1.5 text-xs text-ink-muted',
                        compact && 'w-full',
                    )}
                >
                    <MapPin className="h-3.5 w-3.5 shrink-0 text-primary" strokeWidth={1.75} />
                    <span className="truncate font-medium text-ink">{activeBranchLabel}</span>
                    {branch?.code && (
                        <span className="ml-auto font-mono-num text-[11px] text-ink-subtle">
                            {branch.code}
                        </span>
                    )}
                </div>
            );
        }

        return (
            <div className="relative">
                <MapPin
                    className="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-primary"
                    strokeWidth={1.75}
                    aria-hidden="true"
                />
                <select
                    aria-label="Seleccionar sucursal activa"
                    value={branch?.id ?? ''}
                    onChange={(e) => handleBranchSelect(Number(e.target.value))}
                    className="w-full appearance-none rounded-md border border-border bg-surface-subtle py-1.5 pl-8 pr-7 text-xs font-medium text-ink focus:border-primary focus:outline-none"
                >
                    {branches.map((b) => (
                        <option key={String(b.id)} value={b.id ?? ''}>
                            {b.name} {b.code ? `(${b.code})` : ''}
                        </option>
                    ))}
                </select>
                <ChevronDown
                    className="pointer-events-none absolute right-2 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-muted"
                    strokeWidth={1.75}
                    aria-hidden="true"
                />
            </div>
        );
    };

    return (
        <div className="min-h-dvh bg-canvas text-ink">
            {title && <Head title={title} />}

            <ToastContainer />

            {commandOpen && (
                <CommandPalette
                    open={commandOpen}
                    onClose={() => setCommandOpen(false)}
                    items={commandItems}
                    canSearchProducts={canSearchProducts}
                    canSearchSales={canSearchSales}
                />
            )}

            <div className="flex min-h-dvh">
                {/* =================================================================
                   TABLET (768–1023px): Compact Icon-Only Left Rail (w-16)
                   ================================================================= */}
                <aside
                    data-app-sidebar="true"
                    aria-label="Barra lateral compacta"
                    className="hidden md:flex lg:hidden fixed inset-y-0 left-0 z-30 w-16 flex-col border-r border-border bg-surface"
                >
                    <div className="flex h-14 items-center justify-center border-b border-border">
                        <button
                            type="button"
                            onClick={() => setTabletDrawerOpen(true)}
                            aria-label="Abrir menú completo"
                            title="Abrir menú completo"
                            className="flex h-10 w-10 items-center justify-center rounded-lg bg-primary text-primary-fg transition-colors hover:bg-primary-hover"
                        >
                            <Menu className="h-5 w-5" strokeWidth={1.75} />
                        </button>
                    </div>

                    <nav className="flex-1 overflow-y-auto py-3 flex flex-col items-center gap-1">
                        {visibleNavItems.map((item) => {
                            const Icon = item.icon;
                            const active = isRouteActive(page.url, item.href);
                            return (
                                <Link
                                    key={item.id}
                                    href={item.href}
                                    prefetch="hover"
                                    cacheFor="30s"
                                    title={item.label}
                                    aria-label={item.label}
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'group relative flex h-11 w-11 items-center justify-center rounded-lg transition-colors',
                                        active
                                            ? 'bg-primary text-primary-fg'
                                            : 'text-ink-muted hover:bg-surface-hover hover:text-ink',
                                    )}
                                >
                                    <Icon className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                                    <span className="pointer-events-none absolute left-full ml-2.5 z-40 hidden whitespace-nowrap rounded-md border border-border bg-surface px-2.5 py-1 text-xs font-medium text-ink shadow-sm group-hover:block group-focus-visible:block">
                                        {item.label}
                                    </span>
                                </Link>
                            );
                        })}
                    </nav>
                </aside>

                {/* Tablet Full Navigation Drawer */}
                <Drawer
                    open={tabletDrawerOpen}
                    onClose={() => setTabletDrawerOpen(false)}
                    side="left"
                    size="sm"
                    title="TechNiPos"
                    description={activeBusinessName}
                    footer={
                        auth?.user ? (
                            <Button
                                variant="outline"
                                size="sm"
                                fullWidth
                                leftIcon={<LogOut className="h-4 w-4" strokeWidth={1.75} />}
                                onClick={handleLogout}
                            >
                                Cerrar sesión
                            </Button>
                        ) : undefined
                    }
                >
                    <div className="mb-4">{renderBranchSelector(true)}</div>
                    <div className="-mx-3">{renderFullNavList(() => setTabletDrawerOpen(false))}</div>
                </Drawer>

                {/* =================================================================
                   DESKTOP (1024px+): Persistent Left Sidebar
                   Collapsible on 1024–1279px, full 240px on 1280px+
                   ================================================================= */}
                <aside
                    data-app-sidebar="true"
                    aria-label="Menú lateral"
                    className={cn(
                        'hidden lg:flex fixed inset-y-0 left-0 z-30 flex-col border-r border-border bg-surface transition-[width] duration-200',
                        sidebarCollapsed ? 'w-16' : 'w-[240px]',
                    )}
                >
                    {/* Brand & Business Header */}
                    <div
                        className={cn(
                            'flex h-14 items-center border-b border-border',
                            sidebarCollapsed ? 'justify-center px-2' : 'justify-between px-4',
                        )}
                    >
                        <Link
                            href="/dashboard"
                            prefetch="hover"
                            cacheFor="30s"
                            className="flex min-w-0 items-center gap-2.5"
                            title="TechNiPos"
                        >
                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-fg">
                                <Store className="h-[18px] w-[18px]" strokeWidth={1.75} />
                            </span>
                            {!sidebarCollapsed && (
                                <div className="min-w-0">
                                    <p className="font-display text-sm font-bold leading-tight tracking-tight text-ink truncate">
                                        TechNiPos
                                    </p>
                                    <p className="text-[11px] leading-tight text-ink-muted truncate">
                                        {activeBusinessName}
                                    </p>
                                </div>
                            )}
                        </Link>

                        {!sidebarCollapsed && (
                            <button
                                type="button"
                                onClick={() => setSidebarCollapsed(true)}
                                aria-label="Contraer menú lateral"
                                title="Contraer menú"
                                className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-surface-hover hover:text-ink"
                            >
                                <PanelLeftClose className="h-4 w-4" strokeWidth={1.75} />
                            </button>
                        )}
                    </div>

                    {/* Branch selector (when expanded) */}
                    {!sidebarCollapsed && (
                        <div className="border-b border-border px-3 py-2.5">
                            {renderBranchSelector()}
                        </div>
                    )}

                    {/* Navigation links */}
                    {sidebarCollapsed ? (
                        <nav
                            aria-label="Navegación principal"
                            className="flex-1 overflow-y-auto py-3 flex flex-col items-center gap-1"
                        >
                            {visibleNavItems.map((item) => {
                                const Icon = item.icon;
                                const active = isRouteActive(page.url, item.href);
                                return (
                                    <Link
                                        key={item.id}
                                        href={item.href}
                                        prefetch="hover"
                                        cacheFor="30s"
                                        title={item.label}
                                        aria-label={item.label}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'group relative flex h-10 w-10 items-center justify-center rounded-lg transition-colors',
                                            active
                                                ? 'bg-primary text-primary-fg'
                                                : 'text-ink-muted hover:bg-surface-hover hover:text-ink',
                                        )}
                                    >
                                        <Icon className="h-[19px] w-[19px]" strokeWidth={1.75} />
                                        <span className="pointer-events-none absolute left-full ml-2.5 z-40 hidden whitespace-nowrap rounded-md border border-border bg-surface px-2.5 py-1 text-xs font-medium text-ink shadow-sm group-hover:block">
                                            {item.label}
                                        </span>
                                    </Link>
                                );
                            })}
                        </nav>
                    ) : (
                        renderFullNavList()
                    )}

                    {/* Collapse expand button at bottom when collapsed */}
                    {sidebarCollapsed && (
                        <div className="border-t border-border p-2 flex justify-center">
                            <button
                                type="button"
                                onClick={() => setSidebarCollapsed(false)}
                                aria-label="Expandir menú lateral"
                                title="Expandir menú"
                                className="flex h-9 w-9 items-center justify-center rounded-lg text-ink-muted transition-colors hover:bg-surface-hover hover:text-ink"
                            >
                                <PanelLeftOpen className="h-4 w-4" strokeWidth={1.75} />
                            </button>
                        </div>
                    )}
                </aside>

                {/* =================================================================
                   MAIN CONTENT AREA (Top Bar + Page Content)
                   ================================================================= */}
                <div
                    className={cn(
                        'flex min-w-0 flex-1 flex-col transition-[padding] duration-200',
                        'md:pl-16',
                        sidebarCollapsed ? 'lg:pl-16' : 'lg:pl-[240px]',
                    )}
                >
                    {/* Top Bar */}
                    <header
                        data-app-topbar="true"
                        className="sticky top-0 z-20 flex h-14 items-center justify-between gap-3 border-b border-border bg-surface px-3 sm:px-5"
                    >
                        {/* Left: Mobile Brand OR Desktop Quick Search Trigger */}
                        <div className="flex min-w-0 flex-1 items-center gap-2.5">
                            <Link
                                href="/dashboard"
                                prefetch="hover"
                                cacheFor="30s"
                                className="flex items-center gap-2 md:hidden"
                                aria-label="TechNiPos Inicio"
                            >
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-fg">
                                    <Store className="h-4 w-4" strokeWidth={1.75} />
                                </span>
                                <span className="font-display text-sm font-bold text-ink truncate">
                                    TechNiPos
                                </span>
                            </Link>

                            {/* Quick Search button (Ctrl+K / /) */}
                            <button
                                type="button"
                                onClick={() => setCommandOpen(true)}
                                className={cn(
                                    'hidden sm:flex h-9 w-full max-w-xs items-center justify-between gap-2 rounded-lg border border-border bg-surface-subtle px-3 text-xs text-ink-muted transition-colors hover:border-border-strong hover:text-ink',
                                )}
                            >
                                <span className="flex items-center gap-2 truncate">
                                    <Search className="h-3.5 w-3.5 shrink-0" strokeWidth={1.75} />
                                    <span className="truncate">Buscar módulo, producto o folio...</span>
                                </span>
                                <kbd className="hidden md:inline-flex items-center rounded border border-border bg-surface px-1.5 py-0.5 font-mono-num text-[10px] text-ink-subtle">
                                    Ctrl K
                                </kbd>
                            </button>
                        </div>

                        {/* Right: Branch Badge + Quick Sale CTA + Theme Toggle + User Menu */}
                        <div className="flex shrink-0 items-center gap-2">
                            {/* Mobile compact search icon */}
                            <button
                                type="button"
                                onClick={() => setCommandOpen(true)}
                                aria-label="Búsqueda rápida"
                                className="flex h-9 w-9 items-center justify-center rounded-lg text-ink-muted hover:bg-surface-hover hover:text-ink sm:hidden"
                            >
                                <Search className="h-[18px] w-[18px]" strokeWidth={1.75} />
                            </button>

                            {/* Active Branch Badge */}
                            <div
                                className="hidden xl:inline-flex items-center gap-1.5 rounded-md border border-border bg-surface-subtle px-2.5 py-1 text-xs text-ink-muted"
                                title={`Sucursal activa: ${activeBranchLabel}`}
                            >
                                <MapPin className="h-3.5 w-3.5 text-primary" strokeWidth={1.75} />
                                <span className="max-w-[160px] truncate font-medium text-ink">
                                    {activeBranchLabel}
                                </span>
                            </div>

                            {headerActions}

                            {/* Quick "Nueva venta" Terracota CTA */}
                            {canCreateSale && !isRouteActive(page.url, '/pos') && (
                                <Link
                                    href="/pos"
                                    prefetch="hover"
                                    cacheFor="30s"
                                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-accent px-3 text-xs font-semibold text-accent-fg transition-colors hover:bg-accent-hover sm:px-3.5 sm:text-sm"
                                >
                                    <Plus className="h-4 w-4 shrink-0" strokeWidth={2} />
                                    <span className="hidden sm:inline">Nueva venta</span>
                                    <span className="sm:hidden">POS</span>
                                </Link>
                            )}

                            {/* Theme Quick Toggle */}
                            <button
                                type="button"
                                onClick={toggleTheme}
                                aria-label={
                                    resolvedTheme === 'dark'
                                        ? 'Cambiar a modo claro'
                                        : 'Cambiar a modo oscuro'
                                }
                                title={resolvedTheme === 'dark' ? 'Modo claro' : 'Modo oscuro'}
                                className="flex h-9 w-9 items-center justify-center rounded-lg border border-transparent text-ink-muted transition-colors hover:bg-surface-hover hover:text-ink"
                            >
                                {resolvedTheme === 'dark' ? (
                                    <Sun className="h-[18px] w-[18px]" strokeWidth={1.75} />
                                ) : (
                                    <Moon className="h-[18px] w-[18px]" strokeWidth={1.75} />
                                )}
                            </button>

                            {/* User Menu */}
                            {auth?.user && (
                                <div className="relative">
                                    <button
                                        type="button"
                                        onClick={() => setUserMenuOpen((prev) => !prev)}
                                        aria-expanded={userMenuOpen}
                                        aria-haspopup="menu"
                                        className="flex h-9 items-center gap-2 rounded-lg border border-border bg-surface-subtle px-2 text-left transition-colors hover:border-border-strong"
                                    >
                                        <span className="flex h-6 w-6 items-center justify-center rounded-md bg-primary-soft font-mono-num text-[11px] font-semibold text-primary dark:text-ink">
                                            {userInitials}
                                        </span>
                                        <span className="hidden md:block max-w-[120px] truncate text-xs font-medium text-ink">
                                            {auth.user.name}
                                        </span>
                                        <ChevronDown
                                            className="hidden md:block h-3.5 w-3.5 text-ink-muted"
                                            strokeWidth={1.75}
                                        />
                                    </button>

                                    {userMenuOpen && (
                                        <>
                                            <div
                                                className="fixed inset-0 z-30"
                                                onClick={() => setUserMenuOpen(false)}
                                                aria-hidden="true"
                                            />
                                            <div
                                                role="menu"
                                                className="absolute right-0 z-40 mt-1.5 w-56 overflow-hidden rounded-lg border border-border bg-surface py-1 shadow-sm"
                                            >
                                                <div className="border-b border-border px-3.5 py-2.5">
                                                    <p className="truncate text-sm font-semibold text-ink">
                                                        {auth.user.name}
                                                    </p>
                                                    <p className="truncate text-xs text-ink-muted">
                                                        {auth.user.email}
                                                    </p>
                                                    <p className="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-primary">
                                                        <UserIcon className="h-3 w-3" strokeWidth={1.75} />
                                                        {formatRoleLabel(auth.roles[0])}
                                                    </p>
                                                </div>

                                                {visibleNavItems.some((item) => item.id === 'settings') && (
                                                    <Link
                                                        href="/settings"
                                                        prefetch="hover"
                                                        cacheFor="30s"
                                                        role="menuitem"
                                                        onClick={() => setUserMenuOpen(false)}
                                                        className="flex items-center gap-2.5 px-3.5 py-2 text-sm text-ink transition-colors hover:bg-surface-subtle"
                                                    >
                                                        <SlidersHorizontal
                                                            className="h-4 w-4 text-ink-muted"
                                                            strokeWidth={1.75}
                                                        />
                                                        Configuración
                                                    </Link>
                                                )}

                                                <button
                                                    type="button"
                                                    role="menuitem"
                                                    onClick={handleLogout}
                                                    className="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm text-danger transition-colors hover:bg-danger-soft"
                                                >
                                                    <LogOut className="h-4 w-4" strokeWidth={1.75} />
                                                    Cerrar sesión
                                                </button>
                                            </div>
                                        </>
                                    )}
                                </div>
                            )}
                        </div>
                    </header>

                    {/* Main Page Workspace */}
                    <main
                        className={cn(
                            'flex-1',
                            !fullWidth && 'mx-auto w-full max-w-[1440px] px-4 py-5 sm:px-6 sm:py-6',
                            !hideBottomNav && 'pb-24 md:pb-6',
                        )}
                    >
                        {children}
                    </main>
                </div>
            </div>

            {/* =================================================================
               MOBILE (320–767px): Fixed Bottom Navigation Bar + "Más" Drawer
               ================================================================= */}
            {!hideBottomNav && (
                <nav
                    data-app-bottom-nav="true"
                    aria-label="Navegación móvil"
                    className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-surface md:hidden"
                    style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
                >
                    <div className="grid h-16 grid-cols-5 items-center px-1">
                        {mobileBottomItems.map((item) => {
                            const Icon = item.icon;
                            const active = isRouteActive(page.url, item.href);
                            const isPos = item.id === 'pos';

                            return (
                                <Link
                                    key={item.id}
                                    href={item.href}
                                    prefetch="hover"
                                    cacheFor="30s"
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'flex min-h-[44px] flex-col items-center justify-center gap-0.5 rounded-lg px-1 py-1 text-[11px] font-medium transition-colors',
                                        isPos
                                            ? active
                                                ? 'bg-primary text-primary-fg'
                                                : 'bg-accent text-accent-fg'
                                            : active
                                              ? 'text-primary font-semibold'
                                              : 'text-ink-muted',
                                    )}
                                >
                                    <Icon className="h-5 w-5 shrink-0" strokeWidth={1.75} />
                                    <span className="truncate leading-none">{item.shortLabel}</span>
                                </Link>
                            );
                        })}

                        <button
                            type="button"
                            onClick={() => setMoreDrawerOpen(true)}
                            aria-label="Abrir más módulos"
                            className={cn(
                                'flex min-h-[44px] flex-col items-center justify-center gap-0.5 rounded-lg px-1 py-1 text-[11px] font-medium transition-colors',
                                moreDrawerOpen ? 'text-primary font-semibold' : 'text-ink-muted',
                            )}
                        >
                            <Menu className="h-5 w-5 shrink-0" strokeWidth={1.75} />
                            <span className="truncate leading-none">Más</span>
                        </button>
                    </div>
                </nav>
            )}

            {/* Mobile "Más" Secondary Modules Drawer */}
            <Drawer
                open={moreDrawerOpen}
                onClose={() => setMoreDrawerOpen(false)}
                side="right"
                size="sm"
                title={activeBusinessName}
                description={activeBranchLabel}
                footer={
                    <div className="flex w-full items-center justify-between gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            leftIcon={
                                resolvedTheme === 'dark' ? (
                                    <Sun className="h-4 w-4" strokeWidth={1.75} />
                                ) : (
                                    <Moon className="h-4 w-4" strokeWidth={1.75} />
                                )
                            }
                            onClick={toggleTheme}
                        >
                            {resolvedTheme === 'dark' ? 'Claro' : 'Oscuro'}
                        </Button>

                        {auth?.user && (
                            <Button
                                variant="danger"
                                size="sm"
                                leftIcon={<LogOut className="h-4 w-4" strokeWidth={1.75} />}
                                onClick={handleLogout}
                            >
                                Salir
                            </Button>
                        )}
                    </div>
                }
            >
                <div className="space-y-5">
                    {/* Active branch selector */}
                    <div>
                        <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-subtle">
                            Sucursal activa
                        </p>
                        {renderBranchSelector(true)}
                    </div>

                    {/* Secondary modules */}
                    {secondaryDrawerItems.length > 0 && (
                        <div>
                            <p className="mb-2 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-subtle">
                                Módulos
                            </p>
                            <ul className="divide-y divide-border border-y border-border">
                                {secondaryDrawerItems.map((item) => {
                                    const Icon = item.icon;
                                    const active = isRouteActive(page.url, item.href);
                                    return (
                                        <li key={item.id}>
                                            <Link
                                                href={item.href}
                                                prefetch="hover"
                                                cacheFor="30s"
                                                onClick={() => setMoreDrawerOpen(false)}
                                                className={cn(
                                                    'flex min-h-[46px] items-center gap-3 px-2 py-2.5 text-sm font-medium transition-colors',
                                                    active ? 'text-primary font-semibold' : 'text-ink',
                                                )}
                                            >
                                                <Icon
                                                    className="h-5 w-5 shrink-0 text-ink-muted"
                                                    strokeWidth={1.75}
                                                />
                                                <span>{item.label}</span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    )}

                    {/* User card */}
                    {auth?.user && (
                        <div className="border-t border-border pt-4">
                            <p className="text-sm font-semibold text-ink">{auth.user.name}</p>
                            <p className="text-xs text-ink-muted">{auth.user.email}</p>
                            <p className="mt-1 text-xs font-medium text-primary">
                                {formatRoleLabel(auth.roles[0])}
                            </p>
                        </div>
                    )}
                </div>
            </Drawer>
        </div>
    );
}
