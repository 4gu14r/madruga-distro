<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for the Product module.
 * * This test covers basic CRUD operations, validation, 
 * and ensures Soft Deletes are working as expected.
 */
class ProductTest extends TestCase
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
     * Test if the user can view the Product index page.
     */
    public function test_can_list_products(): void
    {
        $response = $this->actingAs($this->user)->get(route('products.index'));
        $response->assertStatus(200);
    }

    /**
     * Test if validation rules are being applied.
     */
    public function test_validation_rules_for_creating_products(): void
    {
        $response = $this->actingAs($this->user)->post(route('products.store'), []);
        $response->assertSessionHasErrors(['name']);
    }

    /**
     * Test if a new Product can be created.
     */
    public function test_can_create_products(): void
    {
        $data = [
'name' => 'Test Value',
'category_id' => 10,
        ];

        $response = $this->actingAs($this->user)->post(route('products.store'), $data);
        
        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', $data);
    }

    /**
     * Test if an existing Product can be updated.
     */
    public function test_can_update_products(): void
    {
        $item = Product::factory()->create(['user_id' => $this->user->id]);
        
        $updateData = [
'name' => 'Updated Value',
'category_id' => 20,
        ];

        $response = $this->actingAs($this->user)->put(route('products.update', $item->id), $updateData);
        
        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', $updateData);
    }

    /**
     * Test if Product records can be soft deleted.
     */
    public function test_can_delete_products(): void
    {
        $item = Product::factory()->create(['user_id' => $this->user->id]);
        
        $response = $this->actingAs($this->user)->delete(route('products.destroy', $item->id));
        
        $response->assertRedirect(route('products.index'));
        $this->assertSoftDeleted('products', ['id' => $item->id]);
    }
}