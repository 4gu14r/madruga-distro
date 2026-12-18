<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\TransitionItem;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class StockCleanupTest extends TestCase
{
    use DatabaseMigrations;

    public function test_soft_deleting_a_product_removes_zero_stock_rows_but_preserves_non_zero_rows(): void
    {
        $product = Product::factory()->create();

        $emptyStock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 0,
        ]);

        $remainingStock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 4,
        ]);

        $product->delete();

        $this->assertDatabaseMissing('stocks', ['id' => $emptyStock->id]);
        $this->assertDatabaseHas('stocks', [
            'id' => $remainingStock->id,
            'product_id' => $product->id,
            'quantity' => 4,
        ]);
        $this->assertDatabaseMissing('stock_low_stock_alert_states', [
            'stock_id' => $emptyStock->id,
        ]);
    }

    public function test_deleting_the_last_movement_removes_stock_that_reaches_zero_for_a_deleted_product(): void
    {
        $product = Product::factory()->create();
        $transition = Transition::factory()->create(['type' => 'PURCHASE']);

        $item = TransitionItem::query()->create([
            'transition_id' => $transition->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'direction' => 'IN',
            'unit_price' => 10,
            'affects_stock' => true,
        ]);

        $stock = Stock::query()->where('product_id', $product->id)->firstOrFail();

        $this->assertSame(5, (int) $stock->quantity);

        // The product remains physically available for historical foreign keys,
        // but is hidden from normal product queries.
        $product->delete();

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'quantity' => 5,
        ]);

        // This is the same inventory reversal performed when a movement is deleted.
        $item->delete();
        $transition->delete();

        $this->assertDatabaseMissing('stocks', ['id' => $stock->id]);
        $this->assertDatabaseMissing('stock_low_stock_alert_states', [
            'stock_id' => $stock->id,
        ]);
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertSoftDeleted('transitions', ['id' => $transition->id]);
        $this->assertSoftDeleted('transition_items', ['id' => $item->id]);
    }

    public function test_bulk_product_deletion_also_removes_zero_stock_rows(): void
    {
        $user = $this->createUserWithPermissions(['product.action.delete']);
        $product = Product::factory()->create();

        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 0,
        ]);

        $this->actingAs($user)->delete(route('products.bulk-destroy'), [
            'ids' => [$product->id],
        ])->assertRedirect(route('products.index'));

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('stocks', ['id' => $stock->id]);
        $this->assertDatabaseMissing('stock_low_stock_alert_states', [
            'stock_id' => $stock->id,
        ]);
    }
}
