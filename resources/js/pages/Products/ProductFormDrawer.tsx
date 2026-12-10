import { useEffect, useMemo, useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    ImagePlus,
    Layers,
    Lock,
    Package,
    Plus,
    Trash2,
    X,
} from 'lucide-react';
import type { Category, Product, SharedPageProps, Unit } from '@/types';
import {
    Alert,
    Badge,
    Button,
    Drawer,
    Input,
    Select,
    Textarea,
} from '@/components';
import { usePermission } from '@/hooks/usePermission';
import { formatCurrency, formatPercent, toNumber } from '@/services/format';
import { cn } from '@/services/cn';

export interface ProductCatalogRow extends Product {
    margin_percent?: string;
}

export interface CategoryOptionItem extends Category {
    children_count?: number;
}

export interface UnitOptionItem extends Unit {
    base_products_count?: number;
    product_units_count?: number;
}

interface PresentationDraft {
    key: string;
    unit_id: string;
    conversion_factor: string;
    barcode: string;
    sale_price: string;
    is_sellable: boolean;
    is_purchasable: boolean;
}

export interface ProductFormDrawerProps {
    open: boolean;
    product: ProductCatalogRow | null;
    categories: CategoryOptionItem[];
    units: UnitOptionItem[];
    onClose: () => void;
}

function buildCategoryLabel(cat: CategoryOptionItem): string {
    return cat.parent ? `${cat.parent.name} / ${cat.name}` : cat.name;
}

