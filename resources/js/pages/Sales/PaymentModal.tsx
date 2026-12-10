import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import {
    Banknote,
    Check,
    CreditCard,
    Landmark,
    Layers,
    Plus,
    Trash2,
} from 'lucide-react';
import type { CurrencySettings, PaymentMethod } from '@/types';
import { Alert, Button, Input, Modal, Select } from '@/components';
import { formatCurrency } from '@/services/format';
import { cn } from '@/services/cn';
import {
    decAdd,
    decCompare,
    decConvertToUsd,
    decNormalize,
    decSub,
} from './posDecimal';

export interface PaymentDraftRow {
    id: string;
    method: PaymentMethod;
    amount: string;
    reference: string;
}

export interface PaymentSubmissionPayload {
    payments: Array<{
        method: PaymentMethod;
        amount: string;
        amount_received?: string | null;
        reference?: string | null;
    }>;
    customer_name: string;
    notes: string;
}

export interface PaymentModalProps {
    open: boolean;
    onClose: () => void;
    total: string;
    currency: CurrencySettings;
    customerName: string;
    submitting: boolean;
    errorMessage: string | null;
    onConfirm: (payload: PaymentSubmissionPayload) => void;
}

type PaymentMode = 'cash' | 'transfer' | 'card' | 'mixed';

const CASH_DENOMINATIONS = ['50.00', '100.00', '200.00', '500.00', '1000.00'];

const METHOD_OPTIONS = [
    { value: 'cash', label: 'Efectivo' },
    { value: 'transfer', label: 'Transferencia' },
    { value: 'card', label: 'Tarjeta' },
    { value: 'other', label: 'Otro' },
];

