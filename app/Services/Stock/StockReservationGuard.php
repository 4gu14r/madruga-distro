<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\Stock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Serializes inventory reductions with SmartApp reservations.
 *
 * All callers must run inside a database transaction. Product rows are always
 * locked before stock rows, matching SmartAppOrderService's lock order.
 */
class StockReservationGuard
{
    /**
     * Lock products and all active stock rows in a deterministic order.
     *
     * @param  array<int, int|string>  $productIds
     */
    public function lockInventory(array $productIds): Collection
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        sort($productIds);

        if ($productIds === []) {
            return collect();
        }

        Product::query()
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        return Stock::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Ensure a stock reduction leaves enough physical units for active orders.
     *
     * @param  Collection<int, Stock>|null  $lockedStocks
     */
    public function ensureCanRemove(
        int $productId,
        int $quantity,
        ?Collection $lockedStocks = null,
        string $errorKey = 'items',
    ): void {
        if ($quantity <= 0) {
            return;
        }

        $lockedStocks ??= $this->lockInventory([$productId]);

        $onHand = (int) $lockedStocks
            ->where('product_id', $productId)
            ->sum('quantity');

        $reserved = (int) DB::table('smart_app_stock_reservations as reservations')
            ->join('smart_app_orders as orders', 'orders.id', '=', 'reservations.smart_app_order_id')
            ->where('reservations.product_id', $productId)
            ->where('orders.status', 'awaiting_payment')
            ->where('orders.expires_at', '>', now())
            ->sum('reservations.quantity');

        if ($reserved > 0 && ($onHand - $quantity) < $reserved) {
            $message = $errorKey === 'items'
                ? "A movimentação não pode consumir o estoque reservado para pedidos do SmartApp (produto #{$productId})."
                : "A quantidade não pode ser reduzida porque {$reserved} unidade(s) estão reservadas para pedidos pendentes do SmartApp.";

            throw ValidationException::withMessages([
                $errorKey => $message,
            ]);
        }
    }
}
