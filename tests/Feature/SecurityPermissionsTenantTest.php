<?php

use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function createSecurityTenantFixture(): array
{
    (new RolePermissionSeeder())->run();

    // Business A (Primary tenant)
    $businessA = Business::query()->create([
        'name' => 'Comercio Alfa',
        'legal_name' => 'Comercio Alfa S.A.',
        'tax_id' => 'J0310000100001',
        'currency_code' => 'NIO',
        'currency_symbol' => 'C$',
        'secondary_currency_code' => 'USD',
        'exchange_rate' => '36.6243',
        'tax_rate' => '0.00',
        'allow_negative_stock' => false,
        'is_active' => true,
    ]);

    $branchA = Branch::query()->create([
        'business_id' => $businessA->id,
        'code' => 'ALF-001',
        'name' => 'Sucursal Alfa Central',
        'is_main' => true,
        'is_active' => true,
    ]);

    $adminA = User::query()->create([
        'business_id' => $businessA->id,
        'branch_id' => $branchA->id,
        'name' => 'Admin Alfa',
        'email' => 'admin@alfa.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $adminA->assignRole('administrador');

    $encargadoA = User::query()->create([
        'business_id' => $businessA->id,
        'branch_id' => $branchA->id,
        'name' => 'Encargado Alfa',
        'email' => 'encargado@alfa.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $encargadoA->assignRole('encargado');

    $vendedorA = User::query()->create([
        'business_id' => $businessA->id,
        'branch_id' => $branchA->id,
        'name' => 'Vendedor Alfa',
        'email' => 'vendedor@alfa.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $vendedorA->assignRole('vendedor');

    $supervisorA = User::query()->create([
        'business_id' => $businessA->id,
        'branch_id' => $branchA->id,
        'name' => 'Supervisor Alfa',
        'email' => 'supervisor@alfa.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $supervisorA->assignRole('supervisor');

    $categoryA = Category::query()->create([
        'business_id' => $businessA->id,
        'name' => 'Abarrotes',
        'slug' => 'abarrotes-alfa',
        'is_active' => true,
    ]);

    $unitA = Unit::query()->create([
        'business_id' => $businessA->id,
        'name' => 'Unidad',
        'abbreviation' => 'UND',
        'is_active' => true,
    ]);

    $supplierA = Supplier::query()->create([
        'business_id' => $businessA->id,
        'name' => 'Proveedor Alfa',
        'is_active' => true,
    ]);

    $productA = Product::query()->create([
        'business_id' => $businessA->id,
        'category_id' => $categoryA->id,
        'sku' => 'ALF-SKU-01',
        'name' => 'Café Molido 400g',
        'purchase_cost' => '75.0000',
        'sale_price' => '120.00',
        'minimum_stock' => '5.0000',
        'base_unit_id' => $unitA->id,
        'is_active' => true,
    ]);

    StockBalance::query()->create([
        'business_id' => $businessA->id,
        'branch_id' => $branchA->id,
        'product_id' => $productA->id,
        'quantity' => '50.0000',
        'reserved_quantity' => '0.0000',
        'average_cost' => '75.0000',
    ]);

    // Business B (Isolated second tenant)
    $businessB = Business::query()->create([
        'name' => 'Comercio Beta',
        'legal_name' => 'Comercio Beta S.A.',
        'tax_id' => 'J0310000200002',
        'currency_code' => 'NIO',
        'currency_symbol' => 'C$',
        'secondary_currency_code' => 'USD',
        'exchange_rate' => '36.6243',
        'tax_rate' => '0.00',
        'allow_negative_stock' => false,
        'is_active' => true,
    ]);

    $branchB = Branch::query()->create([
        'business_id' => $businessB->id,
        'code' => 'BET-001',
        'name' => 'Sucursal Beta Central',
        'is_main' => true,
        'is_active' => true,
    ]);

    $adminB = User::query()->create([
        'business_id' => $businessB->id,
        'branch_id' => $branchB->id,
        'name' => 'Admin Beta',
        'email' => 'admin@beta.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $adminB->assignRole('administrador');

    return compact(
        'businessA', 'branchA', 'adminA', 'encargadoA', 'vendedorA', 'supervisorA',
        'categoryA', 'unitA', 'supplierA', 'productA',
        'businessB', 'branchB', 'adminB'
    );
}

it('blocks unauthenticated guests from protected web pages (302 -> /login) and API endpoints (401)', function () {
    $webRoutes = [
        '/dashboard',
        '/pos',
        '/sales',
        '/products',
        '/inventory',
        '/purchases',
        '/suppliers',
        '/kardex',
        '/reports',
        '/settings',
    ];

    foreach ($webRoutes as $uri) {
        $this->get($uri)->assertRedirect('/login');
    }

    $apiRoutes = [
        '/api/auth/me',
        '/api/dashboard',
        '/api/sales',
        '/api/products',
        '/api/inventory',
        '/api/purchases',
        '/api/kardex',
        '/api/reports/sales',
        '/api/reports/inventory',
    ];

    foreach ($apiRoutes as $uri) {
        $this->getJson($uri)->assertUnauthorized();
    }
});

it('enforces strict vendedor RBAC permissions across POS, sales, products, purchases, reports, and settings', function () {
    $fx = createSecurityTenantFixture();

    // Web login redirects sole-role vendedor to /pos
    $this->post('/login', [
        'email' => $fx['vendedorA']->email,
        'password' => 'password',
    ])->assertRedirect('/pos');

    // Create a pending purchase as admin so we can verify vendedor cannot receive it
    $purchaseRes = $this->actingAs($fx['adminA'])->postJson('/purchases', [
        'supplier_id' => $fx['supplierA']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '5', 'unit_cost' => '75.00']],
    ])->assertCreated();
    $purchaseId = $purchaseRes->json('data.id');

    // 1. Vendedor CAN create a standard sale (no discount, catalog price)
    $saleRes = $this->actingAs($fx['vendedorA'])->postJson('/sales', [
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '120.00']],
    ])->assertCreated();
    $saleId = $saleRes->json('sale.id');

    // 2. Vendedor CANNOT apply global or line discount (sales.discount -> 403)
    $this->actingAs($fx['vendedorA'])->postJson('/sales', [
        'discount' => '10.00',
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '110.00']],
    ])->assertForbidden();

    $this->actingAs($fx['vendedorA'])->postJson('/sales', [
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1', 'discount' => '5.00']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '115.00']],
    ])->assertForbidden();

    // 3. Vendedor CANNOT override product sale price in POS (products.edit_price -> 403)
    $this->actingAs($fx['vendedorA'])->postJson('/sales', [
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1', 'unit_price' => '80.00']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '80.00']],
    ])->assertForbidden();

    // 4. Vendedor CANNOT void a sale (sales.void -> 403)
    $this->actingAs($fx['vendedorA'])->postJson("/sales/{$saleId}/void", [
        'reason' => 'Intento sin permiso',
    ])->assertForbidden();

    // 5. Vendedor CANNOT create or edit products or change prices (403)
    $this->actingAs($fx['vendedorA'])->postJson('/products', [
        'sku' => 'VEN-NEW-01',
        'name' => 'Producto No Autorizado',
        'base_unit_id' => $fx['unitA']->id,
        'purchase_cost' => '10.0000',
        'sale_price' => '20.00',
        'minimum_stock' => '1.0000',
    ])->assertForbidden();

    $this->actingAs($fx['vendedorA'])->putJson("/products/{$fx['productA']->id}", [
        'sku' => $fx['productA']->sku,
        'name' => 'Editado por Vendedor',
        'base_unit_id' => $fx['unitA']->id,
        'purchase_cost' => '75.0000',
        'sale_price' => '99.00',
        'minimum_stock' => '5.0000',
    ])->assertForbidden();

    // 6. Vendedor CANNOT create or receive purchases (403)
    $this->actingAs($fx['vendedorA'])->postJson('/purchases', [
        'supplier_id' => $fx['supplierA']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1', 'unit_cost' => '75.00']],
    ])->assertForbidden();

    $this->actingAs($fx['vendedorA'])->postJson("/purchases/{$purchaseId}/receive")
        ->assertForbidden();

    // 7. Vendedor CANNOT view estimated_profit report (403)
    $this->actingAs($fx['vendedorA'])->get('/reports?type=estimated_profit')->assertForbidden();
    Sanctum::actingAs($fx['vendedorA']);
    $this->getJson('/api/reports/estimated_profit')->assertForbidden();

    // 8. Vendedor CANNOT manage users or business settings (403)
    $this->actingAs($fx['vendedorA'])->postJson('/settings/users', [
        'name' => 'Nuevo',
        'email' => 'nuevo@alfa.ni',
        'password' => 'Secret123!',
        'password_confirmation' => 'Secret123!',
        'role' => 'vendedor',
        'branch_id' => $fx['branchA']->id,
    ])->assertForbidden();

    $this->actingAs($fx['vendedorA'])->patchJson('/settings/business', [
        'name' => 'Hackeado',
    ])->assertForbidden();
});

it('enforces encargado permissions: can manage products/purchases/kardex/reports, cannot manage users or profit report', function () {
    $fx = createSecurityTenantFixture();

    // CAN create products
    $productRes = $this->actingAs($fx['encargadoA'])->postJson('/products', [
        'sku' => 'ENC-SKU-01',
        'name' => 'Azúcar 1kg',
        'category_id' => $fx['categoryA']->id,
        'base_unit_id' => $fx['unitA']->id,
        'purchase_cost' => '22.0000',
        'sale_price' => '32.00',
        'minimum_stock' => '10.0000',
    ])->assertCreated();

    $newProductId = $productRes->json('data.id');

    // CAN create and receive purchases
    $purchaseRes = $this->actingAs($fx['encargadoA'])->postJson('/purchases', [
        'supplier_id' => $fx['supplierA']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $newProductId, 'quantity' => '10', 'unit_cost' => '22.00']],
    ])->assertCreated();

    $this->actingAs($fx['encargadoA'])
        ->postJson("/purchases/{$purchaseRes->json('data.id')}/receive")
        ->assertOk();

    // CAN view kardex & standard reports
    $this->actingAs($fx['encargadoA'])->get('/kardex')->assertOk();
    $this->actingAs($fx['encargadoA'])->get('/reports?type=daily_sales')->assertOk();

    // CANNOT view estimated_profit (reports.profit -> 403)
    $this->actingAs($fx['encargadoA'])->get('/reports?type=estimated_profit')->assertForbidden();

    // CANNOT manage users (users.manage -> 403) or business settings (settings.manage -> 403)
    $this->actingAs($fx['encargadoA'])->postJson('/settings/users', [
        'name' => 'No Permitido',
        'email' => 'nopermitido@alfa.ni',
        'password' => 'Secret123!',
        'password_confirmation' => 'Secret123!',
        'role' => 'vendedor',
        'branch_id' => $fx['branchA']->id,
    ])->assertForbidden();

    $this->actingAs($fx['encargadoA'])->patchJson('/settings/business', [
        'name' => 'Cambio no permitido',
    ])->assertForbidden();
});

it('enforces supervisor permissions: can view dashboard/kardex/reports/profit/audit, cannot create products or register purchases', function () {
    $fx = createSecurityTenantFixture();

    // CAN view dashboard, kardex, reports, estimated_profit, and audit logs
    $this->actingAs($fx['supervisorA'])->get('/dashboard')->assertOk();
    $this->actingAs($fx['supervisorA'])->get('/kardex')->assertOk();
    $this->actingAs($fx['supervisorA'])->get('/reports?type=daily_sales')->assertOk();
    $this->actingAs($fx['supervisorA'])->get('/reports?type=estimated_profit')->assertOk();
    $this->actingAs($fx['supervisorA'])->getJson('/settings/audit')->assertOk();

    // CANNOT create products (403)
    $this->actingAs($fx['supervisorA'])->postJson('/products', [
        'sku' => 'SUP-SKU-01',
        'name' => 'Bloqueado',
        'base_unit_id' => $fx['unitA']->id,
        'purchase_cost' => '10.0000',
        'sale_price' => '20.00',
        'minimum_stock' => '1.0000',
    ])->assertForbidden();

    // CANNOT create purchases (403)
    $this->actingAs($fx['supervisorA'])->postJson('/purchases', [
        'supplier_id' => $fx['supplierA']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '2', 'unit_cost' => '75.00']],
    ])->assertForbidden();

    // CANNOT create sales (403)
    $this->actingAs($fx['supervisorA'])->postJson('/sales', [
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '120.00']],
    ])->assertForbidden();
});

