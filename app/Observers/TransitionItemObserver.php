<?php

namespace App\Observers;

use App\Models\TransitionItem;
use App\Models\Stock;

class TransitionItemObserver
{
    /**
     * Retorna 1 se o tipo soma no estoque, -1 se subtrai, ou 0 se ignorado.
     */
    private function getMultiplier(string $type): int
    {
        // Força a string a ficar totalmente em caixa alta para a validação
        return match (strtoupper(trim($type))) {
            'PURCHASE', 'RETURN' => 1,
            'SALE'               => -1,
            'ADJUSTMENT'         => 1, // O sinal (+ ou -) já vem no input numérico
            default              => 0,
        };
    }

    /**
     * Handle the TransitionItem "created" event.
     */
    /**
     * Handle the TransitionItem "created" event.
     */
    public function created(TransitionItem $transitionItem): void
    {
        $transition = $transitionItem->transition ?? \App\Models\Transition::find($transitionItem->transition_id);
        
        if (!$transition) return;

        $multiplier = $this->getMultiplier($transition->type ?? '');
        if ($multiplier === 0) return;

        $quantityChange = $transitionItem->quantity * $multiplier;

        $stock = Stock::firstOrCreate(
            ['product_id' => $transitionItem->product_id],
            ['quantity' => 0]
        );

        $stock->increment('quantity', $quantityChange);
    }

    /**
     * Handle the TransitionItem "updated" event.
     */
    public function updated(TransitionItem $transitionItem): void
    {
        $transition = $transitionItem->transition ?? \App\Models\Transition::find($transitionItem->transition_id);
        $multiplier = $this->getMultiplier($transition->type ?? '');
        if ($multiplier === 0) return;

        if ($transitionItem->isDirty('product_id')) {
            $oldProductId = $transitionItem->getOriginal('product_id');
            $oldQuantity = $transitionItem->getOriginal('quantity');

            // Estorna o produto antigo
            $oldStock = Stock::where('product_id', $oldProductId)->first();
            if ($oldStock) {
                $oldStock->decrement('quantity', $oldQuantity * $multiplier);
            }

            // Atualiza o novo produto
            $newStock = Stock::firstOrCreate(
                ['product_id' => $transitionItem->product_id],
                ['quantity' => 0]
            );
            $newStock->increment('quantity', $transitionItem->quantity * $multiplier);
        } else {
            $oldQuantity = $transitionItem->getOriginal('quantity');
            $newQuantity = $transitionItem->quantity;
            $difference = ($newQuantity - $oldQuantity) * $multiplier;

            if ($difference !== 0) {
                $stock = Stock::firstOrCreate(
                    ['product_id' => $transitionItem->product_id],
                    ['quantity' => 0]
                );
                $stock->increment('quantity', $difference);
            }
        }
    }

    /**
     * Handle the TransitionItem "deleted" event.
     */
    public function deleted(TransitionItem $transitionItem): void
    {
        $transition = $transitionItem->transition ?? \App\Models\Transition::find($transitionItem->transition_id);
        $multiplier = $this->getMultiplier($transition->type ?? '');
        if ($multiplier === 0) return;

        $quantityChange = $transitionItem->quantity * $multiplier;

        $stock = Stock::where('product_id', $transitionItem->product_id)->first();
        if ($stock) {
            $stock->decrement('quantity', $quantityChange);
        }
    }
}