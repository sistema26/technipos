<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Inventory\Exceptions\InsufficientStockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Sales\Services\SaleNumberGenerator;
use App\Models\Branch;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateSaleAction
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly SaleNumberGenerator $saleNumberGenerator,
    ) {}

    /**
     * Execute the 10-step atomic POS sale creation transaction.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $user,
        Business $business,
        Branch $branch,
        array $payload,
        bool $loadRelations = true,
    ): Sale {
        // Step 1: Validate user, active business/branch, and permissions (sales.create + sales.discount)
        $this->authorizeAndValidateContext($user, $business, $branch, $payload);

        // Step 2: Check idempotency_key before opening a write transaction (only when caller provided one)
        $hasClientIdempotencyKey = trim((string) ($payload['idempotency_key'] ?? '')) !== '';
        $idempotencyKey = $this->resolveIdempotencyKey($payload);
        if ($hasClientIdempotencyKey) {
            $existingSale = $this->findExistingByIdempotencyKey($business->id, $idempotencyKey);
            if ($existingSale instanceof Sale) {
                return $loadRelations ? $this->loadSaleRelations($existingSale) : $existingSale;
            }
        }

        $rawItems = $payload['items'] ?? [];
        if (! is_array($rawItems) || count($rawItems) === 0) {
            throw ValidationException::withMessages([
                'items' => ['Debe incluir al menos un producto para confirmar la venta.'],
            ]);
        }

        $rawPayments = $payload['payments'] ?? [];
        if (! is_array($rawPayments) || count($rawPayments) === 0) {
            throw ValidationException::withMessages([
                'payments' => ['Debe registrar al menos un método de pago.'],
            ]);
        }

        try {
            $sale = DB::transaction(function () use (
                $user,
                $business,
                $branch,
                $payload,
                $idempotencyKey,
                $rawItems,
                $rawPayments,
            ): Sale {
                // Step 3: Sort items by product_id ascending to prevent deadlocks under concurrency
                $sortedItems = array_values($rawItems);
                usort($sortedItems, static function (array $a, array $b): int {
                    $cmp = ((int) ($a['product_id'] ?? 0)) <=> ((int) ($b['product_id'] ?? 0));
                    if ($cmp !== 0) {
                        return $cmp;
                    }

                    return ((int) ($a['product_unit_id'] ?? 0)) <=> ((int) ($b['product_unit_id'] ?? 0));
                });

                $productIds = array_values(array_unique(array_map(
                    static fn (array $item): int => (int) ($item['product_id'] ?? 0),
                    $sortedItems
                )));

                /** @var \Illuminate\Support\Collection<int, Product> $products */
                $products = Product::query()
                    ->with(['productUnits'])
                    ->where('business_id', $business->id)
                    ->whereIn('id', $productIds)
                    ->get()
                    ->keyBy('id');

                $unitsById = Unit::query()
                    ->where('business_id', $business->id)
                    ->get(['id', 'name', 'abbreviation'])
                    ->keyBy('id');

                // Verify every product belongs to business_id AND is_active === true
                foreach ($sortedItems as $index => $itemData) {
                    $productId = (int) ($itemData['product_id'] ?? 0);
                    $product = $products->get($productId);

                    if (! $product instanceof Product) {
                        throw ValidationException::withMessages([
                            "items.{$index}.product_id" => ['El producto seleccionado no existe o no pertenece a este negocio.'],
                        ]);
                    }

                    if (! $product->is_active) {
                        throw ValidationException::withMessages([
                            "items.{$index}.product_id" => ["El producto «{$product->name}» se encuentra inactivo y no puede venderse."],
                        ]);
                    }
                }

                // Step 4: Lock stock_balances in ascending product_id order, resolve presentation conversion factors
                /** @var \Illuminate\Support\Collection<int, StockBalance> $stockBalances */
                $stockBalances = StockBalance::query()
                    ->where('business_id', $business->id)
                    ->where('branch_id', $branch->id)
                    ->whereIn('product_id', $productIds)
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');

                $canEditPrice = $user->can('products.edit_price');
                $taxRate = Money::normalize((string) ($business->tax_rate ?? '0.00'), 2);
                $hasTax = Money::compare($taxRate, '0.00', 2) > 0;

                $preparedItems = [];
                /** @var array<int, string> $requestedBaseByProduct */
                $requestedBaseByProduct = [];

                $subtotal = '0.00';
                $lineDiscountsTotal = '0.00';

                foreach ($sortedItems as $index => $itemData) {
                    $productId = (int) $itemData['product_id'];
                    /** @var Product $product */
                    $product = $products->get($productId);

                    $quantity = Money::normalize((string) ($itemData['quantity'] ?? '0'), 4);
                    if (Money::compare($quantity, '0.0000', 4) <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => ["La cantidad para «{$product->name}» debe ser mayor que cero."],
                        ]);
                    }

                    $productUnit = null;
                    $productUnitId = isset($itemData['product_unit_id']) && $itemData['product_unit_id'] !== ''
                        ? (int) $itemData['product_unit_id']
                        : null;

                    if ($productUnitId !== null) {
                        $productUnit = $product->productUnits->firstWhere('id', $productUnitId);
                        if (! $productUnit instanceof ProductUnit || ! $productUnit->is_sellable) {
                            throw ValidationException::withMessages([
                                "items.{$index}.product_unit_id" => ["La presentación seleccionada para «{$product->name}» no es válida para venta."],
                            ]);
                        }
                    }

                    $conversionFactor = $productUnit instanceof ProductUnit
                        ? Money::normalize((string) $productUnit->conversion_factor, 4)
                        : '1.0000';

                    if (Money::compare($conversionFactor, '0.0000', 4) <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.product_unit_id" => ["El factor de conversión para «{$product->name}» no es válido."],
                        ]);
                    }

                    $baseQuantity = Money::mul($quantity, $conversionFactor, 4);

                    $catalogPrice = ($productUnit instanceof ProductUnit && $productUnit->sale_price !== null)
                        ? Money::normalize((string) $productUnit->sale_price, 2)
                        : Money::normalize((string) $product->sale_price, 2);

                    $unitPrice = $catalogPrice;
                    if (isset($itemData['unit_price']) && $itemData['unit_price'] !== '' && $itemData['unit_price'] !== null) {
                        $submittedPrice = Money::normalize((string) $itemData['unit_price'], 2);
                        if (Money::compare($submittedPrice, '0.00', 2) < 0) {
                            throw ValidationException::withMessages([
                                "items.{$index}.unit_price" => ['El precio unitario no puede ser negativo.'],
                            ]);
                        }
                        if (Money::compare($submittedPrice, $catalogPrice, 2) !== 0 && ! $canEditPrice) {
                            throw new AuthorizationException('No tiene permiso para modificar el precio de venta de los productos.');
                        }
                        $unitPrice = $submittedPrice;
                    }

                    $lineGross = Money::mul($quantity, $unitPrice, 2);
                    $lineDiscount = Money::normalize((string) ($itemData['discount'] ?? '0.00'), 2);
                    if (Money::compare($lineDiscount, '0.00', 2) < 0 || Money::compare($lineDiscount, $lineGross, 2) > 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.discount" => ["El descuento para «{$product->name}» debe estar entre 0 y {$lineGross}."],
                        ]);
                    }

                    $lineNet = Money::sub($lineGross, $lineDiscount, 2);
                    $lineTax = $hasTax ? Money::percentage($lineNet, $taxRate, 2) : '0.00';
                    $lineTotal = Money::add($lineNet, $lineTax, 2);

                    $balance = $stockBalances->get($productId);
                    $unitCostSnapshot = ($balance instanceof StockBalance && Money::compare((string) $balance->average_cost, '0.0000', 4) > 0)
                        ? Money::normalize((string) $balance->average_cost, 4)
                        : Money::normalize((string) $product->purchase_cost, 4);

                    $unitNameSnapshot = $productUnit instanceof ProductUnit
                        ? ($unitsById->get($productUnit->unit_id)?->name ?? 'Presentación')
                        : ($unitsById->get($product->base_unit_id)?->name ?? 'Unidad');

                    $requestedBaseByProduct[$productId] = Money::add(
                        $requestedBaseByProduct[$productId] ?? '0.0000',
                        $baseQuantity,
                        4
                    );

                    $subtotal = Money::add($subtotal, $lineGross, 2);
                    $lineDiscountsTotal = Money::add($lineDiscountsTotal, $lineDiscount, 2);

                    $preparedItems[] = [
                        'product' => $product,
                        'product_unit' => $productUnit,
                        'unit_name_snapshot' => $unitNameSnapshot,
                        'quantity' => $quantity,
                        'base_quantity' => $baseQuantity,
                        'unit_price' => $unitPrice,
                        'unit_cost_snapshot' => $unitCostSnapshot,
                        'discount' => $lineDiscount,
                        'tax' => $lineTax,
                        'line_total' => $lineTotal,
                    ];
                }

                // Validate aggregate stock availability per product when negative stock is disallowed
                if (! $business->allow_negative_stock) {
                    foreach ($requestedBaseByProduct as $productId => $totalRequiredBase) {
                        /** @var Product $product */
                        $product = $products->get($productId);
                        $balance = $stockBalances->get($productId);
                        $available = $balance instanceof StockBalance
                            ? Money::normalize((string) $balance->quantity, 4)
                            : '0.0000';

                        if (Money::compare($available, $totalRequiredBase, 4) < 0) {
                            $unitLabel = $unitsById->get($product->base_unit_id)?->abbreviation ?? 'UND';
                            throw ValidationException::withMessages([
                                'items' => [
                                    "Stock insuficiente para «{$product->name}» (SKU {$product->sku}). Disponible: {$available} {$unitLabel}, solicitado: {$totalRequiredBase} {$unitLabel}.",
                                ],
                            ]);
                        }
                    }
                }

                // Step 5: Compute global discount, tax, grand total, and validate payments strictly with Money
                $globalDiscount = Money::normalize((string) ($payload['discount'] ?? '0.00'), 2);
                if (Money::compare($globalDiscount, '0.00', 2) < 0) {
                    throw ValidationException::withMessages([
                        'discount' => ['El descuento global no puede ser negativo.'],
                    ]);
                }

                $totalDiscount = Money::add($lineDiscountsTotal, $globalDiscount, 2);
                if (Money::compare($totalDiscount, $subtotal, 2) > 0) {
                    throw ValidationException::withMessages([
                        'discount' => ['El descuento total no puede superar el subtotal de la venta.'],
                    ]);
                }

                $taxableBase = Money::sub($subtotal, $totalDiscount, 2);
                $totalTax = $hasTax ? Money::percentage($taxableBase, $taxRate, 2) : '0.00';
                $grandTotal = Money::add($taxableBase, $totalTax, 2);

                $preparedPayments = $this->prepareAndValidatePayments($rawPayments, $grandTotal);

                // Step 6: Generate unique sale_number, find active open cash session, insert sales header
                $saleNumber = $this->saleNumberGenerator->generate($business, $branch);

                $openCashSession = CashSession::query()
                    ->where('business_id', $business->id)
                    ->where('branch_id', $branch->id)
                    ->where('status', CashSession::STATUS_OPEN)
                    ->orderByDesc('opened_at')
                    ->lockForUpdate()
                    ->first();

                $saleDate = now();

                $sale = Sale::query()->create([
                    'business_id' => $business->id,
                    'branch_id' => $branch->id,
                    'user_id' => $user->id,
                    'cash_session_id' => $openCashSession?->id,
                    'sale_number' => $saleNumber,
                    'sale_date' => $saleDate,
                    'customer_name' => $this->normalizeNullableString($payload['customer_name'] ?? null) ?? 'Consumidor Final',
                    'subtotal' => $subtotal,
                    'discount' => $totalDiscount,
                    'tax' => $totalTax,
                    'total' => $grandTotal,
                    'currency_code' => $business->currency_code ?: 'NIO',
                    'payment_status' => Sale::PAYMENT_PAID,
                    'status' => Sale::STATUS_CONFIRMED,
                    'idempotency_key' => $idempotencyKey,
                    'notes' => $this->normalizeNullableString($payload['notes'] ?? null),
                ]);

                // Step 7 & Step 8: Insert immutable sale_items snapshots & deduct stock via StockService (product_id ASC)
                foreach ($preparedItems as $item) {
                    /** @var Product $product */
                    $product = $item['product'];

                    SaleItem::query()->create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'product_unit_id' => $item['product_unit']?->id,
                        'product_name_snapshot' => $product->name,
                        'sku_snapshot' => $product->sku,
                        'unit_name_snapshot' => $item['unit_name_snapshot'],
                        'quantity' => $item['quantity'],
                        'base_quantity' => $item['base_quantity'],
                        'unit_price' => $item['unit_price'],
                        'unit_cost_snapshot' => $item['unit_cost_snapshot'],
                        'discount' => $item['discount'],
                        'tax' => $item['tax'],
                        'line_total' => $item['line_total'],
                    ]);

                    $movementResult = $this->stockService->recordMovement(
                        $business->id,
                        $branch->id,
                        $product->id,
                        StockMovement::TYPE_SALE_CONFIRMED,
                        '0.0000',
                        $item['base_quantity'],
                        $item['unit_cost_snapshot'],
                        'sale',
                        $sale->id,
                        $sale->sale_number,
                        $user->id,
                        'Salida por venta POS '.$sale->sale_number,
                        (bool) $business->allow_negative_stock,
                        false,
                        $stockBalances->get($product->id),
                    );

                    // Keep in-memory locked balance updated if the same product appears on multiple lines
                    $stockBalances->put($product->id, $movementResult['balance']);
                }

                // Step 9: Insert sale_payments and cash_movements when cash paid & cash session open
                $netCashAdded = '0.00';

                foreach ($preparedPayments as $paymentData) {
                    SalePayment::query()->create([
                        'sale_id' => $sale->id,
                        'method' => $paymentData['method'],
                        'amount' => $paymentData['amount'],
                        'amount_received' => $paymentData['amount_received'],
                        'change_amount' => $paymentData['change_amount'],
                        'reference' => $paymentData['reference'],
                        'paid_at' => $saleDate,
                    ]);

                    if (
                        $openCashSession instanceof CashSession
                        && $paymentData['method'] === SalePayment::METHOD_CASH
                        && Money::compare($paymentData['amount'], '0.00', 2) > 0
                    ) {
                        CashMovement::query()->create([
                            'cash_session_id' => $openCashSession->id,
                            'business_id' => $business->id,
                            'branch_id' => $branch->id,
                            'user_id' => $user->id,
                            'type' => CashMovement::TYPE_SALE,
                            'amount' => $paymentData['amount'],
                            'reference_type' => Sale::class,
                            'reference_id' => $sale->id,
                            'reason' => 'Venta en efectivo '.$sale->sale_number,
                            'created_at' => $saleDate,
                        ]);

                        $netCashAdded = Money::add($netCashAdded, $paymentData['amount'], 2);
                    }
                }

                if ($openCashSession instanceof CashSession && Money::compare($netCashAdded, '0.00', 2) > 0) {
                    $baseExpected = $openCashSession->expected_amount !== null
                        ? (string) $openCashSession->expected_amount
                        : (string) $openCashSession->opening_amount;

                    $openCashSession->update([
                        'expected_amount' => Money::add($baseExpected, $netCashAdded, 2),
                    ]);
                }

                // Step 10: Record immutable audit log
                AuditLogger::record(
                    'sale.confirmed',
                    $sale,
                    null,
                    [
                        'sale_number' => $sale->sale_number,
                        'subtotal' => $sale->subtotal,
                        'discount' => $sale->discount,
                        'tax' => $sale->tax,
                        'total' => $sale->total,
                        'items_count' => count($preparedItems),
                        'payments' => array_map(
                            static fn (array $p): array => [
                                'method' => $p['method'],
                                'amount' => $p['amount'],
                                'change_amount' => $p['change_amount'],
                            ],
                            $preparedPayments
                        ),
                        'cash_session_id' => $openCashSession?->id,
                    ],
                    $user,
                );

                return $sale;
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages([
                'items' => [$exception->getMessage()],
            ]);
        } catch (QueryException $exception) {
            // Concurrent duplicate idempotency_key hit unique constraint: safely return original sale
            $existing = $this->findExistingByIdempotencyKey($business->id, $idempotencyKey);
            if ($existing instanceof Sale) {
                return $loadRelations ? $this->loadSaleRelations($existing) : $existing;
            }

            throw $exception;
        }

        return $loadRelations ? $this->loadSaleRelations($sale) : $sale;
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    private function authorizeAndValidateContext(
        User $user,
        Business $business,
        Branch $branch,
        array $payload,
    ): void {
        if ($user->is_active === false) {
            throw new AuthorizationException('Su cuenta de usuario está inactiva.');
        }

        if (! $business->is_active || ! $branch->is_active || $branch->business_id !== $business->id) {
            throw ValidationException::withMessages([
                'branch' => ['El negocio o la sucursal seleccionados no están activos.'],
            ]);
        }

        if (! $user->can('sales.create')) {
            throw new AuthorizationException('No tiene permiso para registrar ventas.');
        }

        $hasAnyDiscount = false;
        $globalDiscount = Money::normalize((string) ($payload['discount'] ?? '0.00'), 2);
        if (Money::compare($globalDiscount, '0.00', 2) > 0) {
            $hasAnyDiscount = true;
        }

        if (! $hasAnyDiscount && is_array($payload['items'] ?? null)) {
            foreach ($payload['items'] as $item) {
                if (is_array($item)) {
                    $lineDiscount = Money::normalize((string) ($item['discount'] ?? '0.00'), 2);
                    if (Money::compare($lineDiscount, '0.00', 2) > 0) {
                        $hasAnyDiscount = true;
                        break;
                    }
                }
            }
        }

        if ($hasAnyDiscount && ! $user->can('sales.discount')) {
            throw new AuthorizationException('No tiene permiso para aplicar descuentos en ventas.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawPayments
     * @return list<array{method: string, amount: string, amount_received: ?string, change_amount: string, reference: ?string}>
     *
     * @throws ValidationException
     */
    private function prepareAndValidatePayments(array $rawPayments, string $grandTotal): array
    {
        $allowedMethods = [
            SalePayment::METHOD_CASH,
            SalePayment::METHOD_TRANSFER,
            SalePayment::METHOD_CARD,
            SalePayment::METHOD_OTHER,
        ];

        $normalizedRows = [];
        $nonCashTotal = '0.00';
        $cashTenderedTotal = '0.00';
        $cashIndices = [];

        foreach (array_values($rawPayments) as $index => $payment) {
            $method = strtolower(trim((string) ($payment['method'] ?? '')));
            if (! in_array($method, $allowedMethods, true)) {
                throw ValidationException::withMessages([
                    "payments.{$index}.method" => ['El método de pago no es válido.'],
                ]);
            }

            $reference = $this->normalizeNullableString($payment['reference'] ?? null);

            if ($method === SalePayment::METHOD_CASH) {
                $receivedRaw = $payment['amount_received'] ?? $payment['amount'] ?? '0.00';
                $received = Money::normalize((string) $receivedRaw, 2);
                $declaredAmount = isset($payment['amount']) && $payment['amount'] !== '' && $payment['amount'] !== null
                    ? Money::normalize((string) $payment['amount'], 2)
                    : $received;

                if (Money::compare($received, '0.00', 2) < 0 || Money::compare($declaredAmount, '0.00', 2) < 0) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.amount" => ['El monto en efectivo no puede ser negativo.'],
                    ]);
                }

                if (Money::compare($received, $declaredAmount, 2) < 0) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.amount_received" => ['El monto recibido en efectivo no puede ser menor al monto aplicado.'],
                    ]);
                }

                if (Money::compare($grandTotal, '0.00', 2) > 0 && Money::compare($received, '0.00', 2) <= 0) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.amount" => ['El monto en efectivo debe ser mayor que cero.'],
                    ]);
                }

                $cashTenderedTotal = Money::add($cashTenderedTotal, $received, 2);
                $cashIndices[] = $index;

                $normalizedRows[] = [
                    'method' => $method,
                    'amount' => $declaredAmount,
                    'amount_received' => $received,
                    'change_amount' => '0.00',
                    'reference' => $reference,
                ];
            } else {
                $amount = Money::normalize((string) ($payment['amount'] ?? '0.00'), 2);
                if (Money::compare($amount, '0.00', 2) <= 0 && Money::compare($grandTotal, '0.00', 2) > 0) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.amount" => ['El monto del pago debe ser mayor que cero.'],
                    ]);
                }

                $nonCashTotal = Money::add($nonCashTotal, $amount, 2);

                $normalizedRows[] = [
                    'method' => $method,
                    'amount' => $amount,
                    'amount_received' => null,
                    'change_amount' => '0.00',
                    'reference' => $reference,
                ];
            }
        }

        if (Money::compare($nonCashTotal, $grandTotal, 2) > 0) {
            throw ValidationException::withMessages([
                'payments' => ['Los pagos electrónicos o no efectivos no pueden superar el total de la venta.'],
            ]);
        }

        $totalTendered = Money::add($nonCashTotal, $cashTenderedTotal, 2);
        if (Money::compare($totalTendered, $grandTotal, 2) < 0) {
            $missing = Money::sub($grandTotal, $totalTendered, 2);
            throw ValidationException::withMessages([
                'payments' => ["El pago total es insuficiente. Faltan C$ {$missing} para cubrir la venta."],
            ]);
        }

        // Distribute cash applied amounts & exact change_amount without float arithmetic
        $remainingForCash = Money::sub($grandTotal, $nonCashTotal, 2);
        $totalChange = Money::sub($totalTendered, $grandTotal, 2);

        if (count($cashIndices) === 1) {
            $idx = $cashIndices[0];
            $normalizedRows[$idx]['amount'] = $remainingForCash;
            $normalizedRows[$idx]['change_amount'] = $totalChange;
        } elseif (count($cashIndices) > 1) {
            $leftToCover = $remainingForCash;
            foreach ($cashIndices as $pos => $idx) {
                $received = (string) $normalizedRows[$idx]['amount_received'];
                $isLast = $pos === count($cashIndices) - 1;

                if ($isLast) {
                    $applied = Money::compare($received, $leftToCover, 2) >= 0 ? $leftToCover : $received;
                    $change = Money::sub($received, $applied, 2);
                    $normalizedRows[$idx]['amount'] = $applied;
                    $normalizedRows[$idx]['change_amount'] = $change;
                    $leftToCover = Money::sub($leftToCover, $applied, 2);
                } else {
                    $applied = Money::compare($received, $leftToCover, 2) >= 0 ? $leftToCover : $received;
                    $change = Money::sub($received, $applied, 2);
                    $normalizedRows[$idx]['amount'] = $applied;
                    $normalizedRows[$idx]['change_amount'] = $change;
                    $leftToCover = Money::sub($leftToCover, $applied, 2);
                }
            }
        }

        return $normalizedRows;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveIdempotencyKey(array $payload): string
    {
        $raw = trim((string) ($payload['idempotency_key'] ?? ''));

        if ($raw === '') {
            return (string) Str::uuid();
        }

        return mb_substr($raw, 0, 100);
    }

    private function findExistingByIdempotencyKey(int $businessId, string $idempotencyKey): ?Sale
    {
        return Sale::query()
            ->where('business_id', $businessId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    private function loadSaleRelations(Sale $sale): Sale
    {
        return $sale->load([
            'items.product',
            'items.productUnit.unit',
            'payments',
            'user:id,name,email',
            'voidedBy:id,name',
            'branch:id,business_id,code,name,address,phone',
            'business:id,name,legal_name,tax_id,currency_code,currency_symbol,secondary_currency_code,exchange_rate',
            'cashSession:id,status,opened_at,expected_amount',
        ]);
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
