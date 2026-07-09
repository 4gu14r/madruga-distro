<?php

namespace App\Http\Requests\Transition;

use App\Enums\TransitionTypeEnum; // Ajuste o namespace para o do seu Enum
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class StoreTransitionRequest extends FormRequest
{
    /**
     * Determina se o usuário está autorizado a fazer este request.
     */
    public function authorize(): bool
    {
        return true; 
    }

    /**
     * Regras de validação que se aplicam ao request.
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(TransitionTypeEnum::class)],
            
            'supplier_id' => [
                Rule::requiredIf(function () {
                    return $this->type === TransitionTypeEnum::PURCHASE->value;
                }),
                'nullable',
                'exists:suppliers,id', 
            ],
            
            'subtotal' => ['required', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * Validation Customization, stock check for non-purchase transitions.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->type !== TransitionTypeEnum::PURCHASE->value) {
                $items = $this->input('items', []);
                $groupedQuantities = [];
                
                foreach ($items as $index => $item) {
                    $productId = $item['product_id'] ?? null;
                    if ($productId) {
                        if (!isset($groupedQuantities[$productId])) {
                            $groupedQuantities[$productId] = ['total' => 0, 'index' => []];
                        }
                        $groupedQuantities[$productId]['total'] += (int)($item['quantity'] ?? 0);
                        $groupedQuantities[$productId]['index'][] = $index;
                    }
                }

                foreach ($groupedQuantities as $productId => $data) {
                    $currentStock = DB::table('stocks')
                        ->where('product_id', $productId)
                        ->sum('quantity');

                    if ($data['total'] > $currentStock) {
                        foreach ($data['index'] as $index) {
                            $validator->errors()->add(
                                "items.{$index}.quantity",
                                "transition.message.stock.insufficient|{\"stock\":{$currentStock}}"
                            );
                        }
                    }
                }
            }
        });
    }
}