<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Category;
use App\Models\Kardex;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function createPurchasesInventoryFixture(): array
{
    (new RolePermissionSeeder())->run();

    $business = Business::query()->create([
        'name' => 'Distribuidora TechNiPos',
        'legal_name' => 'Distribuidora TechNiPos S.A.',
        'tax_id' => 'J0310000888001',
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
        'code' => 'SUC-001',
        'name' => 'Bodega Central',
        'is_main' => true,
        'is_active' => true,
    ]);

    $encargado = User::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'name' => 'Encargado Inventario',
        'email' => 'encargado-inv@technipos.ni',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $encargado->assignRole('encargado');

    $vendedor = User::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'name' => 'Vendedor Sin Permiso',
        'email' => 'vendedor-inv@technipos.ni',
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

    $supplier = Supplier::query()->create([
        'business_id' => $business->id,
        'name' => 'Embotelladora Nacional S.A.',
        'tax_id' => 'J0310000111222',
        'contact_name' => 'Roberto Rivas',
        'phone' => '+505 2255-0001',
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'business_id' => $business->id,
        'category_id' => $category->id,
        'sku' => 'BEB-100',
        'barcode' => '7441002000100',
        'name' => 'Jugo Tropical 500ml',
        'purchase_cost' => '20.0000',
        'sale_price' => '35.00',
        'minimum_stock' => '10.0000',
        'base_unit_id' => $botUnit->id,
        'is_active' => true,
    ]);

    $cajaPresentation = ProductUnit::query()->create([
        'product_id' => $product->id,
        'unit_id' => $cajaUnit->id,
        'conversion_factor' => '24.0000',
        'barcode' => '7441002000247',
        'sale_price' => '780.00',
        'is_sellable' => true,
        'is_purchasable' => true,
    ]);

    // Existing stock: 12 BOT @ average_cost C$ 20.0000
    StockBalance::query()->create([
        'business_id' => $business->id,
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'quantity' => '12.0000',
        'reserved_quantity' => '0.0000',
        'average_cost' => '20.0000',
    ]);

    return compact('business', 'branch', 'encargado', 'vendedor', 'supplier', 'product', 'cajaPresentation');
}

