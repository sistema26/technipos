import type { ReactNode } from 'react';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    Info,
    X,
} from 'lucide-react';
import { cn } from '@/services/cn';

export type AlertVariant = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface AlertProps {
    variant?: AlertVariant;
    title?: string;
    children?: ReactNode;
    action?: ReactNode;
    onDismiss?: () => void;
    className?: string;
}

const variantClasses: Record<AlertVariant, string> = {
    success: 'bg-success-soft border-success-border text-ink',
    warning: 'bg-warning-soft border-warning-border text-ink',
    danger: 'bg-danger-soft border-danger-border text-ink',
    info: 'bg-info-soft border-info-border text-ink',
    neutral: 'bg-surface-subtle border-border text-ink',
};

const iconColorClasses: Record<AlertVariant, string> = {
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-danger',
    info: 'text-info',
    neutral: 'text-ink-muted',
};

const iconByVariant = {
    success: CheckCircle2,
    warning: AlertTriangle,
    danger: AlertCircle,
    info: Info,
    neutral: Info,
};

export function Alert({
    variant = 'info',
    title,
    children,
    action,
    onDismiss,
    className,
}: AlertProps) {
    const Icon = iconByVariant[variant];

    return (
        <div
            role={variant === 'danger' || variant === 'warning' ? 'alert' : 'status'}
            className={cn(
                'flex items-start gap-3 rounded-lg border px-4 py-3 text-sm',
                variantClasses[variant],
                className,
            )}
        >
            <Icon
                className={cn('mt-0.5 h-4 w-4 shrink-0', iconColorClasses[variant])}
                strokeWidth={1.75}
                aria-hidden="true"
            />
            <div className="min-w-0 flex-1 space-y-0.5">
                {title && <p className="font-semibold leading-snug text-ink">{title}</p>}
                {children && <div className="text-ink-muted leading-relaxed">{children}</div>}
            </div>
            {action && <div className="shrink-0">{action}</div>}
            {onDismiss && (
                <button
                    type="button"
                    onClick={onDismiss}
                    aria-label="Cerrar alerta"
                    className="shrink-0 rounded-md p-1 text-ink-muted transition-colors hover:bg-black/5 hover:text-ink dark:hover:bg-white/10"
                >
                    <X className="h-4 w-4" strokeWidth={1.75} />
                </button>
            )}
        </div>
    );
}
