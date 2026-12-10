<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Kardex;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function createPosFixture(bool $allowNegativeStock = false): array
{
    (new RolePermissionSeeder())->run();

    $business = Business::query()->create([
        'name' => 'Kiosco Prueba POS',
        'legal_name' => 'Kiosco Prueba S.A.',
        'tax_id' => 'J0310000999001',
        'currency_code' => 'NIO',
        'currency_symbol' => 'C$',
        'secondary_currency_code' => 'USD',
        'exchange_rate' => '36.6243',
        'tax_rate' => '0.00',
        'allow_negative_stock' => $allowNegativeStock,
        'is_active' => true,
    ]);

    $branch = Branch::query()->create([
        'business_id' => $business->id,
        'code' => 'SUC-001',
        'name' => 'Sucursal Principal',
        'is_main' => true,
        'is_active' => true,
    ]);

    $admin = User::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'name' => 'Admin POS',
        'email' => 'admin-pos@technipos.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $admin->assignRole('administrador');

    $vendedor = User::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'name' => 'Vendedor POS',
        'email' => 'vendedor-pos@technipos.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $vendedor->assignRole('vendedor');

    $category = Category::query()->create([
        'business_id' => $business->id,
        'name' => 'Bebidas',
        'slug' => 'bebidas',
        'is_active' => true,
    ]);

    $botUnit = Unit::query()->create([
        'business_id' => $business->id,
        'name' => 'Botella',
        'abbreviation' => 'BOT',
        'is_active' => true,
    ]);

    $cajaUnit = Unit::query()->create([
        'business_id' => $business->id,
        'name' => 'Caja x 24',
        'abbreviation' => 'CJ24',
        'is_active' => true,
    ]);

    $soda = Product::query()->create([
        'business_id' => $business->id,
        'category_id' => $category->id,
        'sku' => 'BEB-001',
        'barcode' => '7441001000011',
        'name' => 'Coca-Cola 600ml',
        'purchase_cost' => '18.5000',
        'sale_price' => '30.00',
        'minimum_stock' => '10.0000',
        'base_unit_id' => $botUnit->id,
        'is_active' => true,
    ]);

    $sodaCaja = ProductUnit::query()->create([
        'product_id' => $soda->id,
        'unit_id' => $cajaUnit->id,
        'conversion_factor' => '24.0000',
        'barcode' => '7441001000028',
        'sale_price' => '680.00',
        'is_sellable' => true,
        'is_purchasable' => true,
    ]);

    $water = Product::query()->create([
        'business_id' => $business->id,
        'category_id' => $category->id,
        'sku' => 'BEB-002',
        'barcode' => '7441001000035',
        'name' => 'Agua Pura 500ml',
        'purchase_cost' => '8.2500',
        'sale_price' => '15.00',
        'minimum_stock' => '5.0000',
        'base_unit_id' => $botUnit->id,
        'is_active' => true,
    ]);

    $inactive = Product::query()->create([
        'business_id' => $business->id,
        'category_id' => $category->id,
        'sku' => 'INA-001',
        'name' => 'Producto Descontinuado',
        'purchase_cost' => '10.0000',
        'sale_price' => '20.00',
        'minimum_stock' => '0.0000',
        'base_unit_id' => $botUnit->id,
        'is_active' => false,
    ]);

    StockBalance::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'product_id' => $soda->id,
        'quantity' => '60.0000',
        'reserved_quantity' => '0.0000',
        'average_cost' => '19.2500',
    ]);

    StockBalance::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'product_id' => $water->id,
        'quantity' => '10.0000',
        'reserved_quantity' => '0.0000',
        'average_cost' => '8.2500',
    ]);

    StockBalance::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'product_id' => $inactive->id,
        'quantity' => '10.0000',
        'reserved_quantity' => '0.0000',
        'average_cost' => '10.0000',
    ]);

    return compact('business', 'branch', 'admin', 'vendedor', 'soda', 'sodaCaja', 'water', 'inactive');
}

