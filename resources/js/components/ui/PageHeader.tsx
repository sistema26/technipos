import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { cn } from '@/services/cn';

export interface BreadcrumbItem {
    label: string;
    href?: string;
}

export interface PageHeaderProps {
    title: string;
    subtitle?: string;
    breadcrumbs?: BreadcrumbItem[];
    meta?: ReactNode;
    actions?: ReactNode;
    className?: string;
}

export function PageHeader({
    title,
    subtitle,
    breadcrumbs,
    meta,
    actions,
    className,
}: PageHeaderProps) {
    return (
        <header
            className={cn(
                'flex flex-col gap-3 border-b border-border pb-4 sm:flex-row sm:items-end sm:justify-between',
                className,
            )}
        >
            <div className="min-w-0 space-y-1">
                {breadcrumbs && breadcrumbs.length > 0 && (
                    <nav aria-label="Ruta de navegación" className="flex flex-wrap items-center gap-1 text-xs text-ink-muted">
                        {breadcrumbs.map((crumb, idx) => (
                            <span key={`${crumb.label}-${idx}`} className="inline-flex items-center gap-1">
                                {idx > 0 && (
                                    <ChevronRight className="h-3.5 w-3.5 text-ink-subtle" strokeWidth={1.75} aria-hidden="true" />
                                )}
                                {crumb.href ? (
                                    <Link
                                        href={crumb.href}
                                        className="transition-colors hover:text-primary"
                                    >
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span className="font-medium text-ink">{crumb.label}</span>
                                )}
                            </span>
                        ))}
                    </nav>
                )}

                <div className="flex flex-wrap items-center gap-2.5">
                    <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                        {title}
                    </h1>
                    {meta}
                </div>

                {subtitle && (
                    <p className="text-sm text-ink-muted leading-relaxed">{subtitle}</p>
                )}
            </div>

            {actions && (
                <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>
            )}
        </header>
    );
}
