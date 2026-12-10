<?php

namespace App\Http\Requests\Settings;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && (bool) $user->is_active
            && $user->can('settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $businessId = $this->user()?->business_id;
        $branch = $this->route('branch');
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9\-_]+$/',
                Rule::unique('branches', 'code')
                    ->where('business_id', $businessId)
                    ->ignore($branchId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_main' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'El código de sucursal es obligatorio.',
            'code.regex' => 'El código solo puede contener letras, números, guiones y guion bajo.',
            'code.unique' => 'Ya existe otra sucursal con este código en el negocio.',
            'name.required' => 'El nombre de la sucursal es obligatorio.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }
}