export function PaymentModal({
    open,
    onClose,
    total,
    currency,
    customerName: initialCustomerName,
    submitting,
    errorMessage,
    onConfirm,
}: PaymentModalProps) {
    const symbol = currency.symbol || 'C$';
    const [mode, setMode] = useState<PaymentMode>('cash');
    const [cashReceived, setCashReceived] = useState(total);
    const [singleReference, setSingleReference] = useState('');
    const [customerName, setCustomerName] = useState(initialCustomerName);
    const [notes, setNotes] = useState('');
    const [mixedRows, setMixedRows] = useState<PaymentDraftRow[]>([]);

    const cashInputRef = useRef<HTMLInputElement | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }
        setMode('cash');
        setCashReceived(total);
        setSingleReference('');
        setCustomerName(initialCustomerName || 'Consumidor Final');
        setNotes('');
        setMixedRows([
            { id: 'row-1', method: 'cash', amount: total, reference: '' },
            { id: 'row-2', method: 'transfer', amount: '0.00', reference: '' },
        ]);

        const timer = window.setTimeout(() => {
            cashInputRef.current?.focus();
            cashInputRef.current?.select();
        }, 60);
        return () => window.clearTimeout(timer);
    }, [open, total, initialCustomerName]);

    const usdEstimate = useMemo(
        () =>
            currency.secondary_code && currency.exchange_rate
                ? decConvertToUsd(total, currency.exchange_rate)
                : null,
        [total, currency.secondary_code, currency.exchange_rate],
    );

    // Compute payment balance & change strictly with BigInt decimal helpers
    const paymentMetrics = useMemo(() => {
        if (mode === 'cash') {
            const received = decNormalize(cashReceived || '0', 2);
            const diff = decSub(received, total, 2);
            const isSufficient = decCompare(received, total, 2) >= 0;
            return {
                tendered: received,
                change: isSufficient ? diff : '0.00',
                missing: isSufficient ? '0.00' : decSub(total, received, 2),
                nonCashExceeds: false,
                valid: isSufficient && (decCompare(total, '0.00', 2) === 0 || decCompare(received, '0.00', 2) > 0),
            };
        }

        if (mode === 'transfer' || mode === 'card') {
            return {
                tendered: total,
                change: '0.00',
                missing: '0.00',
                nonCashExceeds: false,
                valid: true,
            };
        }

        // Mixed mode
        let nonCashSum = '0.00';
        let cashSum = '0.00';
        let hasValidRow = false;

        for (const row of mixedRows) {
            const amt = decNormalize(row.amount || '0', 2);
            if (decCompare(amt, '0.00', 2) > 0) {
                hasValidRow = true;
                if (row.method === 'cash') {
                    cashSum = decAdd(cashSum, amt, 2);
                } else {
                    nonCashSum = decAdd(nonCashSum, amt, 2);
                }
            }
        }

        const tendered = decAdd(nonCashSum, cashSum, 2);
        const nonCashExceeds = decCompare(nonCashSum, total, 2) > 0;
        const isSufficient = decCompare(tendered, total, 2) >= 0;
        const change = isSufficient && !nonCashExceeds ? decSub(tendered, total, 2) : '0.00';
        const missing = isSufficient ? '0.00' : decSub(total, tendered, 2);

        return {
            tendered,
            change,
            missing,
            nonCashExceeds,
            valid: hasValidRow && isSufficient && !nonCashExceeds,
        };
    }, [mode, cashReceived, total, mixedRows]);

    const addMixedRow = () => {
        const remaining = paymentMetrics.missing;
        setMixedRows((prev) => [
            ...prev,
            {
                id: `row-${Date.now()}-${prev.length}`,
                method: 'card',
                amount: decCompare(remaining, '0.00', 2) > 0 ? remaining : '0.00',
                reference: '',
            },
        ]);
    };

    const updateMixedRow = (id: string, patch: Partial<PaymentDraftRow>) => {
        setMixedRows((prev) => prev.map((row) => (row.id === id ? { ...row, ...patch } : row)));
    };

    const removeMixedRow = (id: string) => {
        setMixedRows((prev) => (prev.length > 1 ? prev.filter((row) => row.id !== id) : prev));
    };

    const fillRemainingForRow = (id: string) => {
        let otherSum = '0.00';
        for (const row of mixedRows) {
            if (row.id !== id) {
                otherSum = decAdd(otherSum, decNormalize(row.amount || '0', 2), 2);
            }
        }
        const rem = decSub(total, otherSum, 2);
        updateMixedRow(id, {
            amount: decCompare(rem, '0.00', 2) > 0 ? rem : '0.00',
        });
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!paymentMetrics.valid || submitting) {
            return;
        }

        let payments: PaymentSubmissionPayload['payments'] = [];

        if (mode === 'cash') {
            const received = decNormalize(cashReceived || '0', 2);
            payments = [
                {
                    method: 'cash',
                    amount: total,
                    amount_received: received,
                    reference: null,
                },
            ];
        } else if (mode === 'transfer' || mode === 'card') {
            payments = [
                {
                    method: mode,
                    amount: total,
                    amount_received: null,
                    reference: singleReference.trim() || null,
                },
            ];
        } else {
            payments = mixedRows
                .filter((row) => decCompare(decNormalize(row.amount || '0', 2), '0.00', 2) > 0)
                .map((row) => {
                    const amt = decNormalize(row.amount || '0', 2);
                    return {
                        method: row.method,
                        amount: amt,
                        amount_received: row.method === 'cash' ? amt : null,
                        reference: row.reference.trim() || null,
                    };
                });
        }

        onConfirm({
            payments,
            customer_name: customerName.trim() || 'Consumidor Final',
            notes: notes.trim(),
        });
    };

    return (
        <Modal
            open={open}
            onClose={onClose}
            preventClose={submitting}
            title="Cobrar venta"
            description="Seleccione la forma de pago para confirmar la transacción y emitir comprobante."
            size="lg"
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                {errorMessage && (
                    <Alert variant="danger" title="No se pudo confirmar la venta">
                        {errorMessage}
                    </Alert>
                )}

                {/* Total banner */}
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-primary/25 bg-primary-soft/60 px-4 py-3">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-primary">
                            Total a cobrar
                        </p>
                        {usdEstimate && (
                            <p className="text-xs font-mono-num text-ink-muted">
                                Referencia: ≈ ${usdEstimate} {currency.secondary_code}
                            </p>
                        )}
                    </div>
                    <p className="font-mono-num text-2xl sm:text-3xl font-bold text-primary tracking-tight">
                        {formatCurrency(total, symbol)}
                    </p>
                </div>

                {/* Payment Mode Selector */}
                <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    {(
                        [
                            { id: 'cash', label: 'Efectivo', icon: Banknote },
                            { id: 'transfer', label: 'Transferencia', icon: Landmark },
                            { id: 'card', label: 'Tarjeta', icon: CreditCard },
                            { id: 'mixed', label: 'Pago mixto', icon: Layers },
                        ] as const
                    ).map(({ id, label, icon: Icon }) => (
                        <button
                            key={id}
                            type="button"
                            onClick={() => setMode(id)}
                            className={cn(
                                'flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium transition-all',
                                mode === id
                                    ? 'border-primary bg-primary text-primary-foreground shadow-2xs'
                                    : 'border-border bg-surface text-ink hover:border-border-strong',
                            )}
                        >
                            <Icon className="h-4 w-4 shrink-0" />
                            <span>{label}</span>
                        </button>
                    ))}
                </div>

                {/* Mode Content */}
                {mode === 'cash' && (
                    <div className="space-y-3 rounded-xl border border-border bg-surface-subtle p-4">
                        <Input
                            ref={cashInputRef}
                            label="Efectivo recibido del cliente"
                            type="number"
                            step="0.01"
                            min="0"
                            size="lg"
                            mono
                            prefix={symbol}
                            value={cashReceived}
                            onChange={(e) => setCashReceived(e.target.value)}
                            required
                        />

                        {/* Quick denomination buttons */}
                        <div className="flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                onClick={() => setCashReceived(total)}
                                className={cn(
                                    'px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors',
                                    decCompare(cashReceived, total, 2) === 0
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-surface text-ink hover:border-primary/50',
                                )}
                            >
                                Exacto ({formatCurrency(total, symbol)})
                            </button>
                            {CASH_DENOMINATIONS.map((denom) => (
                                <button
                                    key={denom}
                                    type="button"
                                    onClick={() => setCashReceived(denom)}
                                    className={cn(
                                        'px-3 py-1.5 rounded-lg border text-xs font-mono-num font-medium transition-colors',
                                        decCompare(cashReceived, denom, 2) === 0
                                            ? 'border-primary bg-primary-soft text-primary font-semibold'
                                            : 'border-border bg-surface text-ink hover:border-border-strong',
                                    )}
                                >
                                    {formatCurrency(denom, symbol, 0)}
                                </button>
                            ))}
                        </div>

                        {/* Live Change / Missing readout */}
                        <div
                            className={cn(
                                'flex items-center justify-between rounded-lg px-3.5 py-2.5 border',
                                decCompare(paymentMetrics.missing, '0.00', 2) > 0
                                    ? 'border-danger/30 bg-danger-soft text-danger'
                                    : 'border-success/30 bg-success-soft text-success',
                            )}
                        >
                            <span className="text-xs font-semibold uppercase tracking-wider">
                                {decCompare(paymentMetrics.missing, '0.00', 2) > 0
                                    ? 'Falta por cubrir'
                                    : 'Cambio / Vuelto a entregar'}
                            </span>
                            <span className="font-mono-num text-xl font-bold">
                                {decCompare(paymentMetrics.missing, '0.00', 2) > 0
                                    ? formatCurrency(paymentMetrics.missing, symbol)
                                    : formatCurrency(paymentMetrics.change, symbol)}
                            </span>
                        </div>
                    </div>
                )}

                {mode === 'transfer' && (
                    <div className="space-y-3 rounded-xl border border-border bg-surface-subtle p-4">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-ink-muted">Monto exacto por transferencia</span>
                            <span className="font-mono-num font-bold text-ink">
                                {formatCurrency(total, symbol)}
                            </span>
                        </div>
                        <Input
                            label="Banco y número de referencia"
                            placeholder="Ej. BAC-8841209, LAFISE-441029, Banpro..."
                            value={singleReference}
                            onChange={(e) => setSingleReference(e.target.value)}
                            autoFocus
                        />
                    </div>
                )}

                {mode === 'card' && (
                    <div className="space-y-3 rounded-xl border border-border bg-surface-subtle p-4">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-ink-muted">Monto exacto con tarjeta</span>
                            <span className="font-mono-num font-bold text-ink">
                                {formatCurrency(total, symbol)}
                            </span>
                        </div>
                        <Input
                            label="Referencia / Código de autorización POS (opcional)"
                            placeholder="Ej. POS-VISA-7712"
                            value={singleReference}
                            onChange={(e) => setSingleReference(e.target.value)}
                            autoFocus
                        />
                    </div>
                )}

                {mode === 'mixed' && (
                    <div className="space-y-3 rounded-xl border border-border bg-surface-subtle p-4">
                        <div className="space-y-2.5">
                            {mixedRows.map((row) => (
                                <div
                                    key={row.id}
                                    className="grid grid-cols-12 gap-2 items-end rounded-lg border border-border bg-surface p-2.5"
                                >
                                    <div className="col-span-12 sm:col-span-4">
                                        <Select
                                            label="Método"
                                            size="sm"
                                            options={METHOD_OPTIONS}
                                            value={row.method}
                                            onChange={(e) =>
                                                updateMixedRow(row.id, {
                                                    method: e.target.value as PaymentMethod,
                                                })
                                            }
                                        />
                                    </div>
                                    <div className="col-span-6 sm:col-span-3">
                                        <Input
                                            label="Monto"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            size="sm"
                                            mono
                                            prefix={symbol}
                                            value={row.amount}
                                            onChange={(e) =>
                                                updateMixedRow(row.id, { amount: e.target.value })
                                            }
                                        />
                                    </div>
                                    <div className="col-span-6 sm:col-span-4">
                                        <Input
                                            label="Referencia"
                                            size="sm"
                                            placeholder={
                                                row.method === 'cash' ? 'Opcional' : 'N° ref / banco'
                                            }
                                            value={row.reference}
                                            onChange={(e) =>
                                                updateMixedRow(row.id, { reference: e.target.value })
                                            }
                                        />
                                    </div>
                                    <div className="col-span-12 sm:col-span-1 flex items-center justify-end gap-1">
                                        <button
                                            type="button"
                                            title="Completar restante"
                                            onClick={() => fillRemainingForRow(row.id)}
                                            className="text-[11px] font-medium text-primary hover:underline sm:hidden mr-auto"
                                        >
                                            Completar restante
                                        </button>
                                        {mixedRows.length > 1 && (
                                            <button
                                                type="button"
                                                onClick={() => removeMixedRow(row.id)}
                                                className="p-1.5 rounded-md text-ink-muted hover:text-danger hover:bg-danger-soft transition-colors"
                                                title="Eliminar línea de pago"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                leftIcon={<Plus className="h-3.5 w-3.5" />}
                                onClick={addMixedRow}
                            >
                                Agregar otro pago
                            </Button>

                            <div className="text-right text-xs font-mono-num space-y-0.5">
                                <p className="text-ink-muted">
                                    Recibido:{' '}
                                    <span className="font-semibold text-ink">
                                        {formatCurrency(paymentMetrics.tendered, symbol)}
                                    </span>
                                </p>
                                {paymentMetrics.nonCashExceeds ? (
                                    <p className="text-danger font-semibold">
                                        Los pagos no efectivos exceden el total
                                    </p>
                                ) : decCompare(paymentMetrics.missing, '0.00', 2) > 0 ? (
                                    <p className="text-danger font-semibold">
                                        Falta: {formatCurrency(paymentMetrics.missing, symbol)}
                                    </p>
                                ) : (
                                    <p className="text-success font-semibold">
                                        Cambio: {formatCurrency(paymentMetrics.change, symbol)}
                                    </p>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* Customer & optional notes */}
                <div className="grid sm:grid-cols-2 gap-3">
                    <Input
                        label="Nombre del cliente"
                        placeholder="Consumidor Final"
                        size="sm"
                        value={customerName}
                        onChange={(e) => setCustomerName(e.target.value)}
                    />
                    <Input
                        label="Nota de venta (opcional)"
                        placeholder="Observación breve..."
                        size="sm"
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                    />
                </div>

                {/* Footer actions */}
                <div className="flex items-center justify-end gap-2 pt-2 border-t border-border">
                    <Button type="button" variant="ghost" onClick={onClose} disabled={submitting}>
                        Cancelar (Esc)
                    </Button>
                    <Button
                        type="submit"
                        variant="accent"
                        size="lg"
                        loading={submitting}
                        disabled={!paymentMetrics.valid}
                        leftIcon={<Check className="h-4 w-4" />}
                    >
                        Confirmar venta · {formatCurrency(total, symbol)}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}
