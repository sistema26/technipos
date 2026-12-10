<?php

use App\Domain\Reports\Services\ReportService;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function createReportsFixture(): array
{
    (new RolePermissionSeeder())->run();

    $business = Business::query()->create([
        'name' => 'Kiosco Reportes Central',
        'legal_name' => 'Kiosco Reportes S.A.',
        'tax_id' => 'J0310000777001',
        'currency_code' => 'NIO',
        'currency_symbol' => 'C$',
        'secondary_currency_code' => 'USD',
        'exchange_rate' => '36.6243',
        'tax_rate' => '0.00',
        'allow_negative_stock' => false,
        'is_active' => true,
    ]);

    $branch = Branch::query()->create([
        'business_id' => $business->id,
        'code' => 'REP-001',
        'name' => 'Sucursal Reportes',
        'is_main' => true,
        'is_active' => true,
    ]);

    $admin = User::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'name' => 'Admin Reportes',
        'email' => 'admin-rep@technipos.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $admin->assignRole('administrador');

    $vendedor = User::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'name' => 'Vendedor Reportes',
        'email' => 'vendedor-rep@technipos.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $vendedor->assignRole('vendedor');

    $category = Category::query()->create([
        'business_id' => $business->id,
        'name' => 'Bebidas',
        'slug' => 'bebidas-rep',
        'is_active' => true,
    ]);

    $unit = Unit::query()->create([
        'business_id' => $business->id,
        'name' => 'Unidad',
        'abbreviation' => 'UND',
        'is_active' => true,
    ]);

    $packUnit = Unit::query()->create([
        'business_id' => $business->id,
        'name' => 'Six-Pack',
        'abbreviation' => '6PK',
        'is_active' => true,
    ]);

    $supplier = Supplier::query()->create([
        'business_id' => $business->id,
        'name' => 'Proveedor Reportes S.A.',
        'is_active' => true,
    ]);

    $coffee = Product::query()->create([
        'business_id' => $business->id,
        'category_id' => $category->id,
        'sku' => 'REP-CAF-01',
        'name' => 'Café Instantáneo 200g',
        'purchase_cost' => '40.0000',
        'sale_price' => '70.00',
        'minimum_stock' => '15.0000',
        'base_unit_id' => $unit->id,
        'is_active' => true,
    ]);

    $juice = Product::query()->create([
        'business_id' => $business->id,
        'category_id' => $category->id,
        'sku' => 'REP-JUG-02',
        'name' => 'Jugo Naranja 500ml',
        'purchase_cost' => '15.0000',
        'sale_price' => '25.00',
        'minimum_stock' => '5.0000',
        'base_unit_id' => $unit->id,
        'is_active' => true,
    ]);

    $juiceSixPack = ProductUnit::query()->create([
        'product_id' => $juice->id,
        'unit_id' => $packUnit->id,
        'conversion_factor' => '6.0000',
        'sale_price' => '140.00',
        'is_sellable' => true,
        'is_purchasable' => true,
    ]);

    // Seed initial stock via real received purchase:
    // Coffee: 20 units @ C$ 40.00 = C$ 800.00
    // Juice:  18 units @ C$ 15.00 = C$ 270.00
    // Total received purchase = C$ 1,070.00
    return compact('business', 'branch', 'admin', 'vendedor', 'supplier', 'coffee', 'juice', 'juiceSixPack');
}

