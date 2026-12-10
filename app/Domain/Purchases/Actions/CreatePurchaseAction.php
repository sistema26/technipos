<?php

namespace App\Domain\Purchases\Actions;

use App\Domain\Purchases\Services\PurchaseNumberGenerator;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class CreatePurchaseAction
{
    public function __construct(
        private readonly PurchaseNumberGenerator $numberGenerator,
    ) {}

    /**
     * Create a new purchase order in 'pending' status.
     * CRITICAL BUSINESS RULE: Creating a purchase MUST NOT modify stock_balances,
     * stock_movements, or kardex entries. Inventory is affected ONLY on reception.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(
        int $businessId,
        int $branchId,
        User $user,
        array $data,
        ?string $idempotencyKey = null,
    ): Purchase {
        $resolvedKey = $this->normalizeIdempotencyKey($idempotencyKey ?? ($data['idempotency_key'] ?? null));

        if ($resolvedKey !== null) {
            $existing = $this->findExistingByIdempotencyKey($businessId, $resolvedKey);
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($businessId, $branchId, $user, $data, $resolvedKey): Purchase {
                if ($resolvedKey !== null) {
                    $existing = $this->findExistingByIdempotencyKey($businessId, $resolvedKey, true);
                    if ($existing !== null) {
                        return $existing;
                    }
                }

                $branch = Branch::query()
                    ->whereKey($branchId)
                    ->where('business_id', $businessId)
                    ->where('is_active', true)
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'La sucursal seleccionada no existe o está inactiva.',
                    ]);
                }

                $supplierId = (int) $data['supplier_id'];
                $supplier = Supplier::query()
                    ->whereKey($supplierId)
                    ->where('business_id', $businessId)
                    ->first();

                if ($supplier === null) {
                    throw ValidationException::withMessages([
                        'supplier_id' => 'El proveedor seleccionado no pertenece al negocio activo.',
                    ]);
                }

                $rawItems = $data['items'] ?? [];
                if (! is_array($rawItems) || count($rawItems) === 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Debes agregar al menos un producto a la orden de compra.',
                    ]);
                }

                $preparedItems = [];
                $subtotal = '0.00';
                $itemsDiscountSum = '0.00';
                $itemsTaxSum = '0.00';

                foreach ($rawItems as $index => $rawItem) {
                    $productId = (int) ($rawItem['product_id'] ?? 0);
                    $product = Product::query()
                        ->whereKey($productId)
                        ->where('business_id', $businessId)
                        ->first();

                    if ($product === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.product_id" => 'El producto seleccionado no pertenece al negocio activo.',
                        ]);
                    }

                    $conversionFactor = '1.0000';
                    $productUnitId = isset($rawItem['product_unit_id']) && $rawItem['product_unit_id'] !== ''
                        ? (int) $rawItem['product_unit_id']
                        : null;

                    if ($productUnitId !== null) {
                        $productUnit = ProductUnit::query()
                            ->whereKey($productUnitId)
                            ->where('product_id', $product->id)
                            ->first();

                        if ($productUnit === null) {
                            throw ValidationException::withMessages([
                                "items.{$index}.product_unit_id" => 'La presentación seleccionada no corresponde al producto.',
                            ]);
                        }

                        if (! $productUnit->is_purchasable) {
                            throw ValidationException::withMessages([
                                "items.{$index}.product_unit_id" => 'La presentación seleccionada no está habilitada para compras.',
                            ]);
                        }

                        $conversionFactor = Money::normalize((string) $productUnit->conversion_factor, Money::QUANTITY_SCALE);
                    }

                    $quantity = $this->normalizeDecimalOrFail(
                        $rawItem['quantity'] ?? '',
                        Money::QUANTITY_SCALE,
                        "items.{$index}.quantity",
                        'La cantidad debe ser un número válido.'
                    );

                    if (Money::compare($quantity, '0', Money::QUANTITY_SCALE) <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => 'La cantidad debe ser mayor que cero.',
                        ]);
                    }

                    $unitCost = $this->normalizeDecimalOrFail(
                        $rawItem['unit_cost'] ?? '',
                        Money::QUANTITY_SCALE,
                        "items.{$index}.unit_cost",
                        'El costo unitario debe ser un número válido.'
                    );

                    if (Money::compare($unitCost, '0', Money::QUANTITY_SCALE) < 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.unit_cost" => 'El costo unitario no puede ser negativo.',
                        ]);
                    }

                    $lineDiscount = $this->normalizeDecimalOrFail(
                        $rawItem['discount'] ?? '0',
                        Money::MONEY_SCALE,
                        "items.{$index}.discount",
                        'El descuento debe ser un monto válido.'
                    );

                    if (Money::compare($lineDiscount, '0', Money::MONEY_SCALE) < 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.discount" => 'El descuento no puede ser negativo.',
                        ]);
                    }

                    $lineTax = $this->normalizeDecimalOrFail(
                        $rawItem['tax'] ?? '0',
                        Money::MONEY_SCALE,
                        "items.{$index}.tax",
                        'El impuesto debe ser un monto válido.'
                    );

                    if (Money::compare($lineTax, '0', Money::MONEY_SCALE) < 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.tax" => 'El impuesto no puede ser negativo.',
                        ]);
                    }

                    $baseQuantity = Money::mul($quantity, $conversionFactor, Money::QUANTITY_SCALE);
                    if (Money::compare($baseQuantity, '0', Money::QUANTITY_SCALE) <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => 'La cantidad equivalente en unidad base debe ser mayor que cero.',
                        ]);
                    }

                    $grossLine = Money::mul($quantity, $unitCost, Money::MONEY_SCALE);
                    if (Money::compare($lineDiscount, $grossLine, Money::MONEY_SCALE) > 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.discount" => 'El descuento no puede exceder el importe de la línea.',
                        ]);
                    }

                    $netBeforeTax = Money::sub($grossLine, $lineDiscount, Money::MONEY_SCALE);
                    $lineTotal = Money::add($netBeforeTax, $lineTax, Money::MONEY_SCALE);

                    $subtotal = Money::add($subtotal, $grossLine, Money::MONEY_SCALE);
                    $itemsDiscountSum = Money::add($itemsDiscountSum, $lineDiscount, Money::MONEY_SCALE);
                    $itemsTaxSum = Money::add($itemsTaxSum, $lineTax, Money::MONEY_SCALE);

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'product_unit_id' => $productUnitId,
                        'quantity' => $quantity,
                        'base_quantity' => $baseQuantity,
                        'unit_cost' => $unitCost,
                        'discount' => $lineDiscount,
                        'tax' => $lineTax,
                        'line_total' => $lineTotal,
                    ];
                }

                $headerDiscount = $this->normalizeDecimalOrFail(
                    $data['discount'] ?? '0',
                    Money::MONEY_SCALE,
                    'discount',
                    'El descuento general debe ser un monto válido.'
                );
                $headerTax = $this->normalizeDecimalOrFail(
                    $data['tax'] ?? '0',
                    Money::MONEY_SCALE,
                    'tax',
                    'El impuesto general debe ser un monto válido.'
                );

                $totalDiscount = Money::add($itemsDiscountSum, $headerDiscount, Money::MONEY_SCALE);
                if (Money::compare($totalDiscount, $subtotal, Money::MONEY_SCALE) > 0) {
                    throw ValidationException::withMessages([
                        'discount' => 'El descuento total no puede superar el subtotal de la compra.',
                    ]);
                }

                $totalTax = Money::add($itemsTaxSum, $headerTax, Money::MONEY_SCALE);
                $total = Money::add(
                    Money::sub($subtotal, $totalDiscount, Money::MONEY_SCALE),
                    $totalTax,
                    Money::MONEY_SCALE
                );

                $purchaseNumber = $this->numberGenerator->generate($businessId, $branch->id);

                $purchase = Purchase::query()->create([
                    'business_id' => $businessId,
                    'branch_id' => $branch->id,
                    'supplier_id' => $supplier->id,
                    'user_id' => $user->id,
                    'purchase_number' => $purchaseNumber,
                    'supplier_invoice_number' => $this->cleanNullableString($data['supplier_invoice_number'] ?? null),
                    'purchase_date' => (string) ($data['purchase_date'] ?? now()->toDateString()),
                    'subtotal' => $subtotal,
                    'discount' => $totalDiscount,
                    'tax' => $totalTax,
                    'total' => $total,
                    'status' => Purchase::STATUS_PENDING,
                    'received_by' => null,
                    'received_at' => null,
                    'idempotency_key' => $resolvedKey,
                    'notes' => $this->cleanNullableString($data['notes'] ?? null),
                ]);

                foreach ($preparedItems as $itemData) {
                    PurchaseItem::query()->create([
                        'purchase_id' => $purchase->id,
                        ...$itemData,
                    ]);
                }

                AuditLogger::record(
                    action: 'purchase.created',
                    subject: $purchase,
                    old: null,
                    new: [
                        'purchase_number' => $purchase->purchase_number,
                        'supplier_id' => $purchase->supplier_id,
                        'branch_id' => $purchase->branch_id,
                        'status' => $purchase->status,
                        'subtotal' => $subtotal,
                        'discount' => $totalDiscount,
                        'tax' => $totalTax,
                        'total' => $total,
                        'items_count' => count($preparedItems),
                    ],
                    user: $user,
                );

                return $purchase->load([
                    'supplier',
                    'branch',
                    'user',
                    'receivedBy',
                    'items.product.baseUnit',
                    'items.productUnit.unit',
                ]);
            });
        } catch (QueryException $exception) {
            // Handle concurrent duplicate idempotency_key insertion cleanly
            if ($resolvedKey !== null) {
                $existing = $this->findExistingByIdempotencyKey($businessId, $resolvedKey);
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    /**
     * @throws ValidationException
     */
    private function findExistingByIdempotencyKey(
        int $businessId,
        string $idempotencyKey,
        bool $lock = false,
    ): ?Purchase {
        $query = Purchase::query()->where('idempotency_key', $idempotencyKey);
        if ($lock) {
            $query->lockForUpdate();
        }

        $existing = $query->first();
        if ($existing === null) {
            return null;
        }

        if ((int) $existing->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'La clave de idempotencia ya fue utilizada por otro registro.',
            ]);
        }

        return $existing->load([
            'supplier',
            'branch',
            'user',
            'receivedBy',
            'items.product.baseUnit',
            'items.productUnit.unit',
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function normalizeDecimalOrFail(
        mixed $value,
        int $scale,
        string $field,
        string $message,
    ): string {
        if ($value === null || $value === '') {
            $value = '0';
        }

        try {
            return Money::normalize(is_int($value) ? $value : (string) $value, $scale);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function normalizeIdempotencyKey(mixed $key): ?string
    {
        if (! is_string($key)) {
            return null;
        }

        $trimmed = trim($key);

        return $trimmed === '' ? null : substr($trimmed, 0, 100);
    }

    private function cleanNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
