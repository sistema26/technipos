import { useEffect, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cn } from '@/services/cn';

export type DrawerSize = 'sm' | 'md' | 'lg';
export type DrawerSide = 'right' | 'left';

export interface DrawerProps {
    open: boolean;
    onClose: () => void;
    title?: string;
    description?: string;
    side?: DrawerSide;
    size?: DrawerSize;
    footer?: ReactNode;
    closeOnBackdrop?: boolean;
    closeOnEscape?: boolean;
    children: ReactNode;
    className?: string;
}

const sizeClasses: Record<DrawerSize, string> = {
    sm: 'sm:max-w-[380px]',
    md: 'sm:max-w-[480px]',
    lg: 'sm:max-w-[600px]',
};

export function Drawer({
    open,
    onClose,
    title,
    description,
    side = 'right',
    size = 'md',
    footer,
    closeOnBackdrop = true,
    closeOnEscape = true,
    children,
    className,
}: DrawerProps) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && closeOnEscape) {
                event.stopPropagation();
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [open, onClose, closeOnEscape]);

    if (!open || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            className="fixed inset-0 z-50 flex"
            role="dialog"
            aria-modal="true"
            aria-labelledby={title ? 'technipos-drawer-title' : undefined}
        >
            {/* Backdrop */}
            <div
                className="fixed inset-0 bg-black/40 backdrop-blur-[1px]"
                onClick={() => {
                    if (closeOnBackdrop) {
                        onClose();
                    }
                }}
                aria-hidden="true"
            />

            {/* Slide-over panel */}
            <div
                className={cn(
                    'relative z-10 flex h-full w-full flex-col bg-surface border-border',
                    side === 'right' ? 'ml-auto border-l' : 'mr-auto border-r',
                    sizeClasses[size],
                    className,
                )}
            >
                <div className="flex items-start justify-between gap-4 border-b border-border px-5 py-4">
                    <div className="min-w-0 space-y-0.5">
                        {title && (
                            <h2
                                id="technipos-drawer-title"
                                className="font-display text-lg font-semibold leading-snug text-ink"
                            >
                                {title}
                            </h2>
                        )}
                        {description && (
                            <p className="text-xs leading-relaxed text-ink-muted">{description}</p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Cerrar panel"
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-surface-hover hover:text-ink"
                    >
                        <X className="h-4 w-4" strokeWidth={1.75} />
                    </button>
                </div>

                <div className="flex-1 overflow-y-auto px-5 py-5">{children}</div>

                {footer && (
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border bg-surface-subtle px-5 py-3.5">
                        {footer}
                    </div>
                )}
            </div>
        </div>,
        document.body,
    );
}