it('mathematically reconciles sales, excluded voided sales, purchases, inventory valuation, and estimated_profit using unit_cost_snapshot', function () {
    $fx = createReportsFixture();
    $today = now()->toDateString();

    // 1. Received purchase (C$ 1,070.00): 20 coffee @ 40.00 + 18 juice @ 15.00
    $p1 = $this->actingAs($fx['admin'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'supplier_invoice_number' => 'FAC-REP-01',
        'purchase_date' => $today,
        'items' => [
            ['product_id' => $fx['coffee']->id, 'quantity' => '20', 'unit_cost' => '40.00'],
            ['product_id' => $fx['juice']->id, 'quantity' => '18', 'unit_cost' => '15.00'],
        ],
    ])->assertCreated();

    $this->actingAs($fx['admin'])->postJson("/purchases/{$p1->json('data.id')}/receive")->assertOk();

    // 2. Pending purchase (C$ 200.00): MUST NOT affect inventory valuation
    $this->actingAs($fx['admin'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'supplier_invoice_number' => 'FAC-REP-02',
        'purchase_date' => $today,
        'items' => [
            ['product_id' => $fx['coffee']->id, 'quantity' => '5', 'unit_cost' => '40.00'],
        ],
    ])->assertCreated();

    // 3. Confirmed Sale #1: 5 coffee @ C$ 70.00 = C$ 350.00, global discount C$ 20.00 => Net = C$ 330.00
    //    Snapshot cost = 5 * 40.0000 = C$ 200.00
    $this->actingAs($fx['admin'])->postJson('/sales', [
        'discount' => '20.00',
        'items' => [
            ['product_id' => $fx['coffee']->id, 'quantity' => '5'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '330.00'],
        ],
    ])->assertCreated();

    // 4. Confirmed Sale #2: 2 Six-Packs of juice (= 12 base units) @ C$ 140.00 = C$ 280.00
    //    Snapshot cost = 12 * 15.0000 = C$ 180.00
    $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            [
                'product_id' => $fx['juice']->id,
                'product_unit_id' => $fx['juiceSixPack']->id,
                'quantity' => '2',
            ],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_TRANSFER, 'amount' => '280.00', 'reference' => 'TRF-280'],
        ],
    ])->assertCreated();

    // 5. Sale #3 (VOIDED): 3 coffee @ C$ 70.00 = C$ 210.00 -> voided so MUST be excluded from revenue & profit
    $voidedSaleRes = $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['coffee']->id, 'quantity' => '3'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '210.00'],
        ],
    ])->assertCreated();

    $this->actingAs($fx['admin'])->postJson("/sales/{$voidedSaleRes->json('sale.id')}/void", [
        'reason' => 'Venta anulada para probar exclusión en reportes',
    ])->assertOk();

    // 6. Change coffee purchase_cost AFTER sales to prove estimated_profit uses historical unit_cost_snapshot
    $fx['coffee']->update(['purchase_cost' => '99.0000']);

    // Expected math:
    // Confirmed Net Sales = 330.00 + 280.00 = 610.00 (voided 210.00 excluded!)
    // Snapshot COGS       = (5 * 40.0000) + (12 * 15.0000) = 200.00 + 180.00 = 380.00
    // Estimated Profit    = 610.00 - 380.00 = 230.00
    // Remaining Stock     = Coffee: 20 - 5 = 15 @ 40.0000 = 600.00; Juice: 18 - 12 = 6 @ 15.0000 = 90.00
    // Total Stock Value   = 600.00 + 90.00 = 690.00

    $token = $fx['admin']->createToken('reports-test')->plainTextToken;
    $headers = ['Authorization' => "Bearer {$token}"];

    // Check daily_sales report
    $dailySales = $this->withHeaders($headers)
        ->getJson("/api/reports/daily_sales?from={$today}&to={$today}")
        ->assertOk()
        ->json('data');

    expect($dailySales['totals']['total'])->toBe('610.00')
        ->and($dailySales['totals']['discount'])->toBe('20.00')
        ->and(count($dailySales['rows']))->toBe(2);

    // Check estimated_profit report
    $profit = $this->withHeaders($headers)
        ->getJson("/api/reports/estimated_profit?from={$today}&to={$today}")
        ->assertOk()
        ->json('data');

    expect($profit['totals']['revenue'])->toBe('610.00')
        ->and($profit['totals']['cost'])->toBe('380.00')
        ->and($profit['totals']['profit'])->toBe('230.00')
        ->and($profit['meta']['cost_basis'])->toBe('unit_cost_snapshot');

    // Check purchases report
    $purchases = $this->withHeaders($headers)
        ->getJson("/api/reports/purchases?from={$today}&to={$today}")
        ->assertOk()
        ->json('data');

    $receivedSummary = collect($purchases['summary'])->firstWhere('key', 'received_total');
    $pendingSummary = collect($purchases['summary'])->firstWhere('key', 'pending_total');

    expect(count($purchases['rows']))->toBe(2)
        ->and($receivedSummary['value'])->toBe('1070.00')
        ->and($pendingSummary['value'])->toBe('200.00');

    // Check inventory_current valuation report
    $inventory = $this->withHeaders($headers)
        ->getJson('/api/reports/inventory_current')
        ->assertOk()
        ->json('data');

    expect($inventory['totals']['inventory_value'])->toBe('690.00')
        ->and($inventory['totals']['quantity'])->toBe('21.0000');

    // Verify stock balance directly matches report
    $coffeeBalance = StockBalance::query()->where('product_id', $fx['coffee']->id)->firstOrFail();
    $juiceBalance = StockBalance::query()->where('product_id', $fx['juice']->id)->firstOrFail();
    expect((string) $coffeeBalance->quantity)->toBe('15.0000')
        ->and((string) $juiceBalance->quantity)->toBe('6.0000');
});

it('serves all 9 PRD report types with HTTP 200 on both web /reports and API /api/reports/{type}', function () {
    $fx = createReportsFixture();
    $token = $fx['admin']->createToken('all-reports')->plainTextToken;

    $allNineTypes = [
        ReportService::TYPE_DAILY_SALES,
        ReportService::TYPE_PERIOD_SALES,
        ReportService::TYPE_SALES_BY_PRODUCT,
        ReportService::TYPE_TOP_PRODUCTS,
        ReportService::TYPE_PURCHASES,
        ReportService::TYPE_INVENTORY_CURRENT,
        ReportService::TYPE_INVENTORY_LOW,
        ReportService::TYPE_KARDEX,
        ReportService::TYPE_ESTIMATED_PROFIT,
    ];

    foreach ($allNineTypes as $type) {
        $this->actingAs($fx['admin'])
            ->get("/reports?type={$type}")
            ->assertOk();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/reports/{$type}")
            ->assertOk()
            ->assertJsonPath('data.type', $type)
            ->assertJsonStructure([
                'data' => [
                    'type',
                    'title',
                    'period',
                    'summary',
                    'columns',
                    'rows',
                    'totals',
                ],
            ]);
    }
});

