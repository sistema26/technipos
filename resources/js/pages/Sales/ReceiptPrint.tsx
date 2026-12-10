import { useState } from 'react';
import { createPortal } from 'react-dom';
import { CheckCircle2, Printer, Plus, ReceiptText } from 'lucide-react';
import type { Branch, Business, CurrencySettings, Sale } from '@/types';
import { Button, Modal, Badge } from '@/components';
import { formatCurrency, formatDateTime, formatQuantity } from '@/services/format';
import { cn } from '@/services/cn';
import { decCompare, decConvertToUsd } from './posDecimal';

export interface ReceiptPrintProps {
    open: boolean;
    sale: Sale | null;
    business: Business;
    branch?: Branch | null;
    currency: CurrencySettings;
    onClose: () => void;
    onNewSale?: () => void;
    mode?: 'post-sale' | 'reprint';
}

const PAYMENT_METHOD_LABELS: Record<string, string> = {
    cash: 'Efectivo',
    transfer: 'Transferencia',
    card: 'Tarjeta',
    other: 'Otro',
};

function ReceiptSheet({
    sale,
    business,
    branch,
    currency,
    paperWidth,
}: {
    sale: Sale;
    business: Business;
    branch?: Branch | null;
    currency: CurrencySettings;
    paperWidth: '58mm' | '80mm';
}) {
    const symbol = currency.symbol || 'C$';
    const usdEstimate =
        currency.secondary_code && currency.exchange_rate
            ? decConvertToUsd(sale.total, currency.exchange_rate)
            : null;
    const isCompact = paperWidth === '58mm';
    const hasDiscount = decCompare(sale.discount, '0.00', 2) > 0;
    const hasTax = decCompare(sale.tax, '0.00', 2) > 0;

    return (
        <div
            className={cn(
                'mx-auto bg-white text-neutral-950 font-mono-num border border-border rounded-md shadow-xs',
                isCompact ? 'w-[240px] p-3 text-[11px]' : 'w-[320px] p-4 text-[12px]',
            )}
        >
            {/* Header */}
            <div className="text-center space-y-0.5">
                <p className="font-bold text-sm tracking-tight uppercase">{business.name}</p>
                {business.legal_name && business.legal_name !== business.name && (
                    <p className="text-[10px] text-neutral-600">{business.legal_name}</p>
                )}
                {business.tax_id && (
                    <p className="text-[10px] text-neutral-600">RUC: {business.tax_id}</p>
                )}
                {(sale.branch?.name || branch?.name) && (
                    <p className="text-[11px] font-medium">
                        {sale.branch?.name ?? branch?.name}
                    </p>
                )}
                {branch?.address && (
                    <p className="text-[10px] text-neutral-600">{branch.address}</p>
                )}
                {branch?.phone && (
                    <p className="text-[10px] text-neutral-600">Tel: {branch.phone}</p>
                )}
            </div>

            <hr className="my-2.5 border-0 border-t border-dashed border-neutral-400 receipt-divider" />

            {/* Sale metadata */}
            <div className="space-y-0.5 text-[11px]">
                <div className="flex justify-between gap-2">
                    <span className="text-neutral-600">Comprobante:</span>
                    <span className="font-bold">{sale.sale_number}</span>
                </div>
                <div className="flex justify-between gap-2">
                    <span className="text-neutral-600">Fecha:</span>
                    <span>{formatDateTime(sale.sale_date, currency.locale)}</span>
                </div>
                <div className="flex justify-between gap-2">
                    <span className="text-neutral-600">Cajero:</span>
                    <span className="truncate">{sale.user?.name ?? 'Operador'}</span>
                </div>
                {sale.customer_name && (
                    <div className="flex justify-between gap-2">
                        <span className="text-neutral-600">Cliente:</span>
                        <span className="truncate">{sale.customer_name}</span>
                    </div>
                )}
                {sale.status === 'voided' && (
                    <div className="mt-1 py-0.5 text-center font-bold border border-dashed border-neutral-800 uppercase">
                        *** VENTA ANULADA ***
                    </div>
                )}
            </div>

            <hr className="my-2.5 border-0 border-t border-dashed border-neutral-400 receipt-divider" />

            {/* Items */}
            <div className="space-y-1.5">
                <div className="flex justify-between text-[10px] uppercase font-semibold text-neutral-600">
                    <span>Descripción</span>
                    <span>Importe</span>
                </div>
                {(sale.items ?? []).map((item) => (
                    <div key={item.id} className="space-y-0.5">
                        <p className="font-medium leading-tight break-words">
                            {item.product_name_snapshot}
                        </p>
                        <div className="flex justify-between gap-2 text-[11px] text-neutral-700">
                            <span>
                                {formatQuantity(item.quantity, 4)} {item.unit_name_snapshot} ×{' '}
                                {formatCurrency(item.unit_price, symbol)}
                            </span>
                            <span className="font-semibold text-neutral-950">
                                {formatCurrency(item.line_total, symbol)}
                            </span>
                        </div>
                        {decCompare(item.discount, '0.00', 2) > 0 && (
                            <div className="flex justify-between text-[10px] text-neutral-600">
                                <span>Desc. línea</span>
                                <span>-{formatCurrency(item.discount, symbol)}</span>
                            </div>
                        )}
                    </div>
                ))}
            </div>

            <hr className="my-2.5 border-0 border-t border-dashed border-neutral-400 receipt-divider" />

            {/* Totals */}
            <div className="space-y-1 text-[11px]">
                <div className="flex justify-between">
                    <span>Subtotal</span>
                    <span>{formatCurrency(sale.subtotal, symbol)}</span>
                </div>
                {hasDiscount && (
                    <div className="flex justify-between">
                        <span>Descuento</span>
                        <span>-{formatCurrency(sale.discount, symbol)}</span>
                    </div>
                )}
                {hasTax && (
                    <div className="flex justify-between">
                        <span>Impuesto</span>
                        <span>{formatCurrency(sale.tax, symbol)}</span>
                    </div>
                )}
                <div className="flex justify-between text-sm font-bold pt-1 border-t border-neutral-300">
                    <span>TOTAL</span>
                    <span>{formatCurrency(sale.total, symbol)}</span>
                </div>
                {usdEstimate && (
                    <div className="flex justify-between text-[10px] text-neutral-600">
                        <span>Ref. {currency.secondary_code} (T/C {currency.exchange_rate})</span>
                        <span>≈ ${usdEstimate}</span>
                    </div>
                )}
            </div>

            <hr className="my-2.5 border-0 border-t border-dashed border-neutral-400 receipt-divider" />

            {/* Payments */}
            <div className="space-y-1 text-[11px]">
                <p className="text-[10px] uppercase font-semibold text-neutral-600">
                    Detalle de pago
                </p>
                {(sale.payments ?? []).map((payment) => (
                    <div key={payment.id} className="space-y-0.5">
                        <div className="flex justify-between">
                            <span>{PAYMENT_METHOD_LABELS[payment.method] ?? payment.method}</span>
                            <span>{formatCurrency(payment.amount, symbol)}</span>
                        </div>
                        {payment.method === 'cash' && payment.amount_received && (
                            <>
                                <div className="flex justify-between text-[10px] text-neutral-600">
                                    <span>Recibido</span>
                                    <span>{formatCurrency(payment.amount_received, symbol)}</span>
                                </div>
                                {decCompare(payment.change_amount, '0.00', 2) > 0 && (
                                    <div className="flex justify-between text-[11px] font-semibold">
                                        <span>Cambio / Vuelto</span>
                                        <span>{formatCurrency(payment.change_amount, symbol)}</span>
                                    </div>
                                )}
                            </>
                        )}
                        {payment.reference && (
                            <p className="text-[10px] text-neutral-600">
                                Ref: {payment.reference}
                            </p>
                        )}
                    </div>
                ))}
            </div>

            <hr className="my-2.5 border-0 border-t border-dashed border-neutral-400 receipt-divider" />

            <div className="text-center text-[10px] text-neutral-600 space-y-0.5">
                <p className="font-medium text-neutral-800">¡Gracias por su compra!</p>
                <p>TechNiPos · Comprobante de venta</p>
            </div>
        </div>
    );
}

