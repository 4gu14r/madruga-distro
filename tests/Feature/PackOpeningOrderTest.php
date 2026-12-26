<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Transition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Ordem do histórico: a caixinha é aberta ANTES da venda (entram 12 latas, depois saem 4).
 */
class PackOpeningOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Product $pack;
    private Product $can;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        foreach (['list', 'create', 'edit', 'delete'] as $action) {
            $this->user->givePermissionTo(
                Permission::firstOrCreate(['name' => "transition.action.{$action}", 'guard_name' => 'web'])
            );
        }

        $category = Category::create(['name' => 'Cerveja']);
        $this->pack = Product::create(['name' => 'Caixinha Amstel 269ml', 'sale_price' => 37, 'category_id' => $category->id]);
        $this->can = Product::create(['name' => 'Amstel lata 269ml', 'sale_price' => 4, 'category_id' => $category->id]);
    }

    private function stockOf(Product $product): int
    {
        return (int) Stock::where('product_id', $product->id)->sum('quantity');
    }

    private function buy10Packs(): void
    {
        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'PURCHASE',
            'supplier_id' => Supplier::factory()->create()->id,
            'items' => [['product_id' => $this->pack->id, 'quantity' => 10, 'unit_price' => 30]],
        ])->assertSessionHasNoErrors();
    }

    private function sell(int $quantity)
    {
        return $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => [['product_id' => $this->can->id, 'quantity' => $quantity, 'unit_price' => 4]],
        ]);
    }

    public function test_the_automatic_adjustment_comes_before_the_sale_in_the_history(): void
    {
        $this->buy10Packs();
        $this->sell(4)->assertSessionHasNoErrors();

        $sale = Transition::where('type', 'SALE')->firstOrFail();
        $adjustment = Transition::where('type', 'ADJUSTMENT')->firstOrFail();

        // ajuste primeiro (número menor), venda depois: a lista ordena por número
        $this->assertLessThan($sale->id, $adjustment->id);
        $this->assertSame(
            ['PURCHASE', 'ADJUSTMENT', 'SALE'],
            Transition::orderBy('id')->pluck('type')->all()
        );

        // a observação continua apontando para a venda
        $this->assertSame("Abertura automática de embalagem (venda #{$sale->id})", $adjustment->notes);
    }

    public function test_the_numbers_still_add_up_open_a_box_then_sell_4(): void
    {
        $this->buy10Packs();
        $this->sell(4)->assertSessionHasNoErrors();

        $adjustment = Transition::where('type', 'ADJUSTMENT')->firstOrFail();
        $items = $adjustment->items()->orderBy('id')->get();

        // ajuste: -1 caixinha, +12 latas; venda: -4 latas
        $this->assertSame([$this->pack->id, 'OUT', 1], [$items[0]->product_id, $items[0]->direction, $items[0]->quantity]);
        $this->assertSame([$this->can->id, 'IN', 12], [$items[1]->product_id, $items[1]->direction, $items[1]->quantity]);

        $this->assertSame(9, $this->stockOf($this->pack));
        $this->assertSame(8, $this->stockOf($this->can));
    }

    public function test_a_refused_sale_leaves_no_orphan_adjustment(): void
    {
        $this->buy10Packs();

        // 10 caixinhas x 12 = 120 latas no máximo; 121 não dá
        $this->sell(121)->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(0, Transition::where('type', 'ADJUSTMENT')->count());
        $this->assertSame(0, Transition::where('type', 'SALE')->count());
        $this->assertSame(10, $this->stockOf($this->pack));
    }

    public function test_no_adjustment_is_created_when_there_are_enough_loose_cans(): void
    {
        Stock::create(['product_id' => $this->can->id, 'quantity' => 10]);

        $this->sell(4)->assertSessionHasNoErrors();

        $this->assertSame(0, Transition::where('type', 'ADJUSTMENT')->count());
        $this->assertSame(6, $this->stockOf($this->can));
    }

    public function test_when_an_edit_needs_another_box_the_adjustment_still_points_to_the_sale(): void
    {
        $this->buy10Packs();
        $this->sell(4);
        $sale = Transition::where('type', 'SALE')->firstOrFail();

        // 4 -> 30: precisa abrir mais 2 caixinhas (12 avulsas já abertas + 24)
        $this->actingAs($this->user)->put(route('transitions.update', $sale->id), [
            'type' => 'SALE',
            'items' => [['product_id' => $this->can->id, 'quantity' => 30, 'unit_price' => 4]],
        ])->assertSessionHasNoErrors();

        $adjustments = Transition::where('type', 'ADJUSTMENT')->orderBy('id')->get();
        $this->assertCount(2, $adjustments);
        foreach ($adjustments as $adjustment) {
            $this->assertSame("Abertura automática de embalagem (venda #{$sale->id})", $adjustment->notes);
        }

        $this->assertSame(7, $this->stockOf($this->pack));          // 10 - 1 - 2
        $this->assertSame(12 + 24 - 30, $this->stockOf($this->can)); // 6
    }
}
