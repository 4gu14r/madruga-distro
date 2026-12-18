<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class StockAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_updating_and_deleting_stock_are_audited(): void
    {
        $product = Product::factory()->create();

        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 12,
        ]);

        $this->assertTrue(
            Activity::query()
                ->where('subject_type', Stock::class)
                ->where('subject_id', $stock->id)
                ->where('description', 'created')
                ->exists()
        );

        $stock->update(['quantity' => 17]);

        $this->assertTrue(
            Activity::query()
                ->where('subject_type', Stock::class)
                ->where('subject_id', $stock->id)
                ->where('description', 'updated')
                ->exists()
        );

        // Keep direct stock-row changes auditable alongside transition snapshots.
        $stock->delete();

        $this->assertTrue(
            Activity::query()
                ->where('subject_type', Stock::class)
                ->where('subject_id', $stock->id)
                ->where('description', 'deleted')
                ->exists()
        );
    }
}
