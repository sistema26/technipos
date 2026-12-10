<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

class ReturnSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('sales.return');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required_without:items.*.product_id', 'nullable', 'integer'],
            'items.*.product_id' => ['required_without:items.*.sale_item_id', 'nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Debe indicar el motivo de la devolución.',
            'reason.min' => 'El motivo de la devolución debe tener al menos 3 caracteres.',
            'items.required' => 'Debe seleccionar al menos un producto para devolver.',
            'items.min' => 'Debe seleccionar al menos un producto para devolver.',
            'items.*.quantity.gt' => 'La cantidad a devolver debe ser mayor que cero.',
        ];
    }
}
