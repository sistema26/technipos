import type { ButtonHTMLAttributes, ReactNode, Ref } from 'react';
import { Loader2 } from 'lucide-react';
import { cn } from '@/services/cn';

export type ButtonVariant = 'primary' | 'accent' | 'secondary' | 'outline' | 'ghost' | 'danger';
export type ButtonSize = 'sm' | 'md' | 'lg';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    loading?: boolean;
    leftIcon?: ReactNode;
    rightIcon?: ReactNode;
    fullWidth?: boolean;
    ref?: Ref<HTMLButtonElement>;
}

const variantClasses: Record<ButtonVariant, string> = {
    primary:
        'bg-primary text-primary-fg border border-transparent hover:bg-primary-hover active:opacity-95',
    accent:
        'bg-accent text-accent-fg border border-transparent hover:bg-accent-hover active:opacity-95',
    secondary:
        'bg-primary-soft text-primary border border-transparent hover:brightness-95 dark:text-ink dark:hover:brightness-110',
    outline:
        'bg-surface text-ink border border-border hover:bg-surface-subtle hover:border-border-strong',
    ghost:
        'bg-transparent text-ink border border-transparent hover:bg-surface-hover',
    danger:
        'bg-danger text-white border border-transparent hover:brightness-90 active:opacity-95',
};

const sizeClasses: Record<ButtonSize, string> = {
    sm: 'h-[var(--control-h-sm)] min-h-8 px-3 text-xs gap-1.5',
    md: 'h-[var(--control-h-md)] min-h-10 px-4 text-sm gap-2',
    lg: 'h-[var(--control-h-lg)] min-h-12 px-5 text-sm font-semibold gap-2',
};

export function Button({
    variant = 'primary',
    size = 'md',
    loading = false,
    leftIcon,
    rightIcon,
    fullWidth = false,
    disabled,
    type = 'button',
    className,
    children,
    ref,
    ...props
}: ButtonProps) {
    const isDisabled = Boolean(disabled || loading);

    return (
        <button
            ref={ref}
            type={type}
            disabled={isDisabled}
            aria-busy={loading || undefined}
            className={cn(
                'inline-flex items-center justify-center rounded-lg font-medium transition-colors duration-150 select-none',
                'disabled:opacity-50 disabled:cursor-not-allowed',
                variantClasses[variant],
                sizeClasses[size],
                fullWidth && 'w-full',
                className,
            )}
            {...props}
        >
            {loading ? (
                <Loader2 className="h-4 w-4 shrink-0 animate-spin" strokeWidth={1.75} aria-hidden="true" />
            ) : (
                leftIcon && <span className="inline-flex shrink-0 items-center">{leftIcon}</span>
            )}
            {children && <span className="truncate">{children}</span>}
            {!loading && rightIcon && (
                <span className="inline-flex shrink-0 items-center">{rightIcon}</span>
            )}
        </button>
    );
}