it('sells active products by base unit and presentation, deducts stock, writes kardex, and captures immutable snapshots', function () {
    $fx = createPosFixture();

    $response = $this->actingAs($fx['admin'])->postJson('/sales', [
        'customer_name' => 'Cliente Mostrador',
        'idempotency_key' => 'sale-unit-and-caja-001',
        'items' => [
            [
                'product_id' => $fx['soda']->id,
                'product_unit_id' => $fx['sodaCaja']->id,
                'quantity' => '1', // 1 Caja x 24 = 24 BOT @ C$ 680.00
            ],
            [
                'product_id' => $fx['water']->id,
                'quantity' => '2', // 2 BOT @ C$ 15.00 = C$ 30.00
            ],
        ],
        'payments' => [
            [
                'method' => SalePayment::METHOD_CASH,
                'amount' => '710.00',
                'amount_received' => '750.00',
            ],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('idempotent_replay', false)
        ->assertJsonPath('sale.status', Sale::STATUS_CONFIRMED)
        ->assertJsonPath('sale.total', '710.00');

    $saleId = $response->json('sale.id');
    $sale = Sale::query()->with(['items', 'payments'])->findOrFail($saleId);

    // Stock deducted: soda 60 - 24 = 36.0000, water 10 - 2 = 8.0000
    $sodaBalance = StockBalance::query()->where('product_id', $fx['soda']->id)->firstOrFail();
    $waterBalance = StockBalance::query()->where('product_id', $fx['water']->id)->firstOrFail();

    expect((string) $sodaBalance->quantity)->toBe('36.0000')
        ->and((string) $waterBalance->quantity)->toBe('8.0000');

    // Sale items capture exact snapshots
    $sodaItem = $sale->items->firstWhere('product_id', $fx['soda']->id);
    $waterItem = $sale->items->firstWhere('product_id', $fx['water']->id);

    expect($sodaItem)->not->toBeNull()
        ->and($sodaItem->product_name_snapshot)->toBe('Coca-Cola 600ml')
        ->and((string) $sodaItem->quantity)->toBe('1.0000')
        ->and((string) $sodaItem->base_quantity)->toBe('24.0000')
        ->and((string) $sodaItem->unit_price)->toBe('680.00')
        ->and((string) $sodaItem->unit_cost_snapshot)->toBe('19.2500')
        ->and((string) $sodaItem->line_total)->toBe('680.00')
        ->and($waterItem)->not->toBeNull()
        ->and($waterItem->product_name_snapshot)->toBe('Agua Pura 500ml')
        ->and((string) $waterItem->base_quantity)->toBe('2.0000')
        ->and((string) $waterItem->unit_price)->toBe('15.00')
        ->and((string) $waterItem->unit_cost_snapshot)->toBe('8.2500');

    // StockMovement & Kardex entries created
    $sodaKardex = Kardex::query()
        ->where('product_id', $fx['soda']->id)
        ->where('movement_type', StockMovement::TYPE_SALE_CONFIRMED)
        ->where('document_reference', $sale->sale_number)
        ->first();

    expect($sodaKardex)->not->toBeNull()
        ->and((string) $sodaKardex->quantity_out)->toBe('24.0000')
        ->and((string) $sodaKardex->balance_before)->toBe('60.0000')
        ->and((string) $sodaKardex->balance_after)->toBe('36.0000')
        ->and((string) $sodaKardex->unit_cost)->toBe('19.2500');

    expect(StockMovement::query()->where('document_id', $sale->id)->where('movement_type', StockMovement::TYPE_SALE_CONFIRMED)->count())
        ->toBe(2);

    expect(AuditLog::query()->where('action', 'sale.confirmed')->where('auditable_id', $sale->id)->exists())
        ->toBeTrue();
});

it('preserves historical sale_items snapshots and totals when product prices change afterwards', function () {
    $fx = createPosFixture();

    $response = $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '3'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '45.00', 'amount_received' => '50.00'],
        ],
    ])->assertCreated();

    $saleId = $response->json('sale.id');

    // Mutate catalog product price, cost, and name AFTER the sale
    $fx['water']->update([
        'name' => 'Agua Premium Editada',
        'sale_price' => '99.00',
        'purchase_cost' => '50.0000',
    ]);

    $sale = Sale::query()->with('items')->findOrFail($saleId);
    /** @var SaleItem $item */
    $item = $sale->items->firstOrFail();

    expect((string) $sale->total)->toBe('45.00')
        ->and($item->product_name_snapshot)->toBe('Agua Pura 500ml')
        ->and((string) $item->unit_price)->toBe('15.00')
        ->and((string) $item->unit_cost_snapshot)->toBe('8.2500')
        ->and((string) $item->line_total)->toBe('45.00');
});

