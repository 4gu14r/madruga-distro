<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Transition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for the Transition module.
 * * This test covers basic CRUD operations, validation, 
 * and ensures Soft Deletes are working as expected.
 */
class TransitionTest extends TestCase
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
     * Test if the user can view the Transition index page.
     */
    public function test_can_list_transitions(): void
    {
        $response = $this->actingAs($this->user)->get(route('transitions.index'));
        $response->assertStatus(200);
    }

    /**
     * Test if validation rules are being applied.
     */
    public function test_validation_rules_for_creating_transitions(): void
    {
        $response = $this->actingAs($this->user)->post(route('transitions.store'), []);
        $response->assertSessionHasErrors(['type']);
    }

    /**
     * Test if a new Transition can be created.
     */
    public function test_can_create_transitions(): void
    {
        $data = [
'type' => '',
'supplier_id' => 10,
'subtotal' => 99.99,
        ];

        $response = $this->actingAs($this->user)->post(route('transitions.store'), $data);
        
        $response->assertRedirect(route('transitions.index'));
        $this->assertDatabaseHas('transitions', $data);
    }

    /**
     * Test if an existing Transition can be updated.
     */
    public function test_can_update_transitions(): void
    {
        $item = Transition::factory()->create(['user_id' => $this->user->id]);
        
        $updateData = [
'type' => '',
'supplier_id' => 20,
'subtotal' => 150.50,
        ];

        $response = $this->actingAs($this->user)->put(route('transitions.update', $item->id), $updateData);
        
        $response->assertRedirect(route('transitions.index'));
        $this->assertDatabaseHas('transitions', $updateData);
    }

    /**
     * Test if Transition records can be soft deleted.
     */
    public function test_can_delete_transitions(): void
    {
        $item = Transition::factory()->create(['user_id' => $this->user->id]);
        
        $response = $this->actingAs($this->user)->delete(route('transitions.destroy', $item->id));
        
        $response->assertRedirect(route('transitions.index'));
        $this->assertSoftDeleted('transitions', ['id' => $item->id]);
    }
}