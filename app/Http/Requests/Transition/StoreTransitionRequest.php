<?php

namespace App\Http\Requests\Transition;

use App\Enums\TransitionItemDirectionEnum;
use App\Enums\TransitionTypeEnum;
use App\Models\Transition;
use App\Services\Transition\TransitionItemBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreTransitionRequest extends FormRequest
{
    /**
     * Determina se o usuário está autorizado a fazer este request.
     */
    public function authorize(): bool
    {
        return true; 
    }

    private function isAdjustment(): bool
    {
        return $this->type === TransitionTypeEnum::ADJUSTMENT->value;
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

            // Observação única da movimentação; obrigatória em ajustes.
            'notes' => [
                Rule::requiredIf(fn () => $this->isAdjustment()),
                'nullable',
                'string',
                'max:1000',
            ],

            // O subtotal é sempre recalculado no servidor (ver TransitionController).
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            // Ajustes não têm preço; a direção é obrigatória em cada linha do ajuste.
            'items.*.unit_price' => [
                Rule::requiredIf(fn () => ! $this->isAdjustment()),
                'nullable',
                'numeric',
                'min:0',
            ],
            'items.*.direction' => [
                Rule::requiredIf(fn () => $this->isAdjustment()),
                'nullable',
                Rule::enum(TransitionItemDirectionEnum::class),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'notes.required' => 'transition.message.notes.required',
            'notes.max' => 'transition.message.notes.max',
            'items.*.direction.required' => 'transition.message.direction.required',
            'items.*.direction.enum' => 'transition.message.direction.required',
        ];
    }

    /**
     * Validação de estoque.
     *
     * O consumo é calculado sobre as linhas que realmente serão gravadas (combos já expandidos nos
     * componentes) e pelo efeito líquido por produto: saídas de um ajuste ou vendas consomem
     * estoque; entradas não são barradas. Na edição, o efeito que a própria movimentação já
     * aplicou é desfeito antes de comparar com o saldo.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $builder = app(TransitionItemBuilder::class);
            $type = (string) $this->input('type');

            ['rows' => $rows, 'errors' => $errors] = $builder->build($type, $this->input('items', []));

            if ($errors) {
                foreach ($errors as $key => $message) {
                    $validator->errors()->add($key, $message);
                }

                return;
            }

            $net = $builder->netStockEffects($type, $rows);

            $stored = [];
            $transitionId = $this->route('id');
            if ($transitionId && ($transition = Transition::find($transitionId))) {
                $stored = $builder->storedNetStockEffects($transition);
            }

            foreach ($net as $productId => $change) {
                if ($change >= 0) {
                    continue;
                }

                $currentStock = (int) DB::table('stocks')
                    ->where('product_id', $productId)
                    ->sum('quantity');

                $available = $currentStock - ($stored[$productId] ?? 0);

                if (-$change <= $available) {
                    continue;
                }

                foreach ($rows as $row) {
                    if ($row['product_id'] != $productId || ! $row['affects_stock']) {
                        continue;
                    }

                    if (TransitionTypeEnum::stockSign($type, $row['direction']) >= 0) {
                        continue;
                    }

                    $isComponent = $row['parent'] !== null;

                    $payload = $isComponent
                        ? ['product' => str_replace('|', ' ', $row['product_name']), 'stock' => $available]
                        : ['stock' => $available];

                    $key = $isComponent
                        ? 'transition.message.stock.insufficient.component'
                        : 'transition.message.stock.insufficient';

                    $validator->errors()->add(
                        "items.{$row['source_index']}.quantity",
                        $key . '|' . json_encode($payload, JSON_UNESCAPED_UNICODE)
                    );
                }
            }
        });
    }
}