it('rejects selling an inactive product with HTTP 422', function () {
    $fx = createPosFixture();

    $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['inactive']->id, 'quantity' => '1'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '20.00'],
        ],
    ])->assertUnprocessable();

    Sanctum::actingAs($fx['admin']);
    $this->postJson('/api/sales', [
        'items' => [
            ['product_id' => $fx['inactive']->id, 'quantity' => '1'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '20.00'],
        ],
    ])->assertUnprocessable();

    expect(Sale::query()->count())->toBe(0)
        ->and((string) StockBalance::query()->where('product_id', $fx['inactive']->id)->value('quantity'))
        ->toBe('10.0000');
});

it('rejects overselling when allow_negative_stock is false and allows it when admin enables allow_negative_stock', function () {
    $fx = createPosFixture(allowNegativeStock: false);

    // Available stock for water is 10; requesting 15 must fail with 422
    $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '15'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '225.00'],
        ],
    ])->assertUnprocessable();

    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('10.0000')
        ->and(Sale::query()->count())->toBe(0);

    // Admin enables allow_negative_stock via settings endpoint
    $this->actingAs($fx['admin'])->patchJson('/settings/business', [
        'name' => $fx['business']->name,
        'currency_code' => $fx['business']->currency_code,
        'currency_symbol' => $fx['business']->currency_symbol,
        'secondary_currency_code' => $fx['business']->secondary_currency_code,
        'exchange_rate' => $fx['business']->exchange_rate,
        'tax_rate' => $fx['business']->tax_rate,
        'allow_negative_stock' => true,
    ])->assertOk();

    $this->actingAs($fx['admin']->fresh())->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '15'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '225.00'],
        ],
    ])->assertCreated()
        ->assertJsonPath('sale.total', '225.00');

    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('-5.0000')
        ->and(Sale::query()->count())->toBe(1);
});

it('enforces idempotency on POST /sales and POST /api/sales without duplicating sales or deducting stock twice', function () {
    $fx = createPosFixture();

    $webPayload = [
        'idempotency_key' => 'idem-web-key-001',
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '2'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '30.00'],
        ],
    ];

    $firstWeb = $this->actingAs($fx['admin'])->postJson('/sales', $webPayload)->assertCreated();
    $secondWeb = $this->actingAs($fx['admin'])->postJson('/sales', $webPayload)->assertOk();

    expect($secondWeb->json('sale.id'))->toBe($firstWeb->json('sale.id'))
        ->and($secondWeb->json('idempotent_replay'))->toBeTrue()
        ->and(Sale::query()->count())->toBe(1)
        ->and((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('8.0000');

    // Now verify POST /api/sales with Idempotency-Key header
    Sanctum::actingAs($fx['admin']);
    $apiPayload = [
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '3'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_TRANSFER, 'amount' => '45.00', 'reference' => 'TRF-1001'],
        ],
    ];

    $firstApi = $this->withHeader('Idempotency-Key', 'idem-api-key-002')
        ->postJson('/api/sales', $apiPayload)
        ->assertCreated();

    $secondApi = $this->withHeader('Idempotency-Key', 'idem-api-key-002')
        ->postJson('/api/sales', $apiPayload)
        ->assertOk();

    expect($secondApi->json('sale.id'))->toBe($firstApi->json('sale.id'))
        ->and($secondApi->json('idempotent_replay'))->toBeTrue()
        ->and(Sale::query()->count())->toBe(2)
        ->and((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('5.0000');
});

it('prevents double-selling the last remaining unit and never leaves negative stock', function () {
    $fx = createPosFixture(allowNegativeStock: false);

    StockBalance::query()
        ->where('product_id', $fx['water']->id)
        ->update(['quantity' => '1.0000']);

    $firstAttempt = $this->actingAs($fx['admin'])->postJson('/sales', [
        'idempotency_key' => 'last-unit-attempt-1',
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '1'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '15.00'],
        ],
    ]);

    $secondAttempt = $this->actingAs($fx['vendedor'])->postJson('/sales', [
        'idempotency_key' => 'last-unit-attempt-2',
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '1'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '15.00'],
        ],
    ]);

    $firstAttempt->assertCreated();
    $secondAttempt->assertUnprocessable();

    expect(Sale::query()->count())->toBe(1)
        ->and((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('0.0000');
});

