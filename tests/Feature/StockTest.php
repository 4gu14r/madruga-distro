<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for the Stock module.
 * * This test covers basic CRUD operations, validation, 
 * and ensures Soft Deletes are working as expected.
 */
class StockTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The authenticated user for tests.
     */
    protected $user;

    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /**
     * Test if the user can view the Stock index page.
     */
    public function test_can_list_stocks(): void
    {
        $response = $this->actingAs($this->user)->get(route('stocks.index'));
        $response->assertStatus(200);
    }

    /**
     * Test if validation rules are being applied.
     */
    public function test_validation_rules_for_creating_stocks(): void
    {
        $response = $this->actingAs($this->user)->post(route('stocks.store'), []);
        $response->assertSessionHasErrors(['product_id']);
    }

    /**
     * Test if a new Stock can be created.
     */
    public function test_can_create_stocks(): void
    {
        $data = [
'product_id' => 10,
'quantity' => 10,
        ];

        $response = $this->actingAs($this->user)->post(route('stocks.store'), $data);
        
        $response->assertRedirect(route('stocks.index'));
        $this->assertDatabaseHas('stocks', $data);
    }

    /**
     * Test if an existing Stock can be updated.
     */
    public function test_can_update_stocks(): void
    {
        $item = Stock::factory()->create(['user_id' => $this->user->id]);
        
        $updateData = [
'product_id' => 20,
'quantity' => 20,
        ];

        $response = $this->actingAs($this->user)->put(route('stocks.update', $item->id), $updateData);
        
        $response->assertRedirect(route('stocks.index'));
        $this->assertDatabaseHas('stocks', $updateData);
    }

    /**
     * Test if Stock records can be soft deleted.
     */
    public function test_can_delete_stocks(): void
    {
        $item = Stock::factory()->create(['user_id' => $this->user->id]);
        
        $response = $this->actingAs($this->user)->delete(route('stocks.destroy', $item->id));
        
        $response->assertRedirect(route('stocks.index'));
        $this->assertSoftDeleted('stocks', ['id' => $item->id]);
    }
}