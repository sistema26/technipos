<?php

namespace App\Http\Requests\Products;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'abbreviation' => strtoupper(trim((string) $this->input('abbreviation', ''))),
            'is_active' => $this->has('is_active')
                ? filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN)
                : true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $businessId = app(BranchContextResolver::class)->resolveBusiness($this)->id;
        /** @var Unit|null $unit */
        $unit = $this->route('unit');

        return [
            'name' => ['required', 'string', 'max:100'],
            'abbreviation' => [
                'required',
                'string',
                'max:20',
                Rule::unique('units', 'abbreviation')
                    ->where('business_id', $businessId)
                    ->ignore($unit?->id),
            ],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la unidad es obligatorio.',
            'abbreviation.required' => 'La abreviatura es obligatoria.',
            'abbreviation.unique' => 'Ya existe otra unidad con esa abreviatura en el negocio.',
        ];
    }
}
