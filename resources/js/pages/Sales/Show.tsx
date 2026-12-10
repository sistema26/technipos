import { useMemo, useState, type FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Ban,
    CreditCard,
    Printer,
    RotateCcw,
    ShieldAlert,
} from 'lucide-react';
import type { PageProps, PaymentMethod, Sale, SaleItem, SaleStatus } from '@/types';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    EditorialTable,
    Modal,
    PageHeader,
    ProductCell,
    StatStrip,
    Textarea,
    notify,
    type EditorialColumn,
} from '@/components';
import { ApiError, api } from '@/services/api';
import { formatCurrency, formatDateTime, formatQuantity } from '@/services/format';
import { usePermission } from '@/hooks/usePermission';
import { cn } from '@/services/cn';
import {
    decAdd,
    decCompare,
    decConvertToUsd,
    decDiv,
    decMul,
    decNormalize,
} from './posDecimal';
import { ReceiptPrint } from './ReceiptPrint';

interface SaleItemWithReturn extends SaleItem {
    returned_base_quantity?: string;
    returnable_quantity?: string;
}

interface SaleDetail extends Omit<Sale, 'items'> {
    items?: SaleItemWithReturn[];
}

interface SalesShowProps extends Record<string, unknown> {
    sale: SaleDetail;
    returnedBaseByProduct?: Record<string, string>;
}

const STATUS_BADGE: Record<
    SaleStatus,
    { label: string; variant: 'success' | 'danger' | 'warning' }
> = {
    confirmed: { label: 'Confirmada', variant: 'success' },
    voided: { label: 'Anulada', variant: 'danger' },
    returned: { label: 'Devuelta', variant: 'warning' },
};

const PAYMENT_STATUS_LABEL: Record<string, string> = {
    paid: 'Pagada',
    pending: 'Pendiente',
    refunded: 'Reembolsada',
};

const PAYMENT_METHOD_LABEL: Record<PaymentMethod, string> = {
    cash: 'Efectivo',
    transfer: 'Transferencia',
    card: 'Tarjeta',
    other: 'Otro',
};

