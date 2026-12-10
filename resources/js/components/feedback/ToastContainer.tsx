import { useCallback, useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from 'lucide-react';
import type { SharedPageProps } from '@/types';
import { cn } from '@/services/cn';

export type ToastType = 'success' | 'error' | 'warning' | 'info';

export interface ToastItem {
    id: string;
    type: ToastType;
    message: string;
    title?: string;
    durationMs?: number;
}

type ToastListener = (toast: Omit<ToastItem, 'id'>) => void;

const listeners = new Set<ToastListener>();

function emitToast(toast: Omit<ToastItem, 'id'>): void {
    listeners.forEach((listener) => listener(toast));
}

/**
 * Imperative toast helper usable from API/POS actions without extra React context providers.
 */
export const notify = {
    success: (message: string, title?: string) =>
        emitToast({ type: 'success', message, title }),
    error: (message: string, title?: string) =>
        emitToast({ type: 'error', message, title, durationMs: 6000 }),
    warning: (message: string, title?: string) =>
        emitToast({ type: 'warning', message, title, durationMs: 5500 }),
    info: (message: string, title?: string) =>
        emitToast({ type: 'info', message, title }),
};

const toneStyles: Record<ToastType, { border: string; iconColor: string; bar: string }> = {
    success: {
        border: 'border-success-border',
        iconColor: 'text-success',
        bar: 'bg-success',
    },
    error: {
        border: 'border-danger-border',
        iconColor: 'text-danger',
        bar: 'bg-danger',
    },
    warning: {
        border: 'border-warning-border',
        iconColor: 'text-warning',
        bar: 'bg-warning',
    },
    info: {
        border: 'border-info-border',
        iconColor: 'text-info',
        bar: 'bg-info',
    },
};

const iconMap = {
    success: CheckCircle2,
    error: AlertCircle,
    warning: AlertTriangle,
    info: Info,
};

export interface ToastContainerProps {
    defaultDurationMs?: number;
}

export function ToastContainer({ defaultDurationMs = 4500 }: ToastContainerProps) {
    const page = usePage<SharedPageProps>();
    const flash = page.props?.flash;
    const [toasts, setToasts] = useState<ToastItem[]>([]);
    const lastFlashKeyRef = useRef<string>('');

    const dismiss = useCallback((id: string) => {
        setToasts((prev) => prev.filter((item) => item.id !== id));
    }, []);

    const pushToast = useCallback(
        (toast: Omit<ToastItem, 'id'>) => {
            const id = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
            const duration = toast.durationMs ?? defaultDurationMs;

            setToasts((prev) => [...prev.slice(-3), { ...toast, id }]);

            if (duration > 0) {
                window.setTimeout(() => {
                    dismiss(id);
                }, duration);
            }
        },
        [defaultDurationMs, dismiss],
    );

    // Subscribe to imperative notify.* calls
    useEffect(() => {
        listeners.add(pushToast);
        return () => {
            listeners.delete(pushToast);
        };
    }, [pushToast]);

    // Watch Inertia flash messages
    useEffect(() => {
        if (!flash) {
            return;
        }
        const entries: Array<[ToastType, string | null | undefined]> = [
            ['success', flash.success],
            ['error', flash.error],
            ['warning', flash.warning],
            ['info', flash.info],
        ];

        const active = entries.filter(([, msg]) => typeof msg === 'string' && msg.trim() !== '');
        if (active.length === 0) {
            lastFlashKeyRef.current = '';
            return;
        }

        const signature = `${page.url}|${active.map(([t, m]) => `${t}:${m}`).join('|')}`;
        if (signature === lastFlashKeyRef.current) {
            return;
        }
        lastFlashKeyRef.current = signature;

        for (const [type, message] of active) {
            if (message) {
                pushToast({
                    type,
                    message,
                    durationMs: type === 'error' ? 6000 : defaultDurationMs,
                });
            }
        }
    }, [flash?.success, flash?.error, flash?.warning, flash?.info, page.url, pushToast, defaultDurationMs]);

    if (toasts.length === 0) {
        return null;
    }

    return (
        <div
            data-toast-container="true"
            aria-live="polite"
            className="pointer-events-none fixed inset-x-3 top-3 z-[60] flex flex-col items-center gap-2 sm:inset-x-auto sm:right-4 sm:top-4 sm:w-96 sm:items-end"
        >
            {toasts.map((toast) => {
                const Icon = iconMap[toast.type];
                const style = toneStyles[toast.type];

                return (
                    <div
                        key={toast.id}
                        role={toast.type === 'error' || toast.type === 'warning' ? 'alert' : 'status'}
                        className={cn(
                            'pointer-events-auto relative flex w-full items-start gap-3 overflow-hidden rounded-lg border bg-surface px-4 py-3 text-sm shadow-sm',
                            style.border,
                        )}
                    >
                        <span
                            className={cn('absolute inset-y-0 left-0 w-1', style.bar)}
                            aria-hidden="true"
                        />
                        <Icon
                            className={cn('mt-0.5 h-4 w-4 shrink-0', style.iconColor)}
                            strokeWidth={1.75}
                            aria-hidden="true"
                        />
                        <div className="min-w-0 flex-1 space-y-0.5">
                            {toast.title && (
                                <p className="font-semibold leading-snug text-ink">{toast.title}</p>
                            )}
                            <p className="text-ink leading-snug">{toast.message}</p>
                        </div>
                        <button
                            type="button"
                            onClick={() => dismiss(toast.id)}
                            aria-label="Descartar notificación"
                            className="shrink-0 rounded-md p-1 text-ink-muted transition-colors hover:bg-surface-hover hover:text-ink"
                        >
                            <X className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}
