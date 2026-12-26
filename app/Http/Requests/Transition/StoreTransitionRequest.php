<?php

namespace App\Http\Requests\Transition;

use App\Enums\TransitionItemDirectionEnum;
use App\Enums\TransitionTypeEnum;
use App\Models\Transition;
use App\Services\Stock\PackConversion;
use App\Services\Transition\TransitionItemBuilder;
use Illuminate\Foundation\Http\FormRequest;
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
     * Keep historical movement types editable only on their existing record.
     *
     * This prevents new TRANSFER/RETURN records while preserving the ability
     * to open and save old records without silently changing their type.
     */
    private function allowedTransitionTypes(): array
    {
        $allowed = TransitionTypeEnum::selectableValues();
        $transitionId = $this->route('id');
        $currentType = $transitionId
            ? Transition::query()->whereKey($transitionId)->value('type')
            : null;

        if ($currentType && ! in_array($currentType, $allowed, true)) {
            $allowed[] = $currentType;
        }

        return $allowed;
    }

    /**
     * Regras de validação que se aplicam ao request.
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in($this->allowedTransitionTypes())],
            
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
                'decimal:0,2',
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

            $needs = $builder->consumption($type, $rows);

            if (! $needs) {
                return;
            }

            $stored = [];
            $transitionId = $this->route('id');
            if ($transitionId && ($transition = Transition::find($transitionId))) {
                $stored = $builder->storedNetStockEffects($transition);
            }

            // Embalagens configuradas só contam como estoque de produtos avulsos em VENDAS.
            $isSale = strtoupper($type) === TransitionTypeEnum::SALE->value;
            $conversion = app(PackConversion::class);
            $map = $isSale ? $conversion->map() : [];

            $involved = array_keys($needs);
            foreach (array_keys($needs) as $productId) {
                if (isset($map[$productId])) {
                    $involved[] = $map[$productId]['pack_id'];
                }
            }

            // Saldo disponível para a nova versão = saldo atual sem o efeito que a própria movimentação já aplicou.
            $currentStock = $builder->stockLevels($involved);
            $available = [];
            foreach (array_unique($involved) as $productId) {
                $available[$productId] = ($currentStock[$productId] ?? 0) - ($stored[$productId] ?? 0);
            }

            $plan = $isSale ? $conversion->plan($needs, $available) : ['unmet' => [], 'reachable' => []];

            foreach ($needs as $productId => $need) {
                if (isset($map[$productId])) {
                    // Unidade avulsa com pacote conversível: só falha se nem abrindo pacotes der.
                    if (! in_array($productId, $plan['unmet'], true)) {
                        continue;
                    }

                    $shownStock = $plan['reachable'][$productId] ?? 0;
                } else {
                    if ($need <= ($available[$productId] ?? 0)) {
                        continue;
                    }

                    $shownStock = $available[$productId] ?? 0;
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
                        ? ['product' => str_replace('|', ' ', $row['product_name']), 'stock' => $shownStock]
                        : ['stock' => $shownStock];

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
