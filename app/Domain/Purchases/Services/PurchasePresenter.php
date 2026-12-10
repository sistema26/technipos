<?php

namespace App\Domain\Purchases\Services;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Support\Money;

final class PurchasePresenter
{
    /**
     * Format a Purchase model cleanly for Inertia and JSON API responses,
     * preserving received_by (int|null) separately from received_by_user (object|null).
     *
     * @return array<string, mixed>
     */
    public function format(Purchase $purchase, bool $includeItems = false): array
    {
        $receivedById = $purchase->getRawOriginal('received_by');
        $receivedByUser = $purchase->relationLoaded('receivedBy') && $purchase->receivedBy !== null
            ? [
                'id' => $purchase->receivedBy->id,
                'name' => $purchase->receivedBy->name,
            ]
            : null;

        $payload = [
            'id' => $purchase->id,
            'business_id' => $purchase->business_id,
            'branch_id' => $purchase->branch_id,
            'supplier_id' => $purchase->supplier_id,
            'user_id' => $purchase->user_id,
            'purchase_number' => $purchase->purchase_number,
            'supplier_invoice_number' => $purchase->supplier_invoice_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'subtotal' => Money::normalize((string) $purchase->subtotal, Money::MONEY_SCALE),
            'discount' => Money::normalize((string) $purchase->discount, Money::MONEY_SCALE),
            'tax' => Money::normalize((string) $purchase->tax, Money::MONEY_SCALE),
            'total' => Money::normalize((string) $purchase->total, Money::MONEY_SCALE),
            'status' => $purchase->status,
            'received_by' => $receivedById !== null ? (int) $receivedById : null,
            'received_at' => $purchase->received_at?->toIso8601String(),
            'idempotency_key' => $purchase->idempotency_key,
            'notes' => $purchase->notes,
            'items_count' => $purchase->getAttribute('items_count') !== null
                ? (int) $purchase->getAttribute('items_count')
                : ($purchase->relationLoaded('items') ? $purchase->items->count() : 0),
            'supplier' => $purchase->relationLoaded('supplier') && $purchase->supplier !== null
                ? [
                    'id' => $purchase->supplier->id,
                    'business_id' => $purchase->supplier->business_id,
                    'name' => $purchase->supplier->name,
                    'contact_name' => $purchase->supplier->contact_name,
                    'phone' => $purchase->supplier->phone,
                    'email' => $purchase->supplier->email,
                    'tax_id' => $purchase->supplier->tax_id,
                    'address' => $purchase->supplier->address,
                    'notes' => $purchase->supplier->notes,
                    'is_active' => (bool) $purchase->supplier->is_active,
                ]
                : null,
            'user' => $purchase->relationLoaded('user') && $purchase->user !== null
                ? [
                    'id' => $purchase->user->id,
                    'name' => $purchase->user->name,
                ]
                : null,
            'received_by_user' => $receivedByUser,
            'branch' => $purchase->relationLoaded('branch') && $purchase->branch !== null
                ? [
                    'id' => $purchase->branch->id,
                    'name' => $purchase->branch->name,
                    'code' => $purchase->branch->code,
                ]
                : null,
            'created_at' => $purchase->created_at?->toIso8601String(),
            'updated_at' => $purchase->updated_at?->toIso8601String(),
        ];

        if ($includeItems && $purchase->relationLoaded('items')) {
            $payload['items'] = $purchase->items
                ->map(fn (PurchaseItem $item): array => $this->formatItem($item))
                ->values()
                ->all();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatItem(PurchaseItem $item): array
    {
        $baseQty = Money::normalize((string) $item->base_quantity, Money::QUANTITY_SCALE);
        $lineTotal = Money::normalize((string) $item->line_total, Money::MONEY_SCALE);
        $baseUnitCost = Money::compare($baseQty, '0', Money::QUANTITY_SCALE) > 0
            ? Money::div($lineTotal, $baseQty, Money::QUANTITY_SCALE)
            : '0.0000';

        $product = $item->relationLoaded('product') ? $item->product : null;
        $productUnit = $item->relationLoaded('productUnit') ? $item->productUnit : null;

        return [
            'id' => $item->id,
            'purchase_id' => $item->purchase_id,
            'product_id' => $item->product_id,
            'product_unit_id' => $item->product_unit_id,
            'quantity' => Money::normalize((string) $item->quantity, Money::QUANTITY_SCALE),
            'base_quantity' => $baseQty,
            'unit_cost' => Money::normalize((string) $item->unit_cost, Money::QUANTITY_SCALE),
            'base_unit_cost' => $baseUnitCost,
            'discount' => Money::normalize((string) $item->discount, Money::MONEY_SCALE),
            'tax' => Money::normalize((string) $item->tax, Money::MONEY_SCALE),
            'line_total' => $lineTotal,
            'product' => $product !== null
                ? [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'base_unit' => $product->relationLoaded('baseUnit') && $product->baseUnit !== null
                        ? [
                            'id' => $product->baseUnit->id,
                            'name' => $product->baseUnit->name,
                            'abbreviation' => $product->baseUnit->abbreviation,
                        ]
                        : null,
                ]
                : null,
            'product_unit' => $productUnit !== null
                ? [
                    'id' => $productUnit->id,
                    'product_id' => $productUnit->product_id,
                    'unit_id' => $productUnit->unit_id,
                    'conversion_factor' => Money::normalize((string) $productUnit->conversion_factor, Money::QUANTITY_SCALE),
                    'barcode' => $productUnit->barcode,
                    'sale_price' => $productUnit->sale_price !== null
                        ? Money::normalize((string) $productUnit->sale_price, Money::MONEY_SCALE)
                        : null,
                    'is_sellable' => (bool) $productUnit->is_sellable,
                    'is_purchasable' => (bool) $productUnit->is_purchasable,
                    'unit' => $productUnit->relationLoaded('unit') && $productUnit->unit !== null
                        ? [
                            'id' => $productUnit->unit->id,
                            'business_id' => $productUnit->unit->business_id,
                            'name' => $productUnit->unit->name,
                            'abbreviation' => $productUnit->unit->abbreviation,
                            'is_active' => (bool) $productUnit->unit->is_active,
                        ]
                        : null,
                ]
                : null,
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }
}
