<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'tax_id' => ['nullable', 'string', 'max:60'],
            'currency_code' => ['required', 'string', 'size:3'],
            'currency_symbol' => ['required', 'string', 'max:10'],
            'secondary_currency_code' => ['nullable', 'string', 'size:3'],
            'exchange_rate' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
            'settings' => ['sometimes', 'array'],
            'settings.receipt_width' => ['sometimes', 'string', 'in:58mm,80mm'],
            'settings.receipt_header' => ['nullable', 'string', 'max:240'],
            'settings.receipt_footer' => ['nullable', 'string', 'max:240'],
            'settings.require_open_cash_session' => ['sometimes', 'boolean'],
            'settings.auto_print_receipt' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre comercial del negocio es obligatorio.',
            'currency_code.required' => 'El código de moneda principal es obligatorio (ej. NIO).',
            'currency_code.size' => 'El código de moneda debe tener exactamente 3 letras (ej. NIO).',
            'currency_symbol.required' => 'El símbolo de moneda principal es obligatorio (ej. C$).',
            'secondary_currency_code.size' => 'La moneda secundaria debe tener exactamente 3 letras (ej. USD).',
            'exchange_rate.required' => 'La tasa de cambio es obligatoria.',
            'exchange_rate.gt' => 'La tasa de cambio debe ser mayor que cero.',
            'tax_rate.min' => 'La tasa de impuesto no puede ser negativa.',
            'tax_rate.max' => 'La tasa de impuesto no puede superar el 100%.',
            'logo.image' => 'El logotipo debe ser una imagen válida (PNG, JPG o WEBP).',
            'logo.max' => 'El logotipo no puede exceder los 2 MB.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('allow_negative_stock')) {
            $merge['allow_negative_stock'] = $this->boolean('allow_negative_stock');
        }

        if ($this->has('remove_logo')) {
            $merge['remove_logo'] = $this->boolean('remove_logo');
        }

        if ($this->has('settings') && is_array($this->input('settings'))) {
            $settings = $this->input('settings');
            if (array_key_exists('require_open_cash_session', $settings)) {
                $settings['require_open_cash_session'] = filter_var(
                    $settings['require_open_cash_session'],
                    FILTER_VALIDATE_BOOL
                );
            }
            if (array_key_exists('auto_print_receipt', $settings)) {
                $settings['auto_print_receipt'] = filter_var(
                    $settings['auto_print_receipt'],
                    FILTER_VALIDATE_BOOL
                );
            }
            $merge['settings'] = $settings;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }
}
