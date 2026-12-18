<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\TransitionItem;
use App\Models\TelegramConnection;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class StockObserverCommitTest extends TestCase
{
    use DatabaseMigrations;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://api.telegram.org/*' => Http::response([
                'ok' => true,
                'result' => ['message_id' => 1],
            ], 200),
        ]);

        config([
            'services.telegram.bot_token' => '123456:test-token',
            'services.telegram.webhook_secret' => 'webhook-secret',
        ]);

        $category = Category::factory()->create();
        $this->product = Product::factory()->create(['category_id' => $category->id]);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);
    }

    public function test_transition_item_inventory_changes_trigger_low_stock_alerts(): void
    {
        $stock = Stock::query()->create([
            'product_id' => $this->product->id,
            'quantity' => 6,
        ]);

        $transition = Transition::factory()->create([
            'type' => 'SALE',
        ]);

        TransitionItem::query()->create([
            'transition_id' => $transition->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'direction' => 'OUT',
            'unit_price' => 10,
            'affects_stock' => true,
        ]);

        $this->assertSame(5, (int) $stock->fresh()->quantity);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321');
    }

    public function test_force_deleting_stock_does_not_recreate_a_cascaded_alert_state(): void
    {
        $stock = Stock::query()->create([
            'product_id' => $this->product->id,
            'quantity' => 6,
        ]);

        $this->assertDatabaseHas('stock_low_stock_alert_states', [
            'stock_id' => $stock->id,
        ]);

        $stock->forceDelete();

        $this->assertDatabaseMissing('stock_low_stock_alert_states', [
            'stock_id' => $stock->id,
        ]);
    }

    public function test_stock_observer_sends_only_after_commit_and_suppresses_duplicate_alerts(): void
    {
        $stock = Stock::query()->create([
            'product_id' => $this->product->id,
            'quantity' => 6,
        ]);

        Http::assertNothingSent();

        try {
            DB::transaction(function () use ($stock): void {
                $stock->update(['quantity' => 5]);
                throw new RuntimeException('Rollback this stock update.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Rollback this stock update.', $exception->getMessage());
        }

        $stock->refresh();
        $this->assertSame(6, (int) $stock->quantity);
        Http::assertNothingSent();

        $stock->update(['quantity' => 5]);
        Http::assertSentCount(1);

        $stock->update(['quantity' => 4]);
        Http::assertSentCount(1);

        $stock->update(['quantity' => 7]);
        $stock->update(['quantity' => 5]);

        Http::assertSentCount(2);
    }
}
