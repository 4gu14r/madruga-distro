<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\Stock\StockCleanupService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class ProductObserver implements ShouldHandleEventsAfterCommit
{
    public function deleted(Product $product): void
    {
        app(StockCleanupService::class)
            ->deleteEmptyRowsForDeletedProducts([(int) $product->getKey()]);
    }
}
