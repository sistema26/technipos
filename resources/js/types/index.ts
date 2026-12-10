import type { PageProps as InertiaPageProps } from '@inertiajs/core';

/* ==========================================================================
   Appearance & Theme Preferences
   ========================================================================== */

export type PaletteName = 'mercado' | 'pizarra';
export type ThemeMode = 'light' | 'dark' | 'system';
export type DensityMode = 'compact' | 'comfortable';
export type UiScale = 'sm' | 'md' | 'lg';

export interface AppearancePreferences {
    palette?: PaletteName;
    theme: ThemeMode;
    density: DensityMode;
    scale?: UiScale;
    sidebar_collapsed?: boolean;
}

/* ==========================================================================
   Core Organization & Auth Entities
   ========================================================================== */

export interface User {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    business_id: number | null;
    branch_id: number | null;
    is_active?: boolean;
    appearance_preferences?: Partial<AppearancePreferences> | null;
    roles?: string[];
    permissions?: string[];
    created_at?: string;
    updated_at?: string;
}

/** @deprecated Alias kept for backward compatibility; prefer `User`. */
export type AuthUser = User;

export interface Business {
    id: number | null;
    name: string;
    legal_name?: string | null;
    tax_id?: string | null;
    currency_code?: string;
    currency_symbol?: string;
    secondary_currency_code?: string | null;
    exchange_rate?: string | number;
    tax_rate?: string | number;
    allow_negative_stock?: boolean;
    logo_path?: string | null;
    settings?: Record<string, unknown> | null;
    is_active?: boolean;
    created_at?: string;
    updated_at?: string;
}

/** @deprecated Alias kept for backward compatibility; prefer `Business`. */
export type ActiveBusiness = Business;

export interface Branch {
    id: number | null;
    business_id?: number;
    code: string | null;
    name: string;
    address?: string | null;
    phone?: string | null;
    is_main?: boolean;
    is_active?: boolean;
    created_at?: string;
    updated_at?: string;
}

/** @deprecated Alias kept for backward compatibility; prefer `Branch`. */
export type ActiveBranch = Branch;

export interface CurrencySettings {
    code: string;
    symbol: string;
    locale: string;
    decimals: number;
    secondary_code?: string;
    exchange_rate?: string | number;
}

/* ==========================================================================
   Catalog & Inventory Entities
   ========================================================================== */

export interface Category {
    id: number;
    business_id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    is_active: boolean;
    parent?: Category | null;
    children?: Category[];
    products_count?: number;
    created_at?: string;
    updated_at?: string;
}

export interface Unit {
    id: number;
    business_id: number;
    name: string;
    abbreviation: string;
    is_active: boolean;
    created_at?: string;
    updated_at?: string;
}

export interface ProductUnit {
    id: number;
    product_id: number;
    unit_id: number;
    conversion_factor: string;
    barcode: string | null;
    sale_price: string | null;
    is_sellable: boolean;
    is_purchasable: boolean;
    unit?: Unit;
    created_at?: string;
    updated_at?: string;
}

export interface Product {
    id: number;
    business_id: number;
    category_id: number | null;
    sku: string;
    barcode: string | null;
    name: string;
    description: string | null;
    purchase_cost: string;
    sale_price: string;
    minimum_stock: string;
    base_unit_id: number | null;
    image_path: string | null;
    image_url?: string | null;
    is_active: boolean;
    category?: Category | null;
    base_unit?: Unit | null;
    units?: ProductUnit[];
    product_units?: ProductUnit[];
    stock_balance?: StockBalance | null;
    current_stock?: string;
    average_cost?: string;
    created_at?: string;
    updated_at?: string;
}

export interface Supplier {
    id: number;
    business_id: number;
    name: string;
    contact_name: string | null;
    phone: string | null;
    email: string | null;
    tax_id: string | null;
    address: string | null;
    notes: string | null;
    is_active: boolean;
    purchases_count?: number;
    created_at?: string;
    updated_at?: string;
}

export interface StockBalance {
    id: number;
    business_id: number;
    branch_id: number;
    product_id: number;
    quantity: string;
    reserved_quantity: string;
    average_cost: string;
    product?: Product;
    branch?: Branch;
    created_at?: string;
    updated_at?: string;
}

export type StockMovementType =
    | 'purchase_received'
    | 'sale_confirmed'
    | 'sale_return'
    | 'sale_void'
    | 'supplier_return'
    | 'adjustment_in'
    | 'adjustment_out'
    | 'initial_stock'
    | 'opening_balance'
    | 'purchase_in'
    | 'sale_out'
    | 'sale_void_in'
    | 'sale_return_in';

export interface StockMovement {
    id: number;
    business_id: number;
    branch_id: number;
    product_id: number;
    movement_type: StockMovementType;
    document_type: string;
    document_id: number | null;
    document_number: string | null;
    quantity_in: string;
    quantity_out: string;
    balance_before: string;
    balance_after: string;
    unit_cost: string;
    user_id: number;
    notes: string | null;
    product?: Product;
    branch?: Branch;
    user?: Pick<User, 'id' | 'name' | 'email'>;
    created_at: string;
}

export interface KardexEntry {
    id: number;
    business_id: number;
    branch_id: number;
    product_id: number;
    stock_movement_id: number | null;
    movement_date: string;
    movement_type: StockMovementType;
    document_reference: string;
    quantity_in: string;
    quantity_out: string;
    balance_before: string;
    balance_after: string;
    unit_cost: string;
    total_cost: string;
    user_id: number;
    notes: string | null;
    product?: Pick<Product, 'id' | 'sku' | 'name' | 'barcode'> & {
        base_unit?: Pick<Unit, 'id' | 'name' | 'abbreviation'> | null;
    };
    branch?: Pick<Branch, 'id' | 'name' | 'code'>;
    user?: Pick<User, 'id' | 'name'>;
    created_at: string;
}

