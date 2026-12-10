import { useId, type ReactNode, type Ref, type SelectHTMLAttributes } from 'react';
import { AlertCircle, ChevronDown } from 'lucide-react';
import { cn } from '@/services/cn';

export type SelectSize = 'sm' | 'md' | 'lg';

export interface SelectOption {
    value: string | number;
    label: string;
    disabled?: boolean;
}

export interface SelectProps extends Omit<SelectHTMLAttributes<HTMLSelectElement>, 'size'> {
    label?: string;
    hint?: string;
    error?: string | null;
    mono?: boolean;
    size?: SelectSize;
    options?: SelectOption[];
    placeholder?: string;
    wrapperClassName?: string;
    children?: ReactNode;
    ref?: Ref<HTMLSelectElement>;
}

const sizeClasses: Record<SelectSize, string> = {
    sm: 'h-[var(--control-h-sm)] min-h-8 text-xs',
    md: 'h-[var(--control-h-md)] min-h-10 text-sm',
    lg: 'h-[var(--control-h-lg)] min-h-12 text-base',
};

export function Select({
    id,
    label,
    hint,
    error,
    mono = false,
    size = 'md',
    options,
    placeholder,
    wrapperClassName,
    className,
    required,
    disabled,
    children,
    ref,
    ...props
}: SelectProps) {
    const generatedId = useId();
    const selectId = id ?? generatedId;
    const errorId = `${selectId}-error`;
    const hintId = `${selectId}-hint`;

    return (
        <div className={cn('w-full space-y-1.5', wrapperClassName)}>
            {label && (
                <label
                    htmlFor={selectId}
                    className="block text-xs font-medium tracking-wide text-ink-muted"
                >
                    {label}
                    {required && <span className="ml-0.5 text-danger" aria-hidden="true">*</span>}
                </label>
            )}

            <div className="relative">
                <select
                    ref={ref}
                    id={selectId}
                    required={required}
                    disabled={disabled}
                    aria-invalid={Boolean(error) || undefined}
                    aria-describedby={error ? errorId : hint ? hintId : undefined}
                    className={cn(
                        'w-full appearance-none rounded-lg border bg-surface pl-3 pr-9 text-ink transition-colors duration-150',
                        'focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20',
                        error ? 'border-danger focus:border-danger focus:ring-danger/20' : 'border-border',
                        disabled && 'bg-surface-subtle opacity-65 cursor-not-allowed',
                        mono && 'font-mono-num',
                        sizeClasses[size],
                        className,
                    )}
                    {...props}
                >
                    {placeholder && (
                        <option value="" disabled={required}>
                            {placeholder}
                        </option>
                    )}
                    {options
                        ? options.map((opt) => (
                              <option key={String(opt.value)} value={opt.value} disabled={opt.disabled}>
                                  {opt.label}
                              </option>
                          ))
                        : children}
                </select>
                <ChevronDown
                    className="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted"
                    strokeWidth={1.75}
                    aria-hidden="true"
                />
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
