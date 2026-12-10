import { useId, type InputHTMLAttributes, type ReactNode, type Ref } from 'react';
import { AlertCircle } from 'lucide-react';
import { cn } from '@/services/cn';

export type InputSize = 'sm' | 'md' | 'lg';

export interface InputProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'size' | 'prefix'> {
    label?: string;
    hint?: string;
    error?: string | null;
    mono?: boolean;
    size?: InputSize;
    prefix?: ReactNode;
    suffix?: ReactNode;
    leftIcon?: ReactNode;
    rightIcon?: ReactNode;
    wrapperClassName?: string;
    ref?: Ref<HTMLInputElement>;
}

const sizeClasses: Record<InputSize, string> = {
    sm: 'h-[var(--control-h-sm)] min-h-8 text-xs',
    md: 'h-[var(--control-h-md)] min-h-10 text-sm',
    lg: 'h-[var(--control-h-lg)] min-h-12 text-base',
};

export function Input({
    id,
    label,
    hint,
    error,
    mono = false,
    size = 'md',
    prefix,
    suffix,
    leftIcon,
    rightIcon,
    wrapperClassName,
    className,
    required,
    disabled,
    ref,
    ...props
}: InputProps) {
    const generatedId = useId();
    const inputId = id ?? generatedId;
    const errorId = `${inputId}-error`;
    const hintId = `${inputId}-hint`;

    return (
        <div className={cn('w-full space-y-1.5', wrapperClassName)}>
            {label && (
                <label
                    htmlFor={inputId}
                    className="block text-xs font-medium tracking-wide text-ink-muted"
                >
                    {label}
                    {required && <span className="ml-0.5 text-danger" aria-hidden="true">*</span>}
                </label>
            )}

            <div
                className={cn(
                    'flex items-center rounded-lg border bg-surface transition-colors duration-150',
                    'focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20',
                    error ? 'border-danger focus-within:border-danger focus-within:ring-danger/20' : 'border-border',
                    disabled && 'bg-surface-subtle opacity-65 cursor-not-allowed',
                    sizeClasses[size],
                )}
            >
                {leftIcon && (
                    <span className="flex shrink-0 items-center pl-3 text-ink-muted" aria-hidden="true">
                        {leftIcon}
                    </span>
                )}
                {prefix && (
                    <span className="flex shrink-0 items-center border-r border-border px-2.5 h-full text-xs font-medium text-ink-muted font-mono-num bg-surface-subtle rounded-l-[7px]">
                        {prefix}
                    </span>
                )}
                <input
                    ref={ref}
                    id={inputId}
                    required={required}
                    disabled={disabled}
                    aria-invalid={Boolean(error) || undefined}
                    aria-describedby={error ? errorId : hint ? hintId : undefined}
                    className={cn(
                        'w-full h-full bg-transparent px-3 text-ink placeholder:text-ink-subtle focus:outline-none disabled:cursor-not-allowed',
                        mono && 'font-mono-num',
                        leftIcon && 'pl-2',
                        rightIcon && 'pr-2',
                        className,
                    )}
                    {...props}
                />
                {suffix && (
                    <span className="flex shrink-0 items-center border-l border-border px-2.5 h-full text-xs font-medium text-ink-muted font-mono-num bg-surface-subtle rounded-r-[7px]">
                        {suffix}
                    </span>
                )}
                {rightIcon && (
                    <span className="flex shrink-0 items-center pr-3 text-ink-muted">
                        {rightIcon}
                    </span>
                )}
            </div>

            {error ? (
                <p id={errorId} role="alert" className="flex items-center gap-1.5 text-xs text-danger">
                    <AlertCircle className="h-3.5 w-3.5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                    <span>{error}</span>
                </p>
            ) : hint ? (
                <p id={hintId} className="text-xs text-ink-muted">
                    {hint}
                </p>
            ) : null}
        </div>
    );
}
