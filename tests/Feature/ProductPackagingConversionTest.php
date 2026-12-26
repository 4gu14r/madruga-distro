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

class ProductPackagingConversionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $pack;

    private Product $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        foreach (['list', 'create', 'edit', 'delete'] as $action) {
            $this->user->givePermissionTo(
                Permission::firstOrCreate([
                    'name' => "transition.action.{$action}",
                    'guard_name' => 'web',
                ])
            );
        }

        $category = Category::create(['name' => 'Tabacaria']);

        $this->pack = Product::create([
            'name' => 'Carteira Dunhill',
            'sale_price' => 14.50,
            'category_id' => $category->id,
        ]);

        $this->unit = Product::create([
            'name' => 'Cigarro Dunhill avulso',
            'sale_price' => 1.50,
            'category_id' => $category->id,
            'pack_product_id' => $this->pack->id,
            'units_per_pack' => 20,
        ]);
    }

    private function stockOf(Product $product): int
    {
        return (int) Stock::query()->where('product_id', $product->id)->sum('quantity');
    }

    private function buyPacks(int $quantity): void
    {
        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'PURCHASE',
            'supplier_id' => Supplier::factory()->create()->id,
            'items' => [[
                'product_id' => $this->pack->id,
                'quantity' => $quantity,
                'unit_price' => 10,
            ]],
        ])->assertSessionHasNoErrors();
    }

    private function sellUnits(int $quantity)
    {
        return $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => [[
                'product_id' => $this->unit->id,
                'quantity' => $quantity,
                'unit_price' => 1.50,
            ]],
        ]);
    }

    public function test_products_in_tabacaria_can_open_their_configured_package_without_name_or_category_rules(): void
    {
        $this->buyPacks(2);

        $this->sellUnits(21)->assertSessionHasNoErrors();

        $adjustment = Transition::query()->where('type', 'ADJUSTMENT')->firstOrFail();
        $sale = Transition::query()->where('type', 'SALE')->firstOrFail();
        $items = $adjustment->items()->orderBy('id')->get();

        $this->assertLessThan($sale->id, $adjustment->id);
        $this->assertSame(
            [$this->pack->id, 'OUT', 2],
            [$items[0]->product_id, $items[0]->direction, $items[0]->quantity]
        );
        $this->assertSame(
            [$this->unit->id, 'IN', 40],
            [$items[1]->product_id, $items[1]->direction, $items[1]->quantity]
        );

        $this->assertSame(0, $this->stockOf($this->pack));
        $this->assertSame(19, $this->stockOf($this->unit));
        $this->assertSame('Abertura automática de embalagem (venda #' . $sale->id . ')', $adjustment->notes);
    }

    public function test_editing_a_sale_can_open_an_additional_configured_package(): void
    {
        $this->buyPacks(3);
        $this->sellUnits(21)->assertSessionHasNoErrors();

        $sale = Transition::query()->where('type', 'SALE')->firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $sale->id), [
            'type' => 'SALE',
            'items' => [[
                'product_id' => $this->unit->id,
                'quantity' => 45,
                'unit_price' => 1.50,
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->stockOf($this->pack));
        $this->assertSame(15, $this->stockOf($this->unit));
        $this->assertSame(2, Transition::query()->where('type', 'ADJUSTMENT')->count());
    }

    public function test_a_configured_package_cannot_be_used_to_supply_two_different_products(): void
    {
        $otherUnit = Product::create([
            'name' => 'Outro cigarro avulso',
            'sale_price' => 1,
            'category_id' => $this->unit->category_id,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $this->unit->id,
            'pack_product_id' => $this->pack->id,
            'units_per_pack' => 20,
        ]);

        $this->assertDatabaseMissing('products', [
            'id' => $otherUnit->id,
            'pack_product_id' => $this->pack->id,
        ]);
    }
}