export function ProductFormDrawer({
    open,
    product,
    categories,
    units,
    onClose,
}: ProductFormDrawerProps) {
    const { currency } = usePage<SharedPageProps>().props;
    const { can } = usePermission();

    const isEditing = product !== null;
    const canEditPrice = !isEditing || can('products.edit_price');

    const [sku, setSku] = useState('');
    const [barcode, setBarcode] = useState('');
    const [name, setName] = useState('');
    const [description, setDescription] = useState('');
    const [categoryId, setCategoryId] = useState('');
    const [baseUnitId, setBaseUnitId] = useState('');
    const [purchaseCost, setPurchaseCost] = useState('0.00');
    const [salePrice, setSalePrice] = useState('0.00');
    const [minimumStock, setMinimumStock] = useState('0');
    const [isActive, setIsActive] = useState(true);
    const [presentations, setPresentations] = useState<PresentationDraft[]>([]);

    const [imageFile, setImageFile] = useState<File | null>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const [removeImage, setRemoveImage] = useState(false);

    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const fileInputRef = useRef<HTMLInputElement | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        setErrors({});
        setProcessing(false);
        setImageFile(null);
        setRemoveImage(false);

        if (product) {
            setSku(product.sku ?? '');
            setBarcode(product.barcode ?? '');
            setName(product.name ?? '');
            setDescription(product.description ?? '');
            setCategoryId(product.category_id ? String(product.category_id) : '');
            setBaseUnitId(product.base_unit_id ? String(product.base_unit_id) : '');
            setPurchaseCost(product.purchase_cost ? String(Number(product.purchase_cost)) : '0');
            setSalePrice(product.sale_price ?? '0.00');
            setMinimumStock(product.minimum_stock ? String(Number(product.minimum_stock)) : '0');
            setIsActive(Boolean(product.is_active));
            setImagePreview(product.image_url ?? null);

            const existingUnits = product.product_units ?? product.units ?? [];
            setPresentations(
                existingUnits.map((pu, idx) => ({
                    key: `pu-${pu.id ?? idx}`,
                    unit_id: String(pu.unit_id),
                    conversion_factor: pu.conversion_factor ? String(Number(pu.conversion_factor)) : '1',
                    barcode: pu.barcode ?? '',
                    sale_price: pu.sale_price ?? '',
                    is_sellable: Boolean(pu.is_sellable),
                    is_purchasable: Boolean(pu.is_purchasable),
                })),
            );
        } else {
            const defaultUnit = units.find((u) => u.is_active && u.abbreviation === 'UND') ?? units.find((u) => u.is_active);
            setSku('');
            setBarcode('');
            setName('');
            setDescription('');
            setCategoryId('');
            setBaseUnitId(defaultUnit ? String(defaultUnit.id) : '');
            setPurchaseCost('');
            setSalePrice('');
            setMinimumStock('5');
            setIsActive(true);
            setImagePreview(null);
            setPresentations([]);
        }
    }, [open, product, units]);

    useEffect(() => {
        return () => {
            if (imagePreview && imagePreview.startsWith('blob:')) {
                URL.revokeObjectURL(imagePreview);
            }
        };
    }, [imagePreview]);

    const categoryOptions = useMemo(
        () =>
            categories
                .filter((c) => c.is_active || String(c.id) === categoryId)
                .map((c) => ({
                    value: String(c.id),
                    label: buildCategoryLabel(c),
                })),
        [categories, categoryId],
    );

    const activeUnitOptions = useMemo(
        () =>
            units
                .filter((u) => u.is_active || String(u.id) === baseUnitId)
                .map((u) => ({
                    value: String(u.id),
                    label: `${u.name} (${u.abbreviation})`,
                })),
        [units, baseUnitId],
    );

    const baseUnitObj = useMemo(
        () => units.find((u) => String(u.id) === baseUnitId) ?? null,
        [units, baseUnitId],
    );

    const liveMetrics = useMemo(() => {
        const cost = toNumber(purchaseCost, 0);
        const price = toNumber(salePrice, 0);
        const profit = price - cost;
        const margin = price > 0 ? (profit / price) * 100 : 0;
        return { cost, price, profit, margin };
    }, [purchaseCost, salePrice]);

    const handleImageChange = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;
        if (!file) {
            return;
        }
        if (file.size > 4 * 1024 * 1024) {
            setErrors((prev) => ({
                ...prev,
                image: 'La imagen no debe superar los 4 MB.',
            }));
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
            return;
        }
        if (errors.image) {
            setErrors((prev) => {
                const next = { ...prev };
                delete next.image;
                return next;
            });
        }
        if (imagePreview && imagePreview.startsWith('blob:')) {
            URL.revokeObjectURL(imagePreview);
        }
        setImageFile(file);
        setImagePreview(URL.createObjectURL(file));
        setRemoveImage(false);
    };

    const handleRemoveImage = () => {
        if (imagePreview && imagePreview.startsWith('blob:')) {
            URL.revokeObjectURL(imagePreview);
        }
        setImageFile(null);
        setImagePreview(null);
        setRemoveImage(true);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleAddPresentation = () => {
        const usedIds = new Set([baseUnitId, ...presentations.map((p) => p.unit_id)]);
        const available = units.find((u) => u.is_active && !usedIds.has(String(u.id)));

        setPresentations((prev) => [
            ...prev,
            {
                key: `new-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
                unit_id: available ? String(available.id) : '',
                conversion_factor: '12',
                barcode: '',
                sale_price: '',
                is_sellable: true,
                is_purchasable: true,
            },
        ]);
    };

    const handleUpdatePresentation = (
        key: string,
        patch: Partial<PresentationDraft>,
    ) => {
        setPresentations((prev) =>
            prev.map((item) => (item.key === key ? { ...item, ...patch } : item)),
        );
    };

    const handleRemovePresentation = (key: string) => {
        setPresentations((prev) => prev.filter((item) => item.key !== key));
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        const cleanPresentations = presentations
            .filter((p) => p.unit_id !== '')
            .map((p) => ({
                unit_id: Number(p.unit_id),
                conversion_factor: p.conversion_factor || '1',
                barcode: p.barcode.trim() || null,
                sale_price: p.sale_price.trim() !== '' ? p.sale_price.trim() : null,
                is_sellable: p.is_sellable,
                is_purchasable: p.is_purchasable,
            }));

        const payload: Record<string, unknown> = {
            sku: sku.trim().toUpperCase(),
            barcode: barcode.trim() || null,
            name: name.trim(),
            description: description.trim() || null,
            category_id: categoryId ? Number(categoryId) : null,
            base_unit_id: baseUnitId ? Number(baseUnitId) : null,
            purchase_cost: purchaseCost === '' ? '0' : purchaseCost,
            sale_price: salePrice === '' ? '0' : salePrice,
            minimum_stock: minimumStock === '' ? '0' : minimumStock,
            is_active: isActive ? '1' : '0',
            product_units: JSON.stringify(cleanPresentations),
        };

        if (imageFile) {
            payload.image = imageFile;
        }
        if (isEditing) {
            payload._method = 'PUT';
            payload.remove_image = removeImage ? '1' : '0';
        }

        const url = isEditing && product ? `/products/${product.id}` : '/products';

        router.post(url, payload as Record<string, never>, {
            forceFormData: true,
            preserveScroll: true,
            onError: (serverErrors) => {
                setErrors(serverErrors as Record<string, string>);
            },
            onSuccess: () => {
                onClose();
            },
            onFinish: () => {
                setProcessing(false);
            },
        });
    };

    const marginTone =
        liveMetrics.price <= 0
            ? 'neutral'
            : liveMetrics.margin >= 20
              ? 'success'
              : liveMetrics.margin > 0
                ? 'warning'
                : 'danger';

    const formId = 'technipos-product-form';

    return (
        <Drawer
            open={open}
            onClose={onClose}
            size="lg"
            title={isEditing ? `Editar producto · ${product?.sku}` : 'Nuevo producto'}
            description={
                isEditing
                    ? 'Actualiza datos generales, precios, imagen y presentaciones de venta/compra.'
                    : 'Registra un artículo en el catálogo del negocio con su unidad base y presentaciones.'
            }
            footer={
                <>
                    <Button variant="ghost" onClick={onClose} disabled={processing}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form={formId}
                        variant="primary"
                        loading={processing}
                    >
                        {isEditing ? 'Guardar cambios' : 'Crear producto'}
                    </Button>
                </>
            }
        >
            <form id={formId} onSubmit={handleSubmit} className="space-y-6">
                {/* Image & Status Row */}
                <div className="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-center">
                    <div className="relative flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-surface-subtle">
                        {imagePreview ? (
                            <img
                                src={imagePreview}
                                alt={name || 'Vista previa del producto'}
                                className="h-full w-full object-cover"
                            />
                        ) : (
                            <Package className="h-7 w-7 text-ink-subtle" strokeWidth={1.5} />
                        )}
                    </div>

                    <div className="min-w-0 flex-1 space-y-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                onChange={handleImageChange}
                                className="hidden"
                                aria-label="Subir imagen del producto"
                            />
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                leftIcon={<ImagePlus className="h-3.5 w-3.5" />}
                                onClick={() => fileInputRef.current?.click()}
                            >
                                {imagePreview ? 'Cambiar imagen' : 'Subir imagen'}
                            </Button>
                            {imagePreview && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    leftIcon={<X className="h-3.5 w-3.5" />}
                                    onClick={handleRemoveImage}
                                >
                                    Quitar
                                </Button>
                            )}
                        </div>
                        <p className="text-xs text-ink-muted">
                            JPG, PNG o WebP hasta 4 MB. Se muestra en catálogo y punto de venta.
                        </p>
                        {errors.image && <p className="text-xs text-danger">{errors.image}</p>}
                    </div>

                    <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-surface-subtle px-3 py-2 text-xs font-medium text-ink">
                        <input
                            type="checkbox"
                            checked={isActive}
                            onChange={(e) => setIsActive(e.target.checked)}
                            className="h-4 w-4 rounded border-border accent-primary"
                        />
                        <span>Producto activo</span>
                    </label>
                </div>

                {/* Identification */}
                <div className="space-y-4 border-b border-border pb-5">
                    <h3 className="text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                        Identificación y clasificación
                    </h3>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Input
                            label="SKU / Código interno"
                            required
                            mono
                            placeholder="Ej. BEB-001"
                            value={sku}
                            onChange={(e) => setSku(e.target.value.toUpperCase())}
                            error={errors.sku}
                        />
                        <Input
                            label="Código de barras"
                            mono
                            placeholder="EAN / UPC opcional"
                            value={barcode}
                            onChange={(e) => setBarcode(e.target.value)}
                            error={errors.barcode}
                        />
                    </div>

                    <Input
                        label="Nombre del producto"
                        required
                        placeholder="Ej. Coca Cola 600 ml"
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        error={errors.name}
                    />

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Select
                            label="Categoría / Subcategoría"
                            placeholder="Sin categoría"
                            options={categoryOptions}
                            value={categoryId}
                            onChange={(e) => setCategoryId(e.target.value)}
                            error={errors.category_id}
                        />
                        <Select
                            label="Unidad base de inventario"
                            required
                            placeholder="Selecciona unidad"
                            options={activeUnitOptions}
                            value={baseUnitId}
                            onChange={(e) => setBaseUnitId(e.target.value)}
                            error={errors.base_unit_id}
                        />
                    </div>

                    <Textarea
                        label="Descripción"
                        rows={2}
                        placeholder="Detalles breves del artículo, sabor, presentación o notas internas..."
                        value={description}
                        onChange={(e) => setDescription(e.target.value)}
                        error={errors.description}
                    />
                </div>

                {/* Pricing & Stock */}
                <div className="space-y-4 border-b border-border pb-5">
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                            Precios, margen y stock mínimo
                        </h3>
                        {!canEditPrice && (
                            <Badge variant="warning" size="sm">
                                <Lock className="h-3 w-3" />
                                Precio protegido
                            </Badge>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Input
                            label="Costo de compra"
                            required
                            mono
                            type="number"
                            step="0.0001"
                            min="0"
                            prefix={currency.symbol}
                            value={purchaseCost}
                            onChange={(e) => setPurchaseCost(e.target.value)}
                            error={errors.purchase_cost}
                        />
                        <Input
                            label="Precio de venta"
                            required
                            mono
                            type="number"
                            step="0.01"
                            min="0"
                            prefix={currency.symbol}
                            disabled={!canEditPrice}
                            value={salePrice}
                            onChange={(e) => setSalePrice(e.target.value)}
                            hint={!canEditPrice ? 'Requiere permiso products.edit_price' : undefined}
                            error={errors.sale_price}
                        />
                        <Input
                            label="Stock mínimo"
                            required
                            mono
                            type="number"
                            step="0.01"
                            min="0"
                            suffix={baseUnitObj?.abbreviation ?? 'UND'}
                            value={minimumStock}
                            onChange={(e) => setMinimumStock(e.target.value)}
                            error={errors.minimum_stock}
                        />
                    </div>

                    {/* Live Margin Strip */}
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-surface-subtle px-4 py-3">
                        <div className="space-y-0.5">
                            <p className="text-[11px] font-medium uppercase tracking-[0.06em] text-ink-muted">
                                Margen bruto calculado
                            </p>
                            <p className="text-xs text-ink-muted">
                                Utilidad unitaria:{' '}
                                <span className="font-mono-num font-semibold text-ink">
                                    {formatCurrency(liveMetrics.profit, currency.symbol, currency.decimals)}
                                </span>
                            </p>
                        </div>
                        <Badge variant={marginTone} size="md" mono>
                            {formatPercent(liveMetrics.margin, 1)}
                        </Badge>
                    </div>
                </div>

                {/* Presentations & Unit Conversions */}
                <div className="space-y-3">
                    <div className="flex items-center justify-between gap-2">
                        <div>
                            <h3 className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.06em] text-ink-muted">
                                <Layers className="h-3.5 w-3.5" />
                                Presentaciones y conversiones
                            </h3>
                            <p className="mt-0.5 text-xs text-ink-muted">
                                Define cajas, paquetes o bultos equivalentes a unidades base ({baseUnitObj?.abbreviation ?? 'UND'}).
                            </p>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            leftIcon={<Plus className="h-3.5 w-3.5" />}
                            onClick={handleAddPresentation}
                        >
                            Agregar
                        </Button>
                    </div>

                    {errors.product_units && (
                        <Alert variant="danger">{errors.product_units}</Alert>
                    )}

                    {presentations.length === 0 ? (
                        <div className="rounded-lg border border-dashed border-border bg-surface-subtle/60 px-4 py-5 text-center text-xs text-ink-muted">
                            Sin presentaciones alternativas. El producto se comprará y venderá únicamente en su unidad base.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {presentations.map((row, index) => {
                                const selectedUnit = units.find((u) => String(u.id) === row.unit_id);
                                const usedByOthers = new Set([
                                    baseUnitId,
                                    ...presentations
                                        .filter((p) => p.key !== row.key)
                                        .map((p) => p.unit_id),
                                ]);
                                const rowUnitOptions = units
                                    .filter((u) => u.is_active || String(u.id) === row.unit_id)
                                    .map((u) => ({
                                        value: String(u.id),
                                        label: `${u.name} (${u.abbreviation})`,
                                        disabled: usedByOthers.has(String(u.id)),
                                    }));

                                const factorNum = toNumber(row.conversion_factor, 0);
                                const suggestedPrice = factorNum * toNumber(salePrice, 0);

                                return (
                                    <div
                                        key={row.key}
                                        className="space-y-3 rounded-lg border border-border bg-surface-subtle/50 p-3.5"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-xs font-medium text-ink">
                                                Presentación #{index + 1}
                                                {selectedUnit && factorNum > 0 && (
                                                    <span className="ml-2 font-mono-num text-ink-muted">
                                                        1 {selectedUnit.abbreviation} = {row.conversion_factor}{' '}
                                                        {baseUnitObj?.abbreviation ?? 'UND'}
                                                    </span>
                                                )}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => handleRemovePresentation(row.key)}
                                                className="inline-flex h-7 w-7 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-danger-soft hover:text-danger"
                                                aria-label="Eliminar presentación"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </button>
                                        </div>

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <Select
                                                label="Unidad"
                                                size="sm"
                                                required
                                                placeholder="Selecciona unidad"
                                                options={rowUnitOptions}
                                                value={row.unit_id}
                                                onChange={(e) =>
                                                    handleUpdatePresentation(row.key, {
                                                        unit_id: e.target.value,
                                                    })
                                                }
                                                error={errors[`product_units.${index}.unit_id`]}
                                            />
                                            <Input
                                                label="Factor de conversión"
                                                size="sm"
                                                required
                                                mono
                                                type="number"
                                                step="0.0001"
                                                min="0.0001"
                                                suffix={baseUnitObj?.abbreviation ?? 'UND'}
                                                value={row.conversion_factor}
                                                onChange={(e) =>
                                                    handleUpdatePresentation(row.key, {
                                                        conversion_factor: e.target.value,
                                                    })
                                                }
                                                error={errors[`product_units.${index}.conversion_factor`]}
                                            />
                                        </div>

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <Input
                                                label="Código de barras (opcional)"
                                                size="sm"
                                                mono
                                                placeholder="Código específico de caja/paquete"
                                                value={row.barcode}
                                                onChange={(e) =>
                                                    handleUpdatePresentation(row.key, {
                                                        barcode: e.target.value,
                                                    })
                                                }
                                                error={errors[`product_units.${index}.barcode`]}
                                            />
                                            <Input
                                                label="Precio especial (opcional)"
                                                size="sm"
                                                mono
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                prefix={currency.symbol}
                                                disabled={!canEditPrice}
                                                placeholder={
                                                    suggestedPrice > 0
                                                        ? `Auto: ${suggestedPrice.toFixed(2)}`
                                                        : 'Auto'
                                                }
                                                value={row.sale_price}
                                                onChange={(e) =>
                                                    handleUpdatePresentation(row.key, {
                                                        sale_price: e.target.value,
                                                    })
                                                }
                                                error={errors[`product_units.${index}.sale_price`]}
                                            />
                                        </div>

                                        <div className="flex flex-wrap items-center gap-4 pt-1">
                                            <label
                                                className={cn(
                                                    'inline-flex cursor-pointer items-center gap-2 text-xs text-ink',
                                                )}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={row.is_sellable}
                                                    onChange={(e) =>
                                                        handleUpdatePresentation(row.key, {
                                                            is_sellable: e.target.checked,
                                                        })
                                                    }
                                                    className="h-3.5 w-3.5 rounded border-border accent-primary"
                                                />
                                                <span>Disponible en POS (venta)</span>
                                            </label>
                                            <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-ink">
                                                <input
                                                    type="checkbox"
                                                    checked={row.is_purchasable}
                                                    onChange={(e) =>
                                                        handleUpdatePresentation(row.key, {
                                                            is_purchasable: e.target.checked,
                                                        })
                                                    }
                                                    className="h-3.5 w-3.5 rounded border-border accent-primary"
                                                />
                                                <span>Disponible en Compras</span>
                                            </label>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </form>
        </Drawer>
    );
}