it('enforces strict cross-business tenant isolation across products, sales, purchases, and branch switching', function () {
    $fx = createSecurityTenantFixture();

    // Create a sale and a pending purchase in Business A
    $saleRes = $this->actingAs($fx['adminA'])->postJson('/sales', [
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '1']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '120.00']],
    ])->assertCreated();
    $saleAId = $saleRes->json('sale.id');

    $purchaseRes = $this->actingAs($fx['adminA'])->postJson('/purchases', [
        'supplier_id' => $fx['supplierA']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $fx['productA']->id, 'quantity' => '5', 'unit_cost' => '75.00']],
    ])->assertCreated();
    $purchaseAId = $purchaseRes->json('data.id');

    // Create a valid unit for Business B so payload validation passes and tenant guard is tested directly
    $unitB = Unit::query()->create([
        'business_id' => $fx['businessB']->id,
        'name' => 'Unidad Beta',
        'abbreviation' => 'UNDB',
        'is_active' => true,
    ]);

    // Admin of Business B CANNOT view or modify Business A's product
    $this->actingAs($fx['adminB'])->getJson("/products/{$fx['productA']->id}")->assertNotFound();
    $this->actingAs($fx['adminB'])->putJson("/products/{$fx['productA']->id}", [
        'sku' => $fx['productA']->sku,
        'name' => 'Cross-Tenant Tamper',
        'base_unit_id' => $unitB->id,
        'purchase_cost' => '1.0000',
        'sale_price' => '2.00',
        'minimum_stock' => '0.0000',
    ])->assertNotFound();

    // Verify product A is completely untouched
    expect(Product::query()->findOrFail($fx['productA']->id)->name)->toBe('Café Molido 400g');

    // Admin B CANNOT toggle or delete Business A's product
    $this->actingAs($fx['adminB'])->patchJson("/products/{$fx['productA']->id}/toggle")->assertNotFound();
    $this->actingAs($fx['adminB'])->deleteJson("/products/{$fx['productA']->id}")->assertNotFound();

    // Admin B CANNOT view, void, or return Business A's sale
    $this->actingAs($fx['adminB'])->getJson("/sales/{$saleAId}")->assertNotFound();
    $this->actingAs($fx['adminB'])->postJson("/sales/{$saleAId}/void", ['reason' => 'Cross-tenant'])->assertNotFound();
    expect(Sale::query()->findOrFail($saleAId)->status)->toBe(Sale::STATUS_CONFIRMED);

    // Admin B CANNOT view, receive, or cancel Business A's purchase
    $this->actingAs($fx['adminB'])->getJson("/purchases/{$purchaseAId}")->assertNotFound();
    $this->actingAs($fx['adminB'])->postJson("/purchases/{$purchaseAId}/receive")->assertNotFound();
    $this->actingAs($fx['adminB'])->postJson("/purchases/{$purchaseAId}/cancel", ['reason' => 'Cross-tenant'])->assertNotFound();
    expect(Purchase::query()->findOrFail($purchaseAId)->status)->toBe(Purchase::STATUS_PENDING);

    // Admin B CANNOT switch to Business A's branch
    $this->actingAs($fx['adminB'])->postJson('/branch/switch', [
        'branch_id' => $fx['branchA']->id,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['branch_id']);

    // Business B API listings MUST return 0 of Business A's records
    Sanctum::actingAs($fx['adminB']);
    $this->getJson('/api/products')->assertOk()->assertJsonPath('total', 0);
    $this->getJson('/api/sales')->assertOk()->assertJsonPath('sales.total', 0);
    $this->getJson('/api/purchases')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/kardex')->assertOk()->assertJsonPath('meta.total', 0);
});

it('throttles excessive failed login attempts on web and API and rejects inactive accounts', function () {
    $fx = createSecurityTenantFixture();

    // Clear any prior limiter state
    RateLimiter::clear(strtolower($fx['adminA']->email).'|127.0.0.1');
    RateLimiter::clear('api-login|'.strtolower($fx['adminA']->email).'|127.0.0.1');

    // 5 failed web login attempts
    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', [
            'email' => $fx['adminA']->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    // 6th attempt even with valid password must be throttled
    $throttled = $this->post('/login', [
        'email' => $fx['adminA']->email,
        'password' => 'password',
    ]);
    $throttled->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Demasiados intentos');

    // API login rate limit check
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/login', [
            'email' => $fx['encargadoA']->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    $apiThrottled = $this->postJson('/api/auth/login', [
        'email' => $fx['encargadoA']->email,
        'password' => 'password',
    ])->assertUnprocessable();

    expect($apiThrottled->json('errors.email.0'))->toContain('Demasiados intentos');

    // Inactive user is blocked from logging in
    $fx['vendedorA']->update(['is_active' => false]);
    $this->postJson('/api/auth/login', [
        'email' => $fx['vendedorA']->email,
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});
