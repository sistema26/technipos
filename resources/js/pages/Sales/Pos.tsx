import {
    memo,
    useCallback,
    useDeferredValue,
    useEffect,
    useMemo,
    useRef,
    useState,
    type FormEvent,
    type KeyboardEvent as ReactKeyboardEvent,
} from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Camera,
    Clock,
    CreditCard,
    History,
    Minus,
    Package,
    Plus,
    ReceiptText,
    ScanBarcode,
    Search,
    ShoppingBag,
    ShoppingCart,
    Tag,
    Trash2,
    Unlock,
    X,
} from 'lucide-react';
import type {
    CashSession,
    Category,
    PageProps,
    Product,
    ProductUnit,
    Sale,
} from '@/types';
import { AppLayout } from '@/layouts';
import {
    Badge,
    Button,
    Drawer,
    EmptyState,
    Input,
    Modal,
    notify,
} from '@/components';
import { ApiError, api, generateIdempotencyKey } from '@/services/api';
import { formatCurrency, formatDateTime, formatQuantity } from '@/services/format';
import { cn } from '@/services/cn';
import { usePermission } from '@/hooks/usePermission';
import { useKeyboardShortcuts } from '@/hooks/useKeyboardShortcuts';
import {
    decAdd,
    decCompare,
    decConvertToUsd,
    decMul,
    decNormalize,
    decPercent,
    decSub,
} from './posDecimal';
import { CashSessionModal, type CashSessionSummary } from './CashSessionModal';
import { PaymentModal, type PaymentSubmissionPayload } from './PaymentModal';
import { ReceiptPrint } from './ReceiptPrint';

interface PosPageProps extends Record<string, unknown> {
    products: Product[];
    categories: Category[];
    cashSession: CashSession | null;
    cashSummary: CashSessionSummary | null;
    recentSales: Sale[];
}

interface CartItem {
    lineKey: string;
    product: Product;
    productUnitId: number | null;
    unitName: string;
    conversionFactor: string;
    unitPrice: string;
    quantity: string;
    discount: string;
}

interface DetectedBarcode {
    rawValue?: string;
}

interface BarcodeDetectorLike {
    detect: (source: ImageBitmapSource) => Promise<DetectedBarcode[]>;
}

declare global {
    interface Window {
        BarcodeDetector?: new (options?: { formats?: string[] }) => BarcodeDetectorLike;
    }
}

function makeLineKey(productId: number, productUnitId: number | null): string {
    return `${productId}:${productUnitId ?? 'base'}`;
}

function getStockStatus(product: Product): 'out' | 'low' | 'ok' {
    const stock = product.current_stock ?? product.stock_balance?.quantity ?? '0.0000';
    if (decCompare(stock, '0.0000', 4) <= 0) {
        return 'out';
    }
    const min = product.minimum_stock ?? '0.0000';
    if (decCompare(min, '0.0000', 4) > 0 && decCompare(stock, min, 4) <= 0) {
        return 'low';
    }
    return 'ok';
}

function getProductUnitOptions(product: Product): Array<{
    productUnitId: number | null;
    label: string;
    unitName: string;
    conversionFactor: string;
    unitPrice: string;
}> {
    const baseName = product.base_unit?.name ?? 'Unidad';
    const baseAbbr = product.base_unit?.abbreviation ?? 'UND';
    const options: Array<{
        productUnitId: number | null;
        label: string;
        unitName: string;
        conversionFactor: string;
        unitPrice: string;
    }> = [
        {
            productUnitId: null,
            label: `${baseName} (${baseAbbr})`,
            unitName: baseName,
            conversionFactor: '1.0000',
            unitPrice: decNormalize(product.sale_price, 2),
        },
    ];

    for (const pu of product.product_units ?? []) {
        if (!pu.is_sellable) {
            continue;
        }
        const uName = pu.unit?.name ?? 'Presentación';
        const factor = formatQuantity(pu.conversion_factor, 4);
        options.push({
            productUnitId: pu.id,
            label: `${uName} × ${factor}`,
            unitName: uName,
            conversionFactor: decNormalize(pu.conversion_factor, 4),
            unitPrice: decNormalize(pu.sale_price ?? product.sale_price, 2),
        });
    }

    return options;
}

interface PosProductCardProps {
    product: Product;
    inCartQty: string | undefined;
    allowNegativeStock: boolean;
    symbol: string;
    onAdd: (product: Product) => void;
}

const PosProductCard = memo(function PosProductCard({
    product,
    inCartQty,
    allowNegativeStock,
    symbol,
    onAdd,
}: PosProductCardProps) {
    const stockStatus = getStockStatus(product);
    const stockQty =
        product.current_stock ?? product.stock_balance?.quantity ?? '0.0000';
    const isDisabled = stockStatus === 'out' && !allowNegativeStock;
    const unitAbbr = product.base_unit?.abbreviation ?? 'UND';
    const extraUnitsCount = (product.product_units ?? []).filter(
        (u) => u.is_sellable,
    ).length;

    return (
        <button
            type="button"
            disabled={isDisabled}
            onClick={() => onAdd(product)}
            className={cn(
                'group relative flex flex-col justify-between text-left rounded-xl border p-3 transition-all',
                isDisabled
                    ? 'border-border bg-surface-subtle/60 opacity-60 cursor-not-allowed'
                    : inCartQty
                      ? 'border-primary bg-surface ring-1 ring-primary/25 shadow-2xs hover:shadow-xs'
                      : 'border-border bg-surface hover:border-primary/50 hover:shadow-2xs active:scale-[0.99]',
            )}
        >
            {inCartQty && (
                <span className="absolute -top-2 -right-2 inline-flex items-center justify-center min-w-[24px] h-6 px-1.5 rounded-full bg-primary text-primary-foreground font-mono-num text-xs font-bold shadow-xs">
                    {formatQuantity(inCartQty, 4)}
                </span>
            )}

            <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-1">
                    <span className="font-mono-num text-[10px] uppercase tracking-wider text-ink-muted truncate">
                        {product.sku}
                    </span>
                    <Badge
                        variant={
                            stockStatus === 'out'
                                ? 'danger'
                                : stockStatus === 'low'
                                  ? 'warning'
                                  : 'success'
                        }
                        size="sm"
                        mono
                    >
                        {stockStatus === 'out'
                            ? 'Agotado'
                            : `${formatQuantity(stockQty, 4)} ${unitAbbr}`}
                    </Badge>
                </div>

                <p className="text-sm font-medium text-ink leading-snug line-clamp-2 min-h-[2.5rem]">
                    {product.name}
                </p>
            </div>

            <div className="mt-3 pt-2 border-t border-border/70 flex items-end justify-between gap-1">
                <div>
                    <p className="font-mono-num text-base font-bold text-ink">
                        {formatCurrency(product.sale_price, symbol)}
                    </p>
                    {extraUnitsCount > 0 && (
                        <p className="text-[10px] text-primary font-medium">
                            +{extraUnitsCount}{' '}
                            {extraUnitsCount === 1 ? 'presentación' : 'presentaciones'}
                        </p>
                    )}
                </div>
                {!isDisabled && (
                    <span className="h-7 w-7 rounded-lg bg-primary-soft text-primary group-hover:bg-primary group-hover:text-primary-foreground inline-flex items-center justify-center transition-colors shrink-0">
                        <Plus className="h-4 w-4" />
                    </span>
                )}
            </div>
        </button>
    );
});

