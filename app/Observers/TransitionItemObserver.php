<?php

namespace App\Observers;

use App\Enums\TransitionTypeEnum;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\TransitionItem;

/**
 * Único responsável por atualizar o estoque a partir dos itens de movimentação.
 *
 * O efeito de cada item é: sinal (definido pelo tipo da movimentação e, em ajustes, pela
 * direção do próprio item) x quantidade. Itens com affects_stock = false (linha de combo, que
 * só carrega o preço comercial) não alteram o estoque: quem baixa é cada componente do combo.
 */
class TransitionItemObserver
{
    private function transitionType(TransitionItem $item): ?string
    {
        $transition = $item->transition
            ?? Transition::withTrashed()->find($item->transition_id);

        return $transition?->type;
    }

    /**
     * Variação de estoque causada por um item (positivo soma, negativo subtrai).
     */
    private function effect(?string $type, ?string $direction, ?int $quantity, bool $affectsStock): int
    {
        if (! $affectsStock) {
            return 0;
        }

        return TransitionTypeEnum::stockSign($type, $direction) * (int) $quantity;
    }

    public function created(TransitionItem $item): void
    {
        $effect = $this->effect(
            $this->transitionType($item),
            $item->direction,
            $item->quantity,
            (bool) $item->affects_stock
        );

        if ($effect === 0) {
            return;
        }

        Stock::firstOrCreate(
            ['product_id' => $item->product_id],
            ['quantity' => 0]
        )->increment('quantity', $effect);
    }

    public function updated(TransitionItem $item): void
    {
        $type = $this->transitionType($item);

        $oldEffect = $this->effect(
            $type,
            $item->getOriginal('direction'),
            $item->getOriginal('quantity'),
            (bool) $item->getOriginal('affects_stock')
        );

        $newEffect = $this->effect($type, $item->direction, $item->quantity, (bool) $item->affects_stock);

        $oldProductId = $item->getOriginal('product_id');

        if ((int) $oldProductId !== (int) $item->product_id) {
            // Estorna o produto antigo e aplica no novo.
            if ($oldEffect !== 0) {
                Stock::where('product_id', $oldProductId)->first()?->decrement('quantity', $oldEffect);
            }

            if ($newEffect !== 0) {
                Stock::firstOrCreate(
                    ['product_id' => $item->product_id],
                    ['quantity' => 0]
                )->increment('quantity', $newEffect);
            }

            return;
        }

        $difference = $newEffect - $oldEffect;

        if ($difference !== 0) {
            Stock::firstOrCreate(
                ['product_id' => $item->product_id],
                ['quantity' => 0]
            )->increment('quantity', $difference);
        }
    }

    public function deleted(TransitionItem $item): void
    {
        $effect = $this->effect(
            $this->transitionType($item),
            $item->direction,
            $item->quantity,
            (bool) $item->affects_stock
        );

        if ($effect === 0) {
            return;
        }

        Stock::where('product_id', $item->product_id)->first()?->decrement('quantity', $effect);
    }
}
