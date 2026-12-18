<?php

namespace App\Services\Stock;

use App\Models\Stock;
use App\Models\StockLowStockAlertState;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LowStockService
{
    public const THRESHOLD = 5;

    /**
     * The current web dashboard and /stocks?quantity_max=5 view count stock rows,
     * not aggregated product totals. Keep this query as the canonical definition.
     */
    public function query(): Builder
    {
        return Stock::query()
            ->with(['product:id,name'])
            ->where('quantity', '<=', self::THRESHOLD);
    }

    public function count(): int
    {
        return $this->query()->count();
    }

    /**
     * @return Collection<int, Stock>
     */
    public function items(): Collection
    {
        return $this->query()
            ->orderBy('id')
            ->get(['id', 'product_id', 'quantity']);
    }

    /**
     * Reconcile one stock row after its database transaction has committed.
     * Returns true only when the row has just entered the low-stock condition.
     */
    public function synchronizeStock(int $stockId): bool
    {
        $enteredLowStock = false;

        DB::transaction(function () use ($stockId, &$enteredLowStock): void {
            $stock = Stock::withTrashed()->find($stockId);

            // A force-deleted stock row has already cascaded its state row.
            // Never recreate an alert state whose foreign key no longer exists.
            if ($stock === null) {
                StockLowStockAlertState::query()->whereKey($stockId)->delete();

                return;
            }

            $isLowStock = ! $stock->trashed()
                && (int) $stock->quantity <= self::THRESHOLD;

            $state = StockLowStockAlertState::query()
                ->whereKey($stockId)
                ->lockForUpdate()
                ->first();

            if ($state === null) {
                $state = StockLowStockAlertState::query()->create([
                    'stock_id' => $stockId,
                    'is_low_stock' => false,
                ]);
            }

            $enteredLowStock = $isLowStock && ! $state->is_low_stock;

            if ($state->is_low_stock !== $isLowStock) {
                $state->is_low_stock = $isLowStock;
                $state->save();
            }
        });

        if ($enteredLowStock) {
            app(TelegramBotService::class)->sendStockLowStockAlert($stockId);
        }

        return $enteredLowStock;
    }

    /**
     * Initialize state at the moment Telegram is connected. Existing low-stock rows
     * are included in the initial snapshot and must not generate a second alert.
     */
    public function initializeAlertStates(): void
    {
        DB::transaction(function (): void {
            $now = now();

            StockLowStockAlertState::query()->update([
                'is_low_stock' => false,
                'updated_at' => $now,
            ]);

            $rows = $this->query()
                ->select('stocks.id')
                ->orderBy('stocks.id')
                ->pluck('stocks.id')
                ->map(fn ($stockId) => [
                    'stock_id' => $stockId,
                    'is_low_stock' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            foreach ($rows->chunk(500) as $chunk) {
                StockLowStockAlertState::query()->upsert(
                    $chunk->all(),
                    ['stock_id'],
                    ['is_low_stock', 'updated_at'],
                );
            }
        });
    }
}
