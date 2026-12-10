import { useEffect, useState, type FormEvent } from 'react';
import {
    ArrowDownCircle,
    ArrowUpCircle,
    Calculator,
    Lock,
    Unlock,
    Wallet,
} from 'lucide-react';
import type { CashSession, CurrencySettings } from '@/types';
import { Alert, Badge, Button, Input, Modal, Textarea, notify } from '@/components';
import { ApiError, api } from '@/services/api';
import { formatCurrency, formatDateTime } from '@/services/format';
import { cn } from '@/services/cn';
import { decCompare, decNormalize, decSub } from './posDecimal';

export interface CashSessionSummary {
    opening_amount: string;
    cash_sales_total: string;
    manual_in_total: string;
    manual_out_total: string;
    refunds_total: string;
    expected_amount: string;
    sales_count: number;
    non_cash_sales_total: string;
}

export interface CashSessionModalProps {
    open: boolean;
    onClose: () => void;
    cashSession: CashSession | null;
    summary: CashSessionSummary | null;
    currency: CurrencySettings;
    onSessionUpdated: (session: CashSession | null, summary: CashSessionSummary | null) => void;
}

const OPENING_PRESETS = ['500.00', '1000.00', '1500.00', '2000.00'];

const MOVEMENT_TYPE_LABELS: Record<string, { label: string; tone: 'success' | 'danger' | 'neutral' | 'warning' }> = {
    sale: { label: 'Venta efectivo', tone: 'success' },
    in: { label: 'Ingreso manual', tone: 'success' },
    out: { label: 'Egreso manual', tone: 'warning' },
    refund: { label: 'Reembolso', tone: 'danger' },
};