/* ==========================================================================
   Sales, POS & Cash Session Entities
   ========================================================================== */

export type SaleStatus = 'confirmed' | 'voided' | 'returned';
export type SalePaymentStatus = 'paid' | 'pending' | 'refunded';
export type PaymentMethod = 'cash' | 'transfer' | 'card' | 'other';

export interface SaleItem {
    id: number;
    sale_id: number;
    product_id: number;
    product_unit_id: number | null;
    product_name_snapshot: string;
    sku_snapshot: string;
    unit_name_snapshot: string;
    quantity: string;
    base_quantity: string;
    unit_price: string;
    unit_cost_snapshot: string;
    discount: string;
    tax: string;
    line_total: string;
    product?: Product;
    product_unit?: ProductUnit | null;
    created_at?: string;
    updated_at?: string;
}

export interface SalePayment {
    id: number;
    sale_id: number;
    method: PaymentMethod;
    amount: string;
    amount_received: string | null;
    change_amount: string;
    reference: string | null;
    paid_at: string;
    created_at?: string;
    updated_at?: string;
}

export interface Sale {
    id: number;
    business_id: number;
    branch_id: number;
    user_id: number;
    cash_session_id: number | null;
    sale_number: string;
    sale_date: string;
    customer_name: string | null;
    subtotal: string;
    discount: string;
    tax: string;
    total: string;
    currency_code: string;
    payment_status: SalePaymentStatus;
    status: SaleStatus;
    idempotency_key: string;
    voided_by: number | null;
    voided_at: string | null;
    void_reason: string | null;
    notes: string | null;
    items?: SaleItem[];
    payments?: SalePayment[];
    items_count?: number;
    user?: Pick<User, 'id' | 'name' | 'email'>;
    voided_by_user?: Pick<User, 'id' | 'name'> | null;
    branch?: Pick<Branch, 'id' | 'name' | 'code'>;
    created_at?: string;
    updated_at?: string;
}

export type CashSessionStatus = 'open' | 'closed';
export type CashMovementType = 'in' | 'out' | 'sale' | 'refund';

export interface CashMovement {
    id: number;
    cash_session_id: number;
    business_id: number;
    branch_id: number;
    user_id: number;
    type: CashMovementType;
    amount: string;
    reference_type: string | null;
    reference_id: number | null;
    reason: string | null;
    user?: Pick<User, 'id' | 'name'>;
    created_at: string;
}

export interface CashSession {
    id: number;
    business_id: number;
    branch_id: number;
    user_id: number;
    opened_at: string;
    closed_at: string | null;
    opening_amount: string;
    expected_amount: string | null;
    counted_amount: string | null;
    difference: string | null;
    status: CashSessionStatus;
    notes: string | null;
    user?: Pick<User, 'id' | 'name'>;
    branch?: Pick<Branch, 'id' | 'name' | 'code'>;
    movements?: CashMovement[];
    created_at?: string;
    updated_at?: string;
}

/* ==========================================================================
   Purchases Entities
   ========================================================================== */

export type PurchaseStatus = 'pending' | 'received' | 'cancelled';

export interface PurchaseItem {
    id: number;
    purchase_id: number;
    product_id: number;
    product_unit_id: number | null;
    quantity: string;
    base_quantity: string;
    unit_cost: string;
    discount: string;
    tax: string;
    line_total: string;
    product?: Pick<Product, 'id' | 'sku' | 'name' | 'barcode'> & {
        base_unit?: Pick<Unit, 'id' | 'name' | 'abbreviation'> | null;
    };
    product_unit?: ProductUnit | null;
    created_at?: string;
    updated_at?: string;
}

export interface Purchase {
    id: number;
    business_id: number;
    branch_id: number;
    supplier_id: number;
    user_id: number;
    purchase_number: string;
    supplier_invoice_number: string | null;
    purchase_date: string;
    subtotal: string;
    discount: string;
    tax: string;
    total: string;
    status: PurchaseStatus;
    received_by: number | null;
    received_at: string | null;
    idempotency_key: string | null;
    notes: string | null;
    supplier?: Supplier;
    user?: Pick<User, 'id' | 'name'>;
    received_by_user?: Pick<User, 'id' | 'name'> | null;
    branch?: Pick<Branch, 'id' | 'name' | 'code'>;
    items?: PurchaseItem[];
    items_count?: number;
    created_at?: string;
    updated_at?: string;
}

/* ==========================================================================
   Audit & Pagination
   ========================================================================== */

export interface AuditLog {
    id: number;
    business_id: number | null;
    branch_id: number | null;
    user_id: number | null;
    action: string;
    auditable_type: string | null;
    auditable_id: number | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    user_agent: string | null;
    user?: Pick<User, 'id' | 'name' | 'email'> | null;
    created_at: string;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    first_page_url?: string | null;
    last_page_url?: string | null;
    next_page_url?: string | null;
    prev_page_url?: string | null;
    path?: string;
    links?: PaginationLink[];
}

/* ==========================================================================
   Inertia Shared Page Props
   ========================================================================== */

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
    info?: string | null;
}

export interface SharedPageProps extends InertiaPageProps {
    app: {
        name: string;
        locale: string;
    };
    auth: {
        user: User | null;
        roles: string[];
        permissions: string[];
    };
    business: Business;
    branch: Branch;
    branches?: Branch[];
    currency: CurrencySettings;
    appearance: AppearancePreferences;
    flash: FlashMessages;
    errors?: Record<string, string>;
}

export type PageProps<T extends Record<string, unknown> = Record<string, unknown>> =
    SharedPageProps & T;
