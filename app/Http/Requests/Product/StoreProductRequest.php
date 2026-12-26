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
        $packProductUnique = Rule::unique('products', 'pack_product_id')->whereNull('deleted_at');

        if ($this->route('id')) {
            $packProductUnique->ignore($this->route('id'));
        }

        return [
            'name' => ['required', 'string'],
            'category_id' => ['required', 'exists:categories,id'],
            'sale_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
            'pack_product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
                $packProductUnique,
            ],
            'units_per_pack' => ['nullable', 'integer', 'min:1', 'required_with:pack_product_id'],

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
            'pack_product_id.exists' => 'product.message.packaging.invalid',
            'pack_product_id.unique' => 'product.message.packaging.invalid',
            'units_per_pack.required_with' => 'product.message.packaging.units_required',
            'units_per_pack.integer' => 'product.message.packaging.units_required',
            'units_per_pack.min' => 'product.message.packaging.units_required',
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
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $ownId = (int) $this->route('id');
            $packProductId = $this->input('pack_product_id');

            if ($this->isCombo()) {
                if (filled($packProductId)) {
                    $validator->errors()->add('pack_product_id', 'product.message.packaging.combo');
                }

                $comboCategoryIds = Product::comboCategoryIds();
                $componentIds = collect($this->input('components', []))
                    ->pluck('product_id')
                    ->filter()
                    ->unique()
                    ->all();

                $products = Product::query()
                    ->whereIn('id', $componentIds)
                    ->get()
                    ->keyBy('id');

                $components = $this->input('components', []);
                $components = is_array($components) ? $components : [];

                foreach ($components as $index => $component) {
                    $componentId = (int) (is_array($component) ? ($component['product_id'] ?? 0) : 0);
                    $product = $products->get($componentId);

                    if ($componentId === $ownId || ($product && in_array((int) $product->category_id, $comboCategoryIds, true))) {
                        $validator->errors()->add(
                            "components.{$index}.product_id",
                            'product.message.component.invalid'
                        );
                    }
                }
            }

            if (blank($packProductId)) {
                if (filled($this->input('units_per_pack'))) {
                    $validator->errors()->add('units_per_pack', 'product.message.packaging.pack_required');
                }

                return;
            }

            if (
                $validator->errors()->has('pack_product_id')
                || $validator->errors()->has('units_per_pack')
            ) {
                return;
            }

            $packProduct = Product::query()->find((int) $packProductId);

            if (! $packProduct) {
                return;
            }

            $packIsAlreadyAssigned = Product::query()
                ->where('pack_product_id', $packProduct->id)
                ->when($ownId > 0, fn ($query) => $query->where('id', '!=', $ownId))
                ->exists();

            $currentProductIsAlreadyAPack = $ownId > 0
                && Product::query()->where('pack_product_id', $ownId)->exists();

            $invalidRelationship = $packProduct->id === $ownId
                || $packProduct->pack_product_id !== null
                || Product::categoryIsCombo($packProduct->category_id)
                || $packIsAlreadyAssigned
                || $currentProductIsAlreadyAPack;

            if ($invalidRelationship) {
                $validator->errors()->add('pack_product_id', 'product.message.packaging.invalid');
            }
        });
    }
}
