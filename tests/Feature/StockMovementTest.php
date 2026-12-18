<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\TransitionItem;
use App\Models\User;
use App\Services\Dashboard\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Ajustes com entrada/saída por linha e venda de combos.
 *
 * Os testes exercitam o fluxo completo (request -> controller -> observer -> banco) e
 * conferem estoque, itens gravados e totais financeiros.
 */
class StockMovementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Category $drinks;
    protected Category $comboCategory;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = User::factory()->create();

        foreach (['transition', 'product'] as $module) {
            foreach (['list', 'create', 'edit', 'delete'] as $action) {
                $permission = Permission::firstOrCreate(['name' => "{$module}.action.{$action}", 'guard_name' => 'web']);
                $this->user->givePermissionTo($permission);
            }
        }

        $this->drinks = Category::create(['name' => 'Bebidas']);
        $this->comboCategory = Category::create(['name' => 'Combo']);
    }

    // ------------------------------------------------------------------ helpers

    protected function product(string $name, float $price, ?Category $category = null, int $stock = 0): Product
    {
        $product = Product::create([
            'name' => $name,
            'sale_price' => $price,
            'category_id' => ($category ?? $this->drinks)->id,
        ]);

        if ($stock > 0) {
            Stock::create(['product_id' => $product->id, 'quantity' => $stock]);
        }

        return $product;
    }

    protected function combo(string $name, float $price, array $components): Product
    {
        $combo = $this->product($name, $price, $this->comboCategory);

        foreach ($components as [$product, $quantity]) {
            $combo->components()->create(['component_id' => $product->id, 'quantity' => $quantity]);
        }

        return $combo;
    }

    protected function stockOf(Product $product): int
    {
        return (int) Stock::where('product_id', $product->id)->sum('quantity');
    }

    protected function adjust(array $items, ?string $notes = 'Contagem de estoque'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'ADJUSTMENT',
            'notes' => $notes,
            'items' => $items,
        ]);
    }

    protected function sell(array $items): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'subtotal' => 0,
            'items' => $items,
        ]);
    }

    protected function line(Product $product, int $quantity, string $direction = 'IN', $price = 0): array
    {
        return [
            'product_id' => $product->id,
            'quantity' => $quantity,
            'direction' => $direction,
            'unit_price' => $price,
        ];
    }

    /** Combo Smirnoff: 1 Smirnoff (45) + 1 Baly (15) + 1 Gelo (5), vendido por 55. */
    protected function smirnoffScenario(int $stock = 10): array
    {
        $smirnoff = $this->product('Smirnoff 1L', 45, null, $stock);
        $baly = $this->product('Baly 2L', 15, null, $stock);
        $gelo = $this->product('Gelo 2kg', 5, null, $stock);
        $combo = $this->combo('Combo Smirnoff', 55, [[$smirnoff, 1], [$baly, 1], [$gelo, 1]]);

        return [$combo, $smirnoff, $baly, $gelo];
    }

    // ------------------------------------------------------------------ AJUSTES

    public function test_adjustment_entry_increases_stock(): void
    {
        $amstel = $this->product('Amstel Caixinha', 37, null, 2);

        $this->adjust([$this->line($amstel, 8, 'IN')])->assertSessionHasNoErrors();

        $this->assertSame(10, $this->stockOf($amstel));
    }

    public function test_adjustment_exit_decreases_stock(): void
    {
        $amstel = $this->product('Amstel Caixinha', 37, null, 10);

        $this->adjust([$this->line($amstel, 1, 'OUT')])->assertSessionHasNoErrors();

        $this->assertSame(9, $this->stockOf($amstel));
    }

    public function test_entry_and_exit_of_same_product_in_one_movement_are_both_preserved(): void
    {
        $amstel = $this->product('Amstel Caixinha', 37, null, 3);

        $this->adjust([
            $this->line($amstel, 8, 'IN'),
            $this->line($amstel, 1, 'OUT'),
        ])->assertSessionHasNoErrors();

        $transition = Transition::firstOrFail();
        $items = $transition->items()->orderBy('id')->get();

        $this->assertCount(2, $items);
        $this->assertSame(['IN', 8], [$items[0]->direction, $items[0]->quantity]);
        $this->assertSame(['OUT', 1], [$items[1]->direction, $items[1]->quantity]);
        $this->assertSame('Contagem de estoque', $transition->notes);
        $this->assertSame(3 + 8 - 1, $this->stockOf($amstel));
        $this->assertEquals(0, $transition->subtotal);
    }

    public function test_entry_and_exit_in_same_movement_work_even_when_stock_starts_at_zero(): void
    {
        $amstel = $this->product('Amstel Caixinha', 37);

        $this->adjust([
            $this->line($amstel, 1, 'OUT'),
            $this->line($amstel, 8, 'IN'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(7, $this->stockOf($amstel));
    }

    public function test_entry_and_exit_of_different_products(): void
    {
        $a = $this->product('Produto A', 10, null, 5);
        $b = $this->product('Produto B', 10, null, 5);

        $this->adjust([
            $this->line($a, 4, 'IN'),
            $this->line($b, 2, 'OUT'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(9, $this->stockOf($a));
        $this->assertSame(3, $this->stockOf($b));
    }

    public function test_edit_adjustment_with_different_directions_recalculates_stock(): void
    {
        $a = $this->product('Produto A', 10, null, 20);
        $b = $this->product('Produto B', 10, null, 20);

        $this->adjust([$this->line($a, 8, 'IN'), $this->line($b, 1, 'OUT')]);
        $this->assertSame(28, $this->stockOf($a));
        $this->assertSame(19, $this->stockOf($b));

        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'ADJUSTMENT',
            'notes' => 'Corrigido',
            'items' => [
                $this->line($a, 3, 'OUT'),
                $this->line($b, 5, 'IN'),
                $this->line($a, 2, 'IN'),
            ],
        ])->assertSessionHasNoErrors();

        // base 20: A -3 +2 = 19 ; B +5 = 25
        $this->assertSame(19, $this->stockOf($a));
        $this->assertSame(25, $this->stockOf($b));
        $this->assertSame(3, $transition->fresh()->items()->count());
        $this->assertSame('Corrigido', $transition->fresh()->notes);
    }

    public function test_delete_adjustment_with_different_directions_restores_stock(): void
    {
        $a = $this->product('Produto A', 10, null, 20);
        $b = $this->product('Produto B', 10, null, 20);

        $this->adjust([$this->line($a, 8, 'IN'), $this->line($b, 1, 'OUT'), $this->line($a, 2, 'OUT')]);
        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->delete(route('transitions.destroy', $transition->id));

        $this->assertSame(20, $this->stockOf($a));
        $this->assertSame(20, $this->stockOf($b));
        $this->assertSoftDeleted('transitions', ['id' => $transition->id]);
    }

    public function test_bulk_delete_restores_stock(): void
    {
        $a = $this->product('Produto A', 10, null, 20);

        $this->adjust([$this->line($a, 8, 'IN')]);
        $this->adjust([$this->line($a, 3, 'OUT')]);
        $this->assertSame(25, $this->stockOf($a));

        $this->actingAs($this->user)->delete(route('transitions.bulk-destroy'), [
            'ids' => Transition::pluck('id')->all(),
        ]);

        $this->assertSame(20, $this->stockOf($a));
    }

    public function test_adjustment_requires_notes_and_direction_per_line(): void
    {
        $a = $this->product('Produto A', 10, null, 5);

        $this->adjust([$this->line($a, 1, 'IN')], notes: '')->assertSessionHasErrors('notes');
        $this->adjust([$this->line($a, 1, 'IN')], notes: null)->assertSessionHasErrors('notes');

        $noDirection = $this->line($a, 1);
        unset($noDirection['direction']);
        $this->adjust([$noDirection])->assertSessionHasErrors('items.0.direction');

        $this->adjust([$this->line($a, 1, 'SIDEWAYS')])->assertSessionHasErrors('items.0.direction');

        $this->assertSame(0, Transition::count());
        $this->assertSame(5, $this->stockOf($a));
    }

    public function test_adjustment_exit_cannot_exceed_stock_but_entries_are_never_blocked(): void
    {
        $a = $this->product('Produto A', 10, null, 2);

        $this->adjust([$this->line($a, 5, 'OUT')])->assertSessionHasErrors('items.0.quantity');
        $this->assertSame(2, $this->stockOf($a));

        $this->adjust([$this->line($a, 500, 'IN')])->assertSessionHasNoErrors();
        $this->assertSame(502, $this->stockOf($a));
    }

    public function test_editing_an_adjustment_does_not_count_its_own_previous_exit_against_stock(): void
    {
        $a = $this->product('Produto A', 10, null, 10);

        $this->adjust([$this->line($a, 10, 'OUT')])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->stockOf($a));

        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'ADJUSTMENT',
            'notes' => 'Mesma saída, motivo corrigido',
            'items' => [$this->line($a, 10, 'OUT')],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->stockOf($a));
    }

    public function test_changing_type_on_edit_reverses_the_old_effect_with_the_old_type(): void
    {
        $a = $this->product('Produto A', 10, null, 10);

        $this->sell([$this->line($a, 4, 'IN', 10)])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->stockOf($a));

        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'ADJUSTMENT',
            'notes' => 'Era um ajuste, não uma venda',
            'items' => [$this->line($a, 4, 'IN')],
        ])->assertSessionHasNoErrors();

        // venda estornada (+4) e ajuste de entrada aplicado (+4)
        $this->assertSame(14, $this->stockOf($a));
    }

    public function test_existing_purchase_and_sale_behaviour_is_unchanged(): void
    {
        $a = $this->product('Produto A', 10, null, 10);
        $supplier = \App\Models\Supplier::factory()->create();

        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'subtotal' => 0,
            'items' => [$this->line($a, 5, 'IN', 4)],
        ])->assertSessionHasNoErrors();

        $this->assertSame(15, $this->stockOf($a));
        $this->assertEquals(20.00, Transition::first()->subtotal);

        $this->sell([$this->line($a, 3, 'IN', 10)])->assertSessionHasNoErrors();
        $this->assertSame(12, $this->stockOf($a));
    }

    public function test_item_created_without_the_new_columns_still_moves_stock(): void
    {
        $a = $this->product('Produto A', 10, null, 10);
        $transition = Transition::create(['type' => 'SALE', 'subtotal' => 0]);

        // Caminho que não passa pela tela (seeder, tinker, código futuro): sem direction/affects_stock.
        TransitionItem::create([
            'transition_id' => $transition->id,
            'product_id' => $a->id,
            'quantity' => 3,
            'unit_price' => 10,
        ]);

        $this->assertSame(7, $this->stockOf($a));
    }

    // ------------------------------------------------------------------ COMBOS: cadastro

    public function test_category_named_combo_is_recognised_ignoring_case_and_accents(): void
    {
        $this->assertTrue(Product::isComboCategoryName('Combo'));
        $this->assertTrue(Product::isComboCategoryName('  COMBOS '));
        $this->assertFalse(Product::isComboCategoryName('Tabacaria'));
        $this->assertFalse(Product::isComboCategoryName(null));
    }

    public function test_registering_a_combo_requires_components_and_stores_the_composition(): void
    {
        $baly = $this->product('Baly 2L', 15);
        $gelo = $this->product('Gelo 2kg', 5);

        $base = ['name' => 'Combo Orloff', 'sale_price' => 55, 'category_id' => $this->comboCategory->id];

        $this->actingAs($this->user)->post(route('products.store'), $base)
            ->assertSessionHasErrors('components');

        $this->actingAs($this->user)->post(route('products.store'), $base + ['components' => [
            ['product_id' => $baly->id, 'quantity' => 1],
            ['product_id' => $gelo->id, 'quantity' => 2],
        ]])->assertSessionHasNoErrors();

        $combo = Product::where('name', 'Combo Orloff')->firstOrFail();
        $this->assertTrue($combo->isCombo());
        $this->assertEquals(55, $combo->sale_price);
        $this->assertSame(
            [[$baly->id, 1], [$gelo->id, 2]],
            $combo->components()->orderBy('id')->get()->map(fn ($c) => [$c->component_id, $c->quantity])->all()
        );
    }

    public function test_a_combo_cannot_contain_another_combo_or_duplicate_components(): void
    {
        $baly = $this->product('Baly 2L', 15);
        $other = $this->combo('Outro combo', 40, [[$baly, 1]]);

        $base = ['name' => 'Combo X', 'sale_price' => 55, 'category_id' => $this->comboCategory->id];

        $this->actingAs($this->user)->post(route('products.store'), $base + ['components' => [
            ['product_id' => $other->id, 'quantity' => 1],
        ]])->assertSessionHasErrors('components.0.product_id');

        $this->actingAs($this->user)->post(route('products.store'), $base + ['components' => [
            ['product_id' => $baly->id, 'quantity' => 1],
            ['product_id' => $baly->id, 'quantity' => 2],
        ]])->assertSessionHasErrors();
    }

    public function test_moving_a_product_out_of_the_combo_category_removes_its_composition(): void
    {
        $baly = $this->product('Baly 2L', 15);
        $combo = $this->combo('Combo Y', 30, [[$baly, 1]]);

        $this->actingAs($this->user)->put(route('products.update', $combo->id), [
            'name' => 'Combo Y',
            'sale_price' => 30,
            'category_id' => $this->drinks->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $combo->components()->count());
        $this->assertFalse($combo->fresh()->isCombo());
    }

    public function test_non_combo_products_ignore_components_sent_by_mistake(): void
    {
        $baly = $this->product('Baly 2L', 15);

        $this->actingAs($this->user)->post(route('products.store'), [
            'name' => 'Produto comum',
            'sale_price' => 10,
            'category_id' => $this->drinks->id,
            'components' => [['product_id' => $baly->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, \App\Models\ProductComponent::count());
    }

    // ------------------------------------------------------------------ COMBOS: venda

    public function test_selling_one_combo_loads_components_charges_combo_price_and_decrements_each_component_once(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();

        // O preço enviado pela tela (9999) é ignorado: vale o preço cadastrado do combo.
        $this->sell([$this->line($combo, 1, 'IN', 9999)])->assertSessionHasNoErrors();

        $transition = Transition::firstOrFail();
        $this->assertEquals(55.00, $transition->subtotal); // e não 45 + 15 + 5 = 65

        $items = $transition->items()->orderBy('id')->get();
        $this->assertCount(4, $items);

        $comboLine = $items[0];
        $this->assertSame($combo->id, $comboLine->product_id);
        $this->assertEquals(55.00, $comboLine->unit_price);
        $this->assertFalse($comboLine->affects_stock);
        $this->assertNull($comboLine->parent_item_id);

        foreach ([1 => $smirnoff, 2 => $baly, 3 => $gelo] as $i => $component) {
            $this->assertSame($component->id, $items[$i]->product_id);
            $this->assertSame(1, $items[$i]->quantity);
            $this->assertEquals(0, $items[$i]->unit_price);
            $this->assertSame($comboLine->id, $items[$i]->parent_item_id);
            $this->assertTrue($items[$i]->affects_stock);
            $this->assertSame(9, $this->stockOf($component));
        }

        // o combo em si não tem estoque próprio e não foi movimentado
        $this->assertSame(0, Stock::where('product_id', $combo->id)->count());
    }

    public function test_selling_several_combos_multiplies_component_consumption_and_price(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();

        $this->sell([$this->line($combo, 3)])->assertSessionHasNoErrors();

        $this->assertEquals(165.00, Transition::firstOrFail()->subtotal);
        $this->assertSame(7, $this->stockOf($smirnoff));
        $this->assertSame(7, $this->stockOf($baly));
        $this->assertSame(7, $this->stockOf($gelo));
    }

    public function test_component_quantities_from_the_composition_are_respected(): void
    {
        // Combo Gold Label: 1 whisky + 5 Red Bull + 1 gelo
        $gold = $this->product('Gold Label', 260, null, 4);
        $redBull = $this->product('Red Bull', 11, null, 30);
        $gelo = $this->product('Gelo 2kg', 5, null, 10);
        $combo = $this->combo('Combo Gold Label', 320, [[$gold, 1], [$redBull, 5], [$gelo, 1]]);

        $this->sell([$this->line($combo, 2)])->assertSessionHasNoErrors();

        $this->assertEquals(640.00, Transition::firstOrFail()->subtotal);
        $this->assertSame(2, $this->stockOf($gold));
        $this->assertSame(20, $this->stockOf($redBull)); // 2 combos x 5
        $this->assertSame(8, $this->stockOf($gelo));
    }

    public function test_combo_mixed_with_regular_lines_sums_only_priced_lines(): void
    {
        [$combo, , , $gelo] = $this->smirnoffScenario();
        $amstel = $this->product('Amstel lata', 4, null, 50);

        $this->sell([
            $this->line($combo, 1),
            $this->line($amstel, 6, 'IN', 4),
        ])->assertSessionHasNoErrors();

        $this->assertEquals(55 + 24, Transition::firstOrFail()->subtotal);
        $this->assertSame(44, $this->stockOf($amstel));
        $this->assertSame(9, $this->stockOf($gelo));
    }

    public function test_editing_a_combo_sale_regenerates_components_without_duplicating_stock(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();

        $this->sell([$this->line($combo, 1)]);
        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'SALE',
            'items' => [$this->line($combo, 2)],
        ])->assertSessionHasNoErrors();

        $transition->refresh();
        $this->assertEquals(110.00, $transition->subtotal);
        $this->assertSame(4, $transition->items()->count()); // 1 combo + 3 componentes, sem duplicar
        $this->assertSame(8, $this->stockOf($smirnoff));
        $this->assertSame(8, $this->stockOf($baly));
        $this->assertSame(8, $this->stockOf($gelo));

        // edição que remove o combo devolve tudo
        $amstel = $this->product('Amstel lata', 4, null, 5);
        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'SALE',
            'items' => [$this->line($amstel, 1, 'IN', 4)],
        ])->assertSessionHasNoErrors();

        $this->assertSame(10, $this->stockOf($smirnoff));
        $this->assertSame(10, $this->stockOf($baly));
        $this->assertSame(10, $this->stockOf($gelo));
        $this->assertEquals(4.00, $transition->fresh()->subtotal);
    }

    public function test_editing_a_combo_sale_at_the_exact_stock_limit_is_allowed(): void
    {
        [$combo, $smirnoff] = $this->smirnoffScenario(stock: 2);

        $this->sell([$this->line($combo, 2)])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->stockOf($smirnoff));

        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'SALE',
            'items' => [$this->line($combo, 2)],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->stockOf($smirnoff));
    }

    public function test_deleting_a_combo_sale_restores_every_component(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();

        $this->sell([$this->line($combo, 3)]);
        $transition = Transition::firstOrFail();

        $this->actingAs($this->user)->delete(route('transitions.destroy', $transition->id));

        foreach ([$smirnoff, $baly, $gelo] as $component) {
            $this->assertSame(10, $this->stockOf($component));
        }
        $this->assertSame(0, TransitionItem::count()); // itens (soft deleted) não aparecem
        $this->assertSame(4, TransitionItem::withTrashed()->count());
    }

    public function test_combo_sale_is_blocked_when_a_component_lacks_stock_and_nothing_is_saved(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();
        Stock::where('product_id', $baly->id)->update(['quantity' => 1]);

        $response = $this->sell([$this->line($combo, 2)]);

        $response->assertSessionHasErrors('items.0.quantity');
        $this->assertStringContainsString('insufficient.component', session('errors')->first('items.0.quantity'));
        $this->assertStringContainsString('Baly 2L', session('errors')->first('items.0.quantity'));

        $this->assertSame(0, Transition::count());
        $this->assertSame(10, $this->stockOf($smirnoff));
        $this->assertSame(1, $this->stockOf($baly));
    }

    public function test_stock_check_sums_a_loose_product_with_the_same_product_inside_a_combo(): void
    {
        [$combo, , , $gelo] = $this->smirnoffScenario(stock: 2);

        // combo consome 1 gelo + 2 gelos soltos = 3 > 2
        $this->sell([
            $this->line($combo, 1),
            $this->line($gelo, 2, 'IN', 5),
        ])->assertSessionHasErrors();

        $this->assertSame(0, Transition::count());
        $this->assertSame(2, $this->stockOf($gelo));
    }

    public function test_combo_can_only_be_used_in_sales(): void
    {
        [$combo] = $this->smirnoffScenario();
        $supplier = \App\Models\Supplier::factory()->create();

        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'items' => [$this->line($combo, 1, 'IN', 10)],
        ])->assertSessionHasErrors('items.0.product_id');

        $this->adjust([$this->line($combo, 1, 'IN')])->assertSessionHasErrors('items.0.product_id');

        $this->assertSame(0, Transition::count());
    }

    public function test_combo_without_a_valid_composition_cannot_be_sold(): void
    {
        $empty = $this->product('Combo vazio', 30, $this->comboCategory);

        $this->sell([$this->line($empty, 1)])->assertSessionHasErrors('items.0.product_id');
        $this->assertSame(0, Transition::count());
    }

    public function test_history_identifies_the_combo_and_the_consumed_components(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();

        $this->sell([$this->line($combo, 1)]);

        $comboLine = TransitionItem::where('product_id', $combo->id)->firstOrFail();
        $children = $comboLine->components()->with('product')->orderBy('id')->get();

        $this->assertSame(['Smirnoff 1L', 'Baly 2L', 'Gelo 2kg'], $children->pluck('product.name')->all());
        $this->assertSame($comboLine->id, $children->first()->parent->id);

        // mesmo se a composição do cadastro mudar depois, a venda gravada não muda
        $combo->components()->delete();
        $this->assertSame(3, $comboLine->fresh()->components()->count());
    }

    public function test_financial_totals_and_stock_balance_after_mixed_operations(): void
    {
        [$combo, $smirnoff, $baly, $gelo] = $this->smirnoffScenario();

        $this->sell([$this->line($combo, 2)]);                              // -2 cada, R$ 110
        $this->adjust([$this->line($gelo, 5, 'IN'), $this->line($gelo, 1, 'OUT')]); // +4 gelo
        $this->sell([$this->line($combo, 1)]);                              // -1 cada, R$ 55

        $this->assertSame(7, $this->stockOf($smirnoff));
        $this->assertSame(7, $this->stockOf($baly));
        $this->assertSame(11, $this->stockOf($gelo));
        $this->assertEquals(165.00, Transition::where('type', 'SALE')->sum('subtotal'));
        $this->assertEquals(0, Transition::where('type', 'ADJUSTMENT')->sum('subtotal'));
    }

    public function test_dashboard_ranking_counts_the_combo_and_not_its_components(): void
    {
        [$combo] = $this->smirnoffScenario();
        $this->sell([$this->line($combo, 2)]);

        $method = new ReflectionMethod(DashboardService::class, 'sellingProducts');
        $rows = $method->invoke(app(DashboardService::class), 10, 'desc');

        $this->assertCount(1, $rows);
        $this->assertSame('Combo Smirnoff', $rows[0]['name']);
        $this->assertSame(2, $rows[0]['quantity_sold']);
        $this->assertEquals(110.00, $rows[0]['revenue']);
    }

    public function test_transition_subtotal_uses_integer_cents_without_binary_float_drift(): void
    {
        $first = $this->product('Produto dez centavos', 0.10, null, 3);
        $second = $this->product('Produto vinte centavos', 0.20, null, 1);

        $this->sell([
            $this->line($first, 3, 'IN', '0.10'),
            $this->line($second, 1, 'IN', '0.20'),
        ])->assertSessionHasNoErrors();

        $transition = Transition::firstOrFail();

        $this->assertSame('0.50', $transition->subtotal);
        $this->assertSame(['0.10', '0.20'], $transition->items()->orderBy('id')->pluck('unit_price')->all());
    }


    public function test_new_transition_form_hides_transfer_and_return_options(): void
    {
        $this->actingAs($this->user)
            ->get(route('transitions.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Transitions/Form')
                ->where('enums.type', fn ($types) => collect($types)->pluck('value')->all() === [
                    'PURCHASE',
                    'SALE',
                    'ADJUSTMENT',
                ]));
    }

    public function test_historical_transfer_type_remains_available_when_editing_its_record(): void
    {
        $transition = Transition::query()->create([
            'type' => 'TRANSFER',
            'subtotal' => '0.00',
        ]);

        $this->actingAs($this->user)
            ->get(route('transitions.edit', $transition->id))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Transitions/Form')
                ->where('item.type', 'TRANSFER')
                ->where('enums.type', fn ($types) => in_array(
                    'TRANSFER',
                    collect($types)->pluck('value')->all(),
                    true
                )));
    }

    public function test_new_transfer_and_return_records_are_rejected(): void
    {
        $product = $this->product('Produto sem movimentação especial', 10, null, 5);

        foreach (['TRANSFER', 'RETURN'] as $type) {
            $this->actingAs($this->user)
                ->post(route('transitions.store'), [
                    'type' => $type,
                    'subtotal' => '0.00',
                    'items' => [$this->line($product, 1, 'IN', '10.00')],
                ])
                ->assertSessionHasErrors('type');
        }

        $this->assertSame(0, Transition::query()->count());
        $this->assertSame(5, $this->stockOf($product));
    }



}
