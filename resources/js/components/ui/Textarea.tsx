import { useId, type Ref, type TextareaHTMLAttributes } from 'react';
import { AlertCircle } from 'lucide-react';
import { cn } from '@/services/cn';

export interface TextareaProps extends TextareaHTMLAttributes<HTMLTextAreaElement> {
    label?: string;
    hint?: string;
    error?: string | null;
    mono?: boolean;
    wrapperClassName?: string;
    ref?: Ref<HTMLTextAreaElement>;
}

export function Textarea({
    id,
    label,
    hint,
    error,
    mono = false,
    wrapperClassName,
    className,
    required,
    disabled,
    rows = 3,
    ref,
    ...props
}: TextareaProps) {
    const generatedId = useId();
    const textareaId = id ?? generatedId;
    const errorId = `${textareaId}-error`;
    const hintId = `${textareaId}-hint`;

    return (
        <div className={cn('w-full space-y-1.5', wrapperClassName)}>
            {label && (
                <label
                    htmlFor={textareaId}
                    className="block text-xs font-medium tracking-wide text-ink-muted"
                >
                    {label}
                    {required && <span className="ml-0.5 text-danger" aria-hidden="true">*</span>}
                </label>
            )}

            <textarea
                ref={ref}
                id={textareaId}
                rows={rows}
                required={required}
                disabled={disabled}
                aria-invalid={Boolean(error) || undefined}
                aria-describedby={error ? errorId : hint ? hintId : undefined}
                className={cn(
                    'w-full rounded-lg border bg-surface px-3 py-2 text-sm text-ink placeholder:text-ink-subtle transition-colors duration-150',
                    'focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20',
                    error ? 'border-danger focus:border-danger focus:ring-danger/20' : 'border-border',
                    disabled && 'bg-surface-subtle opacity-65 cursor-not-allowed',
                    mono && 'font-mono-num',
                    className,
                )}
                {...props}
            />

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