export default function Pos() {
    const page = usePage<PageProps<PosPageProps>>();
    const {
        products: initialProducts,
        categories,
        cashSession: initialCashSession,
        cashSummary: initialCashSummary,
        recentSales: initialRecentSales,
        business,
        branch,
        currency,
    } = page.props;

    const { can } = usePermission();
    const canDiscount = can('sales.discount');
    const canManageCash = can('cash.manage');
    const allowNegativeStock = Boolean(business.allow_negative_stock);
    const symbol = currency.symbol || 'C$';
    const taxRate = decNormalize(business.tax_rate ?? '0.00', 2);
    const hasTax = decCompare(taxRate, '0.00', 2) > 0;

    // Live catalog & cash state
    const [products, setProducts] = useState<Product[]>(initialProducts);
    const [cashSession, setCashSession] = useState<CashSession | null>(initialCashSession);
    const [cashSummary, setCashSummary] = useState<CashSessionSummary | null>(initialCashSummary);
    const [recentSales, setRecentSales] = useState<Sale[]>(initialRecentSales);

    // Search & filters
    const [searchQuery, setSearchQuery] = useState('');
    const deferredSearchQuery = useDeferredValue(searchQuery);
    const [selectedCategoryId, setSelectedCategoryId] = useState<number | null>(null);
    const [onlyInStock, setOnlyInStock] = useState(false);

    // Cart state
    const [cart, setCart] = useState<CartItem[]>([]);
    const [globalDiscount, setGlobalDiscount] = useState('0.00');
    const [customerName, setCustomerName] = useState('Consumidor Final');
    const [checkoutIdempotencyKey, setCheckoutIdempotencyKey] = useState<string>(() =>
        generateIdempotencyKey(),
    );

    // Modals & Drawers
    const [mobileCartOpen, setMobileCartOpen] = useState(false);
    const [paymentModalOpen, setPaymentModalOpen] = useState(false);
    const [cashModalOpen, setCashModalOpen] = useState(false);
    const [recentModalOpen, setRecentModalOpen] = useState(false);
    const [scannerModalOpen, setScannerModalOpen] = useState(false);
    const [manualBarcodeInput, setManualBarcodeInput] = useState('');
    const [scannerError, setScannerError] = useState<string | null>(null);
    const [cameraActive, setCameraActive] = useState(false);

    // Checkout submission & receipt
    const [submittingSale, setSubmittingSale] = useState(false);
    const [paymentError, setPaymentError] = useState<string | null>(null);
    const [completedSale, setCompletedSale] = useState<Sale | null>(null);
    const [receiptMode, setReceiptMode] = useState<'post-sale' | 'reprint'>('post-sale');

    const searchInputRef = useRef<HTMLInputElement | null>(null);
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);

    // Sync props when navigating/switching branch
    useEffect(() => {
        setProducts(initialProducts);
        setCashSession(initialCashSession);
        setCashSummary(initialCashSummary);
        setRecentSales(initialRecentSales);
    }, [initialProducts, initialCashSession, initialCashSummary, initialRecentSales]);

    // Auto-focus search input on mount
    useEffect(() => {
        searchInputRef.current?.focus();
    }, []);

    // Regenerate idempotency key whenever cart or global discount changes (new checkout intent)
    const invalidateCheckoutKey = useCallback(() => {
        setCheckoutIdempotencyKey(generateIdempotencyKey());
        setPaymentError(null);
    }, []);

    // Refresh live products & cash session after confirming a sale
    const refreshLiveState = useCallback(async () => {
        try {
            const [prodRes, cashRes] = await Promise.all([
                api.get<{ data: Product[] }>('/pos/products'),
                canManageCash
                    ? api.get<{
                          cash_session: CashSession | null;
                          summary: CashSessionSummary | null;
                      }>('/cash-sessions/current')
                    : Promise.resolve(null),
            ]);

            if (prodRes?.data) {
                setProducts(prodRes.data);
            }
            if (cashRes) {
                setCashSession(cashRes.cash_session);
                setCashSummary(cashRes.summary);
            }
        } catch {
            // Silently ignore background refresh failures; next load syncs
        }
    }, [canManageCash]);

    // Compute total base quantity already in cart per product
    const cartBaseQtyByProduct = useMemo(() => {
        const map = new Map<number, string>();
        for (const item of cart) {
            const baseQty = decMul(item.quantity, item.conversionFactor, 4);
            const current = map.get(item.product.id) ?? '0.0000';
            map.set(item.product.id, decAdd(current, baseQty, 4));
        }
        return map;
    }, [cart]);

    // Cart count by product (for catalog badge)
    const cartCountByProduct = useMemo(() => {
        const map = new Map<number, string>();
        for (const item of cart) {
            const current = map.get(item.product.id) ?? '0.0000';
            map.set(item.product.id, decAdd(current, item.quantity, 4));
        }
        return map;
    }, [cart]);

    // Add product (with optional specific ProductUnit) to cart
    const addProductToCart = useCallback(
        (product: Product, matchedUnit?: ProductUnit | null, qtyDelta = '1.0000') => {
            const productUnitId = matchedUnit ? matchedUnit.id : null;
            const conversionFactor = matchedUnit
                ? decNormalize(matchedUnit.conversion_factor, 4)
                : '1.0000';
            const unitName = matchedUnit
                ? (matchedUnit.unit?.name ?? 'Presentación')
                : (product.base_unit?.name ?? 'Unidad');
            const unitPrice = decNormalize(
                matchedUnit?.sale_price ?? product.sale_price,
                2,
            );

            const availableStock = decNormalize(
                product.current_stock ?? product.stock_balance?.quantity ?? '0.0000',
                4,
            );
            const addedBase = decMul(qtyDelta, conversionFactor, 4);
            const currentBaseInCart = cartBaseQtyByProduct.get(product.id) ?? '0.0000';
            const nextBaseTotal = decAdd(currentBaseInCart, addedBase, 4);

            if (!allowNegativeStock && decCompare(nextBaseTotal, availableStock, 4) > 0) {
                notify.warning(
                    `Disponible: ${formatQuantity(availableStock, 4)} ${product.base_unit?.abbreviation ?? 'UND'}.`,
                    `Stock insuficiente · ${product.name}`,
                );
                return false;
            }

            const key = makeLineKey(product.id, productUnitId);
            setCart((prev) => {
                const idx = prev.findIndex((entry) => entry.lineKey === key);
                if (idx >= 0) {
                    const updated = [...prev];
                    const existing = updated[idx];
                    if (existing) {
                        updated[idx] = {
                            ...existing,
                            quantity: decAdd(existing.quantity, qtyDelta, 4),
                        };
                    }
                    return updated;
                }

                return [
                    ...prev,
                    {
                        lineKey: key,
                        product,
                        productUnitId,
                        unitName,
                        conversionFactor,
                        unitPrice,
                        quantity: decNormalize(qtyDelta, 4),
                        discount: '0.00',
                    },
                ];
            });

            invalidateCheckoutKey();
            return true;
        },
        [allowNegativeStock, cartBaseQtyByProduct, invalidateCheckoutKey],
    );

    const addProductToCartRef = useRef(addProductToCart);
    addProductToCartRef.current = addProductToCart;

    const handleCardAddProduct = useCallback((product: Product) => {
        addProductToCartRef.current(product);
    }, []);

    const updateCartLineQuantity = useCallback(
        (lineKey: string, nextRawQty: string) => {
            const cleaned = nextRawQty.trim();
            if (cleaned === '') {
                setCart((prev) =>
                    prev.map((item) =>
                        item.lineKey === lineKey ? { ...item, quantity: '' } : item,
                    ),
                );
                return;
            }

            const normalized = decNormalize(cleaned, 4);
            if (decCompare(normalized, '0.0000', 4) <= 0) {
                setCart((prev) => prev.filter((item) => item.lineKey !== lineKey));
                invalidateCheckoutKey();
                return;
            }

            const target = cart.find((item) => item.lineKey === lineKey);
            if (!target) {
                return;
            }

            if (!allowNegativeStock) {
                const availableStock = decNormalize(
                    target.product.current_stock ??
                        target.product.stock_balance?.quantity ??
                        '0.0000',
                    4,
                );
                let otherBase = '0.0000';
                for (const item of cart) {
                    if (item.product.id === target.product.id && item.lineKey !== lineKey) {
                        otherBase = decAdd(
                            otherBase,
                            decMul(item.quantity || '0', item.conversionFactor, 4),
                            4,
                        );
                    }
                }
                const proposedBase = decAdd(
                    otherBase,
                    decMul(normalized, target.conversionFactor, 4),
                    4,
                );
                if (decCompare(proposedBase, availableStock, 4) > 0) {
                    notify.warning(
                        `Máximo disponible: ${formatQuantity(availableStock, 4)} ${target.product.base_unit?.abbreviation ?? 'UND'}.`,
                        'Stock insuficiente',
                    );
                    return;
                }
            }

            setCart((prev) =>
                prev.map((item) =>
                    item.lineKey === lineKey ? { ...item, quantity: normalized } : item,
                ),
            );
            invalidateCheckoutKey();
        },
        [allowNegativeStock, cart, invalidateCheckoutKey],
    );

    const stepCartLineQuantity = useCallback(
        (lineKey: string, delta: number) => {
            const target = cart.find((item) => item.lineKey === lineKey);
            if (!target) {
                return;
            }
            const next = decAdd(target.quantity || '0', delta, 4);
            updateCartLineQuantity(lineKey, next);
        },
        [cart, updateCartLineQuantity],
    );

    const changeCartLineUnit = useCallback(
        (lineKey: string, nextUnitIdRaw: string) => {
            const target = cart.find((item) => item.lineKey === lineKey);
            if (!target) {
                return;
            }
            const nextProductUnitId = nextUnitIdRaw === 'base' ? null : Number(nextUnitIdRaw);
            const options = getProductUnitOptions(target.product);
            const chosen = options.find((opt) => opt.productUnitId === nextProductUnitId);
            if (!chosen) {
                return;
            }

            const newLineKey = makeLineKey(target.product.id, chosen.productUnitId);

            // Check stock for new conversion factor
            if (!allowNegativeStock) {
                const availableStock = decNormalize(
                    target.product.current_stock ??
                        target.product.stock_balance?.quantity ??
                        '0.0000',
                    4,
                );
                let otherBase = '0.0000';
                for (const item of cart) {
                    if (item.product.id === target.product.id && item.lineKey !== lineKey) {
                        otherBase = decAdd(
                            otherBase,
                            decMul(item.quantity || '0', item.conversionFactor, 4),
                            4,
                        );
                    }
                }
                const proposedBase = decAdd(
                    otherBase,
                    decMul(target.quantity || '1', chosen.conversionFactor, 4),
                    4,
                );
                if (decCompare(proposedBase, availableStock, 4) > 0) {
                    notify.warning(
                        `No hay suficiente stock para ${chosen.label}. Disponible: ${formatQuantity(availableStock, 4)}.`,
                        'Stock insuficiente',
                    );
                    return;
                }
            }

            setCart((prev) => {
                const duplicate = prev.find(
                    (item) => item.lineKey === newLineKey && item.lineKey !== lineKey,
                );
                if (duplicate) {
                    return prev
                        .filter((item) => item.lineKey !== lineKey)
                        .map((item) =>
                            item.lineKey === newLineKey
                                ? {
                                      ...item,
                                      quantity: decAdd(
                                          item.quantity || '0',
                                          target.quantity || '1',
                                          4,
                                      ),
                                  }
                                : item,
                        );
                }

                return prev.map((item) =>
                    item.lineKey === lineKey
                        ? {
                              ...item,
                              lineKey: newLineKey,
                              productUnitId: chosen.productUnitId,
                              unitName: chosen.unitName,
                              conversionFactor: chosen.conversionFactor,
                              unitPrice: chosen.unitPrice,
                          }
                        : item,
                );
            });
            invalidateCheckoutKey();
        },
        [allowNegativeStock, cart, invalidateCheckoutKey],
    );

    const updateCartLineDiscount = useCallback(
        (lineKey: string, value: string) => {
            setCart((prev) =>
                prev.map((item) =>
                    item.lineKey === lineKey ? { ...item, discount: value } : item,
                ),
            );
            invalidateCheckoutKey();
        },
        [invalidateCheckoutKey],
    );

    const removeCartLine = useCallback(
        (lineKey: string) => {
            setCart((prev) => prev.filter((item) => item.lineKey !== lineKey));
            invalidateCheckoutKey();
        },
        [invalidateCheckoutKey],
    );

    const clearCart = useCallback(() => {
        setCart([]);
        setGlobalDiscount('0.00');
        setCustomerName('Consumidor Final');
        invalidateCheckoutKey();
    }, [invalidateCheckoutKey]);

    // Precomputed O(1) barcode / presentation-barcode / SKU index
    const barcodeIndex = useMemo(() => {
        const index = new Map<string, { product: Product; unit: ProductUnit | null }>();
        // Register product barcodes & SKUs first, then let sellable presentation barcodes take precedence
        for (const product of products) {
            if (product.sku) {
                index.set(product.sku.toLowerCase(), { product, unit: null });
            }
            if (product.barcode) {
                index.set(product.barcode.toLowerCase(), { product, unit: null });
            }
        }
        for (const product of products) {
            for (const pu of product.product_units ?? []) {
                if (pu.is_sellable && pu.barcode) {
                    index.set(pu.barcode.toLowerCase(), { product, unit: pu });
                }
            }
        }
        return index;
    }, [products]);

    // Exact barcode / SKU matcher (also matches product_units.barcode!)
    const tryAddByExactCode = useCallback(
        (rawCode: string): boolean => {
            const code = rawCode.trim();
            if (!code) {
                return false;
            }
            const hit = barcodeIndex.get(code.toLowerCase());
            if (!hit) {
                return false;
            }
            const added = addProductToCart(hit.product, hit.unit, '1.0000');
            if (added) {
                notify.success(
                    hit.unit
                        ? `${hit.product.name} (${hit.unit.unit?.name ?? 'Presentación'}) agregado.`
                        : `${hit.product.name} agregado al carrito.`,
                );
            }
            return true;
        },
        [barcodeIndex, addProductToCart],
    );

    // Include child category IDs if a parent category is selected
    const allowedCategoryIds = useMemo(() => {
        if (selectedCategoryId === null) {
            return null;
        }
        const ids = new Set<number>([selectedCategoryId]);
        for (const cat of categories) {
            if (cat.parent_id === selectedCategoryId) {
                ids.add(cat.id);
            }
        }
        return ids;
    }, [categories, selectedCategoryId]);

    const matchesCatalogFilter = useCallback(
        (product: Product, queryLower: string): boolean => {
            if (allowedCategoryIds && (!product.category_id || !allowedCategoryIds.has(product.category_id))) {
                return false;
            }

            if (onlyInStock && getStockStatus(product) === 'out') {
                return false;
            }

            if (!queryLower) {
                return true;
            }

            if (
                product.name.toLowerCase().includes(queryLower) ||
                product.sku.toLowerCase().includes(queryLower) ||
                (product.barcode && product.barcode.toLowerCase().includes(queryLower))
            ) {
                return true;
            }

            return (product.product_units ?? []).some(
                (pu) => pu.is_sellable && pu.barcode && pu.barcode.toLowerCase().includes(queryLower),
            );
        },
        [allowedCategoryIds, onlyInStock],
    );

    // Filtered catalog list (deferred query keeps typing & USB barcode input 60fps)
    const filteredProducts = useMemo(() => {
        const q = deferredSearchQuery.trim().toLowerCase();
        return products.filter((product) => matchesCatalogFilter(product, q));
    }, [products, matchesCatalogFilter, deferredSearchQuery]);

    // Handle Enter inside search/barcode input (USB scanner friendly!)
    const handleSearchKeyDown = (e: ReactKeyboardEvent<HTMLInputElement>) => {
        if (e.key !== 'Enter') {
            return;
        }
        e.preventDefault();
        const trimmed = searchQuery.trim();
        if (!trimmed) {
            return;
        }

        // First try exact barcode / presentation barcode / SKU
        if (tryAddByExactCode(trimmed)) {
            setSearchQuery('');
            return;
        }

        // Evaluate single-match fallback synchronously against current input (never stale deferred value)
        const currentMatches =
            deferredSearchQuery === searchQuery
                ? filteredProducts
                : products.filter((product) => matchesCatalogFilter(product, trimmed.toLowerCase()));

        if (currentMatches.length === 1 && currentMatches[0]) {
            const added = addProductToCart(currentMatches[0], null, '1.0000');
            if (added) {
                notify.success(`${currentMatches[0].name} agregado al carrito.`);
                setSearchQuery('');
            }
            return;
        }

        notify.warning(`No se encontró coincidencia exacta para «${trimmed}».`);
    };

    // Cart totals strictly with BigInt decimal arithmetic
    const totals = useMemo(() => {
        let subtotal = '0.00';
        let lineDiscounts = '0.00';
        let totalUnits = '0.0000';

        for (const item of cart) {
            const qty = decNormalize(item.quantity || '0', 4);
            const gross = decMul(qty, item.unitPrice, 2);
            const disc = canDiscount ? decNormalize(item.discount || '0', 2) : '0.00';
            const clampedDisc =
                decCompare(disc, '0.00', 2) < 0
                    ? '0.00'
                    : decCompare(disc, gross, 2) > 0
                      ? gross
                      : disc;

            subtotal = decAdd(subtotal, gross, 2);
            lineDiscounts = decAdd(lineDiscounts, clampedDisc, 2);
            totalUnits = decAdd(totalUnits, qty, 4);
        }

        const orderDiscRaw = canDiscount ? decNormalize(globalDiscount || '0', 2) : '0.00';
        const orderDisc = decCompare(orderDiscRaw, '0.00', 2) < 0 ? '0.00' : orderDiscRaw;
        const maxOrderDisc = decSub(subtotal, lineDiscounts, 2);
        const clampedOrderDisc =
            decCompare(orderDisc, maxOrderDisc, 2) > 0 ? maxOrderDisc : orderDisc;

        const totalDiscount = decAdd(lineDiscounts, clampedOrderDisc, 2);
        const taxableBase = decSub(subtotal, totalDiscount, 2);
        const tax = hasTax ? decPercent(taxableBase, taxRate) : '0.00';
        const grandTotal = decAdd(taxableBase, tax, 2);
        const usdEstimate =
            currency.secondary_code && currency.exchange_rate
                ? decConvertToUsd(grandTotal, currency.exchange_rate)
                : null;

        return {
            subtotal,
            lineDiscounts,
            orderDiscount: clampedOrderDisc,
            totalDiscount,
            tax,
            grandTotal,
            usdEstimate,
            totalUnits,
        };
    }, [cart, canDiscount, globalDiscount, hasTax, taxRate, currency.secondary_code, currency.exchange_rate]);

    const openPaymentFlow = useCallback(() => {
        if (cart.length === 0) {
            notify.warning('Agregue al menos un producto antes de cobrar.');
            return;
        }
        const invalidQty = cart.some(
            (item) => decCompare(decNormalize(item.quantity || '0', 4), '0.0000', 4) <= 0,
        );
        if (invalidQty) {
            notify.warning('Verifique que todas las cantidades sean mayores que cero.');
            return;
        }
        setPaymentError(null);
        setMobileCartOpen(false);
        setPaymentModalOpen(true);
    }, [cart]);

    // POS Keyboard Shortcuts (F2 search, F4 pay, F8 clear cart, Escape)
    useKeyboardShortcuts([
        {
            combo: 'F2',
            allowInInputs: true,
            handler: () => {
                searchInputRef.current?.focus();
                searchInputRef.current?.select();
            },
        },
        {
            combo: 'F4',
            allowInInputs: true,
            enabled: !paymentModalOpen && !completedSale && !cashModalOpen,
            handler: () => {
                openPaymentFlow();
            },
        },
        {
            combo: 'F8',
            allowInInputs: false,
            enabled: cart.length > 0 && !paymentModalOpen && !completedSale,
            handler: () => {
                clearCart();
                notify.info('Carrito vaciado.');
            },
        },
    ]);

    // Camera BarcodeDetector lifecycle
    const stopCamera = useCallback(() => {
        if (streamRef.current) {
            for (const track of streamRef.current.getTracks()) {
                track.stop();
            }
            streamRef.current = null;
        }
        setCameraActive(false);
    }, []);

    useEffect(() => {
        if (!scannerModalOpen) {
            stopCamera();
            return;
        }

        setScannerError(null);
        setManualBarcodeInput('');

        const hasBarcodeDetector = typeof window !== 'undefined' && 'BarcodeDetector' in window;
        const hasMediaDevices =
            typeof navigator !== 'undefined' && Boolean(navigator.mediaDevices?.getUserMedia);

        if (!hasBarcodeDetector || !hasMediaDevices) {
            setScannerError(
                'Este navegador no soporta detección nativa por cámara (BarcodeDetector). Puede usar su lector USB o ingresar el código manualmente abajo.',
            );
            return;
        }

        let cancelled = false;
        let rafId = 0;

        const startCamera = async () => {
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                    audio: false,
                });
                if (cancelled) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }
                streamRef.current = stream;
                setCameraActive(true);

                const video = videoRef.current;
                if (video) {
                    video.srcObject = stream;
                    await video.play();
                }

                const Detector = window.BarcodeDetector;
                if (!Detector) {
                    return;
                }
                const detector = new Detector({
                    formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'upc_a', 'upc_e', 'qr_code'],
                });

                const tick = async () => {
                    if (cancelled || !videoRef.current) {
                        return;
                    }
                    try {
                        if (videoRef.current.readyState >= 2) {
                            const barcodes = await detector.detect(videoRef.current);
                            const found = barcodes.find((b) => b.rawValue)?.rawValue;
                            if (found) {
                                if (tryAddByExactCode(found)) {
                                    stopCamera();
                                    setScannerModalOpen(false);
                                    return;
                                }
                                setScannerError(`Código detectado (${found}) no coincide con ningún producto activo.`);
                            }
                        }
                    } catch {
                        // Continue scanning on transient frame errors
                    }
                    rafId = window.requestAnimationFrame(tick);
                };

                rafId = window.requestAnimationFrame(tick);
            } catch {
                if (!cancelled) {
                    setScannerError(
                        'No se pudo acceder a la cámara. Verifique permisos o ingrese el código manualmente.',
                    );
                }
            }
        };

        void startCamera();

        return () => {
            cancelled = true;
            if (rafId) {
                window.cancelAnimationFrame(rafId);
            }
            stopCamera();
        };
    }, [scannerModalOpen, stopCamera, tryAddByExactCode]);

    const handleManualBarcodeSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!manualBarcodeInput.trim()) {
            return;
        }
        if (tryAddByExactCode(manualBarcodeInput)) {
            setScannerModalOpen(false);
            setManualBarcodeInput('');
        } else {
            setScannerError(`No se encontró ningún producto con el código «${manualBarcodeInput.trim()}».`);
        }
    };

    // Confirm sale with stable idempotency key
    const handleConfirmSale = async (paymentPayload: PaymentSubmissionPayload) => {
        if (submittingSale || cart.length === 0) {
            return;
        }
        setSubmittingSale(true);
        setPaymentError(null);

        try {
            const response = await api.post<{
                message: string;
                idempotent_replay: boolean;
                sale: Sale;
            }>(
                '/sales',
                {
                    idempotency_key: checkoutIdempotencyKey,
                    customer_name: paymentPayload.customer_name,
                    discount: canDiscount ? totals.orderDiscount : '0.00',
                    notes: paymentPayload.notes || null,
                    items: cart.map((item) => ({
                        product_id: item.product.id,
                        product_unit_id: item.productUnitId,
                        quantity: decNormalize(item.quantity, 4),
                        discount: canDiscount ? decNormalize(item.discount || '0', 2) : '0.00',
                    })),
                    payments: paymentPayload.payments,
                },
                {
                    idempotencyKey: checkoutIdempotencyKey,
                },
            );

            // Optimistically deduct sold base quantities immediately while live state refreshes in background
            const soldBaseByProduct = new Map<number, string>();
            for (const item of cart) {
                const baseQty = decMul(item.quantity || '0', item.conversionFactor, 4);
                const prevSold = soldBaseByProduct.get(item.product.id) ?? '0.0000';
                soldBaseByProduct.set(item.product.id, decAdd(prevSold, baseQty, 4));
            }
            if (soldBaseByProduct.size > 0 && !response.idempotent_replay) {
                setProducts((prev) =>
                    prev.map((prod) => {
                        const deducted = soldBaseByProduct.get(prod.id);
                        if (!deducted) {
                            return prod;
                        }
                        const currentQty = decNormalize(
                            prod.current_stock ?? prod.stock_balance?.quantity ?? '0.0000',
                            4,
                        );
                        const nextQty = decSub(currentQty, deducted, 4);
                        return {
                            ...prod,
                            current_stock: nextQty,
                            stock_balance: prod.stock_balance
                                ? { ...prod.stock_balance, quantity: nextQty }
                                : prod.stock_balance,
                        };
                    }),
                );
            }

            setPaymentModalOpen(false);
            setCompletedSale(response.sale);
            setReceiptMode('post-sale');
            setRecentSales((prev) => [
                response.sale,
                ...prev.filter((s) => s.id !== response.sale.id).slice(0, 4),
            ]);
            clearCart();
            notify.success(response.message || `Venta ${response.sale.sale_number} confirmada.`);
            void refreshLiveState();
        } catch (err) {
            if (err instanceof ApiError) {
                const firstFieldError = err.errors
                    ? Object.values(err.errors)[0]?.[0]
                    : undefined;
                setPaymentError(firstFieldError || err.message);
            } else {
                setPaymentError('Error de conexión al confirmar la venta. Puede reintentar sin riesgo de duplicado.');
            }
        } finally {
            setSubmittingSale(false);
        }
    };

    const handleNewSaleFromReceipt = () => {
        setCompletedSale(null);
        window.setTimeout(() => {
            searchInputRef.current?.focus();
        }, 60);
    };

    // Top-level categories for clean category tabs
    const topCategories = useMemo(
        () => categories.filter((c) => c.parent_id === null),
        [categories],
    );

    // Reusable Cart Content (rendered in sticky right panel on desktop & Drawer on mobile)
    const renderCartBody = () => (
        <div className="flex flex-col h-full">
            {/* Cart header */}
            <div className="flex items-center justify-between gap-2 px-4 py-3 border-b border-border bg-surface">
                <div className="flex items-center gap-2 min-w-0">
                    <ShoppingCart className="h-4 w-4 text-primary shrink-0" />
                    <h2 className="font-display text-sm font-semibold text-ink truncate">
                        Carrito de venta
                    </h2>
                    {cart.length > 0 && (
                        <Badge variant="primary" size="sm" mono>
                            {cart.length} {cart.length === 1 ? 'ítem' : 'ítems'}
                        </Badge>
                    )}
                </div>
                {cart.length > 0 && (
                    <button
                        type="button"
                        onClick={clearCart}
                        className="text-xs font-medium text-ink-muted hover:text-danger transition-colors inline-flex items-center gap-1"
                        title="Vaciar carrito (F8)"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                        Limpiar
                    </button>
                )}
            </div>

            {/* Customer quick field */}
            <div className="px-4 py-2 border-b border-border bg-surface-subtle/60">
                <div className="flex items-center gap-2">
                    <span className="text-[11px] font-medium text-ink-muted shrink-0">Cliente:</span>
                    <input
                        type="text"
                        value={customerName}
                        onChange={(e) => setCustomerName(e.target.value)}
                        placeholder="Consumidor Final"
                        className="w-full bg-transparent text-xs font-medium text-ink focus:outline-none placeholder:text-ink-subtle"
                    />
                </div>
            </div>

            {/* Cart items list */}
            <div className="flex-1 overflow-y-auto divide-y divide-border">
                {cart.length === 0 ? (
                    <div className="flex flex-col items-center justify-center h-full min-h-[220px] px-6 text-center">
                        <div className="h-11 w-11 rounded-full bg-surface-subtle border border-border flex items-center justify-center text-ink-muted mb-3">
                            <ShoppingBag className="h-5 w-5" />
                        </div>
                        <p className="text-sm font-medium text-ink">Carrito vacío</p>
                        <p className="text-xs text-ink-muted mt-1 max-w-[230px]">
                            Haga clic en un producto del catálogo o escanee un código de barras para comenzar.
                        </p>
                    </div>
                ) : (
                    cart.map((item) => {
                        const unitOptions = getProductUnitOptions(item.product);
                        const hasMultipleUnits = unitOptions.length > 1;
                        const qty = decNormalize(item.quantity || '0', 4);
                        const gross = decMul(qty, item.unitPrice, 2);
                        const lineDisc = canDiscount ? decNormalize(item.discount || '0', 2) : '0.00';
                        const clampedLineDisc =
                            decCompare(lineDisc, gross, 2) > 0 ? gross : lineDisc;
                        const lineNet = decSub(gross, clampedLineDisc, 2);

                        return (
                            <div key={item.lineKey} className="px-4 py-3 space-y-2 bg-surface">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium text-ink leading-snug break-words">
                                            {item.product.name}
                                        </p>
                                        <p className="text-[11px] font-mono-num text-ink-muted">
                                            {item.product.sku} · {formatCurrency(item.unitPrice, symbol)}/{item.unitName}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => removeCartLine(item.lineKey)}
                                        className="p-1 rounded-md text-ink-muted hover:text-danger hover:bg-danger-soft transition-colors shrink-0"
                                        aria-label="Quitar producto"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                </div>

                                {/* Presentation selector when product has product_units */}
                                {hasMultipleUnits && (
                                    <div className="flex items-center gap-2">
                                        <span className="text-[11px] text-ink-muted shrink-0">
                                            Presentación:
                                        </span>
                                        <select
                                            value={
                                                item.productUnitId === null
                                                    ? 'base'
                                                    : String(item.productUnitId)
                                            }
                                            onChange={(e) =>
                                                changeCartLineUnit(item.lineKey, e.target.value)
                                            }
                                            className="flex-1 h-7 rounded-md border border-border bg-surface-subtle px-2 text-xs font-medium text-ink focus:outline-none focus:border-primary"
                                        >
                                            {unitOptions.map((opt) => (
                                                <option
                                                    key={opt.productUnitId ?? 'base'}
                                                    value={opt.productUnitId ?? 'base'}
                                                >
                                                    {opt.label} — {formatCurrency(opt.unitPrice, symbol)}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                {/* Quantity stepper + optional line discount + line total */}
                                <div className="flex items-center justify-between gap-2 pt-0.5">
                                    <div className="inline-flex items-center rounded-lg border border-border bg-surface-subtle">
                                        <button
                                            type="button"
                                            onClick={() => stepCartLineQuantity(item.lineKey, -1)}
                                            className="h-7 w-7 inline-flex items-center justify-center text-ink hover:bg-surface rounded-l-lg transition-colors"
                                            aria-label="Reducir cantidad"
                                        >
                                            <Minus className="h-3.5 w-3.5" />
                                        </button>
                                        <input
                                            type="number"
                                            step="any"
                                            min="0.0001"
                                            value={
                                                item.quantity === ''
                                                    ? ''
                                                    : formatQuantity(item.quantity, 4)
                                            }
                                            onChange={(e) =>
                                                updateCartLineQuantity(item.lineKey, e.target.value)
                                            }
                                            className="w-14 h-7 bg-transparent text-center font-mono-num text-xs font-semibold text-ink focus:outline-none"
                                            aria-label="Cantidad"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => stepCartLineQuantity(item.lineKey, 1)}
                                            className="h-7 w-7 inline-flex items-center justify-center text-ink hover:bg-surface rounded-r-lg transition-colors"
                                            aria-label="Aumentar cantidad"
                                        >
                                            <Plus className="h-3.5 w-3.5" />
                                        </button>
                                    </div>

                                    {canDiscount && (
                                        <div className="flex items-center gap-1" title="Descuento de línea">
                                            <Tag className="h-3 w-3 text-ink-muted" />
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                placeholder="0.00"
                                                value={
                                                    decCompare(item.discount || '0', '0.00', 2) === 0 &&
                                                    item.discount === '0.00'
                                                        ? ''
                                                        : item.discount
                                                }
                                                onChange={(e) =>
                                                    updateCartLineDiscount(item.lineKey, e.target.value)
                                                }
                                                className="w-16 h-7 rounded-md border border-border bg-surface-subtle px-1.5 text-right font-mono-num text-xs text-ink focus:outline-none focus:border-primary"
                                            />
                                        </div>
                                    )}

                                    <div className="text-right ml-auto">
                                        <p className="font-mono-num text-sm font-bold text-ink">
                                            {formatCurrency(lineNet, symbol)}
                                        </p>
                                        {decCompare(clampedLineDisc, '0.00', 2) > 0 && (
                                            <p className="font-mono-num text-[10px] text-ink-muted line-through">
                                                {formatCurrency(gross, symbol)}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })
                )}
            </div>

            {/* Totals & Checkout Footer */}
            <div className="border-t border-border bg-surface-subtle p-4 space-y-3">
                {canDiscount && cart.length > 0 && (
                    <div className="flex items-center justify-between gap-3">
                        <label className="text-xs font-medium text-ink-muted flex items-center gap-1.5">
                            <Tag className="h-3.5 w-3.5" />
                            Descuento global
                        </label>
                        <div className="relative w-32">
                            <span className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs font-mono-num text-ink-muted">
                                {symbol}
                            </span>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                value={globalDiscount === '0.00' ? '' : globalDiscount}
                                placeholder="0.00"
                                onChange={(e) => {
                                    setGlobalDiscount(e.target.value || '0.00');
                                    invalidateCheckoutKey();
                                }}
                                className="w-full h-8 rounded-lg border border-border bg-surface pl-8 pr-2.5 text-right font-mono-num text-xs font-medium text-ink focus:outline-none focus:border-primary"
                            />
                        </div>
                    </div>
                )}

                <div className="space-y-1 text-xs">
                    <div className="flex justify-between text-ink-muted">
                        <span>Subtotal ({formatQuantity(totals.totalUnits, 4)} uds)</span>
                        <span className="font-mono-num font-medium text-ink">
                            {formatCurrency(totals.subtotal, symbol)}
                        </span>
                    </div>
                    {decCompare(totals.totalDiscount, '0.00', 2) > 0 && (
                        <div className="flex justify-between text-warning">
                            <span>Descuento total</span>
                            <span className="font-mono-num font-medium">
                                -{formatCurrency(totals.totalDiscount, symbol)}
                            </span>
                        </div>
                    )}
                    {hasTax && (
                        <div className="flex justify-between text-ink-muted">
                            <span>Impuesto ({taxRate}%)</span>
                            <span className="font-mono-num font-medium text-ink">
                                {formatCurrency(totals.tax, symbol)}
                            </span>
                        </div>
                    )}
                </div>

                <div className="pt-2 border-t border-border flex items-end justify-between gap-2">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                            Total a cobrar
                        </p>
                        {totals.usdEstimate && (
                            <p className="font-mono-num text-xs text-ink-muted">
                                ≈ ${totals.usdEstimate} {currency.secondary_code}
                            </p>
                        )}
                    </div>
                    <p className="font-mono-num text-2xl font-bold text-ink tracking-tight">
                        {formatCurrency(totals.grandTotal, symbol)}
                    </p>
                </div>

                <Button
                    type="button"
                    variant="accent"
                    size="lg"
                    fullWidth
                    disabled={cart.length === 0}
                    onClick={openPaymentFlow}
                    leftIcon={<CreditCard className="h-4 w-4" />}
                >
                    Cobrar (F4) · {formatCurrency(totals.grandTotal, symbol)}
                </Button>
            </div>
        </div>
    );

    return (
        <AppLayout
            title="Punto de Venta (POS)"
            fullWidth
            hideBottomNav
            headerActions={
                <div className="flex items-center gap-2">
                    <Link
                        href="/sales"
                        prefetch="hover"
                        cacheFor="30s"
                        className="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-border bg-surface text-xs font-medium text-ink hover:border-border-strong transition-colors"
                    >
                        <History className="h-3.5 w-3.5 text-ink-muted" />
                        Historial
                    </Link>
                </div>
            }
        >
            <div className={cn('flex flex-col min-h-[calc(100dvh-56px)] bg-canvas', completedSale && 'no-print')}>
                {/* Top POS Utility Strip: Cash session + Quick reprints + Shortcuts */}
                <div className="border-b border-border bg-surface px-4 py-2 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        {cashSession ? (
                            <button
                                type="button"
                                onClick={() => canManageCash && setCashModalOpen(true)}
                                className="inline-flex items-center gap-2 rounded-lg border border-success/30 bg-success-soft px-2.5 py-1 text-xs transition-colors hover:border-success/50"
                            >
                                <span className="h-2 w-2 rounded-full bg-success shrink-0" />
                                <span className="font-semibold text-success">Caja abierta</span>
                                <span className="font-mono-num text-ink font-semibold">
                                    {formatCurrency(
                                        cashSummary?.expected_amount ??
                                            cashSession.expected_amount ??
                                            cashSession.opening_amount,
                                        symbol,
                                    )}
                                </span>
                                {canManageCash && (
                                    <span className="text-[11px] text-ink-muted underline hidden sm:inline">
                                        Gestionar / Cerrar
                                    </span>
                                )}
                            </button>
                        ) : (
                            <div className="inline-flex items-center gap-2 rounded-lg border border-warning/35 bg-warning-soft px-2.5 py-1 text-xs">
                                <AlertTriangle className="h-3.5 w-3.5 text-warning shrink-0" />
                                <span className="font-medium text-warning">Sin turno de caja abierto</span>
                                {canManageCash && (
                                    <button
                                        type="button"
                                        onClick={() => setCashModalOpen(true)}
                                        className="inline-flex items-center gap-1 font-semibold text-ink underline hover:text-primary"
                                    >
                                        <Unlock className="h-3 w-3" />
                                        Abrir caja
                                    </button>
                                )}
                            </div>
                        )}

                        {recentSales.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setRecentModalOpen(true)}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface-subtle px-2.5 py-1 text-xs font-medium text-ink-muted hover:text-ink hover:border-border-strong transition-colors"
                            >
                                <Clock className="h-3.5 w-3.5" />
                                Recientes ({recentSales.length})
                            </button>
                        )}
                    </div>

                    <div className="hidden md:flex items-center gap-3 text-[11px] text-ink-muted font-mono-num">
                        <span>
                            <kbd className="px-1.5 py-0.5 rounded border border-border bg-surface-subtle text-ink">
                                F2
                            </kbd>{' '}
                            Buscar
                        </span>
                        <span>
                            <kbd className="px-1.5 py-0.5 rounded border border-border bg-surface-subtle text-ink">
                                F4
                            </kbd>{' '}
                            Cobrar
                        </span>
                        <span>
                            <kbd className="px-1.5 py-0.5 rounded border border-border bg-surface-subtle text-ink">
                                F8
                            </kbd>{' '}
                            Limpiar
                        </span>
                    </div>
                </div>

                {/* Main Split Workspace */}
                <div className="flex-1 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_395px] xl:grid-cols-[minmax(0,1fr)_430px]">
                    {/* LEFT: Search + Category Filter + Product Catalog */}
                    <section className="flex flex-col min-w-0 p-4 pb-28 lg:pb-4 space-y-3.5">
                        {/* Search & Barcode bar */}
                        <div className="flex items-center gap-2">
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-ink-muted" />
                                <input
                                    ref={searchInputRef}
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    onKeyDown={handleSearchKeyDown}
                                    placeholder="Buscar por nombre, SKU o escanear código de barras (Enter agrega directo)..."
                                    className="w-full h-11 rounded-xl border border-border bg-surface pl-10 pr-20 text-sm text-ink placeholder:text-ink-subtle focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition-all"
                                    aria-label="Buscar producto o escanear código de barras"
                                />
                                {searchQuery ? (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearchQuery('');
                                            searchInputRef.current?.focus();
                                        }}
                                        className="absolute right-3 top-1/2 -translate-y-1/2 p-1 rounded-md text-ink-muted hover:text-ink"
                                        aria-label="Limpiar búsqueda"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                ) : (
                                    <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 hidden sm:inline-flex items-center gap-1 text-[11px] font-mono-num text-ink-subtle">
                                        <ScanBarcode className="h-3.5 w-3.5" />
                                        F2
                                    </span>
                                )}
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                size="lg"
                                onClick={() => setScannerModalOpen(true)}
                                title="Escanear código con cámara"
                                leftIcon={<Camera className="h-4 w-4" />}
                            >
                                <span className="hidden sm:inline">Escanear</span>
                            </Button>
                        </div>

                        {/* Category filter pills + stock filter */}
                        <div className="flex items-center justify-between gap-2 flex-wrap">
                            <div className="flex items-center gap-1.5 overflow-x-auto pb-1 max-w-full">
                                <button
                                    type="button"
                                    onClick={() => setSelectedCategoryId(null)}
                                    className={cn(
                                        'px-3 py-1.5 rounded-lg text-xs font-medium whitespace-nowrap transition-colors border',
                                        selectedCategoryId === null
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-surface text-ink-muted hover:text-ink hover:border-border-strong',
                                    )}
                                >
                                    Todas ({products.length})
                                </button>
                                {topCategories.map((cat) => (
                                    <button
                                        key={cat.id}
                                        type="button"
                                        onClick={() =>
                                            setSelectedCategoryId((prev) =>
                                                prev === cat.id ? null : cat.id,
                                            )
                                        }
                                        className={cn(
                                            'px-3 py-1.5 rounded-lg text-xs font-medium whitespace-nowrap transition-colors border',
                                            selectedCategoryId === cat.id
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-surface text-ink-muted hover:text-ink hover:border-border-strong',
                                        )}
                                    >
                                        {cat.name}
                                    </button>
                                ))}
                            </div>

                            <label className="inline-flex items-center gap-1.5 text-xs text-ink-muted cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    checked={onlyInStock}
                                    onChange={(e) => setOnlyInStock(e.target.checked)}
                                    className="rounded border-border text-primary focus:ring-primary"
                                />
                                Solo disponibles
                            </label>
                        </div>

                        {/* Product Grid */}
                        {filteredProducts.length === 0 ? (
                            <div className="rounded-xl border border-border bg-surface py-12">
                                <EmptyState
                                    icon={<Package className="h-6 w-6" />}
                                    title="No se encontraron productos"
                                    description="Ajuste el término de búsqueda o cambie la categoría seleccionada."
                                    action={
                                        (searchQuery || selectedCategoryId !== null || onlyInStock) && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setSearchQuery('');
                                                    setSelectedCategoryId(null);
                                                    setOnlyInStock(false);
                                                    searchInputRef.current?.focus();
                                                }}
                                            >
                                                Mostrar todo el catálogo
                                            </Button>
                                        )
                                    }
                                />
                            </div>
                        ) : (
                            <div className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5">
                                {filteredProducts.map((product) => (
                                    <PosProductCard
                                        key={product.id}
                                        product={product}
                                        inCartQty={cartCountByProduct.get(product.id)}
                                        allowNegativeStock={allowNegativeStock}
                                        symbol={symbol}
                                        onAdd={handleCardAddProduct}
                                    />
                                ))}
                            </div>
                        )}
                    </section>

                    {/* RIGHT: Desktop Sticky Cart Panel */}
                    <aside className="hidden lg:flex flex-col border-l border-border bg-surface sticky top-14 h-[calc(100dvh-98px)]">
                        {renderCartBody()}
                    </aside>
                </div>

                {/* MOBILE: Sticky Bottom Cart Summary Bar */}
                <div className="lg:hidden fixed inset-x-0 bottom-0 z-30 border-t border-border bg-surface/95 backdrop-blur-sm px-4 py-3 shadow-lg">
                    <div className="flex items-center justify-between gap-3">
                        <button
                            type="button"
                            onClick={() => setMobileCartOpen(true)}
                            className="flex items-center gap-2.5 min-w-0 text-left"
                        >
                            <div className="relative h-10 w-10 rounded-xl bg-primary-soft text-primary flex items-center justify-center shrink-0">
                                <ShoppingCart className="h-5 w-5" />
                                {cart.length > 0 && (
                                    <span className="absolute -top-1 -right-1 h-5 min-w-[20px] px-1 rounded-full bg-accent text-accent-foreground font-mono-num text-[11px] font-bold flex items-center justify-center">
                                        {cart.length}
                                    </span>
                                )}
                            </div>
                            <div className="min-w-0">
                                <p className="text-[11px] text-ink-muted">
                                    {cart.length === 0
                                        ? 'Carrito vacío'
                                        : `${cart.length} ${cart.length === 1 ? 'producto' : 'productos'} · Ver detalle`}
                                </p>
                                <p className="font-mono-num text-lg font-bold text-ink leading-tight">
                                    {formatCurrency(totals.grandTotal, symbol)}
                                </p>
                            </div>
                        </button>

                        <Button
                            type="button"
                            variant="accent"
                            size="md"
                            disabled={cart.length === 0}
                            onClick={openPaymentFlow}
                            leftIcon={<CreditCard className="h-4 w-4" />}
                        >
                            Cobrar
                        </Button>
                    </div>
                </div>
            </div>

            {/* Mobile Cart Drawer */}
            {mobileCartOpen && (
                <Drawer
                    open={mobileCartOpen}
                    onClose={() => setMobileCartOpen(false)}
                    title="Carrito de venta"
                    size="md"
                    className="p-0"
                >
                    <div className="-mx-5 -my-4 h-[calc(100dvh-72px)]">{renderCartBody()}</div>
                </Drawer>
            )}

            {/* Payment Modal */}
            {paymentModalOpen && (
                <PaymentModal
                    open={paymentModalOpen}
                    onClose={() => setPaymentModalOpen(false)}
                    total={totals.grandTotal}
                    currency={currency}
                    customerName={customerName}
                    submitting={submittingSale}
                    errorMessage={paymentError}
                    onConfirm={handleConfirmSale}
                />
            )}

            {/* Receipt Preview & Print Modal */}
            {completedSale !== null && (
                <ReceiptPrint
                    open
                    sale={completedSale}
                    business={business}
                    branch={branch}
                    currency={currency}
                    mode={receiptMode}
                    onClose={() => setCompletedSale(null)}
                    onNewSale={handleNewSaleFromReceipt}
                />
            )}

            {/* Cash Session Modal */}
            {cashModalOpen && (
                <CashSessionModal
                    open={cashModalOpen}
                    onClose={() => setCashModalOpen(false)}
                    cashSession={cashSession}
                    summary={cashSummary}
                    currency={currency}
                    onSessionUpdated={(nextSession, nextSummary) => {
                        setCashSession(nextSession);
                        setCashSummary(nextSummary);
                    }}
                />
            )}

            {/* Recent Sales Quick Reprint Modal */}
            <Modal
                open={recentModalOpen}
                onClose={() => setRecentModalOpen(false)}
                title="Ventas recientes de esta sucursal"
                description="Reimprima rápidamente el comprobante térmico o consulte el detalle completo."
                size="md"
            >
                <div className="divide-y divide-border rounded-lg border border-border overflow-hidden">
                    {recentSales.map((sale) => (
                        <div
                            key={sale.id}
                            className="flex items-center justify-between gap-3 px-3.5 py-2.5 bg-surface"
                        >
                            <div className="min-w-0">
                                <div className="flex items-center gap-2">
                                    <span className="font-mono-num text-sm font-semibold text-ink">
                                        {sale.sale_number}
                                    </span>
                                    <Badge
                                        variant={
                                            sale.status === 'voided'
                                                ? 'danger'
                                                : sale.status === 'returned'
                                                  ? 'warning'
                                                  : 'success'
                                        }
                                        size="sm"
                                    >
                                        {sale.status === 'voided'
                                            ? 'Anulada'
                                            : sale.status === 'returned'
                                              ? 'Devuelta'
                                              : 'Confirmada'}
                                    </Badge>
                                </div>
                                <p className="text-xs text-ink-muted truncate">
                                    {formatDateTime(sale.sale_date, currency.locale)} ·{' '}
                                    {sale.customer_name || 'Consumidor Final'}
                                </p>
                            </div>
                            <div className="flex items-center gap-2 shrink-0">
                                <span className="font-mono-num text-sm font-bold text-ink">
                                    {formatCurrency(sale.total, symbol)}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    leftIcon={<ReceiptText className="h-3.5 w-3.5" />}
                                    onClick={() => {
                                        setRecentModalOpen(false);
                                        setReceiptMode('reprint');
                                        setCompletedSale(sale);
                                    }}
                                >
                                    Recibo
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>
            </Modal>

            {/* Camera Barcode Scanner Modal with graceful fallback */}
            <Modal
                open={scannerModalOpen}
                onClose={() => setScannerModalOpen(false)}
                title="Escanear código de barras"
                description="Apunte la cámara al código de barras del producto o escríbalo manualmente."
                size="md"
            >
                <div className="space-y-4">
                    <div className="relative aspect-video w-full overflow-hidden rounded-xl border border-border bg-neutral-950 flex items-center justify-center">
                        <video
                            ref={videoRef}
                            playsInline
                            muted
                            className={cn(
                                'h-full w-full object-cover',
                                !cameraActive && 'hidden',
                            )}
                        />
                        {cameraActive ? (
                            <div className="pointer-events-none absolute inset-6 border-2 border-dashed border-accent/80 rounded-lg" />
                        ) : (
                            <div className="flex flex-col items-center justify-center p-6 text-center text-neutral-300">
                                <ScanBarcode className="h-10 w-10 mb-2 opacity-70" />
                                <p className="text-xs max-w-xs">
                                    {scannerError || 'Inicializando cámara...'}
                                </p>
                            </div>
                        )}
                    </div>

                    {scannerError && cameraActive && (
                        <p className="text-xs text-warning font-medium">{scannerError}</p>
                    )}

                    <form onSubmit={handleManualBarcodeSubmit} className="flex items-end gap-2">
                        <div className="flex-1">
                            <Input
                                label="Ingreso manual de código o SKU"
                                placeholder="Ej. 7441003500011 o BEB-001"
                                mono
                                value={manualBarcodeInput}
                                onChange={(e) => setManualBarcodeInput(e.target.value)}
                            />
                        </div>
                        <Button type="submit" variant="primary">
                            Agregar
                        </Button>
                    </form>
                </div>
            </Modal>
        </AppLayout>
    );
}