it('creates a pending purchase without modifying stock_balances, stock_movements, or kardex', function () {
    $fx = createPurchasesInventoryFixture();

    $response = $this->actingAs($fx['encargado'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'supplier_invoice_number' => 'FAC-PROV-001',
        'purchase_date' => now()->toDateString(),
        'idempotency_key' => 'purchase-pending-001',
        'items' => [
            [
                'product_id' => $fx['product']->id,
                'product_unit_id' => $fx['cajaPresentation']->id,
                'quantity' => '2', // 2 Cajas x 24 = 48 base units
                'unit_cost' => '504.00', // 504 / 24 = 21.0000 per base unit
            ],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', Purchase::STATUS_PENDING)
        ->assertJsonPath('data.total', '1008.00');

    $purchase = Purchase::query()->with('items')->findOrFail($response->json('data.id'));

    expect($purchase->status)->toBe(Purchase::STATUS_PENDING)
        ->and($purchase->received_at)->toBeNull()
        ->and((string) $purchase->items->firstOrFail()->base_quantity)->toBe('48.0000');

    // Stock MUST remain untouched at 12.0000 and ZERO stock_movements / kardex entries created
    $balance = StockBalance::query()->where('product_id', $fx['product']->id)->firstOrFail();

    expect((string) $balance->quantity)->toBe('12.0000')
        ->and((string) $balance->average_cost)->toBe('20.0000')
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(Kardex::query()->count())->toBe(0);

    // Idempotent replay does not create a duplicate purchase
    $replay = $this->actingAs($fx['encargado'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'supplier_invoice_number' => 'FAC-PROV-001',
        'purchase_date' => now()->toDateString(),
        'idempotency_key' => 'purchase-pending-001',
        'items' => [
            [
                'product_id' => $fx['product']->id,
                'product_unit_id' => $fx['cajaPresentation']->id,
                'quantity' => '2',
                'unit_cost' => '504.00',
            ],
        ],
    ])->assertCreated();

    expect($replay->json('data.id'))->toBe($purchase->id)
        ->and(Purchase::query()->count())->toBe(1);
});

it('receives a multi-unit presentation purchase atomically, updates weighted average_cost and purchase_cost, and blocks double-receive, cancel, or physical delete', function () {
    $fx = createPurchasesInventoryFixture();

    $createResponse = $this->actingAs($fx['encargado'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'supplier_invoice_number' => 'FAC-PROV-002',
        'purchase_date' => now()->toDateString(),
        'items' => [
            [
                'product_id' => $fx['product']->id,
                'product_unit_id' => $fx['cajaPresentation']->id,
                'quantity' => '2', // 2 Cajas x 24 = +48 base units
                'unit_cost' => '504.00', // line_total = 1008.00 => 21.0000 per base unit
            ],
        ],
    ])->assertCreated();

    $purchase = Purchase::query()->findOrFail($createResponse->json('data.id'));

    // Receive the purchase
    $this->actingAs($fx['encargado'])
        ->postJson("/purchases/{$purchase->id}/receive", [
            'notes' => 'Mercadería recibida completa',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', Purchase::STATUS_RECEIVED);

    $purchase->refresh();
    $balance = StockBalance::query()->where('product_id', $fx['product']->id)->firstOrFail();
    $fx['product']->refresh();

    // Weighted average cost: (12 * 20.0000 + 48 * 21.0000) / (12 + 48) = 1248 / 60 = 20.8000
    expect($purchase->status)->toBe(Purchase::STATUS_RECEIVED)
        ->and($purchase->received_by)->toBe($fx['encargado']->id)
        ->and($purchase->received_at)->not->toBeNull()
        ->and((string) $balance->quantity)->toBe('60.0000')
        ->and((string) $balance->average_cost)->toBe('20.8000')
        ->and((string) $fx['product']->purchase_cost)->toBe('21.0000');

    // Kardex entry created with purchase_received
    $kardex = Kardex::query()
        ->where('product_id', $fx['product']->id)
        ->where('movement_type', StockMovement::TYPE_PURCHASE_RECEIVED)
        ->where('document_reference', $purchase->purchase_number)
        ->first();

    expect($kardex)->not->toBeNull()
        ->and((string) $kardex->quantity_in)->toBe('48.0000')
        ->and((string) $kardex->quantity_out)->toBe('0.0000')
        ->and((string) $kardex->balance_before)->toBe('12.0000')
        ->and((string) $kardex->balance_after)->toBe('60.0000')
        ->and((string) $kardex->unit_cost)->toBe('21.0000')
        ->and($kardex->user_id)->toBe($fx['encargado']->id);

    // AuditLog recorded
    expect(AuditLog::query()->where('action', 'purchase.received')->where('auditable_id', $purchase->id)->exists())
        ->toBeTrue();

    // Double-receiving MUST be blocked (HTTP 422) and stock unchanged
    $this->actingAs($fx['encargado'])
        ->postJson("/purchases/{$purchase->id}/receive")
        ->assertUnprocessable();

    expect((string) StockBalance::query()->where('product_id', $fx['product']->id)->value('quantity'))
        ->toBe('60.0000');

    // Cancelling a received purchase MUST be blocked (HTTP 422)
    $this->actingAs($fx['encargado'])
        ->postJson("/purchases/{$purchase->id}/cancel", ['reason' => 'Intento inválido'])
        ->assertUnprocessable();

    // Physically deleting a received purchase MUST throw LogicException
    expect(fn () => $purchase->delete())->toThrow(LogicException::class);

    // Cancelling a pending purchase succeeds without touching stock
    $pendingResponse = $this->actingAs($fx['encargado'])->postJson('/purchases', [
        'supplier_id' => $fx['supplier']->id,
        'purchase_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $fx['product']->id, 'quantity' => '5', 'unit_cost' => '20.00'],
        ],
    ])->assertCreated();

    $pendingId = $pendingResponse->json('data.id');
    $this->actingAs($fx['encargado'])
        ->postJson("/purchases/{$pendingId}/cancel", ['reason' => 'Proveedor sin stock'])
        ->assertOk()
        ->assertJsonPath('data.status', Purchase::STATUS_CANCELLED);

    expect((string) StockBalance::query()->where('product_id', $fx['product']->id)->value('quantity'))
        ->toBe('60.0000');
});

it('requires inventory.adjust permission and mandatory reason for manual adjustments and logs user_id in kardex and audit_logs', function () {
    $fx = createPurchasesInventoryFixture();

    // Vendedor without inventory.adjust gets 403
    $this->actingAs($fx['vendedor'])->postJson('/inventory/adjust', [
        'product_id' => $fx['product']->id,
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_IN,
        'quantity' => '5',
        'notes' => 'Conteo físico',
    ])->assertForbidden();

    // Missing reason/notes fails validation with 422
    $this->actingAs($fx['encargado'])->postJson('/inventory/adjust', [
        'product_id' => $fx['product']->id,
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_IN,
        'quantity' => '5',
        'notes' => '',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['notes']);

    // Valid adjustment_in (+8 units)
    $this->actingAs($fx['encargado'])->postJson('/inventory/adjust', [
        'product_id' => $fx['product']->id,
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_IN,
        'quantity' => '8',
        'notes' => 'Sobrante encontrado en conteo físico mensual',
    ])->assertCreated();

    expect((string) StockBalance::query()->where('product_id', $fx['product']->id)->value('quantity'))
        ->toBe('20.0000');

    // Valid adjustment_out (-3 units)
    $this->actingAs($fx['encargado'])->postJson('/inventory/adjust', [
        'product_id' => $fx['product']->id,
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_OUT,
        'quantity' => '3',
        'notes' => 'Merma por botellas dañadas en almacén',
    ])->assertCreated();

    expect((string) StockBalance::query()->where('product_id', $fx['product']->id)->value('quantity'))
        ->toBe('17.0000');

    // Outward adjustment exceeding available stock (17) is rejected when negative stock disallowed
    $this->actingAs($fx['encargado'])->postJson('/inventory/adjust', [
        'product_id' => $fx['product']->id,
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_OUT,
        'quantity' => '50',
        'notes' => 'Intento exceder existencia',
    ])->assertUnprocessable();

    $kardexOut = Kardex::query()
        ->where('product_id', $fx['product']->id)
        ->where('movement_type', StockMovement::TYPE_ADJUSTMENT_OUT)
        ->first();

    expect($kardexOut)->not->toBeNull()
        ->and($kardexOut->user_id)->toBe($fx['encargado']->id)
        ->and((string) $kardexOut->quantity_out)->toBe('3.0000')
        ->and((string) $kardexOut->balance_before)->toBe('20.0000')
        ->and((string) $kardexOut->balance_after)->toBe('17.0000')
        ->and($kardexOut->notes)->toBe('Merma por botellas dañadas en almacén');

    $auditLog = AuditLog::query()
        ->where('action', 'inventory.adjusted')
        ->where('user_id', $fx['encargado']->id)
        ->latest('id')
        ->first();

    expect($auditLog)->not->toBeNull();
});

it('enforces strict immutability on Kardex, StockMovement, and AuditLog rows', function () {
    $fx = createPurchasesInventoryFixture();

    $this->actingAs($fx['encargado'])->postJson('/inventory/adjust', [
        'product_id' => $fx['product']->id,
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_IN,
        'quantity' => '4',
        'notes' => 'Ajuste para probar inmutabilidad',
    ])->assertCreated();

    $kardex = Kardex::query()->firstOrFail();
    $movement = StockMovement::query()->firstOrFail();
    $audit = AuditLog::query()->firstOrFail();

    expect(fn () => $kardex->update(['notes' => 'Alterado']))->toThrow(LogicException::class)
        ->and(fn () => $kardex->delete())->toThrow(LogicException::class)
        ->and(fn () => $movement->update(['notes' => 'Alterado']))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class)
        ->and(fn () => $audit->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $audit->delete())->toThrow(LogicException::class);
});
