import { useState } from 'react';
import { router } from '@inertiajs/react';
import {
    Check,
    Monitor,
    Moon,
    Palette,
    RotateCcw,
    Save,
    Sun,
} from 'lucide-react';
import { Badge, Button, FormSection } from '@/components';
import { useAppearance } from '@/hooks/useAppearance';
import type {
    AppearancePreferences,
    DensityMode,
    PaletteName,
    ThemeMode,
    UiScale,
} from '@/types';

interface AppearanceTabProps {
    persistedAppearance: Required<AppearancePreferences>;
}

const PALETTE_OPTIONS: Array<{
    value: PaletteName;
    name: string;
    description: string;
    swatches: [string, string, string, string];
}> = [
    {
        value: 'mercado',
        name: 'Mercado (Marfil + Bosque)',
        description: 'Paleta editorial cálida diseñada para mostradores de kiosco con alta legibilidad.',
        swatches: ['#F4F1E9', '#193B32', '#D9E5DA', '#D17B57'],
    },
    {
        value: 'pizarra',
        name: 'Pizarra (Slate + Índigo)',
        description: 'Paleta neutra sobria de escritorio administrativo con acento azul comercial.',
        swatches: ['#F5F7FA', '#1E3A5F', '#DCE6F2', '#D97706'],
    },
];

const THEME_OPTIONS: Array<{
    value: ThemeMode;
    label: string;
    description: string;
    icon: typeof Sun;
}> = [
    { value: 'light', label: 'Claro', description: 'Máximo contraste diurno', icon: Sun },
    { value: 'dark', label: 'Oscuro', description: 'Confort en turnos nocturnos', icon: Moon },
    { value: 'system', label: 'Sistema', description: 'Sigue el tema del equipo', icon: Monitor },
];

const DENSITY_OPTIONS: Array<{
    value: DensityMode;
    label: string;
    description: string;
}> = [
    {
        value: 'comfortable',
        label: 'Cómoda',
        description: 'Espaciado equilibrado ideal para pantallas táctiles y tablets.',
    },
    {
        value: 'compact',
        label: 'Compacta',
        description: 'Más filas visibles en tablas, Kardex y listas largas de escritorio.',
    },
];

const SCALE_OPTIONS: Array<{
    value: UiScale;
    label: string;
    ratio: string;
}> = [
    { value: 'sm', label: 'Pequeña', ratio: '93%' },
    { value: 'md', label: 'Estándar', ratio: '100%' },
    { value: 'lg', label: 'Amplia', ratio: '106%' },
];

