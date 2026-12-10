<?php

namespace App\Http\Requests\Products;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $productUnits = $this->input('product_units');
        if (is_string($productUnits)) {
            $decoded = json_decode($productUnits, true);
            $productUnits = is_array($decoded) ? $decoded : [];
        }

        $normalizedUnits = [];
        if (is_array($productUnits)) {
            foreach ($productUnits as $unit) {
                if (! is_array($unit)) {
                    continue;
                }
                $normalizedUnits[] = [
                    'unit_id' => $unit['unit_id'] ?? null,
                    'conversion_factor' => $unit['conversion_factor'] ?? null,
                    'barcode' => isset($unit['barcode']) && trim((string) $unit['barcode']) !== ''
                        ? trim((string) $unit['barcode'])
                        : null,
                    'sale_price' => isset($unit['sale_price']) && trim((string) $unit['sale_price']) !== ''
                        ? trim((string) $unit['sale_price'])
                        : null,
                    'is_sellable' => filter_var($unit['is_sellable'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'is_purchasable' => filter_var($unit['is_purchasable'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ];
            }
        }

        $merge = [
            'sku' => strtoupper(trim((string) $this->input('sku', ''))),
            'barcode' => trim((string) $this->input('barcode', '')) !== ''
                ? trim((string) $this->input('barcode'))
                : null,
            'category_id' => $this->input('category_id') !== '' && $this->input('category_id') !== null
                ? (int) $this->input('category_id')
                : null,
            'base_unit_id' => $this->input('base_unit_id') !== '' && $this->input('base_unit_id') !== null
                ? (int) $this->input('base_unit_id')
                : null,
            'is_active' => $this->has('is_active')
                ? filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN)
                : true,
            'remove_image' => filter_var($this->input('remove_image', false), FILTER_VALIDATE_BOOLEAN),
        ];

        if ($this->has('product_units')) {
            $merge['product_units'] = $normalizedUnits;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $businessId = app(BranchContextResolver::class)->resolveBusiness($this)->id;
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'sku' => [
                'required',
                'string',
                'max:64',
                Rule::unique('products', 'sku')
                    ->where('business_id', $businessId)
                    ->ignore($product?->id),
            ],
            'barcode' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId),
            ],
            'base_unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('business_id', $businessId),
            ],
            'purchase_cost' => ['required', 'numeric', 'min:0', 'max:999999999.9999'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'minimum_stock' => ['required', 'numeric', 'min:0', 'max:999999999.9999'],
            'is_active' => ['boolean'],
            'remove_image' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'product_units' => ['nullable', 'array', 'max:25'],
            'product_units.*.unit_id' => [
                'required',
                'integer',
                'distinct',
                'different:base_unit_id',
                Rule::exists('units', 'id')->where('business_id', $businessId),
            ],
            'product_units.*.conversion_factor' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
            'product_units.*.barcode' => ['nullable', 'string', 'max:100'],
            'product_units.*.sale_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'product_units.*.is_sellable' => ['boolean'],
            'product_units.*.is_purchasable' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Product|null $product */
            $product = $this->route('product');
            $user = $this->user();

            if (! $product instanceof Product || $user === null) {
                return;
            }

            if ($user->can('products.edit_price')) {
                return;
            }

            $incomingPrice = $this->input('sale_price');
            if ($incomingPrice !== null && is_numeric($incomingPrice)) {
                $existing = Money::normalize((string) $product->sale_price, Money::MONEY_SCALE);
                $incoming = Money::normalize((string) $incomingPrice, Money::MONEY_SCALE);

                if (Money::compare($existing, $incoming, Money::MONEY_SCALE) !== 0) {
                    $validator->errors()->add(
                        'sale_price',
                        'No tienes permiso (products.edit_price) para modificar el precio de venta.'
                    );
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sku.required' => 'El SKU es obligatorio.',
            'sku.unique' => 'Ya existe otro producto con este SKU en el negocio.',
            'name.required' => 'El nombre del producto es obligatorio.',
            'base_unit_id.required' => 'Debes seleccionar una unidad base.',
            'image.image' => 'El archivo debe ser una imagen válida (JPG, PNG o WebP).',
            'image.max' => 'La imagen no debe superar los 4 MB.',
            'product_units.*.unit_id.distinct' => 'No puedes repetir la misma unidad en las presentaciones.',
            'product_units.*.unit_id.different' => 'La presentación debe usar una unidad distinta a la unidad base.',
            'product_units.*.conversion_factor.gt' => 'El factor de conversión debe ser mayor a cero.',
        ];
    }
}
