<?php

namespace App\Http\Requests\Sales;

use App\Models\SalePayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('sales.create');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('idempotency_key')) {
            $headerKey = $this->header('Idempotency-Key');
            if (is_string($headerKey) && trim($headerKey) !== '') {
                $this->merge(['idempotency_key' => trim($headerKey)]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => [
                'required',
                'string',
                Rule::in([
                    SalePayment::METHOD_CASH,
                    SalePayment::METHOD_TRANSFER,
                    SalePayment::METHOD_CARD,
                    SalePayment::METHOD_OTHER,
                ]),
            ],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.amount_received' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Debe agregar al menos un producto al carrito.',
            'items.min' => 'Debe agregar al menos un producto al carrito.',
            'items.*.product_id.required' => 'Cada línea debe especificar un producto válido.',
            'items.*.quantity.required' => 'Debe indicar la cantidad del producto.',
            'items.*.quantity.gt' => 'La cantidad debe ser mayor que cero.',
            'payments.required' => 'Debe indicar al menos una forma de pago.',
            'payments.min' => 'Debe indicar al menos una forma de pago.',
            'payments.*.method.in' => 'El método de pago seleccionado no es válido.',
        ];
    }
}