export function AppearanceTab({ persistedAppearance }: AppearanceTabProps) {
    const { appearance, updateAppearance } = useAppearance();
    const [saving, setSaving] = useState(false);

    const hasUnsavedChanges =
        appearance.palette !== persistedAppearance.palette ||
        appearance.theme !== persistedAppearance.theme ||
        appearance.density !== persistedAppearance.density ||
        appearance.scale !== persistedAppearance.scale;

    const handleSave = () => {
        setSaving(true);
        router.patch(
            '/settings/appearance',
            {
                palette: appearance.palette,
                theme: appearance.theme,
                density: appearance.density,
                scale: appearance.scale,
                sidebar_collapsed: appearance.sidebar_collapsed,
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleRestoreDefaults = () => {
        updateAppearance({
            palette: 'mercado',
            theme: 'light',
            density: 'comfortable',
            scale: 'md',
        });
    };

    return (
        <div className="space-y-2">
            <FormSection
                title="Paleta comercial"
                description="Los cambios se previsualizan al instante en toda la interfaz antes de guardarlos en su perfil."
                columns={2}
            >
                {PALETTE_OPTIONS.map((option) => {
                    const selected = appearance.palette === option.value;
                    return (
                        <button
                            key={option.value}
                            type="button"
                            onClick={() => updateAppearance({ palette: option.value })}
                            className={`flex flex-col justify-between gap-3 rounded-lg border p-4 text-left transition-colors ${
                                selected
                                    ? 'border-primary bg-primary-soft/40 ring-1 ring-primary'
                                    : 'border-border bg-surface hover:border-border-strong'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <Palette
                                        className="h-4 w-4 text-primary shrink-0"
                                        strokeWidth={1.75}
                                    />
                                    <span className="text-sm font-semibold text-ink">
                                        {option.name}
                                    </span>
                                </div>
                                {selected && (
                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-primary text-primary-fg">
                                        <Check className="h-3 w-3" strokeWidth={2.5} />
                                    </span>
                                )}
                            </div>

                            <p className="text-xs text-ink-muted leading-relaxed">
                                {option.description}
                            </p>

                            <div className="flex items-center gap-1.5 pt-1">
                                {option.swatches.map((hex) => (
                                    <span
                                        key={hex}
                                        className="h-5 w-8 rounded border border-black/10"
                                        style={{ backgroundColor: hex }}
                                        title={hex}
                                    />
                                ))}
                            </div>
                        </button>
                    );
                })}
            </FormSection>

            <FormSection
                title="Modo de iluminación"
                description="Alterne entre tema claro, oscuro o sincronización automática con el sistema operativo."
                columns={1}
            >
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {THEME_OPTIONS.map((option) => {
                        const Icon = option.icon;
                        const selected = appearance.theme === option.value;
                        return (
                            <button
                                key={option.value}
                                type="button"
                                onClick={() => updateAppearance({ theme: option.value })}
                                className={`flex items-start gap-3 rounded-lg border p-3.5 text-left transition-colors ${
                                    selected
                                        ? 'border-primary bg-primary-soft/40 ring-1 ring-primary'
                                        : 'border-border bg-surface hover:border-border-strong'
                                }`}
                            >
                                <Icon
                                    className={`mt-0.5 h-4 w-4 shrink-0 ${
                                        selected ? 'text-primary' : 'text-ink-muted'
                                    }`}
                                    strokeWidth={1.75}
                                />
                                <div>
                                    <p className="text-sm font-semibold text-ink">{option.label}</p>
                                    <p className="text-xs text-ink-muted">{option.description}</p>
                                </div>
                            </button>
                        );
                    })}
                </div>
            </FormSection>

            <FormSection
                title="Densidad y escala tipográfica"
                description="Ajuste el espaciado de controles y el tamaño base de lectura según su pantalla."
                columns={1}
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {DENSITY_OPTIONS.map((option) => {
                            const selected = appearance.density === option.value;
                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    onClick={() => updateAppearance({ density: option.value })}
                                    className={`rounded-lg border p-3.5 text-left transition-colors ${
                                        selected
                                            ? 'border-primary bg-primary-soft/40 ring-1 ring-primary'
                                            : 'border-border bg-surface hover:border-border-strong'
                                    }`}
                                >
                                    <div className="flex items-center justify-between">
                                        <span className="text-sm font-semibold text-ink">
                                            {option.label}
                                        </span>
                                        {selected && (
                                            <Badge variant="primary" size="sm">
                                                Activa
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="mt-1 text-xs text-ink-muted">
                                        {option.description}
                                    </p>
                                </button>
                            );
                        })}
                    </div>

                    <div>
                        <p className="mb-2 text-xs font-medium text-ink-muted">
                            Escala de interfaz
                        </p>
                        <div className="grid grid-cols-3 gap-2.5">
                            {SCALE_OPTIONS.map((option) => {
                                const selected = appearance.scale === option.value;
                                return (
                                    <button
                                        key={option.value}
                                        type="button"
                                        onClick={() => updateAppearance({ scale: option.value })}
                                        className={`flex items-center justify-between rounded-lg border px-3.5 py-2.5 text-left transition-colors ${
                                            selected
                                                ? 'border-primary bg-primary-soft/40 ring-1 ring-primary'
                                                : 'border-border bg-surface hover:border-border-strong'
                                        }`}
                                    >
                                        <span className="text-sm font-medium text-ink">
                                            {option.label}
                                        </span>
                                        <span className="font-mono-num text-xs text-ink-muted">
                                            {option.ratio}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </FormSection>

            {/* Live Editorial Preview Strip */}
            <div className="rounded-lg border border-border bg-surface-subtle p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.07em] text-ink-subtle">
                            Vista previa en vivo
                        </p>
                        <p className="mt-0.5 font-mono-num text-lg font-bold text-ink">
                            C$ 1,812.00{' '}
                            <span className="text-xs font-normal text-ink-muted">
                                · Venta N.° VTA-001-000006
                            </span>
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="success" dot>
                            Stock óptimo
                        </Badge>
                        <Badge variant="warning">Mínimo</Badge>
                        <Badge variant="primary" mono>
                            NIO / USD
                        </Badge>
                        <Button type="button" variant="accent" size="sm">
                            Cobrar POS
                        </Button>
                    </div>
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    leftIcon={<RotateCcw className="h-4 w-4" strokeWidth={1.75} />}
                    onClick={handleRestoreDefaults}
                >
                    Restaurar predeterminados
                </Button>

                <div className="flex items-center gap-3">
                    {hasUnsavedChanges && (
                        <span className="text-xs text-ink-muted">
                            Cambios aplicados localmente — guarde para sincronizar con su cuenta.
                        </span>
                    )}
                    <Button
                        type="button"
                        variant="primary"
                        loading={saving}
                        leftIcon={<Save className="h-4 w-4" strokeWidth={1.75} />}
                        onClick={handleSave}
                    >
                        Guardar preferencias
                    </Button>
                </div>
            </div>
        </div>
    );
}