export default function SalesShow() {
    const page = usePage<PageProps<SalesShowProps>>();
    const { sale: initialSale, business, branch, currency } = page.props;
    const { can } = usePermission();

    const [sale, setSale] = useState<SaleDetail>(initialSale);
    const [receiptOpen, setReceiptOpen] = useState(false);

    // Void modal state
    const [voidModalOpen, setVoidModalOpen] = useState(false);
    const [voidReason, setVoidReason] = useState('');
    const [voidSubmitting, setVoidSubmitting] = useState(false);
    const [voidError, setVoidError] = useState<string | null>(null);

    // Return modal state
    const [returnModalOpen, setReturnModalOpen] = useState(false);
    const [returnReason, setReturnReason] = useState('');
    const [returnQtys, setReturnQtys] = useState<Record<number, string>>({});
    const [returnSubmitting, setReturnSubmitting] = useState(false);
    const [returnError, setReturnError] = useState<string | null>(null);

    const symbol = currency.symbol || 'C$';
    const items = sale.items ?? [];
    const payments = sale.payments ?? [];

    const canVoidSale = can('sales.void') && sale.status === 'confirmed';
    const hasReturnableItems = useMemo(
        () =>
            items.some((item) => {
                const avail = item.returnable_quantity ?? item.quantity;
                return decCompare(avail, '0.0000', 4) > 0;
            }),
        [items],
    );
    const canReturnSale = can('sales.return') && sale.status !== 'voided' && hasReturnableItems;

    const usdEstimate =
        currency.secondary_code && currency.exchange_rate
            ? decConvertToUsd(sale.total, currency.exchange_rate)
            : null;

    const statusBadge = STATUS_BADGE[sale.status] ?? {
        label: sale.status,
        variant: 'neutral' as const,
    };

    const openReturnModal = () => {
        const initialMap: Record<number, string> = {};
        for (const item of items) {
            initialMap[item.id] = '';
        }
        setReturnQtys(initialMap);
        setReturnReason('');
        setReturnError(null);
        setReturnModalOpen(true);
    };

    const estimatedReturnRefund = useMemo(() => {
        let total = '0.00';
        for (const item of items) {
            const raw = returnQtys[item.id] ?? '';
            if (!raw.trim()) continue;
            const qty = decNormalize(raw, 4);
            if (decCompare(qty, '0.0000', 4) <= 0) continue;
            const effectiveUnit =
                decCompare(item.quantity, '0.0000', 4) > 0
                    ? decDiv(item.line_total, item.quantity, 4)
                    : item.unit_price;
            const lineRefund = decMul(qty, effectiveUnit, 2);
            total = decAdd(total, lineRefund, 2);
        }
        return total;
    }, [items, returnQtys]);

    const handleVoidSubmit = async (e: FormEvent) => {
        e.preventDefault();
        if (voidSubmitting) return;
        setVoidSubmitting(true);
        setVoidError(null);

        try {
            const response = await api.post<{ message: string; sale: SaleDetail }>(
                `/sales/${sale.id}/void`,
                { reason: voidReason.trim() },
            );
            setSale(response.sale);
            setVoidModalOpen(false);
            setVoidReason('');
            notify.success(response.message || 'Venta anulada correctamente.');
            router.reload({ only: ['sale', 'returnedBaseByProduct'] });
        } catch (err) {
            setVoidError(
                err instanceof ApiError
                    ? err.fieldError('reason') || err.message
                    : 'No se pudo anular la venta.',
            );
        } finally {
            setVoidSubmitting(false);
        }
    };

    const handleReturnSubmit = async (e: FormEvent) => {
        e.preventDefault();
        if (returnSubmitting) return;

        const payloadItems = items
            .map((item) => ({
                sale_item_id: item.id,
                quantity: (returnQtys[item.id] ?? '').trim(),
            }))
            .filter((entry) => entry.quantity !== '' && decCompare(entry.quantity, '0.0000', 4) > 0)
            .map((entry) => ({
                sale_item_id: entry.sale_item_id,
                quantity: decNormalize(entry.quantity, 4),
            }));

        if (payloadItems.length === 0) {
            setReturnError('Ingrese al menos una cantidad mayor que cero para devolver.');
            return;
        }

        setReturnSubmitting(true);
        setReturnError(null);

        try {
            const response = await api.post<{ message: string; sale: SaleDetail }>(
                `/sales/${sale.id}/return`,
                {
                    reason: returnReason.trim(),
                    items: payloadItems,
                },
            );
            setSale(response.sale);
            setReturnModalOpen(false);
            notify.success(response.message || 'Devolución registrada correctamente.');
            router.reload({ only: ['sale', 'returnedBaseByProduct'] });
        } catch (err) {
            if (err instanceof ApiError) {
                const firstErr = err.errors ? Object.values(err.errors)[0]?.[0] : undefined;
                setReturnError(firstErr || err.message);
            } else {
                setReturnError('No se pudo registrar la devolución.');
            }
        } finally {
            setReturnSubmitting(false);
        }
    };

    const itemColumns: EditorialColumn<SaleItemWithReturn>[] = [
        {
            key: 'product',
            header: 'Producto (snapshot inmutable)',
            isPrimary: true,
            render: (item) => (
                <ProductCell
                    name={item.product_name_snapshot}
                    sku={item.sku_snapshot}
                    subtitle={
                        item.returned_base_quantity &&
                        decCompare(item.returned_base_quantity, '0.0000', 4) > 0 ? (
                            <span className="text-warning font-medium">
                                Devuelto: {formatQuantity(item.returned_base_quantity, 4)} (base)
                            </span>
                        ) : undefined
                    }
                />
            ),
        },
        {
            key: 'unit',
            header: 'Presentación',
            mobileLabel: 'Unidad',
            render: (item) => {
                const diffBase = decCompare(item.quantity, item.base_quantity, 4) !== 0;
                return (
                    <div className="text-xs">
                        <p className="font-medium text-ink">{item.unit_name_snapshot}</p>
                        {diffBase && (
                            <p className="font-mono-num text-[11px] text-ink-muted">
                                {formatQuantity(item.base_quantity, 4)} base
                            </p>
                        )}
                    </div>
                );
            },
        },
        {
            key: 'quantity',
            header: 'Cant.',
            align: 'right',
            mono: true,
            mobileLabel: 'Cantidad',
            render: (item) => (
                <span className="text-sm font-medium text-ink">
                    {formatQuantity(item.quantity, 4)}
                </span>
            ),
        },
        {
            key: 'unit_price',
            header: 'Precio unit.',
            align: 'right',
            mono: true,
            mobileLabel: 'P. Unit',
            render: (item) => (
                <span className="text-xs text-ink">
                    {formatCurrency(item.unit_price, symbol)}
                </span>
            ),
        },
        {
            key: 'discount',
            header: 'Descuento',
            align: 'right',
            mono: true,
            hideOnMobile: true,
            render: (item) => (
                <span className="text-xs text-ink-muted">
                    {decCompare(item.discount, '0.00', 2) > 0
                        ? `-${formatCurrency(item.discount, symbol)}`
                        : '—'}
                </span>
            ),
        },
        {
            key: 'line_total',
            header: 'Total línea',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (item) => (
                <span className="text-sm font-bold text-ink">
                    {formatCurrency(item.line_total, symbol)}
                </span>
            ),
        },
    ];

    return (
        <AppLayout title={`Venta ${sale.sale_number}`}>
            <div className={cn('space-y-6', receiptOpen && 'no-print')}>
                <PageHeader
                    title={`Venta ${sale.sale_number}`}
                    subtitle={`Emitida el ${formatDateTime(sale.sale_date, currency.locale)} · Cliente: ${sale.customer_name || 'Consumidor Final'}`}
                    breadcrumbs={[
                        { label: 'Historial de Ventas', href: '/sales' },
                        { label: sale.sale_number },
                    ]}
                    meta={
                        <div className="flex items-center gap-2">
                            <Badge variant={statusBadge.variant} dot>
                                {statusBadge.label}
                            </Badge>
                            <Badge variant="neutral">
                                {PAYMENT_STATUS_LABEL[sale.payment_status] ?? sale.payment_status}
                            </Badge>
                        </div>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Link href="/sales">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    leftIcon={<ArrowLeft className="h-4 w-4" />}
                                >
                                    Volver
                                </Button>
                            </Link>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                leftIcon={<Printer className="h-4 w-4" />}
                                onClick={() => setReceiptOpen(true)}
                            >
                                Reimprimir recibo
                            </Button>
                            {canReturnSale && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    leftIcon={<RotateCcw className="h-4 w-4" />}
                                    onClick={openReturnModal}
                                >
                                    Registrar devolución
                                </Button>
                            )}
                            {canVoidSale && (
                                <Button
                                    type="button"
                                    variant="danger"
                                    size="sm"
                                    leftIcon={<Ban className="h-4 w-4" />}
                                    onClick={() => {
                                        setVoidReason('');
                                        setVoidError(null);
                                        setVoidModalOpen(true);
                                    }}
                                >
                                    Anular venta
                                </Button>
                            )}
                        </div>
                    }
                />

                {/* Status Alerts */}
                {sale.status === 'voided' && (
                    <Alert
                        variant="danger"
                        title={`Venta anulada el ${formatDateTime(sale.voided_at, currency.locale)}`}
                    >
                        <p>
                            Anulada por{' '}
                            <span className="font-semibold">
                                {sale.voided_by_user?.name ?? 'Usuario autorizado'}
                            </span>
                            . Motivo: <span className="italic">«{sale.void_reason}»</span>
                        </p>
                        <p className="text-xs mt-1 opacity-85">
                            Las existencias fueron revertidas automáticamente en el kardex inmutable y este documento permanece archivado para auditoría.
                        </p>
                    </Alert>
                )}

                {sale.status === 'returned' && (
                    <Alert variant="warning" title="Venta con devolución registrada">
                        Se registraron devoluciones de mercadería con reingreso trazable en inventario y kardex.
                    </Alert>
                )}

                {/* Key Metadata Strip */}
                <StatStrip
                    columns={4}
                    items={[
                        {
                            id: 'sale-total',
                            label: 'Total de venta',
                            value: formatCurrency(sale.total, symbol),
                            subvalue: usdEstimate ? `≈ $${usdEstimate} ${currency.secondary_code}` : undefined,
                            tone: sale.status === 'voided' ? 'danger' : 'primary',
                        },
                        {
                            id: 'sale-cashier',
                            label: 'Cajero responsable',
                            value: sale.user?.name ?? 'Operador',
                            subvalue: sale.user?.email,
                            mono: false,
                        },
                        {
                            id: 'sale-branch',
                            label: 'Sucursal',
                            value: sale.branch?.name ?? branch.name,
                            subvalue: sale.branch?.code ?? undefined,
                            mono: false,
                        },
                        {
                            id: 'sale-lines',
                            label: 'Líneas vendidas',
                            value: String(items.length),
                            subvalue: `Moneda: ${sale.currency_code}`,
                        },
                    ]}
                />

                {/* Itemized Immutable Snapshots */}
                <div className="space-y-2.5">
                    <h2 className="font-display text-base font-semibold text-ink">
                        Detalle de productos
                    </h2>
                    <EditorialTable<SaleItemWithReturn>
                        columns={itemColumns}
                        data={items}
                        rowKey={(item) => item.id}
                    />
                </div>

                {/* Payments & Totals Breakdown */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    {/* Payments */}
                    <section className="rounded-xl border border-border bg-surface p-4 space-y-3">
                        <div className="flex items-center gap-2 pb-2 border-b border-border">
                            <CreditCard className="h-4 w-4 text-primary" />
                            <h3 className="font-display text-sm font-semibold text-ink">
                                Pagos registrados
                            </h3>
                        </div>
                        <div className="divide-y divide-border">
                            {payments.map((payment) => (
                                <div
                                    key={payment.id}
                                    className="py-2.5 flex items-start justify-between gap-3 text-sm"
                                >
                                    <div className="space-y-0.5">
                                        <p className="font-medium text-ink">
                                            {PAYMENT_METHOD_LABEL[payment.method] ?? payment.method}
                                        </p>
                                        {payment.reference && (
                                            <p className="text-xs font-mono-num text-ink-muted">
                                                Ref: {payment.reference}
                                            </p>
                                        )}
                                        {payment.method === 'cash' && payment.amount_received && (
                                            <p className="text-xs font-mono-num text-ink-muted">
                                                Recibido:{' '}
                                                {formatCurrency(payment.amount_received, symbol)} ·
                                                Cambio:{' '}
                                                {formatCurrency(payment.change_amount, symbol)}
                                            </p>
                                        )}
                                    </div>
                                    <span className="font-mono-num font-bold text-ink">
                                        {formatCurrency(payment.amount, symbol)}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </section>

                    {/* Totals & Notes */}
                    <section className="rounded-xl border border-border bg-surface p-4 space-y-3">
                        <h3 className="font-display text-sm font-semibold text-ink pb-2 border-b border-border">
                            Resumen financiero
                        </h3>
                        <div className="space-y-1.5 text-sm">
                            <div className="flex justify-between text-ink-muted">
                                <span>Subtotal</span>
                                <span className="font-mono-num text-ink">
                                    {formatCurrency(sale.subtotal, symbol)}
                                </span>
                            </div>
                            <div className="flex justify-between text-ink-muted">
                                <span>Descuento</span>
                                <span className="font-mono-num text-ink">
                                    -{formatCurrency(sale.discount, symbol)}
                                </span>
                            </div>
                            <div className="flex justify-between text-ink-muted">
                                <span>Impuesto</span>
                                <span className="font-mono-num text-ink">
                                    {formatCurrency(sale.tax, symbol)}
                                </span>
                            </div>
                            <div className="flex justify-between pt-2 border-t border-border text-base font-bold text-ink">
                                <span>Total</span>
                                <span className="font-mono-num">
                                    {formatCurrency(sale.total, symbol)}
                                </span>
                            </div>
                        </div>

                        {sale.notes && (
                            <div className="pt-3 border-t border-border">
                                <p className="text-xs font-semibold uppercase tracking-wider text-ink-muted mb-1">
                                    Observaciones / Historial
                                </p>
                                <p className="text-xs text-ink whitespace-pre-line bg-surface-subtle rounded-lg p-2.5 border border-border">
                                    {sale.notes}
                                </p>
                            </div>
                        )}
                    </section>
                </div>
            </div>

            {/* Thermal Receipt Reprint Modal */}
            <ReceiptPrint
                open={receiptOpen}
                sale={sale}
                business={business}
                branch={branch}
                currency={currency}
                mode="reprint"
                onClose={() => setReceiptOpen(false)}
            />

            {/* Authorized Void Sale Modal */}
            <Modal
                open={voidModalOpen}
                onClose={() => setVoidModalOpen(false)}
                preventClose={voidSubmitting}
                title={`Anular venta ${sale.sale_number}`}
                description="Esta acción es irreversible, revierte las existencias al inventario y registra un movimiento de anulación en el kardex."
                size="md"
            >
                <form onSubmit={handleVoidSubmit} className="space-y-4">
                    {voidError && (
                        <Alert variant="danger" title="No se pudo anular">
                            {voidError}
                        </Alert>
                    )}

                    <div className="flex items-start gap-2.5 rounded-lg border border-warning/35 bg-warning-soft p-3 text-xs text-ink">
                        <ShieldAlert className="h-4 w-4 text-warning shrink-0 mt-0.5" />
                        <div className="space-y-1">
                            <p className="font-semibold">
                                Total a revertir: {formatCurrency(sale.total, symbol)}
                            </p>
                            <p className="text-ink-muted">
                                La venta nunca se elimina físicamente. Se marcará como anulada, se devolverán todas las cantidades al stock y si hubo pago en efectivo con caja abierta se registrará el reembolso.
                            </p>
                        </div>
                    </div>

                    <Textarea
                        label="Motivo de anulación (obligatorio)"
                        placeholder="Ej. Error de digitación en producto, cliente desistió de la compra..."
                        rows={3}
                        value={voidReason}
                        onChange={(e) => setVoidReason(e.target.value)}
                        required
                    />

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-border">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setVoidModalOpen(false)}
                            disabled={voidSubmitting}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            variant="danger"
                            loading={voidSubmitting}
                            disabled={voidReason.trim().length < 3}
                            leftIcon={<Ban className="h-4 w-4" />}
                        >
                            Confirmar anulación
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Authorized Return Sale Modal */}
            <Modal
                open={returnModalOpen}
                onClose={() => setReturnModalOpen(false)}
                preventClose={returnSubmitting}
                title={`Registrar devolución · ${sale.sale_number}`}
                description="Indique las cantidades a devolver. El stock reingresará atómicamente al inventario y kardex."
                size="lg"
            >
                <form onSubmit={handleReturnSubmit} className="space-y-4">
                    {returnError && (
                        <Alert variant="danger" title="Error en devolución">
                            {returnError}
                        </Alert>
                    )}

                    <div className="divide-y divide-border rounded-xl border border-border overflow-hidden">
                        {items.map((item) => {
                            const maxReturnable = item.returnable_quantity ?? item.quantity;
                            const isExhausted = decCompare(maxReturnable, '0.0000', 4) <= 0;

                            return (
                                <div
                                    key={item.id}
                                    className="flex flex-wrap items-center justify-between gap-3 px-3.5 py-2.5 bg-surface text-sm"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium text-ink truncate">
                                            {item.product_name_snapshot}
                                        </p>
                                        <p className="text-xs font-mono-num text-ink-muted">
                                            {item.sku_snapshot} · Vendido:{' '}
                                            {formatQuantity(item.quantity, 4)}{' '}
                                            {item.unit_name_snapshot} · Disponible para devolver:{' '}
                                            <span className="font-semibold text-ink">
                                                {formatQuantity(maxReturnable, 4)}
                                            </span>
                                        </p>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        <input
                                            type="number"
                                            step="any"
                                            min="0"
                                            max={formatQuantity(maxReturnable, 4)}
                                            disabled={isExhausted}
                                            placeholder="0"
                                            value={returnQtys[item.id] ?? ''}
                                            onChange={(e) =>
                                                setReturnQtys((prev) => ({
                                                    ...prev,
                                                    [item.id]: e.target.value,
                                                }))
                                            }
                                            className="w-24 h-8 rounded-lg border border-border bg-surface-subtle px-2.5 text-right font-mono-num text-xs font-semibold text-ink focus:outline-none focus:border-primary disabled:opacity-50"
                                        />
                                        {!isExhausted && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setReturnQtys((prev) => ({
                                                        ...prev,
                                                        [item.id]: formatQuantity(maxReturnable, 4),
                                                    }))
                                                }
                                                className="text-xs font-medium text-primary hover:underline"
                                            >
                                                Todo
                                            </button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="flex items-center justify-between rounded-lg border border-border bg-surface-subtle px-3.5 py-2.5 text-sm">
                        <span className="text-ink-muted flex items-center gap-1.5">
                            <AlertTriangle className="h-4 w-4 text-warning" />
                            Monto estimado a reembolsar
                        </span>
                        <span className="font-mono-num text-base font-bold text-ink">
                            {formatCurrency(estimatedReturnRefund, symbol)}
                        </span>
                    </div>

                    <Textarea
                        label="Motivo de la devolución (obligatorio)"
                        placeholder="Ej. Producto defectuoso, empaque dañado, cambio solicitado por cliente..."
                        rows={2}
                        value={returnReason}
                        onChange={(e) => setReturnReason(e.target.value)}
                        required
                    />

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-border">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setReturnModalOpen(false)}
                            disabled={returnSubmitting}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={returnSubmitting}
                            disabled={returnReason.trim().length < 3}
                            leftIcon={<RotateCcw className="h-4 w-4" />}
                        >
                            Confirmar devolución
                        </Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
