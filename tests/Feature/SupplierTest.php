<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for the Supplier module.
 * * This test covers basic CRUD operations, validation, 
 * and ensures Soft Deletes are working as expected.
 */
class SupplierTest extends TestCase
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
     * Test if the user can view the Supplier index page.
     */
    public function test_can_list_suppliers(): void
    {
        $response = $this->actingAs($this->user)->get(route('suppliers.index'));
        $response->assertStatus(200);
    }

    /**
     * Test if validation rules are being applied.
     */
    public function test_validation_rules_for_creating_suppliers(): void
    {
        $response = $this->actingAs($this->user)->post(route('suppliers.store'), []);
        $response->assertSessionHasErrors(['name']);
    }

    /**
     * Test if a new Supplier can be created.
     */
    public function test_can_create_suppliers(): void
    {
        $data = [
'name' => 'Test Value',
        ];

        $response = $this->actingAs($this->user)->post(route('suppliers.store'), $data);
        
        $response->assertRedirect(route('suppliers.index'));
        $this->assertDatabaseHas('suppliers', $data);
    }

    /**
     * Test if an existing Supplier can be updated.
     */
    public function test_can_update_suppliers(): void
    {
        $item = Supplier::factory()->create(['user_id' => $this->user->id]);
        
        $updateData = [
'name' => 'Updated Value',
        ];

        $response = $this->actingAs($this->user)->put(route('suppliers.update', $item->id), $updateData);
        
        $response->assertRedirect(route('suppliers.index'));
        $this->assertDatabaseHas('suppliers', $updateData);
    }

    /**
     * Test if Supplier records can be soft deleted.
     */
    public function test_can_delete_suppliers(): void
    {
        $item = Supplier::factory()->create(['user_id' => $this->user->id]);
        
        $response = $this->actingAs($this->user)->delete(route('suppliers.destroy', $item->id));
        
        $response->assertRedirect(route('suppliers.index'));
        $this->assertSoftDeleted('suppliers', ['id' => $item->id]);
    }
}