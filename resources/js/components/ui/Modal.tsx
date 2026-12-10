import { useEffect, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cn } from '@/services/cn';

export type ModalSize = 'sm' | 'md' | 'lg' | 'xl';

export interface ModalProps {
    open: boolean;
    onClose: () => void;
    title?: string;
    description?: string;
    size?: ModalSize;
    footer?: ReactNode;
    closeOnBackdrop?: boolean;
    closeOnEscape?: boolean;
    preventClose?: boolean;
    children: ReactNode;
    className?: string;
}

const sizeClasses: Record<ModalSize, string> = {
    sm: 'max-w-sm',
    md: 'max-w-lg',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
};

export function Modal({
    open,
    onClose,
    title,
    description,
    size = 'md',
    footer,
    closeOnBackdrop = true,
    closeOnEscape = true,
    preventClose = false,
    children,
    className,
}: ModalProps) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && closeOnEscape && !preventClose) {
                event.stopPropagation();
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [open, onClose, closeOnEscape, preventClose]);

    if (!open || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            className="fixed inset-0 z-50 flex items-end justify-center sm:items-center p-0 sm:p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby={title ? 'technipos-modal-title' : undefined}
        >
            {/* Backdrop */}
            <div
                className="fixed inset-0 bg-black/45 backdrop-blur-[1px] transition-opacity"
                onClick={() => {
                    if (closeOnBackdrop && !preventClose) {
                        onClose();
                    }
                }}
                aria-hidden="true"
            />

            {/* Dialog panel */}
            <div
                className={cn(
                    'relative z-10 flex w-full flex-col overflow-hidden bg-surface border border-border',
                    'rounded-t-xl sm:rounded-lg max-h-[92dvh]',
                    sizeClasses[size],
                    className,
                )}
            >
                {(title || !preventClose) && (
                    <div className="flex items-start justify-between gap-4 border-b border-border px-5 py-4">
                        <div className="min-w-0 space-y-0.5">
                            {title && (
                                <h2
                                    id="technipos-modal-title"
                                    className="font-display text-lg font-semibold leading-snug text-ink"
                                >
                                    {title}
                                </h2>
                            )}
                            {description && (
                                <p className="text-xs leading-relaxed text-ink-muted">
                                    {description}
                                </p>
                            )}
                        </div>
                        {!preventClose && (
                            <button
                                type="button"
                                onClick={onClose}
                                aria-label="Cerrar ventana"
                                className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-surface-hover hover:text-ink"
                            >
                                <X className="h-4 w-4" strokeWidth={1.75} />
                            </button>
                        )}
                    </div>
                )}

                <div className="flex-1 overflow-y-auto px-5 py-4">{children}</div>

                {footer && (
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border bg-surface-subtle px-5 py-3">
                        {footer}
                    </div>
                )}
            </div>
        </div>,
        document.body,
    );
}
