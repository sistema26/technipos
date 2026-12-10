import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { cn } from '@/services/cn';

export type StatTone = 'default' | 'primary' | 'accent' | 'success' | 'warning' | 'danger';

export interface StatStripItem {
    id: string;
    label: string;
    value: ReactNode;
    subvalue?: ReactNode;
    delta?: string;
    deltaTone?: 'positive' | 'negative' | 'neutral';
    icon?: ReactNode;
    mono?: boolean;
    tone?: StatTone;
    href?: string;
}

export interface StatStripProps {
    items: StatStripItem[];
    columns?: 2 | 3 | 4 | 5;
    className?: string;
}

const gridCols: Record<2 | 3 | 4 | 5, string> = {
    2: 'grid-cols-1 sm:grid-cols-2',
    3: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
    4: 'grid-cols-2 lg:grid-cols-4',
    5: 'grid-cols-2 md:grid-cols-3 xl:grid-cols-5',
};

const valueToneClasses: Record<StatTone, string> = {
    default: 'text-ink',
    primary: 'text-primary',
    accent: 'text-accent',
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-danger',
};

const deltaToneClasses = {
    positive: 'text-success',
    negative: 'text-danger',
    neutral: 'text-ink-muted',
};

/**
 * Editorial KPI strip separated by crisp 1px hairlines instead of heavy floating cards.
 */
export function StatStrip({ items, columns, className }: StatStripProps) {
    const resolvedCols =
        columns ?? (items.length <= 2 ? 2 : items.length === 3 ? 3 : items.length >= 5 ? 5 : 4);

    return (
        <section
            aria-label="Indicadores clave"
            className={cn(
                'overflow-hidden border-y border-border bg-surface',
                className,
            )}
        >
            <div
                className={cn(
                    'grid divide-y divide-border sm:divide-y-0 sm:divide-x',
                    gridCols[resolvedCols],
                )}
            >
                {items.map((item) => {
                    const content = (
                        <div className="flex h-full flex-col justify-between gap-2 px-4 py-3.5 sm:px-5 sm:py-4">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-[11px] font-medium uppercase tracking-[0.06em] text-ink-muted">
                                    {item.label}
                                </span>
                                {item.icon && (
                                    <span className="text-ink-subtle" aria-hidden="true">
                                        {item.icon}
                                    </span>
                                )}
                            </div>

                            <div className="flex items-baseline justify-between gap-2">
                                <span
                                    className={cn(
                                        'text-xl font-semibold tracking-tight sm:text-2xl',
                                        item.mono !== false ? 'font-mono-num' : 'font-display',
                                        valueToneClasses[item.tone ?? 'default'],
                                    )}
                                >
                                    {item.value}
                                </span>
                                {item.delta && (
                                    <span
                                        className={cn(
                                            'font-mono-num text-xs font-medium',
                                            deltaToneClasses[item.deltaTone ?? 'neutral'],
                                        )}
                                    >
                                        {item.delta}
                                    </span>
                                )}
                            </div>

                            {item.subvalue && (
                                <p className="text-xs text-ink-muted truncate">{item.subvalue}</p>
                            )}
                        </div>
                    );

                    if (item.href) {
                        return (
                            <Link
                                key={item.id}
                                href={item.href}
                                className="block transition-colors hover:bg-surface-subtle"
                            >
                                {content}
                            </Link>
                        );
                    }

                    return <div key={item.id}>{content}</div>;
                })}
            </div>
        </section>
    );
}
