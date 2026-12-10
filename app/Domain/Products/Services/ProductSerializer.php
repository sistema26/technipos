<?php

namespace App\Domain\Products\Services;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockBalance;
use App\Support\Money;

class ProductSerializer
{
    public function __construct(
        private readonly ProductImageService $imageService,
    ) {}

    /**
     * Serialize a Product model with branch balance, computed margin, and presentations.
     *
     * @return array<string, mixed>
     */
    public function serialize(Product $product, ?StockBalance $branchBalance = null): array
    {
        if ($branchBalance === null && $product->relationLoaded('stockBalances')) {
            $branchBalance = $product->stockBalances->first();
        }

        $currentStock = $branchBalance instanceof StockBalance
            ? Money::normalize((string) $branchBalance->quantity, Money::QUANTITY_SCALE)
            : '0.0000';

        $averageCost = $branchBalance instanceof StockBalance
            ? Money::normalize((string) $branchBalance->average_cost, Money::QUANTITY_SCALE)
            : Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE);

        $purchaseCost = Money::normalize((string) $product->purchase_cost, Money::QUANTITY_SCALE);
        $salePrice = Money::normalize((string) $product->sale_price, Money::MONEY_SCALE);
        $minimumStock = Money::normalize((string) $product->minimum_stock, Money::QUANTITY_SCALE);
        $marginPercent = Money::marginPercent($salePrice, $purchaseCost, 1);

        $productUnits = $product->relationLoaded('productUnits')
            ? $product->productUnits->map(static fn (ProductUnit $pu): array => [
                'id' => $pu->id,
                'product_id' => $pu->product_id,
                'unit_id' => $pu->unit_id,
                'conversion_factor' => Money::normalize((string) $pu->conversion_factor, Money::QUANTITY_SCALE),
                'barcode' => $pu->barcode,
                'sale_price' => $pu->sale_price !== null ? Money::normalize((string) $pu->sale_price, Money::MONEY_SCALE) : null,
                'is_sellable' => (bool) $pu->is_sellable,
                'is_purchasable' => (bool) $pu->is_purchasable,
                'unit' => $pu->relationLoaded('unit') && $pu->unit !== null ? [
                    'id' => $pu->unit->id,
                    'business_id' => $pu->unit->business_id,
                    'name' => $pu->unit->name,
                    'abbreviation' => $pu->unit->abbreviation,
                    'is_active' => (bool) $pu->unit->is_active,
                ] : null,
            ])->values()->all()
            : [];

        $categoryPayload = null;
        if ($product->relationLoaded('category') && $product->category !== null) {
            $category = $product->category;
            $categoryPayload = [
                'id' => $category->id,
                'business_id' => $category->business_id,
                'parent_id' => $category->parent_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'is_active' => (bool) $category->is_active,
                'parent' => $category->relationLoaded('parent') && $category->parent !== null ? [
                    'id' => $category->parent->id,
                    'business_id' => $category->parent->business_id,
                    'parent_id' => $category->parent->parent_id,
                    'name' => $category->parent->name,
                    'slug' => $category->parent->slug,
                    'description' => $category->parent->description,
                    'is_active' => (bool) $category->parent->is_active,
                ] : null,
            ];
        }

        $baseUnitPayload = null;
        if ($product->relationLoaded('baseUnit') && $product->baseUnit !== null) {
            $baseUnitPayload = [
                'id' => $product->baseUnit->id,
                'business_id' => $product->baseUnit->business_id,
                'name' => $product->baseUnit->name,
                'abbreviation' => $product->baseUnit->abbreviation,
                'is_active' => (bool) $product->baseUnit->is_active,
            ];
        }

        return [
            'id' => $product->id,
            'business_id' => $product->business_id,
            'category_id' => $product->category_id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'description' => $product->description,
            'purchase_cost' => $purchaseCost,
            'sale_price' => $salePrice,
            'margin_percent' => $marginPercent,
            'minimum_stock' => $minimumStock,
            'base_unit_id' => $product->base_unit_id,
            'image_path' => $product->image_path,
            'image_url' => $this->imageService->resolveUrl($product->image_path),
            'is_active' => (bool) $product->is_active,
            'category' => $categoryPayload,
            'base_unit' => $baseUnitPayload,
            'product_units' => $productUnits,
            'units' => $productUnits,
            'stock_balance' => $branchBalance instanceof StockBalance ? [
                'id' => $branchBalance->id,
                'business_id' => $branchBalance->business_id,
                'branch_id' => $branchBalance->branch_id,
                'product_id' => $branchBalance->product_id,
                'quantity' => $currentStock,
                'reserved_quantity' => Money::normalize((string) $branchBalance->reserved_quantity, Money::QUANTITY_SCALE),
                'average_cost' => $averageCost,
            ] : null,
            'current_stock' => $currentStock,
            'average_cost' => $averageCost,
            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }
}