it('voids a confirmed sale without physical deletion, restores exact stock, writes sale_void kardex, and blocks physical delete', function () {
    $fx = createPosFixture();

    $createResponse = $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['soda']->id, 'product_unit_id' => $fx['sodaCaja']->id, 'quantity' => '1'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '680.00'],
        ],
    ])->assertCreated();

    $sale = Sale::query()->findOrFail($createResponse->json('sale.id'));

    // Confirmed sale cannot be physically deleted
    expect(fn () => $sale->delete())->toThrow(LogicException::class);
    expect((string) StockBalance::query()->where('product_id', $fx['soda']->id)->value('quantity'))
        ->toBe('36.0000');

    // Void via web endpoint
    $this->actingAs($fx['admin'])->postJson("/sales/{$sale->id}/void", [
        'reason' => 'Error de facturación en caja',
    ])->assertOk()
        ->assertJsonPath('sale.status', Sale::STATUS_VOIDED)
        ->assertJsonPath('sale.payment_status', Sale::PAYMENT_REFUNDED);

    $sale->refresh();

    expect($sale->exists)->toBeTrue()
        ->and($sale->status)->toBe(Sale::STATUS_VOIDED)
        ->and($sale->voided_by)->toBe($fx['admin']->id)
        ->and($sale->void_reason)->toBe('Error de facturación en caja')
        ->and((string) StockBalance::query()->where('product_id', $fx['soda']->id)->value('quantity'))
        ->toBe('60.0000');

    $voidKardex = Kardex::query()
        ->where('product_id', $fx['soda']->id)
        ->where('movement_type', StockMovement::TYPE_SALE_VOID)
        ->where('document_reference', $sale->sale_number)
        ->first();

    expect($voidKardex)->not->toBeNull()
        ->and((string) $voidKardex->quantity_in)->toBe('24.0000')
        ->and((string) $voidKardex->balance_before)->toBe('36.0000')
        ->and((string) $voidKardex->balance_after)->toBe('60.0000');

    // Double-voiding via API is cleanly rejected
    Sanctum::actingAs($fx['admin']);
    $this->postJson("/api/sales/{$sale->id}/void", [
        'reason' => 'Intento duplicado',
    ])->assertUnprocessable();

    // Also verify voiding via /api/sales/{sale}/void works on a fresh confirmed sale
    $apiSaleResponse = $this->postJson('/api/sales', [
        'items' => [['product_id' => $fx['water']->id, 'quantity' => '4']],
        'payments' => [['method' => SalePayment::METHOD_CASH, 'amount' => '60.00']],
    ])->assertCreated();

    $apiSaleId = $apiSaleResponse->json('sale.id');
    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('6.0000');

    $this->postJson("/api/sales/{$apiSaleId}/void", [
        'reason' => 'Anulación vía API Sanctum',
    ])->assertOk()
        ->assertJsonPath('sale.status', Sale::STATUS_VOIDED);

    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('10.0000');
});

it('handles partial sale returns, restores stock with sale_return kardex, and rejects over-returning', function () {
    $fx = createPosFixture();

    $createResponse = $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['water']->id, 'quantity' => '5'],
        ],
        'payments' => [
            ['method' => SalePayment::METHOD_CASH, 'amount' => '75.00'],
        ],
    ])->assertCreated();

    $sale = Sale::query()->with('items')->findOrFail($createResponse->json('sale.id'));
    $saleItem = $sale->items->firstOrFail();

    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('5.0000');

    // Partial return of 2 units
    $this->actingAs($fx['admin'])->postJson("/sales/{$sale->id}/return", [
        'reason' => 'Cliente devolvió 2 botellas selladas',
        'items' => [
            ['sale_item_id' => $saleItem->id, 'quantity' => '2'],
        ],
    ])->assertOk()
        ->assertJsonPath('sale.status', Sale::STATUS_RETURNED);

    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('7.0000');

    $returnKardex = Kardex::query()
        ->where('product_id', $fx['water']->id)
        ->where('movement_type', StockMovement::TYPE_SALE_RETURN)
        ->where('document_reference', $sale->sale_number)
        ->first();

    expect($returnKardex)->not->toBeNull()
        ->and((string) $returnKardex->quantity_in)->toBe('2.0000')
        ->and((string) $returnKardex->balance_before)->toBe('5.0000')
        ->and((string) $returnKardex->balance_after)->toBe('7.0000');

    // Attempt to return 4 more (total 6 > sold 5) must be rejected with 422
    $this->actingAs($fx['admin'])->postJson("/sales/{$sale->id}/return", [
        'reason' => 'Excede cantidad vendida',
        'items' => [
            ['sale_item_id' => $saleItem->id, 'quantity' => '4'],
        ],
    ])->assertUnprocessable();

    expect((string) StockBalance::query()->where('product_id', $fx['water']->id)->value('quantity'))
        ->toBe('7.0000');
});

