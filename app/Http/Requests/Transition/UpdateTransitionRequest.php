<?php

namespace App\Http\Requests\Transition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Traits\ResolvesAttributesFromSchema;
use App\Enums\TransitionTypeEnum;

class UpdateTransitionRequest extends FormRequest
{
    use ResolvesAttributesFromSchema;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(TransitionTypeEnum::class)],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'subtotal' => ['required', 'numeric'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }
}