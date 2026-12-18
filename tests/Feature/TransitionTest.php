<?php

namespace Tests\Feature;

use App\Enums\TransitionTypeEnum;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Transition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransitionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Supplier $supplier;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUserWithPermissions([
            'transition.action.list',
            'transition.action.create',
            'transition.action.edit',
            'transition.action.delete',
        ]);

        $this->supplier = Supplier::factory()->create();
        $this->product = Product::factory()->create();
    }

    public function test_can_list_transitions(): void
    {
        $response = $this->actingAs($this->user)->get(route('transitions.index'));

        $response->assertOk();
    }

    public function test_validation_rules_for_creating_transitions(): void
    {
        $response = $this->actingAs($this->user)->post(route('transitions.store'), []);

        $response->assertSessionHasErrors(['type', 'items']);
    }

    public function test_can_create_transitions(): void
    {
        $data = [
            'type' => TransitionTypeEnum::PURCHASE->value,
            'supplier_id' => $this->supplier->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_price' => 12.50,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->post(route('transitions.store'), $data);

        $response->assertRedirect(route('transitions.index'));

        $transition = Transition::query()->latest('id')->firstOrFail();

        $this->assertDatabaseHas('transitions', [
            'id' => $transition->id,
            'type' => TransitionTypeEnum::PURCHASE->value,
            'supplier_id' => $this->supplier->id,
            'subtotal' => 25.00,
        ]);

        $this->assertDatabaseHas('transition_items', [
            'transition_id' => $transition->id,
            'product_id' => $this->product->id,
            'quantity' => 2,
            'unit_price' => 12.50,
        ]);
    }

    public function test_can_update_transitions(): void
    {
        $item = Transition::factory()->create([
            'type' => TransitionTypeEnum::PURCHASE->value,
            'supplier_id' => $this->supplier->id,
        ]);

        $updateData = [
            'type' => TransitionTypeEnum::PURCHASE->value,
            'supplier_id' => $this->supplier->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 3,
                    'unit_price' => 15.00,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->put(route('transitions.update', $item->id), $updateData);

        $response->assertRedirect(route('transitions.index'));
        $this->assertDatabaseHas('transitions', [
            'id' => $item->id,
            'type' => TransitionTypeEnum::PURCHASE->value,
            'supplier_id' => $this->supplier->id,
            'subtotal' => 45.00,
        ]);
        $this->assertDatabaseHas('transition_items', [
            'transition_id' => $item->id,
            'product_id' => $this->product->id,
            'quantity' => 3,
            'unit_price' => 15.00,
        ]);
    }

    public function test_can_delete_transitions(): void
    {
        $item = Transition::factory()->create([
            'type' => TransitionTypeEnum::PURCHASE->value,
            'supplier_id' => $this->supplier->id,
        ]);

        $response = $this->actingAs($this->user)->delete(route('transitions.destroy', $item->id));

        $response->assertRedirect(route('transitions.index'));
        $this->assertSoftDeleted('transitions', ['id' => $item->id]);
    }
}
