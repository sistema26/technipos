import { useEffect, useMemo, type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Package } from 'lucide-react';
import type { SharedPageProps } from '@/types';
import {
    Alert,
    Badge,
    Button,
    Drawer,
    Input,
    Textarea,
} from '@/components';
import {
    formatCurrency,
    formatQuantity,
    toNumber,
} from '@/services/format';
import { cn } from '@/services/cn';

export interface InventoryRow {
    balance_id: number | null;
    branch_id: number;
    product_id: number;
    sku: string;
    barcode: string | null;
    name: string;
    image_url: string | null;
    is_active: boolean;
    category_name: string | null;
    unit_abbreviation: string;
    unit_name: string;
    quantity: string;
    reserved_quantity: string;
    available_quantity: string;
    minimum_stock: string;
    average_cost: string;
    purchase_cost: string;
    sale_price: string;
    stock_value: string;
    stock_status: 'ok' | 'low' | 'out';
    updated_at: string | null;
}

export interface AdjustStockDrawerProps {
    open: boolean;
    item: InventoryRow | null;
    onClose: () => void;
}

const QUICK_REASONS_IN = [
    'Conteo físico — sobrante encontrado',
    'Inventario inicial de apertura',
    'Corrección de ingreso pendiente',
];

const QUICK_REASONS_OUT = [
    'Conteo físico — faltante detectado',
    'Merma / producto dañado o vencido',
    'Consumo interno del kiosco',
];

