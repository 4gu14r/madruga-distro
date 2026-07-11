<?php

namespace App\Http\Requests\Product;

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

    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'category_id' => ['required', 'exists:categories,id'],
            'sale_price' => ['required', 'numeric', 'gt:0']
        ];
    }
}