export function CashSessionModal({
    open,
    onClose,
    cashSession,
    summary,
    currency,
    onSessionUpdated,
}: CashSessionModalProps) {
    const symbol = currency.symbol || 'C$';
    const [activeTab, setActiveTab] = useState<'summary' | 'movement'>('summary');

    // Open session form
    const [openingAmount, setOpeningAmount] = useState('1000.00');
    const [openingNotes, setOpeningNotes] = useState('');

    // Close session form
    const [countedAmount, setCountedAmount] = useState('');
    const [closingNotes, setClosingNotes] = useState('');

    // Manual cash movement form
    const [movementType, setMovementType] = useState<'in' | 'out'>('out');
    const [movementAmount, setMovementAmount] = useState('');
    const [movementReason, setMovementReason] = useState('');

    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }
        setErrorMessage(null);
        setActiveTab('summary');
        if (cashSession) {
            setCountedAmount(summary?.expected_amount ?? cashSession.expected_amount ?? cashSession.opening_amount);
            setClosingNotes('');
        } else {
            setOpeningAmount('1000.00');
            setOpeningNotes('');
        }
        setMovementAmount('');
        setMovementReason('');
    }, [open, cashSession, summary]);

    const expectedAmount = summary?.expected_amount ?? cashSession?.expected_amount ?? cashSession?.opening_amount ?? '0.00';
    const liveDifference =
        countedAmount.trim() !== ''
            ? decSub(decNormalize(countedAmount, 2), expectedAmount, 2)
            : null;
    const diffCmp = liveDifference !== null ? decCompare(liveDifference, '0.00', 2) : 0;

    const handleOpenSession = async (e: FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        setErrorMessage(null);
        try {
            const response = await api.post<{
                message: string;
                cash_session: CashSession;
                summary: CashSessionSummary;
            }>('/cash-sessions/open', {
                opening_amount: decNormalize(openingAmount, 2),
                notes: openingNotes.trim() || null,
            });
            onSessionUpdated(response.cash_session, response.summary);
            notify.success(response.message || 'Caja abierta correctamente.');
            onClose();
        } catch (err) {
            setErrorMessage(
                err instanceof ApiError ? err.message : 'No se pudo abrir la sesión de caja.',
            );
        } finally {
            setSubmitting(false);
        }
    };

    const handleRecordMovement = async (e: FormEvent) => {
        e.preventDefault();
        if (!cashSession) return;

        setSubmitting(true);
        setErrorMessage(null);
        try {
            const response = await api.post<{
                message: string;
                cash_session: CashSession;
                summary: CashSessionSummary;
            }>(`/cash-sessions/${cashSession.id}/movements`, {
                type: movementType,
                amount: decNormalize(movementAmount, 2),
                reason: movementReason.trim(),
            });
            onSessionUpdated(response.cash_session, response.summary);
            setMovementAmount('');
            setMovementReason('');
            notify.success(response.message || 'Movimiento registrado.');
        } catch (err) {
            setErrorMessage(
                err instanceof ApiError ? err.message : 'No se pudo registrar el movimiento.',
            );
        } finally {
            setSubmitting(false);
        }
    };

    const handleCloseSession = async (e: FormEvent) => {
        e.preventDefault();
        if (!cashSession) return;

        setSubmitting(true);
        setErrorMessage(null);
        try {
            const response = await api.post<{
                message: string;
                cash_session: CashSession;
                summary: CashSessionSummary;
            }>(`/cash-sessions/${cashSession.id}/close`, {
                counted_amount: decNormalize(countedAmount, 2),
                notes: closingNotes.trim() || null,
            });
            onSessionUpdated(null, null);
            const diff = response.cash_session.difference ?? '0.00';
            notify.success(
                `Caja cerrada. Diferencia: ${formatCurrency(diff, symbol)}`,
                'Arqueo completado',
            );
            onClose();
        } catch (err) {
            setErrorMessage(
                err instanceof ApiError ? err.message : 'No se pudo cerrar la sesión de caja.',
            );
        } finally {
            setSubmitting(false);
        }
    };

    if (!cashSession) {
        return (
            <Modal
                open={open}
                onClose={onClose}
                title="Abrir turno de caja"
                description="Registre el fondo inicial en efectivo para controlar ventas y arqueo del turno."
                size="md"
            >
                <form onSubmit={handleOpenSession} className="space-y-4">
                    {errorMessage && (
                        <Alert variant="danger" title="Error al abrir caja">
                            {errorMessage}
                        </Alert>
                    )}

                    <div className="space-y-2">
                        <Input
                            label="Fondo inicial de caja"
                            type="number"
                            step="0.01"
                            min="0"
                            mono
                            prefix={symbol}
                            value={openingAmount}
                            onChange={(e) => setOpeningAmount(e.target.value)}
                            required
                            autoFocus
                        />
                        <div className="flex flex-wrap gap-1.5">
                            {OPENING_PRESETS.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() => setOpeningAmount(preset)}
                                    className={cn(
                                        'px-2.5 py-1 text-xs font-mono-num rounded-md border transition-colors',
                                        decCompare(openingAmount, preset, 2) === 0
                                            ? 'border-primary bg-primary-soft text-primary font-semibold'
                                            : 'border-border bg-surface text-ink-muted hover:text-ink hover:border-border-strong',
                                    )}
                                >
                                    {formatCurrency(preset, symbol)}
                                </button>
                            ))}
                        </div>
                    </div>

                    <Textarea
                        label="Observaciones del turno (opcional)"
                        placeholder="Ej. Turno matutino, billetes pequeños para vuelto..."
                        rows={2}
                        value={openingNotes}
                        onChange={(e) => setOpeningNotes(e.target.value)}
                    />

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-border">
                        <Button type="button" variant="ghost" onClick={onClose} disabled={submitting}>
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={submitting}
                            leftIcon={<Unlock className="h-4 w-4" />}
                        >
                            Abrir caja
                        </Button>
                    </div>
                </form>
            </Modal>
        );
    }

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="Gestión y cierre de caja"
            description={`Abierta el ${formatDateTime(cashSession.opened_at, currency.locale)} por ${cashSession.user?.name ?? 'Operador'}.`}
            size="lg"
        >
            <div className="space-y-4">
                {errorMessage && (
                    <Alert variant="danger" title="Error de operación">
                        {errorMessage}
                    </Alert>
                )}

                {/* Tabs */}
                <div className="flex border-b border-border gap-1">
                    <button
                        type="button"
                        onClick={() => setActiveTab('summary')}
                        className={cn(
                            'px-3.5 py-2 text-sm font-medium border-b-2 transition-colors flex items-center gap-1.5 -mb-px',
                            activeTab === 'summary'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-ink-muted hover:text-ink',
                        )}
                    >
                        <Calculator className="h-4 w-4" />
                        Resumen y cierre
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('movement')}
                        className={cn(
                            'px-3.5 py-2 text-sm font-medium border-b-2 transition-colors flex items-center gap-1.5 -mb-px',
                            activeTab === 'movement'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-ink-muted hover:text-ink',
                        )}
                    >
                        <Wallet className="h-4 w-4" />
                        Ingresos / Egresos ({cashSession.movements?.length ?? 0})
                    </button>
                </div>

                {activeTab === 'summary' ? (
                    <form onSubmit={handleCloseSession} className="space-y-4">
                        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 rounded-lg border border-border bg-surface-subtle p-3.5 text-sm">
                            <div>
                                <p className="text-xs text-ink-muted">Fondo inicial</p>
                                <p className="font-mono-num font-semibold text-ink">
                                    {formatCurrency(summary?.opening_amount ?? cashSession.opening_amount, symbol)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-ink-muted">Ventas efectivo</p>
                                <p className="font-mono-num font-semibold text-success">
                                    +{formatCurrency(summary?.cash_sales_total ?? '0.00', symbol)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-ink-muted">Ingresos manuales</p>
                                <p className="font-mono-num font-semibold text-success">
                                    +{formatCurrency(summary?.manual_in_total ?? '0.00', symbol)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-ink-muted">Egresos manuales</p>
                                <p className="font-mono-num font-semibold text-warning">
                                    -{formatCurrency(summary?.manual_out_total ?? '0.00', symbol)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-ink-muted">Reembolsos</p>
                                <p className="font-mono-num font-semibold text-danger">
                                    -{formatCurrency(summary?.refunds_total ?? '0.00', symbol)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-ink-muted">Otros medios (ref.)</p>
                                <p className="font-mono-num font-medium text-ink-muted">
                                    {formatCurrency(summary?.non_cash_sales_total ?? '0.00', symbol)}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center justify-between rounded-lg border border-primary/25 bg-primary-soft/60 px-4 py-3">
                            <div>
                                <p className="text-xs uppercase tracking-wider font-semibold text-primary">
                                    Efectivo esperado en caja
                                </p>
                                <p className="text-xs text-ink-muted">
                                    {summary?.sales_count ?? 0} venta(s) registrada(s) en este turno
                                </p>
                            </div>
                            <p className="font-mono-num text-xl font-bold text-primary">
                                {formatCurrency(expectedAmount, symbol)}
                            </p>
                        </div>

                        <div className="grid sm:grid-cols-2 gap-3 items-start">
                            <Input
                                label="Efectivo físico contado"
                                type="number"
                                step="0.01"
                                min="0"
                                mono
                                prefix={symbol}
                                value={countedAmount}
                                onChange={(e) => setCountedAmount(e.target.value)}
                                required
                            />
                            <div className="rounded-lg border border-border bg-surface p-3 mt-0 sm:mt-6">
                                <p className="text-xs text-ink-muted mb-1">Diferencia de arqueo</p>
                                {liveDifference !== null ? (
                                    <div className="flex items-center justify-between gap-2">
                                        <span
                                            className={cn(
                                                'font-mono-num text-base font-bold',
                                                diffCmp === 0
                                                    ? 'text-success'
                                                    : diffCmp > 0
                                                      ? 'text-info'
                                                      : 'text-danger',
                                            )}
                                        >
                                            {diffCmp > 0 ? '+' : ''}
                                            {formatCurrency(liveDifference, symbol)}
                                        </span>
                                        <Badge
                                            variant={
                                                diffCmp === 0
                                                    ? 'success'
                                                    : diffCmp > 0
                                                      ? 'info'
                                                      : 'danger'
                                            }
                                        >
                                            {diffCmp === 0
                                                ? 'Cuadrado'
                                                : diffCmp > 0
                                                  ? 'Sobrante'
                                                  : 'Faltante'}
                                        </Badge>
                                    </div>
                                ) : (
                                    <p className="text-xs text-ink-muted">Ingrese el conteo físico</p>
                                )}
                            </div>
                        </div>

                        <Textarea
                            label="Notas de cierre (opcional)"
                            placeholder="Detalle billetes, monedas o justificación de diferencia..."
                            rows={2}
                            value={closingNotes}
                            onChange={(e) => setClosingNotes(e.target.value)}
                        />

                        <div className="flex items-center justify-end gap-2 pt-2 border-t border-border">
                            <Button type="button" variant="ghost" onClick={onClose} disabled={submitting}>
                                Seguir vendiendo
                            </Button>
                            <Button
                                type="submit"
                                variant="danger"
                                loading={submitting}
                                leftIcon={<Lock className="h-4 w-4" />}
                            >
                                Cerrar y arquear caja
                            </Button>
                        </div>
                    </form>
                ) : (
                    <div className="space-y-4">
                        <form
                            onSubmit={handleRecordMovement}
                            className="space-y-3 rounded-lg border border-border bg-surface-subtle p-3.5"
                        >
                            <div className="grid sm:grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-ink">
                                        Tipo de movimiento
                                    </label>
                                    <div className="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setMovementType('in')}
                                            className={cn(
                                                'flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg border text-xs font-medium transition-colors',
                                                movementType === 'in'
                                                    ? 'border-success bg-success-soft text-success'
                                                    : 'border-border bg-surface text-ink-muted hover:text-ink',
                                            )}
                                        >
                                            <ArrowDownCircle className="h-3.5 w-3.5" />
                                            Ingreso
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setMovementType('out')}
                                            className={cn(
                                                'flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg border text-xs font-medium transition-colors',
                                                movementType === 'out'
                                                    ? 'border-warning bg-warning-soft text-warning'
                                                    : 'border-border bg-surface text-ink-muted hover:text-ink',
                                            )}
                                        >
                                            <ArrowUpCircle className="h-3.5 w-3.5" />
                                            Egreso
                                        </button>
                                    </div>
                                </div>
                                <Input
                                    label="Monto"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    mono
                                    prefix={symbol}
                                    value={movementAmount}
                                    onChange={(e) => setMovementAmount(e.target.value)}
                                    required
                                />
                            </div>
                            <Input
                                label="Motivo"
                                placeholder="Ej. Compra de hielo, pago de mensajería, aporte para sencillo..."
                                value={movementReason}
                                onChange={(e) => setMovementReason(e.target.value)}
                                required
                            />
                            <div className="flex justify-end">
                                <Button type="submit" variant="primary" size="sm" loading={submitting}>
                                    Registrar movimiento
                                </Button>
                            </div>
                        </form>

                        {/* Recent movements list */}
                        <div className="space-y-1.5">
                            <p className="text-xs font-semibold uppercase tracking-wider text-ink-muted">
                                Movimientos recientes del turno
                            </p>
                            <div className="max-h-56 overflow-y-auto divide-y divide-border rounded-lg border border-border bg-surface">
                                {(cashSession.movements ?? []).length === 0 ? (
                                    <p className="py-6 text-center text-xs text-ink-muted">
                                        Aún no hay movimientos registrados en este turno.
                                    </p>
                                ) : (
                                    (cashSession.movements ?? []).map((mov) => {
                                        const meta = MOVEMENT_TYPE_LABELS[mov.type] ?? {
                                            label: mov.type,
                                            tone: 'neutral' as const,
                                        };
                                        const isInflow = mov.type === 'in' || mov.type === 'sale';
                                        return (
                                            <div
                                                key={mov.id}
                                                className="flex items-center justify-between gap-3 px-3 py-2 text-xs"
                                            >
                                                <div className="min-w-0">
                                                    <div className="flex items-center gap-2">
                                                        <Badge variant={meta.tone} size="sm">
                                                            {meta.label}
                                                        </Badge>
                                                        <span className="truncate text-ink font-medium">
                                                            {mov.reason || 'Sin detalle'}
                                                        </span>
                                                    </div>
                                                    <p className="text-[11px] text-ink-muted mt-0.5">
                                                        {formatDateTime(mov.created_at, currency.locale)}
                                                        {mov.user?.name ? ` · ${mov.user.name}` : ''}
                                                    </p>
                                                </div>
                                                <span
                                                    className={cn(
                                                        'font-mono-num font-semibold shrink-0',
                                                        isInflow ? 'text-success' : 'text-danger',
                                                    )}
                                                >
                                                    {isInflow ? '+' : '-'}
                                                    {formatCurrency(mov.amount, symbol)}
                                                </span>
                                            </div>
                                        );
                                    })
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </Modal>
    );
}
