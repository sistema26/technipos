import { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import type {
    AppearancePreferences,
    DensityMode,
    PaletteName,
    SharedPageProps,
    ThemeMode,
    UiScale,
} from '@/types';

const STORAGE_KEY = 'technipos.appearance.v1';

export interface ResolvedAppearance {
    palette: PaletteName;
    theme: ThemeMode;
    density: DensityMode;
    scale: UiScale;
    sidebar_collapsed: boolean;
}

const DEFAULT_APPEARANCE: ResolvedAppearance = {
    palette: 'mercado',
    theme: 'light',
    density: 'comfortable',
    scale: 'md',
    sidebar_collapsed: false,
};

function readStoredAppearance(): Partial<ResolvedAppearance> {
    if (typeof window === 'undefined') {
        return {};
    }
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return {};
        }
        const parsed = JSON.parse(raw) as Partial<ResolvedAppearance>;
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function writeStoredAppearance(prefs: ResolvedAppearance): void {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(prefs));
    } catch {
        // Ignore storage quota or private-mode restrictions
    }
}

export function resolveThemeMode(theme: ThemeMode): 'light' | 'dark' {
    if (theme === 'dark' || theme === 'light') {
        return theme;
    }
    if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    return 'light';
}

export function applyAppearanceToDocument(prefs: ResolvedAppearance): 'light' | 'dark' {
    const resolvedTheme = resolveThemeMode(prefs.theme);

    if (typeof document !== 'undefined') {
        const root = document.documentElement;
        root.setAttribute('data-palette', prefs.palette);
        root.setAttribute('data-theme', resolvedTheme);
        root.setAttribute('data-density', prefs.density);
        root.setAttribute('data-scale', prefs.scale);
        root.classList.toggle('dark', resolvedTheme === 'dark');
    }

    return resolvedTheme;
}

function mergeAppearance(
    shared?: Partial<AppearancePreferences> | null,
    stored?: Partial<ResolvedAppearance> | null,
): ResolvedAppearance {
    return {
        palette: stored?.palette ?? shared?.palette ?? DEFAULT_APPEARANCE.palette,
        theme: stored?.theme ?? shared?.theme ?? DEFAULT_APPEARANCE.theme,
        density: stored?.density ?? shared?.density ?? DEFAULT_APPEARANCE.density,
        scale: stored?.scale ?? shared?.scale ?? DEFAULT_APPEARANCE.scale,
        sidebar_collapsed:
            stored?.sidebar_collapsed ??
            shared?.sidebar_collapsed ??
            DEFAULT_APPEARANCE.sidebar_collapsed,
    };
}

export interface UseAppearanceResult {
    appearance: ResolvedAppearance;
    resolvedTheme: 'light' | 'dark';
    setPalette: (palette: PaletteName) => void;
    setTheme: (theme: ThemeMode) => void;
    toggleTheme: () => void;
    setDensity: (density: DensityMode) => void;
    setScale: (scale: UiScale) => void;
    setSidebarCollapsed: (collapsed: boolean) => void;
    updateAppearance: (patch: Partial<ResolvedAppearance>) => void;
}

export function useAppearance(): UseAppearanceResult {
    const page = usePage<SharedPageProps>();
    const sharedAppearance = page.props?.appearance;

    const [appearance, setAppearance] = useState<ResolvedAppearance>(() =>
        mergeAppearance(sharedAppearance, readStoredAppearance()),
    );

    const [resolvedTheme, setResolvedTheme] = useState<'light' | 'dark'>(() =>
        resolveThemeMode(appearance.theme),
    );

    // Sync when server-side appearance preferences change explicitly
    useEffect(() => {
        if (!sharedAppearance) {
            return;
        }
        const stored = readStoredAppearance();
        const next = mergeAppearance(sharedAppearance, stored);
        setAppearance((prev) => {
            if (
                prev.palette === next.palette &&
                prev.theme === next.theme &&
                prev.density === next.density &&
                prev.scale === next.scale &&
                prev.sidebar_collapsed === next.sidebar_collapsed
            ) {
                return prev;
            }
            return next;
        });
    }, [
        sharedAppearance?.palette,
        sharedAppearance?.theme,
        sharedAppearance?.density,
        sharedAppearance?.scale,
        sharedAppearance?.sidebar_collapsed,
    ]);

    // Apply DOM attributes & listen for OS theme changes when theme === 'system'
    useEffect(() => {
        const applied = applyAppearanceToDocument(appearance);
        setResolvedTheme(applied);

        if (appearance.theme !== 'system' || typeof window === 'undefined') {
            return;
        }

        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const listener = () => {
            setResolvedTheme(applyAppearanceToDocument(appearance));
        };
        media.addEventListener('change', listener);
        return () => media.removeEventListener('change', listener);
    }, [appearance]);

    const updateAppearance = useCallback((patch: Partial<ResolvedAppearance>) => {
        setAppearance((prev) => {
            const next = { ...prev, ...patch };
            writeStoredAppearance(next);
            applyAppearanceToDocument(next);
            return next;
        });
    }, []);

    const setPalette = useCallback(
        (palette: PaletteName) => updateAppearance({ palette }),
        [updateAppearance],
    );

    const setTheme = useCallback(
        (theme: ThemeMode) => updateAppearance({ theme }),
        [updateAppearance],
    );

    const toggleTheme = useCallback(() => {
        setAppearance((prev) => {
            const current = resolveThemeMode(prev.theme);
            const nextTheme: ThemeMode = current === 'dark' ? 'light' : 'dark';
            const next = { ...prev, theme: nextTheme };
            writeStoredAppearance(next);
            applyAppearanceToDocument(next);
            return next;
        });
    }, []);

    const setDensity = useCallback(
        (density: DensityMode) => updateAppearance({ density }),
        [updateAppearance],
    );

    const setScale = useCallback(
        (scale: UiScale) => updateAppearance({ scale }),
        [updateAppearance],
    );

    const setSidebarCollapsed = useCallback(
        (sidebar_collapsed: boolean) => updateAppearance({ sidebar_collapsed }),
        [updateAppearance],
    );

    return {
        appearance,
        resolvedTheme,
        setPalette,
        setTheme,
        toggleTheme,
        setDensity,
        setScale,
        setSidebarCollapsed,
        updateAppearance,
    };
}
