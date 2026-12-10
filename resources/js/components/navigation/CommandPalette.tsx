import { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { router } from '@inertiajs/react';
import { ArrowRight, Search, X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/services/cn';

export interface CommandItem {
    id: string;
    label: string;
    description?: string;
    href: string;
    icon: LucideIcon;
    keywords?: string[];
}

export interface CommandPaletteProps {
    open: boolean;
    onClose: () => void;
    items: CommandItem[];
    canSearchProducts?: boolean;
    canSearchSales?: boolean;
}

export function CommandPalette({
    open,
    onClose,
    items,
    canSearchProducts = true,
    canSearchSales = true,
}: CommandPaletteProps) {
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (open) {
            setQuery('');
            setActiveIndex(0);
            window.setTimeout(() => inputRef.current?.focus(), 20);
        }
    }, [open]);

    const filtered = useMemo(() => {
        const trimmed = query.trim().toLowerCase();
        if (!trimmed) {
            return items;
        }
        return items.filter((item) => {
            const haystack = [
                item.label,
                item.description ?? '',
                ...(item.keywords ?? []),
            ]
                .join(' ')
                .toLowerCase();
            return haystack.includes(trimmed);
        });
    }, [items, query]);

    const quickSearches = useMemo(() => {
        const trimmed = query.trim();
        if (!trimmed) {
            return [];
        }
        const actions: Array<{ id: string; label: string; href: string }> = [];
        if (canSearchProducts) {
            actions.push({
                id: 'search-products',
                label: `Buscar "${trimmed}" en Productos`,
                href: `/products?search=${encodeURIComponent(trimmed)}`,
            });
        }
        if (canSearchSales) {
            actions.push({
                id: 'search-sales',
                label: `Buscar "${trimmed}" en Historial de Ventas`,
                href: `/sales?search=${encodeURIComponent(trimmed)}`,
            });
        }
        return actions;
    }, [query, canSearchProducts, canSearchSales]);

    const totalCount = filtered.length + quickSearches.length;

    useEffect(() => {
        setActiveIndex(0);
    }, [query]);

    const navigateTo = (href: string) => {
        onClose();
        router.visit(href);
    };

    const handleKeyDown = (event: React.KeyboardEvent) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();
            return;
        }
        if (totalCount === 0) {
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((prev) => (prev + 1) % totalCount);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((prev) => (prev - 1 + totalCount) % totalCount);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (activeIndex < filtered.length) {
                const chosen = filtered[activeIndex];
                if (chosen) {
                    navigateTo(chosen.href);
                }
            } else {
                const chosenSearch = quickSearches[activeIndex - filtered.length];
                if (chosenSearch) {
                    navigateTo(chosenSearch.href);
                }
            }
        }
    };

    if (!open || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            className="fixed inset-0 z-50 flex items-start justify-center px-3 pt-16 sm:pt-24"
            role="dialog"
            aria-modal="true"
            aria-label="Búsqueda rápida"
        >
            <div
                className="fixed inset-0 bg-black/45 backdrop-blur-[1px]"
                onClick={onClose}
                aria-hidden="true"
            />

            <div
                onKeyDown={handleKeyDown}
                className="relative z-10 w-full max-w-lg overflow-hidden rounded-lg border border-border bg-surface"
            >
                <div className="flex items-center gap-2.5 border-b border-border px-4 py-3">
                    <Search className="h-4 w-4 shrink-0 text-ink-muted" strokeWidth={1.75} aria-hidden="true" />
                    <input
                        ref={inputRef}
                        type="text"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Ir a un módulo o buscar producto / folio..."
                        className="w-full bg-transparent text-sm text-ink placeholder:text-ink-subtle focus:outline-none"
                    />
                    {query && (
                        <button
                            type="button"
                            onClick={() => setQuery('')}
                            aria-label="Limpiar búsqueda"
                            className="rounded p-1 text-ink-muted hover:bg-surface-hover hover:text-ink"
                        >
                            <X className="h-3.5 w-3.5" strokeWidth={1.75} />
                        </button>
                    )}
                    <kbd className="hidden sm:inline-flex items-center rounded border border-border bg-surface-subtle px-1.5 py-0.5 font-mono-num text-[11px] text-ink-muted">
                        ESC
                    </kbd>
                </div>

                <div className="max-h-80 overflow-y-auto py-1.5">
                    {filtered.length > 0 && (
                        <div>
                            <p className="px-4 py-1 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-subtle">
                                Módulos
                            </p>
                            {filtered.map((item, idx) => {
                                const Icon = item.icon;
                                const isActive = idx === activeIndex;
                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onMouseEnter={() => {
                                            setActiveIndex(idx);
                                            router.prefetch(item.href, {}, { cacheFor: '30s' });
                                        }}
                                        onClick={() => navigateTo(item.href)}
                                        className={cn(
                                            'flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm transition-colors',
                                            isActive
                                                ? 'bg-primary-soft text-primary dark:text-ink'
                                                : 'text-ink hover:bg-surface-subtle',
                                        )}
                                    >
                                        <span className="flex min-w-0 items-center gap-3">
                                            <Icon className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                                            <span className="truncate font-medium">{item.label}</span>
                                        </span>
                                        <ArrowRight className="h-3.5 w-3.5 shrink-0 opacity-60" strokeWidth={1.75} />
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    {quickSearches.length > 0 && (
                        <div className="mt-1 border-t border-border pt-1.5">
                            <p className="px-4 py-1 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-subtle">
                                Búsqueda directa
                            </p>
                            {quickSearches.map((action, idx) => {
                                const flatIdx = filtered.length + idx;
                                const isActive = flatIdx === activeIndex;
                                return (
                                    <button
                                        key={action.id}
                                        type="button"
                                        onMouseEnter={() => setActiveIndex(flatIdx)}
                                        onClick={() => navigateTo(action.href)}
                                        className={cn(
                                            'flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm transition-colors',
                                            isActive
                                                ? 'bg-primary-soft text-primary dark:text-ink'
                                                : 'text-ink hover:bg-surface-subtle',
                                        )}
                                    >
                                        <span className="flex min-w-0 items-center gap-3">
                                            <Search className="h-4 w-4 shrink-0" strokeWidth={1.75} />
                                            <span className="truncate">{action.label}</span>
                                        </span>
                                        <ArrowRight className="h-3.5 w-3.5 shrink-0 opacity-60" strokeWidth={1.75} />
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    {totalCount === 0 && (
                        <p className="px-4 py-8 text-center text-sm text-ink-muted">
                            No se encontraron módulos para "{query}".
                        </p>
                    )}
                </div>
            </div>
        </div>,
        document.body,
    );
}