it('processes mixed cash + transfer payments with exact change and reconciles cash session open, movements, and close', function () {
    $fx = createPosFixture();

    // 1. Open cash session with C$ 1,000.00
    $openResponse = $this->actingAs($fx['admin'])->postJson('/cash-sessions/open', [
        'opening_amount' => '1000.00',
        'notes' => 'Apertura turno mañana',
    ])->assertCreated();

    $sessionId = $openResponse->json('cash_session.id');

    // 2. Manual cash out of C$ 150.00 (e.g. cambio / gastos menores)
    $this->actingAs($fx['admin'])->postJson("/cash-sessions/{$sessionId}/movements", [
        'type' => CashMovement::TYPE_OUT,
        'amount' => '150.00',
        'reason' => 'Compra de bolsas plásticas',
    ])->assertCreated();

    // 3. Mixed payment sale: 1 Caja Coca-Cola (680.00) + 2 Agua (30.00) = 710.00
    // Paid: Transfer C$ 300.00 + Cash C$ 410.00 (customer hands C$ 500.00 => change C$ 90.00)
    $saleResponse = $this->actingAs($fx['admin'])->postJson('/sales', [
        'items' => [
            ['product_id' => $fx['soda']->id, 'product_unit_id' => $fx['sodaCaja']->id, 'quantity' => '1'],
            ['product_id' => $fx['water']->id, 'quantity' => '2'],
        ],
        'payments' => [
            [
                'method' => SalePayment::METHOD_TRANSFER,
                'amount' => '300.00',
                'reference' => 'BANPRO-998877',
            ],
            [
                'method' => SalePayment::METHOD_CASH,
                'amount' => '410.00',
                'amount_received' => '500.00',
            ],
        ],
    ])->assertCreated();

    $sale = Sale::query()->with('payments')->findOrFail($saleResponse->json('sale.id'));
    $cashPayment = $sale->payments->firstWhere('method', SalePayment::METHOD_CASH);
    $transferPayment = $sale->payments->firstWhere('method', SalePayment::METHOD_TRANSFER);

    expect($sale->cash_session_id)->toBe($sessionId)
        ->and((string) $transferPayment->amount)->toBe('300.00')
        ->and((string) $cashPayment->amount)->toBe('410.00')
        ->and((string) $cashPayment->amount_received)->toBe('500.00')
        ->and((string) $cashPayment->change_amount)->toBe('90.00');

    // CashMovement for sale records ONLY the net cash portion (C$ 410.00)
    $saleCashMovement = CashMovement::query()
        ->where('cash_session_id', $sessionId)
        ->where('type', CashMovement::TYPE_SALE)
        ->where('reference_id', $sale->id)
        ->first();

    expect($saleCashMovement)->not->toBeNull()
        ->and((string) $saleCashMovement->amount)->toBe('410.00');

    // Expected cash in drawer = 1000.00 - 150.00 + 410.00 = 1260.00
    // Close with counted_amount = 1255.00 => difference = -5.00
    $closeResponse = $this->actingAs($fx['admin'])->postJson("/cash-sessions/{$sessionId}/close", [
        'counted_amount' => '1255.00',
        'notes' => 'Cierre de prueba',
    ])->assertOk();

    $closedSession = CashSession::query()->findOrFail($sessionId);

    expect($closedSession->status)->toBe(CashSession::STATUS_CLOSED)
        ->and((string) $closedSession->expected_amount)->toBe('1260.00')
        ->and((string) $closedSession->counted_amount)->toBe('1255.00')
        ->and((string) $closedSession->difference)->toBe('-5.00')
        ->and($closeResponse->json('cash_session.difference'))->toBe('-5.00');
});
