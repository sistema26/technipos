import type { ReactNode } from 'react';
import { cn } from '@/services/cn';

export interface FormSectionProps {
    title: string;
    description?: string;
    /** 1 column on mobile; 1 or 2 columns on tablet/desktop. Default: 2. */
    columns?: 1 | 2;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}

/**
 * Clean editorial sectioned form layout separated by crisp 1px horizontal rules
 * rather than repetitive nested cards.
 */
export function FormSection({
    title,
    description,
    columns = 2,
    actions,
    children,
    className,
}: FormSectionProps) {
    return (
        <section
            className={cn(
                'grid grid-cols-1 gap-x-8 gap-y-5 border-b border-border py-6 first:pt-0 last:border-b-0 lg:grid-cols-12',
                className,
            )}
        >
            <div className="space-y-1 lg:col-span-4">
                <h2 className="font-display text-base font-semibold text-ink">{title}</h2>
                {description && (
                    <p className="text-xs leading-relaxed text-ink-muted">{description}</p>
                )}
                {actions && <div className="pt-2">{actions}</div>}
            </div>

            <div
                className={cn(
                    'grid grid-cols-1 gap-4 lg:col-span-8',
                    columns === 2 && 'md:grid-cols-2',
                )}
            >
                {children}
            </div>
        </section>
    );
}
