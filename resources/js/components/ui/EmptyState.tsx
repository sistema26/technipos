import type { ReactNode } from 'react';
import { Inbox } from 'lucide-react';
import { cn } from '@/services/cn';

export interface EmptyStateProps {
    icon?: ReactNode;
    title: string;
    description?: string;
    action?: ReactNode;
    compact?: boolean;
    className?: string;
}

export function EmptyState({
    icon,
    title,
    description,
    action,
    compact = false,
    className,
}: EmptyStateProps) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center text-center',
                compact ? 'px-4 py-8' : 'px-6 py-14',
                className,
            )}
        >
            <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-lg border border-border bg-surface-subtle text-ink-muted">
                {icon ?? <Inbox className="h-5 w-5" strokeWidth={1.5} aria-hidden="true" />}
            </div>
            <h3 className="font-display text-base font-semibold text-ink">{title}</h3>
            {description && (
                <p className="mt-1 max-w-sm text-sm text-ink-muted leading-relaxed">
                    {description}
                </p>
            )}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
