import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/services/cn';

export type BadgeVariant =
    | 'success'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral'
    | 'primary'
    | 'accent';

export type BadgeSize = 'sm' | 'md';

export interface BadgeProps extends HTMLAttributes<HTMLSpanElement> {
    variant?: BadgeVariant;
    size?: BadgeSize;
    dot?: boolean;
    mono?: boolean;
    children: ReactNode;
}

const variantClasses: Record<BadgeVariant, string> = {
    success: 'bg-success-soft text-success border-success-border',
    warning: 'bg-warning-soft text-warning border-warning-border',
    danger: 'bg-danger-soft text-danger border-danger-border',
    info: 'bg-info-soft text-info border-info-border',
    neutral: 'bg-surface-subtle text-ink-muted border-border',
    primary: 'bg-primary-soft text-primary border-transparent dark:text-ink',
    accent: 'bg-accent-soft text-accent border-transparent',
};

const dotClasses: Record<BadgeVariant, string> = {
    success: 'bg-success',
    warning: 'bg-warning',
    danger: 'bg-danger',
    info: 'bg-info',
    neutral: 'bg-ink-muted',
    primary: 'bg-primary',
    accent: 'bg-accent',
};

const sizeClasses: Record<BadgeSize, string> = {
    sm: 'px-1.5 py-0.5 text-[11px]',
    md: 'px-2 py-0.5 text-xs',
};

export function Badge({
    variant = 'neutral',
    size = 'md',
    dot = false,
    mono = false,
    className,
    children,
    ...props
}: BadgeProps) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-md border font-medium leading-tight whitespace-nowrap',
                variantClasses[variant],
                sizeClasses[size],
                mono && 'font-mono-num',
                className,
            )}
            {...props}
        >
            {dot && (
                <span
                    className={cn('h-1.5 w-1.5 shrink-0 rounded-full', dotClasses[variant])}
                    aria-hidden="true"
                />
            )}
            {children}
        </span>
    );
}
