<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockLowStockAlertState;
use App\Models\TelegramConnection;
use App\Services\Dashboard\DashboardService;
use App\Services\Stock\LowStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LowStockServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_low_stock_query_matches_stock_listing_filter_and_threshold(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $five = Stock::query()->create(['product_id' => $product->id, 'quantity' => 5]);
        $four = Stock::query()->create(['product_id' => $product->id, 'quantity' => 4]);
        Stock::query()->create(['product_id' => $product->id, 'quantity' => 6]);

        $service = app(LowStockService::class);

        $canonicalIds = $service->query()->orderBy('id')->pluck('stocks.id')->all();
        $listingIds = Stock::query()
            ->applyFilters(['quantity_max' => 5], ['quantity' => 'quantity'])
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertSame([$five->id, $four->id], $canonicalIds);
        $this->assertSame($listingIds, $canonicalIds);
        $this->assertSame(2, $service->count());
        $this->assertSame(2, app(DashboardService::class)->build()['kpis']['low_stock_count']);
    }


    public function test_dashboard_stock_kpis_use_the_same_30_day_activity_boundary(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18 12:00:00'));

        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $cutoff = now()->subDays(DashboardService::DEAD_STOCK_DAYS)->startOfSecond();

        $createStockAt = function (int $quantity, \Carbon\Carbon $updatedAt) use ($product): Stock {
            $stock = Stock::query()->create([
                'product_id' => $product->id,
                'quantity' => $quantity,
            ]);

            \Illuminate\Support\Facades\DB::table('stocks')
                ->where('id', $stock->id)
                ->update(['updated_at' => $updatedAt]);

            return $stock;
        };

        $createStockAt(5, $cutoff->copy()->addSecond());
        $createStockAt(4, $cutoff);
        $createStockAt(3, $cutoff->copy()->subSecond());
        $createStockAt(10, $cutoff->copy()->subSecond());
        $createStockAt(0, $cutoff->copy()->subSecond());
        $createStockAt(10, $cutoff->copy()->addSecond());

        $kpis = app(DashboardService::class)->build()['kpis'];

        $this->assertSame(1, $kpis['low_stock_count']);
        $this->assertSame(3, $kpis['dead_stock_count']);
        $this->assertSame(
            $cutoff->copy()->addSecond()->toDateTimeString(),
            $kpis['low_stock_min_updated_at']
        );
        $this->assertSame(
            $cutoff->toDateTimeString(),
            $kpis['dead_stock_max_updated_at']
        );
    }

    public function test_low_stock_alert_is_sent_only_on_entry_and_reentry(): void
    {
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
        $product = Product::factory()->create([
            'name' => 'Refrigerante',
            'category_id' => $category->id,
        ]);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 6,
        ]);

        $stock->update(['quantity' => 5]);
        $this->assertTrue(StockLowStockAlertState::query()->findOrFail($stock->id)->is_low_stock);

        $stock->update(['quantity' => 4]);
        Http::assertSentCount(1);

        $stock->update(['quantity' => 7]);
        $this->assertFalse(StockLowStockAlertState::query()->findOrFail($stock->id)->is_low_stock);

        $stock->update(['quantity' => 5]);
        $this->assertTrue(StockLowStockAlertState::query()->findOrFail($stock->id)->is_low_stock);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Refrigerante')
            && str_contains($request['text'], '5'));
    }

    public function test_telegram_failure_does_not_fail_stock_updates_or_leak_secrets_to_logs(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false], 503),
        ]);

        config([
            'services.telegram.bot_token' => '123456:never-log-this-token',
            'services.telegram.webhook_secret' => 'never-log-this-secret',
        ]);

        \Illuminate\Support\Facades\Log::spy();

        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 6,
        ]);

        $stock->update(['quantity' => 5]);

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'quantity' => 5,
        ]);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(
            fn ($message, $context) => $message === 'Telegram API request failed.'
                && ($context['method'] ?? null) === 'sendMessage'
                && ! str_contains(json_encode($context), 'never-log-this-token')
                && ! str_contains(json_encode($context), 'never-log-this-secret')
        );
    }

    public function test_notification_preparation_errors_do_not_fail_stock_updates(): void
    {
        Http::fake();

        config([
            'services.telegram.bot_token' => '123456:test-token',
            'services.telegram.webhook_secret' => 'webhook-secret',
        ]);

        \Illuminate\Support\Facades\Log::spy();

        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $connection = TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        // Simulate corrupted encrypted connection data in the database.
        \Illuminate\Support\Facades\DB::table('telegram_connections')
            ->where('id', $connection->id)
            ->update(['chat_id' => 'not-a-valid-encrypted-value']);

        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 6,
        ]);

        $stock->update(['quantity' => 5]);

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'quantity' => 5,
        ]);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(
            fn ($message, $context) => $message === 'Telegram low-stock notification could not be prepared.'
                && ($context['exception'] ?? null) === 'DecryptException'
        );

        Http::assertNothingSent();
    }

    public function test_no_telegram_message_is_sent_when_there_is_no_confirmed_connection(): void
    {
        Http::fake();

        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        app(LowStockService::class)->synchronizeStock($stock->id);

        Http::assertNothingSent();
    }
}
