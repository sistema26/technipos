<?php

namespace App\Http\Requests\Products;

use App\Domain\Inventory\Services\BranchContextResolver;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'parent_id' => $this->input('parent_id') !== '' && $this->input('parent_id') !== null
                ? (int) $this->input('parent_id')
                : null,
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

        return [
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Category|null $category */
            $category = $this->route('category');
            $parentId = $this->input('parent_id');

            if (! $category instanceof Category || $parentId === null) {
                return;
            }

            if ((int) $parentId === $category->id) {
                $validator->errors()->add('parent_id', 'Una categoría no puede ser padre de sí misma.');

                return;
            }

            // Prevent cycles in category hierarchy
            $current = Category::query()->find($parentId);
            $visited = [$category->id];
            while ($current instanceof Category) {
                if (in_array($current->id, $visited, true)) {
                    $validator->errors()->add('parent_id', 'La categoría padre seleccionada genera una referencia circular.');
                    break;
                }
                $visited[] = $current->id;
                $current = $current->parent_id !== null ? Category::query()->find($current->parent_id) : null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la categoría es obligatorio.',
            'parent_id.exists' => 'La categoría padre seleccionada no es válida.',
        ];
    }
}
