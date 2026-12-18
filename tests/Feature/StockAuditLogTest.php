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

    public function test_creating_and_updating_stock_does_not_write_audit_log_entries(): void
    {
        $product = Product::factory()->create();

        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 12,
        ]);

        $stock->update(['quantity' => 17]);

        $this->assertFalse(
            Activity::query()
                ->where('subject_type', Stock::class)
                ->where('subject_id', $stock->id)
                ->exists()
        );

        // Keep explicit row deletion auditable while suppressing noisy balance
        // creation/update entries. Movement snapshots remain the source of truth
        // for inventory changes caused by sales, purchases and adjustments.
        $stock->delete();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'stock',
            'description' => 'deleted',
            'subject_type' => Stock::class,
            'subject_id' => $stock->id,
        ]);
    }
}
