<?php

namespace App\Http\Requests\Sales;

use App\Models\CashMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('cash.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in([CashMovement::TYPE_IN, CashMovement::TYPE_OUT])],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'El tipo de movimiento debe ser ingreso o egreso.',
            'amount.required' => 'Debe indicar el monto del movimiento.',
            'amount.gt' => 'El monto del movimiento debe ser mayor que cero.',
            'reason.required' => 'Debe especificar el motivo del movimiento de caja.',
        ];
    }
}
