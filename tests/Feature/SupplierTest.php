<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUserWithPermissions([
            'supplier.action.list',
            'supplier.action.create',
            'supplier.action.edit',
            'supplier.action.delete',
        ]);
    }

    public function test_can_list_suppliers(): void
    {
        $response = $this->actingAs($this->user)->get(route('suppliers.index'));

        $response->assertOk();
    }

    public function test_validation_rules_for_creating_suppliers(): void
    {
        $response = $this->actingAs($this->user)->post(route('suppliers.store'), []);

        $response->assertSessionHasErrors(['name']);
    }

    public function test_can_create_suppliers(): void
    {
        $data = ['name' => 'Test Supplier'];

        $response = $this->actingAs($this->user)->post(route('suppliers.store'), $data);

        $response->assertRedirect(route('suppliers.index'));
        $this->assertDatabaseHas('suppliers', $data);
    }

    public function test_can_update_suppliers(): void
    {
        $item = Supplier::factory()->create();
        $updateData = ['name' => 'Updated Supplier'];

        $response = $this->actingAs($this->user)->put(route('suppliers.update', $item->id), $updateData);

        $response->assertRedirect(route('suppliers.index'));
        $this->assertDatabaseHas('suppliers', ['id' => $item->id] + $updateData);
    }

    public function test_can_delete_suppliers(): void
    {
        $item = Supplier::factory()->create();

        $response = $this->actingAs($this->user)->delete(route('suppliers.destroy', $item->id));

        $response->assertRedirect(route('suppliers.index'));
        $this->assertSoftDeleted('suppliers', ['id' => $item->id]);
    }
}