it('exports daily_sales and inventory_current as valid PDF documents with %PDF- magic bytes', function () {
    $fx = createReportsFixture();

    foreach (['daily_sales', 'inventory_current'] as $type) {
        $response = $this->actingAs($fx['admin'])
            ->get("/reports/export/{$type}/pdf");

        $response->assertOk();

        $contentType = (string) $response->headers->get('content-type');
        $bytes = $response->getContent();

        expect($contentType)->toContain('application/pdf')
            ->and(str_starts_with((string) $bytes, '%PDF-'))->toBeTrue()
            ->and(strlen((string) $bytes))->toBeGreaterThan(500);
    }

    expect(AuditLog::query()->where('action', 'reports.exported')->count())->toBe(2);
});

it('exports daily_sales and kardex as Excel-compatible UTF-8 BOM CSV streams', function () {
    $fx = createReportsFixture();

    // Generate at least one stock movement & sale so CSV contains rows
    $p = $this->actingAs($fx['admin'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $fx['coffee']->id, 'quantity' => '10', 'unit_cost' => '40.00']],
    ])->assertCreated();
    $this->actingAs($fx['admin'])->postJson("/purchases/{$p->json('data.id')}/receive")->assertOk();

    $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [['product_id' => $fx['coffee']->id, 'quantity' => '2']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '140.00']],
    ])->assertCreated();

    foreach (['daily_sales', 'kardex'] as $type) {
        $response = $this->actingAs($fx['admin'])
            ->get("/reports/export/{$type}/excel");

        $response->assertOk();

        $csv = $response->streamedContent();

        // Must begin with UTF-8 BOM
        expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
            ->and($csv)->toContain('TechNiPos')
            ->and($csv)->toContain('Kiosco Reportes Central');
    }
});

it('returns expected JSON structures for Sanctum API dashboard, kardex, sales report, and inventory report, and masks costs for vendedor', function () {
    $fx = createReportsFixture();

    // Obtain a real Sanctum token via POST /api/auth/login
    $loginRes = $this->postJson('/api/auth/login', [
        'email' => $fx['admin']->email,
        'password' => 'password',
        'device_name' => 'pest-acceptance',
    ])->assertOk();

    $adminToken = (string) $loginRes->json('token');
    expect($adminToken)->not->toBeEmpty();

    $adminHeaders = ['Authorization' => "Bearer {$adminToken}"];

    // GET /api/dashboard
    $this->withHeaders($adminHeaders)
        ->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.metrics.can_view_financials', true)
        ->assertJsonStructure([
            'data' => [
                'metrics' => [
                    'period' => ['preset', 'label', 'from', 'to'],
                    'can_view_financials',
                    'kpis' => [
                        'sales_total',
                        'sales_count',
                        'average_ticket',
                        'purchases_total',
                        'inventory_value',
                        'low_stock_count',
                        'out_of_stock_count',
                    ],
                    'top_products',
                    'daily_series',
                    'stock_alerts',
                    'recent_movements',
                ],
                'filters',
                'periodPresets',
                'availableBranches',
            ],
        ]);

    // GET /api/kardex
    $this->withHeaders($adminHeaders)
        ->getJson('/api/kardex')
        ->assertOk()
        ->assertJsonPath('meta.immutable', true)
        ->assertJsonStructure([
            'data',
            'summary',
            'movement_types',
            'meta' => ['current_page', 'last_page', 'per_page', 'total', 'immutable'],
        ]);

    // GET /api/reports/sales
    $this->withHeaders($adminHeaders)
        ->getJson('/api/reports/sales')
        ->assertOk()
        ->assertJsonPath('data.type', ReportService::TYPE_DAILY_SALES)
        ->assertJsonStructure(['data' => ['type', 'title', 'summary', 'columns', 'rows', 'totals']]);

    // GET /api/reports/inventory
    $this->withHeaders($adminHeaders)
        ->getJson('/api/reports/inventory')
        ->assertOk()
        ->assertJsonPath('data.type', ReportService::TYPE_INVENTORY_CURRENT)
        ->assertJsonStructure(['data' => ['type', 'title', 'summary', 'columns', 'rows', 'totals']]);
});

it('masks cost and financial dashboard metrics for vendedor via Sanctum API', function () {
    $fx = createReportsFixture();

    $vendedorToken = $fx['vendedor']->createToken('vendedor-dash')->plainTextToken;
    $vendedorDash = $this->withHeader('Authorization', "Bearer {$vendedorToken}")
        ->getJson('/api/dashboard')
        ->assertOk()
        ->json('data.metrics');

    expect($vendedorDash['can_view_financials'])->toBeFalse()
        ->and($vendedorDash['kpis']['purchases_total'])->toBeNull()
        ->and($vendedorDash['kpis']['inventory_value'])->toBeNull()
        ->and($vendedorDash['kpis']['inventory_value_usd'])->toBeNull();
});
