<?php

namespace App\Domain\Products\Actions;

use App\Domain\Products\Services\ProductImageService;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockBalance;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class UpsertProductAction
{
    public function __construct(
        private readonly ProductImageService $imageService,
    ) {}

    /**
     * Create or update a product and synchronize its alternative unit presentations.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(
        Business $business,
        ?Branch $branch,
        User $user,
        array $data,
        ?Product $product = null,
        ?UploadedFile $image = null,
        bool $removeImage = false,
        bool $loadRelations = true,
    ): Product {
        $isUpdate = $product instanceof Product;

        $purchaseCost = Money::normalize((string) ($data['purchase_cost'] ?? '0'), Money::QUANTITY_SCALE);
        $salePrice = Money::normalize((string) ($data['sale_price'] ?? '0'), Money::MONEY_SCALE);
        $minimumStock = Money::normalize((string) ($data['minimum_stock'] ?? '0'), Money::QUANTITY_SCALE);

        if ($isUpdate) {
            $existingSalePrice = Money::normalize((string) $product->sale_price, Money::MONEY_SCALE);
            if (
                Money::compare($existingSalePrice, $salePrice, Money::MONEY_SCALE) !== 0
                && ! $user->can('products.edit_price')
            ) {
                throw new AuthorizationException('No tienes permiso para modificar el precio de venta.');
            }
        }

        return DB::transaction(function () use (
            $business,
            $branch,
            $user,
            $data,
            $product,
            $isUpdate,
            $purchaseCost,
            $salePrice,
            $minimumStock,
            $image,
            $removeImage,
            $loadRelations
        ): Product {
            $oldValues = null;
            $oldImagePath = null;

            if ($isUpdate) {
                $product->loadMissing('productUnits');
                $oldValues = $this->snapshotProduct($product);
                $oldImagePath = $product->image_path;
            }

            $imagePath = $isUpdate ? $product->image_path : null;
            if ($removeImage) {
                $imagePath = null;
            }
            if ($image instanceof UploadedFile) {
                $imagePath = $this->imageService->upload($image, $business->id);
            }

            $attributes = [
                'business_id' => $business->id,
                'category_id' => $data['category_id'] ?? null,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => isset($data['barcode']) && trim((string) $data['barcode']) !== ''
                    ? trim((string) $data['barcode'])
                    : null,
                'name' => trim((string) $data['name']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'purchase_cost' => $purchaseCost,
                'sale_price' => $salePrice,
                'minimum_stock' => $minimumStock,
                'base_unit_id' => $data['base_unit_id'] ?? null,
                'image_path' => $imagePath,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ];

            if ($isUpdate) {
                $product->fill($attributes);
                $product->save();
            } else {
                $product = Product::query()->create($attributes);
            }

            $presentationsCount = $isUpdate
                ? $product->productUnits->count()
                : 0;

            if (array_key_exists('product_units', $data) && is_array($data['product_units'])) {
                $presentationsCount = $this->syncProductUnits($product, $data['product_units'], $user, $isUpdate);
            }

            if (! $isUpdate && $branch instanceof Branch) {
                StockBalance::query()->create([
                    'business_id' => $business->id,
                    'branch_id' => $branch->id,
                    'product_id' => $product->id,
                    'quantity' => '0.0000',
                    'reserved_quantity' => '0.0000',
                    'average_cost' => $purchaseCost,
                ]);
            }

            if (($removeImage || $image instanceof UploadedFile) && $oldImagePath !== null && $oldImagePath !== $imagePath) {
                $this->imageService->delete($oldImagePath);
            }

            if ($loadRelations) {
                $product->load(['category.parent', 'baseUnit', 'productUnits.unit']);
            }

            AuditLogger::record(
                action: $isUpdate ? 'product.updated' : 'product.created',
                subject: $product,
                old: $oldValues,
                new: $this->snapshotProduct($product, $presentationsCount),
                user: $user
            );

            return $product;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $presentations
     */
    private function syncProductUnits(Product $product, array $presentations, User $user, bool $isUpdate): int
    {
        $existingByUnitId = $isUpdate
            ? $product->productUnits()->get()->keyBy('unit_id')
            : collect();
        $keptIds = [];
        $canEditPrice = $user->can('products.edit_price');

        foreach ($presentations as $row) {
            $unitId = (int) $row['unit_id'];

            if ($product->base_unit_id !== null && $unitId === (int) $product->base_unit_id) {
                continue;
            }

            $conversionFactor = Money::normalize((string) $row['conversion_factor'], Money::QUANTITY_SCALE);
            $overridePrice = isset($row['sale_price']) && trim((string) $row['sale_price']) !== ''
                ? Money::normalize((string) $row['sale_price'], Money::MONEY_SCALE)
                : null;
            $barcode = isset($row['barcode']) && trim((string) $row['barcode']) !== ''
                ? trim((string) $row['barcode'])
                : null;

            /** @var ProductUnit|null $existing */
            $existing = $existingByUnitId->get($unitId);

            if ($isUpdate && ! $canEditPrice) {
                $previousPrice = $existing?->sale_price !== null
                    ? Money::normalize((string) $existing->sale_price, Money::MONEY_SCALE)
                    : null;

                if ($existing === null && $overridePrice !== null) {
                    throw new AuthorizationException('No tienes permiso para asignar precios especiales en presentaciones.');
                }

                if ($existing !== null && $previousPrice !== $overridePrice) {
                    throw new AuthorizationException('No tienes permiso para modificar el precio de venta en presentaciones.');
                }
            }

            $payload = [
                'product_id' => $product->id,
                'unit_id' => $unitId,
                'conversion_factor' => $conversionFactor,
                'barcode' => $barcode,
                'sale_price' => $overridePrice,
                'is_sellable' => array_key_exists('is_sellable', $row) ? (bool) $row['is_sellable'] : true,
                'is_purchasable' => array_key_exists('is_purchasable', $row) ? (bool) $row['is_purchasable'] : true,
            ];

            if ($existing instanceof ProductUnit) {
                $existing->fill($payload);
                $existing->save();
                $keptIds[] = $existing->id;
            } else {
                $created = ProductUnit::query()->create($payload);
                $keptIds[] = $created->id;
            }
        }

        if ($isUpdate) {
            $deleteQuery = ProductUnit::query()->where('product_id', $product->id);
            if ($keptIds !== []) {
                $deleteQuery->whereNotIn('id', $keptIds);
            }
            $deleteQuery->delete();
        }

        return count($keptIds);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotProduct(Product $product, ?int $presentationsCount = null): array
    {
        return [
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'category_id' => $product->category_id,
            'base_unit_id' => $product->base_unit_id,
            'purchase_cost' => (string) $product->purchase_cost,
            'sale_price' => (string) $product->sale_price,
            'minimum_stock' => (string) $product->minimum_stock,
            'is_active' => (bool) $product->is_active,
            'presentations_count' => $presentationsCount ?? $product->productUnits->count(),
        ];
    }
}
