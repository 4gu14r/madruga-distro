<?php

namespace App\Services\Stock;

use App\Models\Stock;
use Illuminate\Support\Facades\DB;

class StockCleanupService
{
    /**
     * Physically remove zero-balance stock rows belonging to products that have
     * already been soft deleted. A single set-based DELETE keeps bulk product
     * deletion efficient and lets the stock alert-state foreign key cascade.
     *
     * Non-zero balances are deliberately preserved.
     *
     * @param array<int, int|string> $productIds
     */
    public function deleteEmptyRowsForDeletedProducts(array $productIds): int
    {
        $productIds = collect($productIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($productIds === []) {
            return 0;
        }

        return DB::table('stocks')
            ->whereIn('stocks.product_id', $productIds)
            ->where('stocks.quantity', 0)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('products')
                    ->whereColumn('products.id', 'stocks.product_id')
                    ->whereNotNull('products.deleted_at');
            })
            ->delete();
    }

    /**
     * Remove the row that has just reached zero after its product was deleted.
     * This path is intentionally restricted to the updated row, so normal stock
     * changes do not scan all rows belonging to the product.
     */
    public function deleteEmptyStockRowIfProductDeleted(Stock $stock): bool
    {
        if ((int) $stock->quantity !== 0) {
            return false;
        }

        return DB::table('stocks')
            ->where('stocks.id', $stock->getKey())
            ->where('stocks.product_id', $stock->product_id)
            ->where('stocks.quantity', 0)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('products')
                    ->whereColumn('products.id', 'stocks.product_id')
                    ->whereNotNull('products.deleted_at');
            })
            ->delete() > 0;
    }
}
