<?php

namespace App\Http\Requests\Stock;

use App\Traits\ResolvesAttributesFromSchema;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockRequest extends FormRequest
{
    use ResolvesAttributesFromSchema;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:0'],
        ];
    }
}
