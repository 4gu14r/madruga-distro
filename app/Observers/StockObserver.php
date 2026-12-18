<?php

namespace App\Observers;

use App\Models\Stock;
use App\Services\Stock\LowStockService;
use App\Services\Stock\StockCleanupService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class StockObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Stock $stock): void
    {
        $this->synchronize($stock);
    }

    public function updated(Stock $stock): void
    {
        // A deleted product can keep its physical stock while it is non-zero.
        // Once the balance reaches zero, remove this row instead of keeping an
        // unusable stock record with a reference to an inactive product.
        if (app(StockCleanupService::class)->deleteEmptyStockRowIfProductDeleted($stock)) {
            return;
        }

        $this->synchronize($stock);
    }

    public function deleted(Stock $stock): void
    {
        $this->synchronize($stock);
    }

    public function restored(Stock $stock): void
    {
        $this->synchronize($stock);
    }

    public function forceDeleted(Stock $stock): void
    {
        $this->synchronize($stock);
    }

    private function synchronize(Stock $stock): void
    {
        app(LowStockService::class)->synchronizeStock((int) $stock->getKey());
    }
}
