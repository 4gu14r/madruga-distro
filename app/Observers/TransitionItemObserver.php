<?php

namespace App\Observers;

use App\Enums\TransitionTypeEnum;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\TransitionItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single source responsible for updating inventory from movement items.
 *
 * Each item's effect is the movement sign (defined by the movement type and, for adjustments,
 * by the item's direction) multiplied by its quantity. Items with affects_stock = false (combo
 * parent rows that only carry the commercial price) do not change inventory; combo components do.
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
     * Inventory change caused by an item (positive adds stock; negative removes stock).
     */
    private function effect(?string $type, ?string $direction, ?int $quantity, bool $affectsStock): int
    {
        if (! $affectsStock) {
            return 0;
        }

        return TransitionTypeEnum::stockSign($type, $direction) * (int) $quantity;
    }


    /**
     * Prevent inventory movements outside SmartApp from consuming units reserved by
     * orders awaiting payment. Locking the product row synchronizes movements
     * with the creation of new reservations.
     */
    private function ensureStockIsNotReserved(int $productId, int $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }

        Product::query()
            ->whereKey($productId)
            ->lockForUpdate()
            ->first();

        $stocks = Stock::query()
            ->where('product_id', $productId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'quantity']);

        $onHand = (int) $stocks->sum('quantity');

        $reserved = (int) DB::table('smart_app_stock_reservations as reservations')
            ->join('smart_app_orders as orders', 'orders.id', '=', 'reservations.smart_app_order_id')
            ->where('reservations.product_id', $productId)
            ->where('orders.status', 'awaiting_payment')
            ->where('orders.expires_at', '>', now())
            ->sum('reservations.quantity');

        if ($reserved > 0 && ($onHand - $quantity) < $reserved) {
            throw ValidationException::withMessages([
                'items' => "A movimentação não pode consumir o estoque reservado para pedidos do SmartApp (produto #{$productId}).",
            ]);
        }
    }

    /**
     * Apply inventory changes made by transition items and reconcile low-stock
     * alerts only after the surrounding inventory transaction has committed.
     */
    private function changeStock(int $productId, int $delta): void
    {
        $stock = Stock::firstOrCreate(
            ['product_id' => $productId],
            ['quantity' => 0]
        );

        $stock->increment('quantity', $delta);
        $stockId = (int) $stock->getKey();

        DB::afterCommit(function () use ($stockId): void {
            app(\App\Services\Stock\LowStockService::class)
                ->synchronizeStock($stockId);
        });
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

        if ($effect < 0) {
            $this->ensureStockIsNotReserved((int) $item->product_id, -$effect);
        }

        $this->changeStock((int) $item->product_id, $effect);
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
            // Reverse the old product effect and apply the new product effect.
            if ($oldEffect > 0) {
                $this->ensureStockIsNotReserved((int) $oldProductId, $oldEffect);
            }

            if ($oldEffect !== 0) {
                $this->changeStock((int) $oldProductId, -$oldEffect);
            }

            if ($newEffect < 0) {
                $this->ensureStockIsNotReserved((int) $item->product_id, -$newEffect);
            }

            if ($newEffect !== 0) {
                $this->changeStock((int) $item->product_id, $newEffect);
            }

            return;
        }

        $difference = $newEffect - $oldEffect;

        if ($difference < 0) {
            $this->ensureStockIsNotReserved((int) $item->product_id, -$difference);
        }

        if ($difference !== 0) {
            $this->changeStock((int) $item->product_id, $difference);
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

        if ($effect > 0) {
            $this->ensureStockIsNotReserved((int) $item->product_id, $effect);
        }

        $this->changeStock((int) $item->product_id, -$effect);
    }
}