export function ReceiptPrint({
    open,
    sale,
    business,
    branch,
    currency,
    onClose,
    onNewSale,
    mode = 'post-sale',
}: ReceiptPrintProps) {
    const [paperWidth, setPaperWidth] = useState<'58mm' | '80mm'>('80mm');

    if (!sale) {
        return null;
    }

    const handlePrint = () => {
        window.print();
    };

    const handleNewSale = () => {
        if (onNewSale) {
            onNewSale();
        } else {
            onClose();
        }
    };

    return (
        <>
            <Modal
                open={open}
                onClose={onClose}
                title={
                    mode === 'post-sale'
                        ? `Venta ${sale.sale_number} confirmada`
                        : `Comprobante ${sale.sale_number}`
                }
                description="Vista previa de ticket térmico listo para impresión en 80 mm o 58 mm."
                size="md"
                className="no-print"
                footer={
                    <div className="flex flex-wrap items-center justify-between gap-2 w-full">
                        <div className="inline-flex rounded-lg border border-border bg-surface-subtle p-0.5">
                            <button
                                type="button"
                                onClick={() => setPaperWidth('80mm')}
                                className={cn(
                                    'px-2.5 py-1 text-xs font-medium rounded-md transition-colors',
                                    paperWidth === '80mm'
                                        ? 'bg-surface text-ink shadow-2xs'
                                        : 'text-ink-muted hover:text-ink',
                                )}
                            >
                                80 mm
                            </button>
                            <button
                                type="button"
                                onClick={() => setPaperWidth('58mm')}
                                className={cn(
                                    'px-2.5 py-1 text-xs font-medium rounded-md transition-colors',
                                    paperWidth === '58mm'
                                        ? 'bg-surface text-ink shadow-2xs'
                                        : 'text-ink-muted hover:text-ink',
                                )}
                            >
                                58 mm
                            </button>
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                leftIcon={<Printer className="h-4 w-4" />}
                                onClick={handlePrint}
                            >
                                Imprimir comprobante
                            </Button>
                            {mode === 'post-sale' ? (
                                <Button
                                    type="button"
                                    variant="primary"
                                    leftIcon={<Plus className="h-4 w-4" />}
                                    onClick={handleNewSale}
                                >
                                    Nueva venta
                                </Button>
                            ) : (
                                <Button type="button" variant="primary" onClick={onClose}>
                                    Cerrar
                                </Button>
                            )}
                        </div>
                    </div>
                }
            >
                <div className="space-y-4">
                    {mode === 'post-sale' && (
                        <div className="flex items-center justify-between gap-3 rounded-lg border border-success/30 bg-success-soft px-3.5 py-2.5 text-sm">
                            <div className="flex items-center gap-2 text-success font-medium">
                                <CheckCircle2 className="h-4 w-4 shrink-0" />
                                <span>Stock descontado y kardex registrado correctamente.</span>
                            </div>
                            <Badge variant="success" mono>
                                {formatCurrency(sale.total, currency.symbol)}
                            </Badge>
                        </div>
                    )}

                    <div className="flex items-center justify-center rounded-xl bg-surface-subtle/80 p-4 border border-border overflow-x-auto">
                        <ReceiptSheet
                            sale={sale}
                            business={business}
                            branch={branch}
                            currency={currency}
                            paperWidth={paperWidth}
                        />
                    </div>

                    <div className="flex items-center justify-center gap-1.5 text-xs text-ink-muted">
                        <ReceiptText className="h-3.5 w-3.5" />
                        <span>Formato seleccionado: papel térmico {paperWidth}</span>
                    </div>
                </div>
            </Modal>

            {open &&
                typeof document !== 'undefined' &&
                createPortal(
                    <div
                        className={cn(
                            'hidden print:block receipt-print',
                            paperWidth === '58mm' ? 'receipt-58mm' : 'receipt-80mm',
                        )}
                    >
                        <ReceiptSheet
                            sale={sale}
                            business={business}
                            branch={branch}
                            currency={currency}
                            paperWidth={paperWidth}
                        />
                    </div>,
                    document.body,
                )}
        </>
    );
}
