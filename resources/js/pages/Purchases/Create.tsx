import { useMemo, useRef, useState, type FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Calculator,
    CheckCircle2,
    Package,
    PackageCheck,
    Plus,
    Save,
    Search,
    Trash2,
} from 'lucide-react';
import { AppLayout } from '@/layouts';
import {
    Alert,
    Badge,
    Button,
    FormSection,
    Input,
    Modal,
    PageHeader,
    Select,
    Textarea,
} from '@/components';
import { usePermission } from '@/hooks/usePermission';
import { generateIdempotencyKey } from '@/services/api';
import { formatCurrency, formatNumber, formatQuantity } from '@/services/format';
import type { PageProps } from '@/types';
import { decAdd, decCompare, decDiv, decMul, decSub } from './decimal';

interface SupplierOption {
    id: number;
    name: string;
    tax_id: string | null;
    contact_name: string | null;
    phone: string | null;
}

interface BranchOption {
    id: number;
    code: string;
    name: string;
    is_main: boolean;
}

interface UnitMini {
    id: number;
    name: string;
    abbreviation: string;
}

interface ProductUnitOption {
    id: number;
    product_id: number;
    unit_id: number;
    conversion_factor: string;
    barcode: string | null;
    is_purchasable: boolean;
    unit: UnitMini | null;
}

interface CatalogProduct {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    purchase_cost: string;
    sale_price: string;
    current_stock: string;
    base_unit: UnitMini | null;
    product_units: ProductUnitOption[];
}

interface PurchasesCreateProps {
    suppliers: SupplierOption[];
    branches: BranchOption[];
    products: CatalogProduct[];
    defaultBranchId: number;
    defaultSupplierId: number | null;
    today: string;
    [key: string]: unknown;
}

interface DraftLine {
    key: string;
    product_id: number;
    product_unit_id: string; // '' for base unit, or numeric ID string
    quantity: string;
    unit_cost: string;
    discount: string;
    tax: string;
}

interface ComputedLine {
    line: DraftLine;
    product: CatalogProduct;
    selectedUnit: ProductUnitOption | null;
    conversionFactor: string;
    baseQuantity: string;
    grossLine: string;
    lineTotal: string;
    baseUnitCost: string;
    baseAbbr: string;
    unitLabel: string;
}

