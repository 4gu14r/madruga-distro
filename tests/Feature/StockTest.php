<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