export function AdjustStockDrawer({
    open,
    item,
    onClose,
}: AdjustStockDrawerProps) {
    const { business, branch, currency } = usePage<SharedPageProps>().props;

    const form = useForm({
        product_id: 0,
        branch_id: branch?.id ?? undefined as number | undefined,
        movement_type: 'adjustment_in' as 'adjustment_in' | 'adjustment_out',
        quantity: '',
        unit_cost: '',
        notes: '',
    });

    useEffect(() => {
        if (!open || !item) {
            return;
        }
        form.clearErrors();
        form.setData({
            product_id: item.product_id,
            branch_id: item.branch_id,
            movement_type: 'adjustment_in',
            quantity: '',
            unit_cost: item.average_cost ? String(Number(item.average_cost)) : '',
            notes: '',
        });
    }, [open, item]);

    const currentQty = toNumber(item?.quantity, 0);
    const deltaQty = Math.max(0, toNumber(form.data.quantity, 0));
    const isInbound = form.data.movement_type === 'adjustment_in';

    const projectedQty = useMemo(() => {
        if (!item) {
            return 0;
        }
        return isInbound ? currentQty + deltaQty : currentQty - deltaQty;
    }, [item, currentQty, deltaQty, isInbound]);

    const willGoNegative = !isInbound && projectedQty < 0;
    const allowNegative = Boolean(business?.allow_negative_stock);

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (!item) {
            return;
        }

        form.post('/inventory/adjust', {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
        });
    };

    const formId = 'technipos-adjust-stock-form';
    const quickReasons = isInbound ? QUICK_REASONS_IN : QUICK_REASONS_OUT;

    return (
        <Drawer
            open={open}
            onClose={onClose}
            size="md"
            title="Ajustar inventario"
            description="Cada ajuste genera un registro inmutable en el Kardex y en la bitácora de auditoría."
            footer={
                <>
                    <Button variant="ghost" onClick={onClose} disabled={form.processing}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form={formId}
                        variant={isInbound ? 'primary' : 'accent'}
                        loading={form.processing}
                        disabled={!item || (willGoNegative && !allowNegative)}
                    >
                        {isInbound ? 'Registrar entrada' : 'Registrar salida'}
                    </Button>
                </>
            }
        >
            {item && (
                <form id={formId} onSubmit={handleSubmit} className="space-y-5">
                    {/* Product Context Header */}
                    <div className="flex items-start gap-3 rounded-lg border border-border bg-surface-subtle p-3.5">
                        <div className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-md border border-border bg-surface">
                            {item.image_url ? (
                                <img
                                    src={item.image_url}
                                    alt={item.name}
                                    className="h-full w-full object-cover"
                                />
                            ) : (
                                <Package className="h-5 w-5 text-ink-subtle" strokeWidth={1.6} />
                            )}
                        </div>
                        <div className="min-w-0 flex-1 space-y-1">
                            <p className="truncate font-medium text-ink">{item.name}</p>
                            <div className="flex flex-wrap items-center gap-2 text-xs text-ink-muted">
                                <span className="font-mono-num uppercase">REF: {item.sku}</span>
                                {branch?.name && (
                                    <Badge variant="neutral" size="sm">
                                        {branch.name}
                                    </Badge>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-xs">
                                <span className="text-ink-muted">
                                    Existencia actual:{' '}
                                    <strong className="font-mono-num text-ink">
                                        {formatQuantity(item.quantity)} {item.unit_abbreviation}
                                    </strong>
                                </span>
                                <span className="text-ink-muted">
                                    Costo prom.:{' '}
                                    <strong className="font-mono-num text-ink">
                                        {formatCurrency(item.average_cost, currency.symbol, currency.decimals)}
                                    </strong>
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Movement Type Selector */}
                    <div className="space-y-1.5">
                        <label className="block text-xs font-medium tracking-wide text-ink-muted">
                            Tipo de ajuste <span className="text-danger">*</span>
                        </label>
                        <div className="grid grid-cols-2 gap-2.5">
                            <button
                                type="button"
                                onClick={() => form.setData('movement_type', 'adjustment_in')}
                                className={cn(
                                    'flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium transition-colors',
                                    isInbound
                                        ? 'border-primary bg-primary text-primary-fg'
                                        : 'border-border bg-surface text-ink hover:bg-surface-subtle',
                                )}
                            >
                                <ArrowDownLeft className="h-4 w-4" />
                                <span>Entrada (+)</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => form.setData('movement_type', 'adjustment_out')}
                                className={cn(
                                    'flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium transition-colors',
                                    !isInbound
                                        ? 'border-accent bg-accent text-accent-fg'
                                        : 'border-border bg-surface text-ink hover:bg-surface-subtle',
                                )}
                            >
                                <ArrowUpRight className="h-4 w-4" />
                                <span>Salida (-)</span>
                            </button>
                        </div>
                        {form.errors.movement_type && (
                            <p className="text-xs text-danger">{form.errors.movement_type}</p>
                        )}
                    </div>

                    {/* Quantity & Unit Cost */}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Input
                            label="Cantidad"
                            required
                            mono
                            type="number"
                            step="0.0001"
                            min="0.0001"
                            placeholder="0"
                            suffix={item.unit_abbreviation}
                            value={form.data.quantity}
                            onChange={(e) => form.setData('quantity', e.target.value)}
                            error={form.errors.quantity}
                        />
                        <Input
                            label="Costo unitario"
                            mono
                            type="number"
                            step="0.0001"
                            min="0"
                            prefix={currency.symbol}
                            value={form.data.unit_cost}
                            onChange={(e) => form.setData('unit_cost', e.target.value)}
                            hint={
                                isInbound
                                    ? 'Actualiza costo promedio ponderado'
                                    : 'Costo de referencia para Kardex'
                            }
                            error={form.errors.unit_cost}
                        />
                    </div>

                    {/* Live Projection Strip */}
                    <div className="grid grid-cols-3 divide-x divide-border rounded-lg border border-border bg-surface-subtle text-center">
                        <div className="px-2 py-2.5">
                            <p className="text-[10px] font-medium uppercase tracking-wider text-ink-muted">
                                Actual
                            </p>
                            <p className="mt-0.5 font-mono-num text-sm font-semibold text-ink">
                                {formatQuantity(currentQty)}
                            </p>
                        </div>
                        <div className="px-2 py-2.5">
                            <p className="text-[10px] font-medium uppercase tracking-wider text-ink-muted">
                                Ajuste
                            </p>
                            <p
                                className={cn(
                                    'mt-0.5 font-mono-num text-sm font-semibold',
                                    isInbound ? 'text-success' : 'text-danger',
                                )}
                            >
                                {deltaQty > 0
                                    ? `${isInbound ? '+' : '-'}${formatQuantity(deltaQty)}`
                                    : '0'}
                            </p>
                        </div>
                        <div className="px-2 py-2.5">
                            <p className="text-[10px] font-medium uppercase tracking-wider text-ink-muted">
                                Nuevo saldo
                            </p>
                            <p
                                className={cn(
                                    'mt-0.5 font-mono-num text-sm font-semibold',
                                    projectedQty < 0
                                        ? 'text-danger'
                                        : projectedQty === 0
                                          ? 'text-warning'
                                          : 'text-ink',
                                )}
                            >
                                {formatQuantity(projectedQty)}
                            </p>
                        </div>
                    </div>

                    {willGoNegative && !allowNegative && (
                        <Alert variant="danger" title="Stock insuficiente">
                            La salida solicitada supera la existencia disponible (
                            {formatQuantity(item.available_quantity)} {item.unit_abbreviation}). Este
                            negocio no permite inventario negativo.
                        </Alert>
                    )}

                    {/* Reason / Notes */}
                    <div className="space-y-2">
                        <Textarea
                            label="Motivo del ajuste"
                            required
                            rows={3}
                            placeholder="Describe la causa del ajuste (conteo físico, merma, daño, corrección)..."
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            error={form.errors.notes}
                        />
                        <div className="flex flex-wrap gap-1.5">
                            {quickReasons.map((reason) => (
                                <button
                                    key={reason}
                                    type="button"
                                    onClick={() => form.setData('notes', reason)}
                                    className="rounded-md border border-border bg-surface-subtle px-2 py-1 text-[11px] text-ink-muted transition-colors hover:border-primary/40 hover:text-ink"
                                >
                                    {reason}
                                </button>
                            ))}
                        </div>
                    </div>
                </form>
            )}
        </Drawer>
    );
}
