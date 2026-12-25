<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Traits\ResolvesAttributesFromSchema;

class StoreProductRequest extends FormRequest
{
    use ResolvesAttributesFromSchema;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Um produto é combo quando sua categoria é "Combo"/"Combos".
     */
    private function isCombo(): bool
    {
        return Product::categoryIsCombo($this->input('category_id'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'category_id' => ['required', 'exists:categories,id'],
            'purchase_price' => ['nullable', 'numeric', 'decimal:0,2', 'gte:0'],
            'sale_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],

            // Composição: só é exigida (e usada) quando a categoria é Combo.
            'components' => [Rule::requiredIf(fn () => $this->isCombo()), 'nullable', 'array'],
            'components.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
                'distinct',
            ],
            'components.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'components.required' => 'product.message.components.required',
            'components.*.product_id.required' => 'product.message.component.required',
            'components.*.product_id.exists' => 'product.message.component.required',
            'components.*.product_id.distinct' => 'product.message.component.duplicate',
            'components.*.quantity.required' => 'product.message.component.quantity',
            'components.*.quantity.integer' => 'product.message.component.quantity',
            'components.*.quantity.min' => 'product.message.component.quantity',
        ];
    }

    /**
     * Um combo não pode conter a si mesmo nem outro combo (os componentes representam estoque físico).
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->isCombo() || $validator->errors()->isNotEmpty()) {
                return;
            }

            $ownId = (int) $this->route('id');
            $comboCategoryIds = Product::comboCategoryIds();

            $products = Product::query()
                ->whereIn('id', collect($this->input('components', []))->pluck('product_id')->all())
                ->get()
                ->keyBy('id');

            foreach ($this->input('components', []) as $index => $component) {
                $componentId = (int) ($component['product_id'] ?? 0);
                $product = $products->get($componentId);

                if ($componentId === $ownId || ($product && in_array((int) $product->category_id, $comboCategoryIds, true))) {
                    $validator->errors()->add(
                        "components.{$index}.product_id",
                        'product.message.component.invalid'
                    );
                }
            }
        });
    }
}
