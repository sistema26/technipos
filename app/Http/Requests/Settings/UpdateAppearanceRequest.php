<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppearanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && (bool) $this->user()->is_active;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'palette' => ['sometimes', 'string', Rule::in(['mercado', 'pizarra'])],
            'theme' => ['sometimes', 'string', Rule::in(['light', 'dark', 'system'])],
            'density' => ['sometimes', 'string', Rule::in(['compact', 'comfortable'])],
            'scale' => ['sometimes', 'string', Rule::in(['sm', 'md', 'lg'])],
            'sidebar_collapsed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'palette.in' => 'La paleta debe ser "mercado" o "pizarra".',
            'theme.in' => 'El tema debe ser "light", "dark" o "system".',
            'density.in' => 'La densidad debe ser "compact" o "comfortable".',
            'scale.in' => 'La escala debe ser "sm", "md" o "lg".',
        ];
    }
}
