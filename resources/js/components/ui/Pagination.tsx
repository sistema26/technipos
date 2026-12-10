import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { Paginated } from '@/types';
import { cn } from '@/services/cn';

export interface PaginationProps<T = unknown> {
    paginated: Pick<
        Paginated<T>,
        'current_page' | 'last_page' | 'total' | 'from' | 'to' | 'prev_page_url' | 'next_page_url' | 'links'
    >;
    onPageChange?: (page: number) => void;
    preserveScroll?: boolean;
    preserveState?: boolean;
    className?: string;
}

function buildPageList(current: number, last: number): Array<number | 'ellipsis'> {
    if (last <= 7) {
        return Array.from({ length: last }, (_, idx) => idx + 1);
    }

    const pages: Array<number | 'ellipsis'> = [1];
    const start = Math.max(2, current - 1);
    const end = Math.min(last - 1, current + 1);

    if (start > 2) {
        pages.push('ellipsis');
    }
    for (let p = start; p <= end; p++) {
        pages.push(p);
    }
    if (end < last - 1) {
        pages.push('ellipsis');
    }
    pages.push(last);
    return pages;
}

export function Pagination<T = unknown>({
    paginated,
    onPageChange,
    preserveScroll = true,
    preserveState = true,
    className,
}: PaginationProps<T>) {
    const { current_page, last_page, total, from, to, prev_page_url, next_page_url, links } =
        paginated;

    if (total === 0) {
        return null;
    }

    const pages = buildPageList(current_page, last_page);

    const findUrlForPage = (page: number): string | null => {
        const match = links?.find((link) => link.label.trim() === String(page));
        return match?.url ?? null;
    };

    const buttonBase =
        'inline-flex h-8 min-w-8 items-center justify-center rounded-md border px-2 text-xs font-mono-num transition-colors';

    return (
        <nav
            aria-label="Paginación"
            className={cn(
                'flex flex-col items-center justify-between gap-3 border-t border-border pt-3 sm:flex-row',
                className,
            )}
        >
            <p className="text-xs text-ink-muted">
                Mostrando{' '}
                <span className="font-mono-num font-medium text-ink">{from ?? 0}</span>–
                <span className="font-mono-num font-medium text-ink">{to ?? 0}</span> de{' '}
                <span className="font-mono-num font-medium text-ink">{total}</span> registros
            </p>

            {last_page > 1 && (
                <div className="flex items-center gap-1">
                    {/* Previous */}
                    {onPageChange ? (
                        <button
                            type="button"
                            disabled={current_page <= 1}
                            onClick={() => onPageChange(current_page - 1)}
                            aria-label="Página anterior"
                            className={cn(
                                buttonBase,
                                'border-border bg-surface text-ink hover:bg-surface-subtle disabled:opacity-40 disabled:cursor-not-allowed',
                            )}
                        >
                            <ChevronLeft className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </button>
                    ) : prev_page_url ? (
                        <Link
                            href={prev_page_url}
                            prefetch="hover"
                            cacheFor="30s"
                            preserveScroll={preserveScroll}
                            preserveState={preserveState}
                            aria-label="Página anterior"
                            className={cn(
                                buttonBase,
                                'border-border bg-surface text-ink hover:bg-surface-subtle',
                            )}
                        >
                            <ChevronLeft className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </Link>
                    ) : (
                        <span
                            aria-disabled="true"
                            className={cn(
                                buttonBase,
                                'border-border bg-surface-subtle text-ink-subtle opacity-50',
                            )}
                        >
                            <ChevronLeft className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </span>
                    )}

                    {/* Page Numbers */}
                    {pages.map((entry, idx) => {
                        if (entry === 'ellipsis') {
                            return (
                                <span
                                    key={`ellipsis-${idx}`}
                                    className="px-1.5 text-xs text-ink-subtle font-mono-num"
                                >
                                    …
                                </span>
                            );
                        }

                        const isCurrent = entry === current_page;
                        const pageUrl = findUrlForPage(entry);

                        if (onPageChange) {
                            return (
                                <button
                                    key={entry}
                                    type="button"
                                    aria-current={isCurrent ? 'page' : undefined}
                                    onClick={() => !isCurrent && onPageChange(entry)}
                                    className={cn(
                                        buttonBase,
                                        isCurrent
                                            ? 'border-primary bg-primary text-primary-fg font-semibold'
                                            : 'border-border bg-surface text-ink hover:bg-surface-subtle',
                                    )}
                                >
                                    {entry}
                                </button>
                            );
                        }

                        if (pageUrl && !isCurrent) {
                            return (
                                <Link
                                    key={entry}
                                    href={pageUrl}
                                    prefetch="hover"
                                    cacheFor="30s"
                                    preserveScroll={preserveScroll}
                                    preserveState={preserveState}
                                    className={cn(
                                        buttonBase,
                                        'border-border bg-surface text-ink hover:bg-surface-subtle',
                                    )}
                                >
                                    {entry}
                                </Link>
                            );
                        }

                        return (
                            <span
                                key={entry}
                                aria-current={isCurrent ? 'page' : undefined}
                                className={cn(
                                    buttonBase,
                                    isCurrent
                                        ? 'border-primary bg-primary text-primary-fg font-semibold'
                                        : 'border-border bg-surface-subtle text-ink-muted',
                                )}
                            >
                                {entry}
                            </span>
                        );
                    })}

                    {/* Next */}
                    {onPageChange ? (
                        <button
                            type="button"
                            disabled={current_page >= last_page}
                            onClick={() => onPageChange(current_page + 1)}
                            aria-label="Página siguiente"
                            className={cn(
                                buttonBase,
                                'border-border bg-surface text-ink hover:bg-surface-subtle disabled:opacity-40 disabled:cursor-not-allowed',
                            )}
                        >
                            <ChevronRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </button>
                    ) : next_page_url ? (
                        <Link
                            href={next_page_url}
                            prefetch="hover"
                            cacheFor="30s"
                            preserveScroll={preserveScroll}
                            preserveState={preserveState}
                            aria-label="Página siguiente"
                            className={cn(
                                buttonBase,
                                'border-border bg-surface text-ink hover:bg-surface-subtle',
                            )}
                        >
                            <ChevronRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </Link>
                    ) : (
                        <span
                            aria-disabled="true"
                            className={cn(
                                buttonBase,
                                'border-border bg-surface-subtle text-ink-subtle opacity-50',
                            )}
                        >
                            <ChevronRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </span>
                    )}
                </div>
            )}
        </nav>
    );
}
