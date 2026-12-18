<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUserWithPermissions([
            'stock.action.list',
            'stock.action.create',
            'stock.action.edit',
            'stock.action.delete',
        ]);

        $this->product = Product::factory()->create();
    }

    public function test_can_list_stocks(): void
    {
        $response = $this->actingAs($this->user)->get(route('stocks.index'));

        $response->assertOk();
    }


    public function test_dashboard_timestamp_filters_return_only_the_matching_stock_rows(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18 12:00:00'));

        $cutoff = now()->subDays(30)->startOfSecond();

        $createStockAt = function (int $quantity, \Carbon\Carbon $updatedAt): Stock {
            $stock = Stock::factory()->create([
                'product_id' => $this->product->id,
                'quantity' => $quantity,
            ]);

            \Illuminate\Support\Facades\DB::table('stocks')
                ->where('id', $stock->id)
                ->update(['updated_at' => $updatedAt]);

            return $stock;
        };

        $recentLowStock = $createStockAt(4, $cutoff->copy()->addSecond());
        $boundaryLowStock = $createStockAt(5, $cutoff);
        $staleLowStock = $createStockAt(3, $cutoff->copy()->subSecond());
        $staleNormalStock = $createStockAt(12, $cutoff->copy()->subSecond());
        $createStockAt(0, $cutoff->copy()->subSecond());

        $lowStockResponse = $this->actingAs($this->user)->get(route('stocks.index', [
            'direction' => 'asc',
            'field' => 'quantity',
            'page' => 1,
            'quantity_max' => 5,
            'sort' => 'quantity',
            'updated_at_min' => $cutoff->copy()->addSecond()->toDateTimeString(),
        ]));

        $lowStockResponse->assertInertia(fn (Assert $page) => $page
            ->component('Stocks/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $recentLowStock->id));

        $deadStockResponse = $this->actingAs($this->user)->get(route('stocks.index', [
            'direction' => 'asc',
            'field' => 'quantity',
            'page' => 1,
            'quantity_min' => 1,
            'sort' => 'quantity',
            'updated_at_max' => $cutoff->toDateTimeString(),
        ]));

        $deadStockResponse->assertInertia(fn (Assert $page) => $page
            ->component('Stocks/Index')
            ->has('items.data', 3)
            ->where('items.data.0.id', $staleLowStock->id)
            ->where('items.data.1.id', $boundaryLowStock->id)
            ->where('items.data.2.id', $staleNormalStock->id));

        $emptyDeadStockResponse = $this->actingAs($this->user)->get(route('stocks.index', [
            'quantity_min' => 1,
            'updated_at_max' => $cutoff->copy()->subDays(1)->toDateTimeString(),
        ]));

        $emptyDeadStockResponse->assertInertia(fn (Assert $page) => $page
            ->component('Stocks/Index')
            ->has('items.data', 0));
    }

    public function test_validation_rules_for_creating_stocks(): void
    {
        $response = $this->actingAs($this->user)->post(route('stocks.store'), []);

        $response->assertSessionHasErrors(['product_id', 'quantity']);
    }

    public function test_can_create_stocks(): void
    {
        $data = [
            'product_id' => $this->product->id,
            'quantity' => 10,
        ];

        $response = $this->actingAs($this->user)->post(route('stocks.store'), $data);

        $response->assertRedirect(route('stocks.index'));
        $this->assertDatabaseHas('stocks', $data);
    }

    public function test_can_update_stocks(): void
    {
        $item = Stock::factory()->create(['product_id' => $this->product->id]);
        $replacementProduct = Product::factory()->create();

        $updateData = [
            'product_id' => $replacementProduct->id,
            'quantity' => 20,
        ];

        $response = $this->actingAs($this->user)->put(route('stocks.update', $item->id), $updateData);

        $response->assertRedirect(route('stocks.index'));
        $this->assertDatabaseHas('stocks', ['id' => $item->id] + $updateData);
    }

    public function test_can_delete_stocks(): void
    {
        $item = Stock::factory()->create(['product_id' => $this->product->id]);

        $response = $this->actingAs($this->user)->delete(route('stocks.destroy', $item->id));

        $response->assertRedirect(route('stocks.index'));
        $this->assertSoftDeleted('stocks', ['id' => $item->id]);
    }

    public function test_manual_stock_reduction_cannot_consume_active_smartapp_reservations(): void
    {
        $stock = Stock::factory()->create([
            'product_id' => $this->product->id,
            'quantity' => 5,
        ]);
        $this->reserveSmartAppStock(3);

        $this->actingAs($this->user)
            ->put(route('stocks.update', $stock->id), [
                'product_id' => $this->product->id,
                'quantity' => 2,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'quantity' => 5,
        ]);
    }

    public function test_manual_stock_deletion_cannot_remove_active_smartapp_reservations(): void
    {
        $stock = Stock::factory()->create([
            'product_id' => $this->product->id,
            'quantity' => 5,
        ]);
        $this->reserveSmartAppStock(3);

        $this->actingAs($this->user)
            ->delete(route('stocks.destroy', $stock->id))
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'deleted_at' => null,
            'quantity' => 5,
        ]);
    }

    public function test_expired_smartapp_reservations_do_not_block_manual_stock_reduction(): void
    {
        $stock = Stock::factory()->create([
            'product_id' => $this->product->id,
            'quantity' => 5,
        ]);
        $this->reserveSmartAppStock(3);

        DB::table('smart_app_orders')
            ->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($this->user)
            ->put(route('stocks.update', $stock->id), [
                'product_id' => $this->product->id,
                'quantity' => 2,
            ])
            ->assertRedirect(route('stocks.index'));

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'quantity' => 2,
        ]);
    }

    public function test_bulk_stock_deletion_cannot_remove_active_smartapp_reservations(): void
    {
        $stock = Stock::factory()->create([
            'product_id' => $this->product->id,
            'quantity' => 5,
        ]);
        $this->reserveSmartAppStock(3);

        $this->actingAs($this->user)
            ->delete(route('stocks.bulk-destroy'), ['ids' => [$stock->id]])
            ->assertSessionHasErrors('ids');

        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'deleted_at' => null,
            'quantity' => 5,
        ]);
    }

    public function test_stock_quantities_must_be_non_negative_integers(): void
    {
        foreach ([-1, 1.5] as $quantity) {
            $this->actingAs($this->user)
                ->post(route('stocks.store'), [
                    'product_id' => $this->product->id,
                    'quantity' => $quantity,
                ])
                ->assertSessionHasErrors('quantity');
        }
    }

    public function test_stock_create_and_update_events_are_audited(): void
    {
        $stock = Stock::create([
            'product_id' => $this->product->id,
            'quantity' => 4,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Stock::class,
            'subject_id' => $stock->id,
            'description' => 'created',
        ]);

        $stock->update(['quantity' => 7]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Stock::class,
            'subject_id' => $stock->id,
            'description' => 'updated',
        ]);
    }

    private function reserveSmartAppStock(int $quantity): void
    {
        $owner = User::factory()->create();
        $token = $owner->createToken('Stock reservation test', ['catalog:read', 'sales:write'])->plainTextToken;

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'stock-reservation-'.$this->product->id.'-'.$quantity)
            ->postJson('/api/v1/sales/orders', [
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity' => $quantity,
                ]],
            ])
            ->assertCreated();
    }

}
