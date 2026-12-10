import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    Calendar,
    CheckCircle2,
    FileText,
    History,
    MapPin,
    PackageCheck,
    Printer,
    UserRound,
    XCircle,
} from 'lucide-react';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    EditorialTable,
    Input,
    Modal,
    PageHeader,
    ProductCell,
    Textarea,
    type BadgeVariant,
    type EditorialColumn,
} from '@/components';
import { usePermission } from '@/hooks/usePermission';
import {
    formatCurrency,
    formatDate,
    formatDateTime,
    formatNumber,
    formatQuantity,
} from '@/services/format';
import type { AuditLog, PageProps, Purchase, PurchaseItem, PurchaseStatus } from '@/types';

interface PurchaseItemDetail extends PurchaseItem {
    base_unit_cost: string;
}

interface PurchaseDetail extends Omit<Purchase, 'items'> {
    items: PurchaseItemDetail[];
}

interface PurchasesShowProps {
    purchase: PurchaseDetail;
    auditLogs: AuditLog[];
    totalBaseUnits: string;
    [key: string]: unknown;
}

const STATUS_META: Record<PurchaseStatus, { label: string; variant: BadgeVariant }> = {
    pending: { label: 'Pendiente de recepción', variant: 'warning' },
    received: { label: 'Recibida en inventario', variant: 'success' },
    cancelled: { label: 'Cancelada', variant: 'danger' },
};

const AUDIT_LABELS: Record<string, { label: string; variant: BadgeVariant }> = {
    'purchase.created': { label: 'Orden creada', variant: 'info' },
    'purchase.received': { label: 'Recepción confirmada', variant: 'success' },
    'purchase.cancelled': { label: 'Orden cancelada', variant: 'danger' },
};

