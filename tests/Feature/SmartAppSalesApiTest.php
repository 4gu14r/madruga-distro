<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SmartAppOrder;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SmartAppSalesApiTest extends TestCase
{
    use RefreshDatabase;

    private function salesToken(array $abilities = ['catalog:read', 'sales:write']): string
    {
        return User::factory()
            ->create()
            ->createToken('Point Smart 2', $abilities)
            ->plainTextToken;
    }

    public function test_order_uses_server_prices_and_reserves_stock_without_creating_a_sale(): void
    {
        $token = $this->salesToken();
        $category = Category::factory()->create(['name' => 'Bebidas']);
        $product = Product::factory()->create([
            'name' => 'Refrigerante',
            'sale_price' => 12.50,
            'category_id' => $category->id,
        ]);
        Stock::create(['product_id' => $product->id, 'quantity' => 5]);

        $response = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'order-test-001')
            ->postJson('/api/v1/sales/orders', [
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 0.01,
                ]],
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.amount', '25.00')
            ->assertJsonPath('data.status', 'awaiting_payment');

        $this->assertNotEmpty($response->json('data.payment.external_reference'));
        $this->assertNotEmpty($response->json('data.payment.description'));

        $this->assertDatabaseHas('stocks', [
            'product_id' => $product->id,
            'quantity' => 5,
        ]);
        $this->assertDatabaseHas('smart_app_stock_reservations', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
        $this->assertSame(0, DB::table('transitions')->count());
        $this->assertSame(1, SmartAppOrder::query()->count());
    }

    public function test_idempotency_key_does_not_create_duplicate_orders_or_reservations(): void
    {
        $token = $this->salesToken();
        $category = Category::factory()->create(['name' => 'Bebidas']);
        $product = Product::factory()->create(['category_id' => $category->id, 'sale_price' => 8]);
        Stock::create(['product_id' => $product->id, 'quantity' => 6]);

        $payload = ['items' => [['product_id' => $product->id, 'quantity' => 2]]];

        $first = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'same-request-001')
            ->postJson('/api/v1/sales/orders', $payload);

        $first->assertCreated();

        $second = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'same-request-001')
            ->postJson('/api/v1/sales/orders', $payload);

        $second->assertOk()
            ->assertJsonPath('data.public_id', $first->json('data.public_id'));

        $this->assertSame(1, SmartAppOrder::query()->count());
        $this->assertSame(1, DB::table('smart_app_stock_reservations')->count());
    }

    public function test_pending_order_reservation_prevents_a_second_order_from_overselling_stock(): void
    {
        $token = $this->salesToken();
        $category = Category::factory()->create(['name' => 'Bebidas']);
        $product = Product::factory()->create(['category_id' => $category->id, 'sale_price' => 5]);
        Stock::create(['product_id' => $product->id, 'quantity' => 5]);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'reserve-first')
            ->postJson('/api/v1/sales/orders', [
                'items' => [['product_id' => $product->id, 'quantity' => 3]],
            ])
            ->assertCreated();

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'reserve-second')
            ->postJson('/api/v1/sales/orders', [
                'items' => [['product_id' => $product->id, 'quantity' => 3]],
            ])
            ->assertUnprocessable();

        $this->assertSame(1, SmartAppOrder::query()->count());
        $this->assertSame(3, (int) DB::table('smart_app_stock_reservations')->sum('quantity'));
        $this->assertSame(5, (int) Stock::query()->where('product_id', $product->id)->sum('quantity'));
    }

    public function test_combo_order_reserves_components_and_uses_the_combo_price(): void
    {
        $token = $this->salesToken();
        $drinks = Category::factory()->create(['name' => 'Bebidas']);
        $combos = Category::factory()->create(['name' => 'Combo']);

        $soda = Product::factory()->create(['name' => 'Refrigerante', 'category_id' => $drinks->id]);
        Stock::create(['product_id' => $soda->id, 'quantity' => 8]);

        $snack = Product::factory()->create(['name' => 'Salgadinho', 'category_id' => $drinks->id]);
        Stock::create(['product_id' => $snack->id, 'quantity' => 6]);

        $combo = Product::factory()->create([
            'name' => 'Combo casal',
            'category_id' => $combos->id,
            'sale_price' => 29.90,
        ]);
        $combo->components()->create(['component_id' => $soda->id, 'quantity' => 2]);
        $combo->components()->create(['component_id' => $snack->id, 'quantity' => 1]);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'combo-order-001')
            ->postJson('/api/v1/sales/orders', [
                'items' => [[
                    'product_id' => $combo->id,
                    'quantity' => 2,
                    'unit_price' => 0.01,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.amount', '59.80');

        $this->assertDatabaseHas('smart_app_stock_reservations', [
            'product_id' => $soda->id,
            'quantity' => 4,
        ]);
        $this->assertDatabaseHas('smart_app_stock_reservations', [
            'product_id' => $snack->id,
            'quantity' => 2,
        ]);
    }

    public function test_sales_endpoint_requires_the_sales_write_ability(): void
    {
        $token = $this->salesToken(['catalog:read']);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'not-allowed')
            ->postJson('/api/v1/sales/orders', [
                'items' => [['product_id' => 1, 'quantity' => 1]],
            ])
            ->assertForbidden();
    }

    public function test_regular_inventory_movements_cannot_consume_stock_reserved_by_smartapp(): void
    {
        $token = $this->salesToken();
        $category = Category::factory()->create(['name' => 'Bebidas']);
        $product = Product::factory()->create([
            'name' => 'Produto reservado',
            'category_id' => $category->id,
            'sale_price' => 10,
        ]);
        Stock::create(['product_id' => $product->id, 'quantity' => 5]);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'reservation-protection-001')
            ->postJson('/api/v1/sales/orders', [
                'items' => [['product_id' => $product->id, 'quantity' => 3]],
            ])
            ->assertCreated();

        $this->expectException(ValidationException::class);

        DB::transaction(function () use ($product): void {
            $transition = Transition::query()->create([
                'type' => 'SALE',
                'supplier_id' => null,
                'notes' => 'Venda manual de teste',
                'subtotal' => 30,
            ]);

            $transition->items()->create([
                'product_id' => $product->id,
                'quantity' => 3,
                'direction' => 'IN',
                'unit_price' => 10,
                'affects_stock' => true,
            ]);
        });
    }


    public function test_order_totals_use_exact_integer_cents_for_fractional_prices(): void
    {
        $token = $this->salesToken();
        $category = Category::factory()->create(['name' => 'Bebidas']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'sale_price' => '0.10',
        ]);
        Stock::create(['product_id' => $product->id, 'quantity' => 5]);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'fractional-price-001')
            ->postJson('/api/v1/sales/orders', [
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 3,
                    'unit_price' => '999.99',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.amount', '0.30');
    }


}