export default function PurchasesCreate({
    suppliers,
    branches,
    products,
    defaultBranchId,
    defaultSupplierId,
    today,
}: PurchasesCreateProps) {
    const { currency, errors = {} } = usePage<PageProps>().props;
    const { can } = usePermission();
    const canReceive = can('purchases.receive');

    const idempotencyKeyRef = useRef<string>(generateIdempotencyKey());
    const lineCounterRef = useRef<number>(1);

    const [supplierId, setSupplierId] = useState<string>(
        defaultSupplierId ? String(defaultSupplierId) : '',
    );
    const [branchId, setBranchId] = useState<string>(String(defaultBranchId));
    const [purchaseDate, setPurchaseDate] = useState<string>(today);
    const [supplierInvoiceNumber, setSupplierInvoiceNumber] = useState<string>('');
    const [notes, setNotes] = useState<string>('');
    const [lines, setLines] = useState<DraftLine[]>([]);

    const [productSearch, setProductSearch] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [confirmReceiveModal, setConfirmReceiveModal] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);

    const productMap = useMemo(() => {
        const map = new Map<number, CatalogProduct>();
        for (const p of products) {
            map.set(p.id, p);
        }
        return map;
    }, [products]);

    const filteredProducts = useMemo(() => {
        const q = productSearch.trim().toLowerCase();
        if (!q) {
            return products.slice(0, 8);
        }
        return products
            .filter(
                (p) =>
                    p.name.toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q) ||
                    (p.barcode && p.barcode.toLowerCase().includes(q)) ||
                    p.product_units.some((pu) => pu.barcode && pu.barcode.toLowerCase().includes(q)),
            )
            .slice(0, 10);
    }, [products, productSearch]);

    const addProductLine = (product: CatalogProduct) => {
        setClientError(null);
        // Prefer first purchasable box/pack presentation if available? Default to base unit so cost matches purchase_cost immediately, user can switch presentation with 1 click.
        const defaultUnitCost =
            decCompare(product.purchase_cost, '0', 4) > 0 ? product.purchase_cost : '0.0000';

        const newLine: DraftLine = {
            key: `line-${lineCounterRef.current++}`,
            product_id: product.id,
            product_unit_id: '',
            quantity: '1',
            unit_cost: formatNumber(defaultUnitCost, 2).replace(/,/g, ''),
            discount: '0.00',
            tax: '0.00',
        };

        setLines((prev) => [...prev, newLine]);
        setProductSearch('');
    };

    const updateLine = (key: string, patch: Partial<DraftLine>) => {
        setClientError(null);
        setLines((prev) =>
            prev.map((line) => {
                if (line.key !== key) {
                    return line;
                }
                const next = { ...line, ...patch };
                // When presentation changes, auto-scale default unit cost from product's base purchase_cost
                if (patch.product_unit_id !== undefined && patch.product_unit_id !== line.product_unit_id) {
                    const product = productMap.get(line.product_id);
                    if (product) {
                        const unitOpt = product.product_units.find(
                            (pu) => String(pu.id) === patch.product_unit_id,
                        );
                        const factor = unitOpt ? unitOpt.conversion_factor : '1.0000';
                        const suggested = decMul(product.purchase_cost, factor, 2);
                        next.unit_cost = suggested;
                    }
                }
                return next;
            }),
        );
    };

    const removeLine = (key: string) => {
        setLines((prev) => prev.filter((l) => l.key !== key));
    };

    const computedLines = useMemo<ComputedLine[]>(() => {
        return lines
            .map((line) => {
                const product = productMap.get(line.product_id);
                if (!product) {
                    return null;
                }
                const selectedUnit =
                    line.product_unit_id !== ''
                        ? (product.product_units.find((pu) => String(pu.id) === line.product_unit_id) ??
                          null)
                        : null;

                const conversionFactor = selectedUnit ? selectedUnit.conversion_factor : '1.0000';
                const baseQuantity = decMul(line.quantity || '0', conversionFactor, 4);
                const grossLine = decMul(line.quantity || '0', line.unit_cost || '0', 2);
                const netBeforeTax = decSub(grossLine, line.discount || '0', 2);
                const lineTotal = decAdd(netBeforeTax, line.tax || '0', 2);
                const baseUnitCost =
                    decCompare(baseQuantity, '0', 4) > 0
                        ? decDiv(lineTotal, baseQuantity, 4)
                        : '0.0000';
                const baseAbbr = product.base_unit?.abbreviation ?? 'UND';
                const unitLabel = selectedUnit
                    ? (selectedUnit.unit?.name ?? 'Presentación')
                    : (product.base_unit?.name ?? 'Unidad base');

                return {
                    line,
                    product,
                    selectedUnit,
                    conversionFactor,
                    baseQuantity,
                    grossLine,
                    lineTotal,
                    baseUnitCost,
                    baseAbbr,
                    unitLabel,
                };
            })
            .filter((entry): entry is ComputedLine => entry !== null);
    }, [lines, productMap]);

    const totals = useMemo(() => {
        let subtotal = '0.00';
        let discount = '0.00';
        let tax = '0.00';
        let total = '0.00';
        let totalBaseUnits = '0.0000';

        for (const item of computedLines) {
            subtotal = decAdd(subtotal, item.grossLine, 2);
            discount = decAdd(discount, item.line.discount || '0', 2);
            tax = decAdd(tax, item.line.tax || '0', 2);
            total = decAdd(total, item.lineTotal, 2);
            totalBaseUnits = decAdd(totalBaseUnits, item.baseQuantity, 4);
        }

        return { subtotal, discount, tax, total, totalBaseUnits };
    }, [computedLines]);

    const validateBeforeSubmit = (): boolean => {
        if (!supplierId) {
            setClientError('Selecciona un proveedor antes de guardar la orden de compra.');
            return false;
        }
        if (computedLines.length === 0) {
            setClientError('Agrega al menos un producto a la orden de compra.');
            return false;
        }
        for (let i = 0; i < computedLines.length; i++) {
            const item = computedLines[i]!;
            if (decCompare(item.line.quantity || '0', '0', 4) <= 0) {
                setClientError(
                    `La cantidad de "${item.product.name}" debe ser mayor que cero.`,
                );
                return false;
            }
            if (decCompare(item.line.unit_cost || '0', '0', 4) < 0) {
                setClientError(
                    `El costo unitario de "${item.product.name}" no puede ser negativo.`,
                );
                return false;
            }
            if (decCompare(item.line.discount || '0', item.grossLine, 2) > 0) {
                setClientError(
                    `El descuento de "${item.product.name}" no puede superar su subtotal.`,
                );
                return false;
            }
        }
        setClientError(null);
        return true;
    };

    const submitOrder = (receiveImmediately: boolean) => {
        if (!validateBeforeSubmit()) {
            return;
        }

        setSubmitting(true);
        router.post(
            '/purchases',
            {
                supplier_id: Number(supplierId),
                branch_id: Number(branchId),
                supplier_invoice_number: supplierInvoiceNumber.trim() || null,
                purchase_date: purchaseDate,
                notes: notes.trim() || null,
                idempotency_key: idempotencyKeyRef.current,
                receive_immediately: receiveImmediately,
                items: lines.map((l) => ({
                    product_id: l.product_id,
                    product_unit_id: l.product_unit_id !== '' ? Number(l.product_unit_id) : null,
                    quantity: l.quantity || '0',
                    unit_cost: l.unit_cost || '0',
                    discount: l.discount || '0.00',
                    tax: l.tax || '0.00',
                })),
            },
            {
                onFinish: () => {
                    setSubmitting(false);
                    setConfirmReceiveModal(false);
                },
            },
        );
    };

    const handleFormSubmit = (event: FormEvent) => {
        event.preventDefault();
        submitOrder(false);
    };

    const handleOpenSaveAndReceive = () => {
        if (validateBeforeSubmit()) {
            setConfirmReceiveModal(true);
        }
    };

    const selectedBranch = branches.find((b) => String(b.id) === branchId);
    const selectedSupplier = suppliers.find((s) => String(s.id) === supplierId);

    return (
        <AppLayout title="Nueva compra">
            <form onSubmit={handleFormSubmit} className="space-y-6 pb-8">
                <PageHeader
                    title="Nueva orden de compra"
                    subtitle="Registra la mercadería solicitada a tu proveedor con conversión automática a unidades base."
                    breadcrumbs={[
                        { label: 'Inicio', href: '/dashboard' },
                        { label: 'Compras', href: '/purchases' },
                        { label: 'Nueva compra' },
                    ]}
                    actions={
                        <Link
                            href="/purchases"
                            className="inline-flex h-[var(--control-h-md)] min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-4 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                        >
                            <ArrowLeft className="h-4 w-4 text-ink-muted" strokeWidth={1.75} />
                            <span>Volver</span>
                        </Link>
                    }
                />

                <Alert variant="info" title="Control de inventario en dos pasos">
                    Al guardar como <strong>Pendiente</strong>, la orden queda registrada sin alterar el
                    stock ni el Kardex. El inventario se incrementará únicamente cuando confirmes su
                    recepción física.
                </Alert>

                {(clientError || Object.keys(errors).length > 0) && (
                    <Alert variant="danger" title="Revisa los datos de la orden">
                        {clientError ?? Object.values(errors)[0]}
                    </Alert>
                )}

                <div className="border-y border-border bg-surface px-5 py-6 sm:px-6">
                    {/* Section 1: Order Header */}
                    <FormSection
                        title="Datos del documento"
                        description="Selecciona el proveedor, la sucursal que recibirá el pedido y la referencia de factura si ya la posees."
                        columns={2}
                    >
                        <Select
                            label="Proveedor"
                            required
                            value={supplierId}
                            onChange={(e) => setSupplierId(e.target.value)}
                            error={errors.supplier_id}
                            placeholder="Seleccionar proveedor..."
                            options={suppliers.map((s) => ({
                                value: String(s.id),
                                label: s.tax_id ? `${s.name} — ${s.tax_id}` : s.name,
                            }))}
                        />

                        <Select
                            label="Sucursal destino"
                            required
                            value={branchId}
                            onChange={(e) => setBranchId(e.target.value)}
                            error={errors.branch_id}
                            options={branches.map((b) => ({
                                value: String(b.id),
                                label: `${b.code} · ${b.name}${b.is_main ? ' (Principal)' : ''}`,
                            }))}
                        />

                        <Input
                            label="Fecha de compra"
                            type="date"
                            required
                            value={purchaseDate}
                            onChange={(e) => setPurchaseDate(e.target.value)}
                            error={errors.purchase_date}
                        />

                        <Input
                            label="N° Factura del proveedor"
                            mono
                            value={supplierInvoiceNumber}
                            onChange={(e) => setSupplierInvoiceNumber(e.target.value)}
                            error={errors.supplier_invoice_number}
                            placeholder="Ej. FEMSA-905120 (opcional)"
                        />

                        <div className="md:col-span-2">
                            <Textarea
                                label="Notas u observaciones"
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                error={errors.notes}
                                placeholder="Condiciones de entrega, observaciones del pedido..."
                            />
                        </div>
                    </FormSection>

                    {/* Section 2: Product Lines */}
                    <FormSection
                        title="Detalle de productos"
                        description="Busca por nombre, SKU o código de barras. Puedes comprar por presentación (Caja, Paquete) y el sistema calcula las unidades base exactas."
                        columns={1}
                    >
                        {/* Product Search Picker */}
                        <div className="space-y-2">
                            <Input
                                label="Agregar producto a la orden"
                                value={productSearch}
                                onChange={(e) => setProductSearch(e.target.value)}
                                placeholder="Escribe nombre, SKU o código de barras para agregar..."
                                leftIcon={<Search className="h-4 w-4" strokeWidth={1.75} />}
                            />

                            {filteredProducts.length > 0 && (
                                <div className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface-subtle/40">
                                    {filteredProducts.map((product) => {
                                        const baseAbbr = product.base_unit?.abbreviation ?? 'UND';
                                        return (
                                            <div
                                                key={product.id}
                                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs transition-colors hover:bg-surface-subtle"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center gap-2">
                                                        <span className="font-medium text-ink truncate">
                                                            {product.name}
                                                        </span>
                                                        <span className="font-mono-num text-[11px] text-ink-muted">
                                                            {product.sku}
                                                        </span>
                                                        {product.product_units.length > 0 && (
                                                            <Badge variant="primary" size="sm">
                                                                +{product.product_units.length}{' '}
                                                                {product.product_units.length === 1
                                                                    ? 'presentación'
                                                                    : 'presentaciones'}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <div className="mt-0.5 flex items-center gap-3 text-[11px] text-ink-muted font-mono-num">
                                                        <span>
                                                            Stock actual: {formatQuantity(product.current_stock)}{' '}
                                                            {baseAbbr}
                                                        </span>
                                                        <span>
                                                            Últ. costo:{' '}
                                                            {formatCurrency(
                                                                product.purchase_cost,
                                                                currency.symbol,
                                                                currency.decimals,
                                                            )}
                                                            /{baseAbbr}
                                                        </span>
                                                    </div>
                                                </div>

                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    leftIcon={<Plus className="h-3.5 w-3.5" />}
                                                    onClick={() => addProductLine(product)}
                                                >
                                                    Agregar
                                                </Button>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>

                        {/* Added Lines List */}
                        {computedLines.length === 0 ? (
                            <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-border bg-surface-subtle/40 px-6 py-10 text-center">
                                <Package className="h-7 w-7 text-ink-subtle" strokeWidth={1.5} />
                                <p className="mt-2 text-sm font-medium text-ink">
                                    Aún no has agregado productos
                                </p>
                                <p className="mt-1 text-xs text-ink-muted">
                                    Selecciona productos del buscador superior para armar la orden de compra.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y divide-border rounded-lg border border-border bg-surface">
                                {computedLines.map((item, idx) => {
                                    const {
                                        line,
                                        product,
                                        selectedUnit,
                                        conversionFactor,
                                        baseQuantity,
                                        lineTotal,
                                        baseUnitCost,
                                        baseAbbr,
                                        unitLabel,
                                    } = item;

                                    const unitOptions = [
                                        {
                                            value: '',
                                            label: `${product.base_unit?.name ?? 'Unidad'} (${baseAbbr}) — Base (1×)`,
                                        },
                                        ...product.product_units.map((pu) => ({
                                            value: String(pu.id),
                                            label: `${pu.unit?.name ?? 'Presentación'} (${pu.unit?.abbreviation ?? 'PRES'}) — ${formatQuantity(pu.conversion_factor)} ${baseAbbr}`,
                                        })),
                                    ];

                                    return (
                                        <div key={line.key} className="space-y-3 p-4">
                                            {/* Line Header */}
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-mono-num text-xs text-ink-subtle">
                                                            #{idx + 1}
                                                        </span>
                                                        <span className="font-medium text-ink">
                                                            {product.name}
                                                        </span>
                                                        <span className="font-mono-num text-xs text-ink-muted">
                                                            REF: {product.sku}
                                                        </span>
                                                    </div>

                                                    {/* Live Presentation Conversion Pill */}
                                                    <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                                        <span className="inline-flex items-center gap-1 rounded bg-primary-soft px-2 py-0.5 font-mono-num text-[11px] font-medium text-primary dark:text-ink">
                                                            {selectedUnit ? (
                                                                <>
                                                                    1 {unitLabel} ={' '}
                                                                    {formatQuantity(conversionFactor)}{' '}
                                                                    {baseAbbr}
                                                                    <ArrowRight className="h-3 w-3" />+
                                                                    {formatQuantity(baseQuantity)}{' '}
                                                                    {baseAbbr} base
                                                                </>
                                                            ) : (
                                                                <>
                                                                    +{formatQuantity(baseQuantity)}{' '}
                                                                    {baseAbbr} base
                                                                </>
                                                            )}
                                                        </span>
                                                        <span className="font-mono-num text-[11px] text-ink-muted">
                                                            Costo base:{' '}
                                                            <strong className="text-ink">
                                                                {currency.symbol}{' '}
                                                                {formatNumber(baseUnitCost, 4)}
                                                            </strong>{' '}
                                                            / {baseAbbr}
                                                        </span>
                                                    </div>
                                                </div>

                                                <button
                                                    type="button"
                                                    onClick={() => removeLine(line.key)}
                                                    className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-danger-soft hover:text-danger"
                                                    aria-label={`Quitar ${product.name}`}
                                                >
                                                    <Trash2 className="h-4 w-4" strokeWidth={1.75} />
                                                </button>
                                            </div>

                                            {/* Line Inputs Grid */}
                                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-12">
                                                <div className="col-span-2 sm:col-span-4">
                                                    <Select
                                                        label="Presentación"
                                                        size="sm"
                                                        value={line.product_unit_id}
                                                        onChange={(e) =>
                                                            updateLine(line.key, {
                                                                product_unit_id: e.target.value,
                                                            })
                                                        }
                                                        error={errors[`items.${idx}.product_unit_id`]}
                                                        options={unitOptions}
                                                    />
                                                </div>

                                                <div className="col-span-1 sm:col-span-2">
                                                    <Input
                                                        label="Cantidad"
                                                        size="sm"
                                                        mono
                                                        type="number"
                                                        step="any"
                                                        min="0.0001"
                                                        required
                                                        value={line.quantity}
                                                        onChange={(e) =>
                                                            updateLine(line.key, {
                                                                quantity: e.target.value,
                                                            })
                                                        }
                                                        error={errors[`items.${idx}.quantity`]}
                                                    />
                                                </div>

                                                <div className="col-span-1 sm:col-span-2">
                                                    <Input
                                                        label={`Costo / ${selectedUnit ? selectedUnit.unit?.abbreviation ?? 'Pres.' : baseAbbr}`}
                                                        size="sm"
                                                        mono
                                                        type="number"
                                                        step="any"
                                                        min="0"
                                                        required
                                                        prefix={currency.symbol}
                                                        value={line.unit_cost}
                                                        onChange={(e) =>
                                                            updateLine(line.key, {
                                                                unit_cost: e.target.value,
                                                            })
                                                        }
                                                        error={errors[`items.${idx}.unit_cost`]}
                                                    />
                                                </div>

                                                <div className="col-span-1 sm:col-span-2">
                                                    <Input
                                                        label="Descuento"
                                                        size="sm"
                                                        mono
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        prefix={currency.symbol}
                                                        value={line.discount}
                                                        onChange={(e) =>
                                                            updateLine(line.key, {
                                                                discount: e.target.value,
                                                            })
                                                        }
                                                        error={errors[`items.${idx}.discount`]}
                                                    />
                                                </div>

                                                <div className="col-span-1 sm:col-span-2">
                                                    <Input
                                                        label="Impuesto"
                                                        size="sm"
                                                        mono
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        prefix={currency.symbol}
                                                        value={line.tax}
                                                        onChange={(e) =>
                                                            updateLine(line.key, {
                                                                tax: e.target.value,
                                                            })
                                                        }
                                                        error={errors[`items.${idx}.tax`]}
                                                    />
                                                </div>
                                            </div>

                                            {/* Line Total Strip */}
                                            <div className="flex items-center justify-end gap-2 border-t border-border/60 pt-2 text-xs">
                                                <span className="text-ink-muted">Total línea:</span>
                                                <span className="font-mono-num text-sm font-semibold text-ink">
                                                    {formatCurrency(
                                                        lineTotal,
                                                        currency.symbol,
                                                        currency.decimals,
                                                    )}
                                                </span>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </FormSection>
                </div>

                {/* Order Totals & Action Footer */}
                <section className="grid grid-cols-1 gap-6 border-y border-border bg-surface p-5 sm:p-6 lg:grid-cols-12">
                    <div className="space-y-2 lg:col-span-7">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                            <Calculator className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Resumen operativo</span>
                        </div>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 pt-1">
                            <div className="rounded-lg border border-border bg-surface-subtle px-3 py-2.5">
                                <span className="text-[11px] uppercase tracking-wide text-ink-muted">
                                    Líneas
                                </span>
                                <p className="mt-0.5 font-mono-num text-base font-semibold text-ink">
                                    {computedLines.length}
                                </p>
                            </div>
                            <div className="rounded-lg border border-border bg-surface-subtle px-3 py-2.5">
                                <span className="text-[11px] uppercase tracking-wide text-ink-muted">
                                    Unidades base
                                </span>
                                <p className="mt-0.5 font-mono-num text-base font-semibold text-primary">
                                    +{formatQuantity(totals.totalBaseUnits)}
                                </p>
                            </div>
                            <div className="col-span-2 sm:col-span-1 rounded-lg border border-border bg-surface-subtle px-3 py-2.5">
                                <span className="text-[11px] uppercase tracking-wide text-ink-muted">
                                    Estado inicial
                                </span>
                                <div className="mt-1">
                                    <Badge variant="warning" dot size="sm">
                                        Pendiente
                                    </Badge>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-2 lg:col-span-5 lg:border-l lg:border-border lg:pl-6">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-ink-muted">Subtotal</span>
                            <span className="font-mono-num text-ink">
                                {formatCurrency(totals.subtotal, currency.symbol, currency.decimals)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-ink-muted">Descuento</span>
                            <span className="font-mono-num text-ink">
                                -{formatCurrency(totals.discount, currency.symbol, currency.decimals)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-ink-muted">Impuestos</span>
                            <span className="font-mono-num text-ink">
                                {formatCurrency(totals.tax, currency.symbol, currency.decimals)}
                            </span>
                        </div>
                        <div className="flex items-baseline justify-between border-t border-border pt-3">
                            <span className="font-display text-base font-semibold text-ink">
                                Total de la orden
                            </span>
                            <span className="font-mono-num text-2xl font-bold text-ink">
                                {formatCurrency(totals.total, currency.symbol, currency.decimals)}
                            </span>
                        </div>
                    </div>
                </section>

                {/* Action Bar */}
                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                    <Link
                        href="/purchases"
                        className="inline-flex h-[var(--control-h-md)] min-h-10 items-center justify-center rounded-lg border border-border bg-surface px-4 text-sm font-medium text-ink transition-colors hover:bg-surface-subtle"
                    >
                        Cancelar
                    </Link>

                    {canReceive && (
                        <Button
                            variant="accent"
                            disabled={submitting || computedLines.length === 0}
                            leftIcon={<PackageCheck className="h-4 w-4" strokeWidth={1.75} />}
                            onClick={handleOpenSaveAndReceive}
                        >
                            Guardar y Recibir
                        </Button>
                    )}

                    <Button
                        type="submit"
                        variant="primary"
                        loading={submitting}
                        disabled={computedLines.length === 0}
                        leftIcon={<Save className="h-4 w-4" strokeWidth={1.75} />}
                    >
                        Guardar como Pendiente
                    </Button>
                </div>
            </form>

            {/* Confirm Save & Receive Immediately Modal */}
            <Modal
                open={confirmReceiveModal}
                onClose={() => !submitting && setConfirmReceiveModal(false)}
                preventClose={submitting}
                size="md"
                title="Guardar y recibir inmediatamente"
                description="La orden se creará y se ingresará de inmediato al inventario de la sucursal seleccionada."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setConfirmReceiveModal(false)}
                            disabled={submitting}
                        >
                            Cancelar
                        </Button>
                        <Button
                            variant="primary"
                            loading={submitting}
                            leftIcon={<CheckCircle2 className="h-4 w-4" />}
                            onClick={() => submitOrder(true)}
                        >
                            Confirmar e Ingresar Stock
                        </Button>
                    </>
                }
            >
                <div className="space-y-4 text-sm">
                    <Alert variant="warning" title="Impacto inmediato en stock y Kardex">
                        Se ingresarán{' '}
                        <strong className="font-mono-num">
                            +{formatQuantity(totals.totalBaseUnits)}
                        </strong>{' '}
                        unidades base en{' '}
                        <strong>{selectedBranch?.name ?? 'la sucursal activa'}</strong> del proveedor{' '}
                        <strong>{selectedSupplier?.name ?? 'seleccionado'}</strong>.
                    </Alert>

                    <div className="flex items-center justify-between rounded-lg border border-border bg-surface-subtle px-4 py-3">
                        <span className="text-ink-muted">Total a registrar</span>
                        <span className="font-mono-num text-lg font-bold text-ink">
                            {formatCurrency(totals.total, currency.symbol, currency.decimals)}
                        </span>
                    </div>
                </div>
            </Modal>
        </AppLayout>
    );
}