export default function PurchasesShow({
    purchase,
    auditLogs,
    totalBaseUnits,
}: PurchasesShowProps) {
    const { currency } = usePage<PageProps>().props;
    const { can, canAny } = usePermission();

    const canReceive = can('purchases.receive');
    const canCancel = canAny(['purchases.create', 'purchases.receive']);
    const isPending = purchase.status === 'pending';

    const [receiveModalOpen, setReceiveModalOpen] = useState(false);
    const [receiveInvoice, setReceiveInvoice] = useState(purchase.supplier_invoice_number ?? '');
    const [receiveNotes, setReceiveNotes] = useState('');
    const [receiving, setReceiving] = useState(false);

    const [cancelModalOpen, setCancelModalOpen] = useState(false);
    const [cancelReason, setCancelReason] = useState('');
    const [cancelling, setCancelling] = useState(false);

    const statusMeta = STATUS_META[purchase.status] ?? {
        label: purchase.status,
        variant: 'neutral' as BadgeVariant,
    };

    const handleConfirmReceive = () => {
        setReceiving(true);
        router.post(
            `/purchases/${purchase.id}/receive`,
            {
                supplier_invoice_number: receiveInvoice.trim() || undefined,
                notes: receiveNotes.trim() || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReceiveModalOpen(false);
                    setReceiveNotes('');
                },
                onFinish: () => setReceiving(false),
            },
        );
    };

    const handleConfirmCancel = () => {
        setCancelling(true);
        router.post(
            `/purchases/${purchase.id}/cancel`,
            {
                reason: cancelReason.trim() || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCancelModalOpen(false);
                    setCancelReason('');
                },
                onFinish: () => setCancelling(false),
            },
        );
    };

    const columns: EditorialColumn<PurchaseItemDetail>[] = [
        {
            key: 'product',
            header: 'Producto',
            isPrimary: true,
            render: (item) => (
                <ProductCell
                    name={item.product?.name ?? `Producto #${item.product_id}`}
                    sku={item.product?.sku}
                    subtitle={item.product?.barcode ? `EAN: ${item.product.barcode}` : undefined}
                />
            ),
        },
        {
            key: 'presentation',
            header: 'Presentación',
            mobileLabel: 'Presentación',
            render: (item) => {
                const baseAbbr = item.product?.base_unit?.abbreviation ?? 'UND';
                if (item.product_unit) {
                    const unitName = item.product_unit.unit?.name ?? 'Presentación';
                    const unitAbbr = item.product_unit.unit?.abbreviation ?? 'PRES';
                    return (
                        <div className="space-y-0.5 text-xs">
                            <div className="font-medium text-ink">
                                {unitName} ({unitAbbr})
                            </div>
                            <Badge variant="primary" size="sm" mono>
                                1 {unitAbbr} = {formatQuantity(item.product_unit.conversion_factor)}{' '}
                                {baseAbbr}
                            </Badge>
                        </div>
                    );
                }
                return (
                    <div className="text-xs text-ink-muted">
                        {item.product?.base_unit?.name ?? 'Unidad'} ({baseAbbr}) · Base
                    </div>
                );
            },
        },
        {
            key: 'quantity',
            header: 'Cantidad',
            align: 'right',
            mono: true,
            mobileLabel: 'Cantidad',
            render: (item) => {
                const abbr =
                    item.product_unit?.unit?.abbreviation ??
                    item.product?.base_unit?.abbreviation ??
                    'UND';
                return (
                    <span className="font-mono-num font-medium text-ink">
                        {formatQuantity(item.quantity)} {abbr}
                    </span>
                );
            },
        },
        {
            key: 'base_quantity',
            header: 'Equivalencia base',
            align: 'right',
            mono: true,
            mobileLabel: 'Stock base',
            render: (item) => {
                const baseAbbr = item.product?.base_unit?.abbreviation ?? 'UND';
                return (
                    <span className="font-mono-num font-semibold text-primary">
                        +{formatQuantity(item.base_quantity)} {baseAbbr}
                    </span>
                );
            },
        },
        {
            key: 'unit_cost',
            header: 'Costo unit.',
            align: 'right',
            mono: true,
            mobileLabel: 'Costo unit.',
            render: (item) => (
                <div className="text-right font-mono-num">
                    <div className="text-ink">
                        {formatCurrency(item.unit_cost, currency.symbol, currency.decimals)}
                    </div>
                    <div className="text-[11px] text-ink-muted">
                        {currency.symbol} {formatNumber(item.base_unit_cost, 4)} /{' '}
                        {item.product?.base_unit?.abbreviation ?? 'UND'}
                    </div>
                </div>
            ),
        },
        {
            key: 'adjustments',
            header: 'Desc. / Imp.',
            align: 'right',
            mono: true,
            hideOnMobile: true,
            render: (item) => {
                const hasDiscount = Number(item.discount) > 0;
                const hasTax = Number(item.tax) > 0;
                if (!hasDiscount && !hasTax) {
                    return <span className="text-ink-subtle">—</span>;
                }
                return (
                    <div className="text-right font-mono-num text-xs">
                        {hasDiscount && (
                            <div className="text-danger">
                                -{formatCurrency(item.discount, currency.symbol, currency.decimals)}
                            </div>
                        )}
                        {hasTax && (
                            <div className="text-ink-muted">
                                +{formatCurrency(item.tax, currency.symbol, currency.decimals)}
                            </div>
                        )}
                    </div>
                );
            },
        },
        {
            key: 'line_total',
            header: 'Total línea',
            align: 'right',
            mono: true,
            isPrimaryMetric: true,
            render: (item) => (
                <span className="font-mono-num font-semibold text-ink">
                    {formatCurrency(item.line_total, currency.symbol, currency.decimals)}
                </span>
            ),
        },
    ];

    return (
        <AppLayout title={purchase.purchase_number}>
            <div className="space-y-6">
                <PageHeader
                    title={purchase.purchase_number}
                    subtitle={
                        purchase.supplier
                            ? `Orden de compra a ${purchase.supplier.name}`
                            : 'Detalle de orden de compra'
                    }
                    breadcrumbs={[
                        { label: 'Inicio', href: '/dashboard' },
                        { label: 'Compras', href: '/purchases' },
                        { label: purchase.purchase_number },
                    ]}
                    meta={
                        <Badge variant={statusMeta.variant} dot>
                            {statusMeta.label}
                        </Badge>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2 no-print">
                            <Link
                                href="/purchases"
                                className="inline-flex h-[var(--control-h-md)] min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-3.5 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                            >
                                <ArrowLeft className="h-4 w-4 text-ink-muted" strokeWidth={1.75} />
                                <span>Volver</span>
                            </Link>

                            <Button
                                variant="outline"
                                leftIcon={<Printer className="h-4 w-4" strokeWidth={1.75} />}
                                onClick={() => window.print()}
                            >
                                Imprimir
                            </Button>

                            {isPending && canCancel && (
                                <Button
                                    variant="outline"
                                    className="border-danger-border text-danger hover:bg-danger-soft"
                                    leftIcon={<XCircle className="h-4 w-4" strokeWidth={1.75} />}
                                    onClick={() => setCancelModalOpen(true)}
                                >
                                    Cancelar orden
                                </Button>
                            )}

                            {isPending && canReceive && (
                                <Button
                                    variant="primary"
                                    leftIcon={<PackageCheck className="h-4 w-4" strokeWidth={1.75} />}
                                    onClick={() => {
                                        setReceiveInvoice(purchase.supplier_invoice_number ?? '');
                                        setReceiveModalOpen(true);
                                    }}
                                >
                                    Confirmar Recepción e Ingresar a Inventario
                                </Button>
                            )}
                        </div>
                    }
                />

                {/* Status Context Banner */}
                {purchase.status === 'pending' && (
                    <Alert
                        variant="warning"
                        title="Pendiente de recepción — Stock aún no afectado"
                        action={
                            canReceive ? (
                                <Button
                                    variant="primary"
                                    size="sm"
                                    leftIcon={<PackageCheck className="h-3.5 w-3.5" />}
                                    onClick={() => setReceiveModalOpen(true)}
                                >
                                    Recibir ahora
                                </Button>
                            ) : undefined
                        }
                    >
                        Esta orden contiene{' '}
                        <strong className="font-mono-num">
                            {purchase.items.length} líneas (+{formatQuantity(totalBaseUnits)} unidades
                            base)
                        </strong>{' '}
                        en espera. Ningún saldo ni Kardex ha sido modificado todavía.
                    </Alert>
                )}

                {purchase.status === 'received' && (
                    <Alert variant="success" title="Mercadería recibida e ingresada al inventario">
                        Confirmada por{' '}
                        <strong>{purchase.received_by_user?.name ?? 'Usuario autorizado'}</strong> el{' '}
                        <strong className="font-mono-num">
                            {formatDateTime(purchase.received_at)}
                        </strong>
                        . Se actualizaron los saldos de inventario, el costo promedio ponderado, el
                        último costo de compra y los registros inmutables de Kardex.
                    </Alert>
                )}

                {purchase.status === 'cancelled' && (
                    <Alert variant="neutral" title="Orden de compra cancelada">
                        Esta orden fue cancelada antes de ser recibida y no generó movimientos de
                        inventario ni de Kardex.
                    </Alert>
                )}

                {/* Document Metadata Strip */}
                <section className="grid grid-cols-1 divide-y divide-border border-y border-border bg-surface sm:grid-cols-2 sm:divide-y-0 sm:divide-x lg:grid-cols-4">
                    <div className="space-y-1 p-4 sm:p-5">
                        <div className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-muted">
                            <Building2 className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Proveedor</span>
                        </div>
                        <p className="font-medium text-ink">{purchase.supplier?.name ?? '—'}</p>
                        {purchase.supplier?.tax_id && (
                            <p className="font-mono-num text-xs text-ink-muted">
                                RUC: {purchase.supplier.tax_id}
                            </p>
                        )}
                        {purchase.supplier?.phone && (
                            <p className="font-mono-num text-xs text-ink-muted">
                                {purchase.supplier.phone}
                            </p>
                        )}
                    </div>

                    <div className="space-y-1 p-4 sm:p-5">
                        <div className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-muted">
                            <MapPin className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Sucursal destino</span>
                        </div>
                        <p className="font-medium text-ink">{purchase.branch?.name ?? '—'}</p>
                        {purchase.branch?.code && (
                            <p className="font-mono-num text-xs text-ink-muted">
                                Código: {purchase.branch.code}
                            </p>
                        )}
                    </div>

                    <div className="space-y-1 p-4 sm:p-5">
                        <div className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-muted">
                            <Calendar className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Fecha y factura</span>
                        </div>
                        <p className="font-medium text-ink">{formatDate(purchase.purchase_date)}</p>
                        <p className="font-mono-num text-xs text-ink-muted">
                            Factura:{' '}
                            {purchase.supplier_invoice_number ? (
                                <span className="font-medium text-ink">
                                    {purchase.supplier_invoice_number}
                                </span>
                            ) : (
                                'No registrada'
                            )}
                        </p>
                    </div>

                    <div className="space-y-1 p-4 sm:p-5">
                        <div className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-muted">
                            <UserRound className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Responsables</span>
                        </div>
                        <p className="text-xs text-ink-muted">
                            Creada por:{' '}
                            <span className="font-medium text-ink">
                                {purchase.user?.name ?? '—'}
                            </span>
                        </p>
                        <p className="text-xs text-ink-muted">
                            Recibida por:{' '}
                            <span className="font-medium text-ink">
                                {purchase.received_by_user?.name ?? 'Pendiente'}
                            </span>
                        </p>
                        {purchase.received_at && (
                            <p className="font-mono-num text-[11px] text-ink-muted">
                                {formatDateTime(purchase.received_at)}
                            </p>
                        )}
                    </div>
                </section>

                {/* Items Breakdown Table */}
                <div className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="font-display text-base font-semibold text-ink">
                            Detalle de productos ({purchase.items.length})
                        </h2>
                        <span className="font-mono-num text-xs text-ink-muted">
                            Total unidades base:{' '}
                            <strong className="text-primary">
                                +{formatQuantity(totalBaseUnits)}
                            </strong>
                        </span>
                    </div>

                    <EditorialTable<PurchaseItemDetail>
                        columns={columns}
                        data={purchase.items}
                        rowKey={(item) => item.id}
                        emptyTitle="Sin líneas registradas"
                    />
                </div>

                {/* Notes & Financial Totals */}
                <section className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <div className="space-y-4 lg:col-span-7">
                        {purchase.notes && (
                            <div className="rounded-lg border border-border bg-surface p-4">
                                <div className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                                    <FileText className="h-3.5 w-3.5" strokeWidth={1.75} />
                                    <span>Notas del documento</span>
                                </div>
                                <p className="mt-2 whitespace-pre-line text-sm text-ink">
                                    {purchase.notes}
                                </p>
                            </div>
                        )}

                        {/* Audit History */}
                        <div className="rounded-lg border border-border bg-surface p-4">
                            <div className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                                <History className="h-3.5 w-3.5" strokeWidth={1.75} />
                                <span>Trazabilidad y auditoría</span>
                            </div>

                            {auditLogs.length === 0 ? (
                                <p className="mt-2 text-xs text-ink-muted">
                                    Registrada el {formatDateTime(purchase.created_at)}.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-border">
                                    {auditLogs.map((log) => {
                                        const meta = AUDIT_LABELS[log.action] ?? {
                                            label: log.action,
                                            variant: 'neutral' as BadgeVariant,
                                        };
                                        return (
                                            <li
                                                key={log.id}
                                                className="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0 text-xs"
                                            >
                                                <div className="flex items-center gap-2">
                                                    <Badge variant={meta.variant} size="sm">
                                                        {meta.label}
                                                    </Badge>
                                                    <span className="font-medium text-ink">
                                                        {log.user?.name ?? 'Sistema'}
                                                    </span>
                                                </div>
                                                <span className="font-mono-num text-ink-muted">
                                                    {formatDateTime(log.created_at)}
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </div>
                    </div>

                    <div className="lg:col-span-5">
                        <div className="rounded-lg border border-border bg-surface p-5 space-y-2.5">
                            <h3 className="text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                                Resumen financiero
                            </h3>
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-ink-muted">Subtotal</span>
                                <span className="font-mono-num text-ink">
                                    {formatCurrency(
                                        purchase.subtotal,
                                        currency.symbol,
                                        currency.decimals,
                                    )}
                                </span>
                            </div>
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-ink-muted">Descuento</span>
                                <span className="font-mono-num text-ink">
                                    -
                                    {formatCurrency(
                                        purchase.discount,
                                        currency.symbol,
                                        currency.decimals,
                                    )}
                                </span>
                            </div>
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-ink-muted">Impuestos</span>
                                <span className="font-mono-num text-ink">
                                    {formatCurrency(purchase.tax, currency.symbol, currency.decimals)}
                                </span>
                            </div>
                            <div className="flex items-baseline justify-between border-t border-border pt-3">
                                <span className="font-display text-base font-semibold text-ink">
                                    Total
                                </span>
                                <span className="font-mono-num text-2xl font-bold text-ink">
                                    {formatCurrency(
                                        purchase.total,
                                        currency.symbol,
                                        currency.decimals,
                                    )}
                                </span>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            {/* Confirm Reception Modal */}
            <Modal
                open={receiveModalOpen}
                onClose={() => !receiving && setReceiveModalOpen(false)}
                preventClose={receiving}
                size="lg"
                title={`Confirmar Recepción — ${purchase.purchase_number}`}
                description="Verifica las cantidades base que ingresarán al inventario antes de confirmar."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setReceiveModalOpen(false)}
                            disabled={receiving}
                        >
                            Cancelar
                        </Button>
                        <Button
                            variant="primary"
                            loading={receiving}
                            leftIcon={<CheckCircle2 className="h-4 w-4" />}
                            onClick={handleConfirmReceive}
                        >
                            Confirmar Recepción e Ingresar a Inventario
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Alert variant="warning" title="Actualización atómica de inventario y Kardex">
                        Al confirmar, esta compra pasará a estado <strong>Recibida</strong> (no podrá
                        editarse, cancelarse ni eliminarse). Se ingresarán{' '}
                        <strong className="font-mono-num">+{formatQuantity(totalBaseUnits)}</strong>{' '}
                        unidades base en <strong>{purchase.branch?.name ?? 'la sucursal'}</strong>.
                    </Alert>

                    <div className="max-h-56 overflow-y-auto rounded-lg border border-border">
                        <table className="w-full border-collapse text-xs">
                            <thead>
                                <tr className="border-b border-border bg-surface-subtle text-ink-muted">
                                    <th className="px-3 py-2 text-left font-semibold">Producto</th>
                                    <th className="px-3 py-2 text-right font-semibold">
                                        Ingreso base
                                    </th>
                                    <th className="px-3 py-2 text-right font-semibold">
                                        Costo base
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {purchase.items.map((item) => {
                                    const baseAbbr =
                                        item.product?.base_unit?.abbreviation ?? 'UND';
                                    return (
                                        <tr key={item.id}>
                                            <td className="px-3 py-2">
                                                <div className="font-medium text-ink">
                                                    {item.product?.name ?? `#${item.product_id}`}
                                                </div>
                                                <div className="font-mono-num text-[11px] text-ink-muted">
                                                    {item.product?.sku}
                                                </div>
                                            </td>
                                            <td className="px-3 py-2 text-right font-mono-num font-semibold text-primary">
                                                +{formatQuantity(item.base_quantity)} {baseAbbr}
                                            </td>
                                            <td className="px-3 py-2 text-right font-mono-num text-ink">
                                                {currency.symbol}{' '}
                                                {formatNumber(item.base_unit_cost, 4)}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <Input
                        label="N° Factura del proveedor (opcional)"
                        mono
                        value={receiveInvoice}
                        onChange={(e) => setReceiveInvoice(e.target.value)}
                        placeholder="Ej. FEMSA-905120"
                    />

                    <Textarea
                        label="Observaciones de recepción (opcional)"
                        rows={2}
                        value={receiveNotes}
                        onChange={(e) => setReceiveNotes(e.target.value)}
                        placeholder="Mercadería revisada, completa y conforme."
                    />
                </div>
            </Modal>

            {/* Confirm Cancel Modal */}
            <Modal
                open={cancelModalOpen}
                onClose={() => !cancelling && setCancelModalOpen(false)}
                preventClose={cancelling}
                size="sm"
                title="Cancelar orden de compra"
                description="Esta acción marcará la orden como cancelada. No se afectará ningún saldo de inventario."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setCancelModalOpen(false)}
                            disabled={cancelling}
                        >
                            Volver
                        </Button>
                        <Button
                            variant="danger"
                            loading={cancelling}
                            leftIcon={<XCircle className="h-4 w-4" />}
                            onClick={handleConfirmCancel}
                        >
                            Sí, cancelar orden
                        </Button>
                    </>
                }
            >
                <div className="space-y-3">
                    <p className="text-sm text-ink">
                        ¿Confirmas que deseas cancelar la orden pendiente{' '}
                        <span className="font-mono-num font-semibold">
                            {purchase.purchase_number}
                        </span>
                        ?
                    </p>
                    <Textarea
                        label="Motivo de cancelación (opcional)"
                        rows={2}
                        value={cancelReason}
                        onChange={(e) => setCancelReason(e.target.value)}
                        placeholder="Ej. Proveedor sin disponibilidad, orden duplicada..."
                    />
                </div>
            </Modal>
        </AppLayout>
    );
}
