<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Models\StockMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.adjust') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'branch_id' => $this->input('branch_id') !== '' && $this->input('branch_id') !== null
                ? (int) $this->input('branch_id')
                : null,
            'unit_cost' => $this->input('unit_cost') !== '' && $this->input('unit_cost') !== null
                ? trim((string) $this->input('unit_cost'))
                : null,
            'notes' => trim((string) $this->input('notes', '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $businessId = app(BranchContextResolver::class)->resolveBusiness($this)->id;

        return [
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('business_id', $businessId),
            ],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('business_id', $businessId),
            ],
            'movement_type' => [
                'required',
                'string',
                Rule::in([StockMovement::TYPE_ADJUSTMENT_IN, StockMovement::TYPE_ADJUSTMENT_OUT]),
            ],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999.9999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999.9999'],
            'notes' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Debes seleccionar un producto.',
            'product_id.exists' => 'El producto seleccionado no pertenece al negocio activo.',
            'movement_type.required' => 'Debes indicar si el ajuste es de entrada o salida.',
            'movement_type.in' => 'El tipo de ajuste debe ser entrada o salida.',
            'quantity.required' => 'La cantidad a ajustar es obligatoria.',
            'quantity.gt' => 'La cantidad a ajustar debe ser mayor a cero.',
            'unit_cost.min' => 'El costo unitario no puede ser negativo.',
            'notes.required' => 'Debes ingresar un motivo para el ajuste de inventario.',
            'notes.min' => 'El motivo del ajuste debe tener al menos 3 caracteres.',
        ];
    }
}
