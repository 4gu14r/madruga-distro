<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\User;
use App\Services\Stock\PackConversion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Abertura automática de caixinhas/packs quando uma venda precisa de unidades avulsas.
 */
class PackConversionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Category $beer;
    protected Category $comboCategory;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = User::factory()->create();

        foreach (['transition', 'product'] as $module) {
            foreach (['list', 'create', 'edit', 'delete'] as $action) {
                $this->user->givePermissionTo(
                    Permission::firstOrCreate(['name' => "{$module}.action.{$action}", 'guard_name' => 'web'])
                );
            }
        }

        $this->beer = Category::create(['name' => 'Cerveja']);
        $this->comboCategory = Category::create(['name' => 'Combo']);
    }

    // ------------------------------------------------------------------ helpers

    protected function product(string $name, int $stock = 0, ?Category $category = null, float $price = 4): Product
    {
        $product = Product::create([
            'name' => $name,
            'sale_price' => $price,
            'category_id' => ($category ?? $this->beer)->id,
        ]);

        Stock::create(['product_id' => $product->id, 'quantity' => $stock]);

        return $product;
    }

    protected function stockOf(Product $product): int
    {
        return (int) Stock::where('product_id', $product->id)->sum('quantity');
    }

    protected function sell(array $lines)
    {
        return $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'unit_price' => $l[2] ?? 4], $lines),
        ]);
    }

    protected function autoAdjustments()
    {
        return Transition::where('type', 'ADJUSTMENT')->where('notes', 'like', 'Abertura automática%')->get();
    }

    /** @return array{0: Product, 1: Product} [pacote, unidade] */
    protected function amstel(int $packs = 20, int $loose = 0): array
    {
        return [
            $this->product('Caixinha Amstel lata 269ml', $packs),
            $this->product('Amstel lata 269ml', $loose),
        ];
    }

    // ------------------------------------------------------------------ cenário principal

    public function test_selling_4_cans_with_no_loose_stock_opens_one_pack_of_12(): void
    {
        [$pack, $can] = $this->amstel(packs: 20, loose: 0);

        $this->sell([[$can, 4]])->assertSessionHasNoErrors();

        $this->assertSame(19, $this->stockOf($pack));
        $this->assertSame(8, $this->stockOf($can)); // 12 abertas - 4 vendidas

        $sale = Transition::where('type', 'SALE')->firstOrFail();
        $this->assertEquals(16.00, $sale->subtotal);
        $this->assertSame(1, $sale->items()->count()); // a venda só tem a venda

        $adjustments = $this->autoAdjustments();
        $this->assertCount(1, $adjustments);
        $this->assertEquals(0, $adjustments[0]->subtotal);
        $this->assertStringContainsString("venda #{$sale->id}", $adjustments[0]->notes);

        $items = $adjustments[0]->items()->orderBy('id')->get();
        $this->assertSame([$pack->id, 'OUT', 1], [$items[0]->product_id, $items[0]->direction, $items[0]->quantity]);
        $this->assertSame([$can->id, 'IN', 12], [$items[1]->product_id, $items[1]->direction, $items[1]->quantity]);
    }

    public function test_no_pack_is_opened_when_there_are_enough_loose_cans(): void
    {
        [$pack, $can] = $this->amstel(packs: 20, loose: 10);

        $this->sell([[$can, 4]])->assertSessionHasNoErrors();

        $this->assertSame(20, $this->stockOf($pack));
        $this->assertSame(6, $this->stockOf($can));
        $this->assertCount(0, $this->autoAdjustments());
    }

    public function test_only_the_missing_packs_are_opened(): void
    {
        [$pack, $can] = $this->amstel(packs: 20, loose: 3);

        // precisa de 20, tem 3 avulsas: faltam 17 -> 2 caixinhas (24)
        $this->sell([[$can, 20]])->assertSessionHasNoErrors();

        $this->assertSame(18, $this->stockOf($pack));
        $this->assertSame(3 + 24 - 20, $this->stockOf($can));
        $this->assertSame(2, $this->autoAdjustments()[0]->items()->orderBy('id')->first()->quantity);
    }

    public function test_sale_is_blocked_when_even_opening_every_pack_is_not_enough(): void
    {
        [$pack, $can] = $this->amstel(packs: 1, loose: 0);

        $this->sell([[$can, 13]])->assertSessionHasErrors('items.0.quantity');

        $this->assertStringContainsString('"stock":12', session('errors')->first('items.0.quantity'));
        $this->assertSame(0, Transition::count());
        $this->assertSame(1, $this->stockOf($pack));
        $this->assertSame(0, $this->stockOf($can));
    }

    public function test_selling_packs_directly_and_cans_competes_for_the_same_packs(): void
    {
        [$pack, $can] = $this->amstel(packs: 1, loose: 0);

        // 1 caixinha vendida fechada + 4 latas que exigiriam abrir outra caixinha: não há
        $this->sell([[$pack, 1, 37], [$can, 4]])->assertSessionHasErrors('items.1.quantity');
        $this->assertSame(0, Transition::count());

        $this->sell([[$pack, 1, 37]])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->stockOf($pack));
    }

    // ------------------------------------------------------------------ quantidades por marca / nomes

    public function test_brand_with_15_cans_per_pack(): void
    {
        $pack = $this->product('Caixinha Original lata 269ml', 5);
        $can = $this->product('Original lata 269ml', 0);

        $this->sell([[$can, 4]])->assertSessionHasNoErrors();

        $this->assertSame(4, $this->stockOf($pack));
        $this->assertSame(11, $this->stockOf($can)); // 15 - 4
    }

    public function test_pack_whose_name_has_no_unit_word_still_pairs_by_brand_and_volume(): void
    {
        // "Caixinha Brahma Chopp 269ml" x "Brahma Chopp lata 269ml"
        $pack = $this->product('Caixinha Brahma Chopp 269ml', 5);
        $can = $this->product('Brahma Chopp lata 269ml', 0);

        $this->sell([[$can, 1]])->assertSessionHasNoErrors();

        $this->assertSame(4, $this->stockOf($pack));
        $this->assertSame(14, $this->stockOf($can));
    }

    public function test_pack_with_6_long_necks(): void
    {
        $pack = $this->product('Pack Heineken 330ml', 3);
        $bottle = $this->product('Heineken Long Neck 330ml', 0);

        $this->sell([[$bottle, 2]])->assertSessionHasNoErrors();

        $this->assertSame(2, $this->stockOf($pack));
        $this->assertSame(4, $this->stockOf($bottle));
    }

    public function test_volume_written_with_a_space_and_quantity_in_parentheses_are_ignored_when_pairing(): void
    {
        $amstel350 = $this->product('Caixinha Amstel 350ml', 5);
        $amstel350Can = $this->product('Amstel lata 350 ml', 0);

        $bud = $this->product('Caixinha Budweiser 269ml (8 latas)', 5);
        $budCan = $this->product('Budweiser lata 269ml', 0);

        $this->sell([[$amstel350Can, 1], [$budCan, 1]])->assertSessionHasNoErrors();

        $this->assertSame(11, $this->stockOf($amstel350Can));
        $this->assertSame(7, $this->stockOf($budCan));
        $this->assertSame(4, $this->stockOf($amstel350));
        $this->assertSame(4, $this->stockOf($bud));
    }

    public function test_same_brand_different_volume_are_not_mixed_up(): void
    {
        $pack269 = $this->product('Caixinha Heineken lata 269ml', 5);
        $can269 = $this->product('Heineken lata 269ml', 0);
        $can350 = $this->product('Heineken lata 350ml', 0);

        $this->sell([[$can269, 1]])->assertSessionHasNoErrors();

        $this->assertSame(7, $this->stockOf($can269));   // 8 por caixinha
        $this->assertSame(0, $this->stockOf($can350));   // não foi tocada
        $this->assertSame(4, $this->stockOf($pack269));
    }

    // ------------------------------------------------------------------ casos em que NÃO converte

    public function test_pack_without_matching_unit_does_not_convert(): void
    {
        $this->product('Pack Coronita', 5);
        $conversion = new PackConversion();

        $this->assertSame([], $conversion->map());
        $this->assertSame(['Pack Coronita'], array_column($conversion->report()['no_unit'], 'pack'));
    }

    public function test_pack_without_quantity_rule_does_not_convert(): void
    {
        $pack = $this->product('Caixinha Skol lata 269ml', 5);
        $can = $this->product('Skol lata 269ml', 0);

        $this->assertSame([], (new PackConversion())->map());
        $this->assertCount(1, (new PackConversion())->report()['no_quantity']);

        $this->sell([[$can, 1]])->assertSessionHasErrors('items.0.quantity');
        $this->assertSame(5, $this->stockOf($pack));
    }

    public function test_ambiguous_units_do_not_convert(): void
    {
        $this->product('Caixinha Amstel lata 269ml', 5);
        $this->product('Amstel lata 269ml', 0);
        $this->product('Amstel 269ml Lata', 0); // mesmo nome base: ambíguo

        $conversion = new PackConversion();
        $this->assertSame([], $conversion->map());
        $this->assertCount(1, $conversion->report()['ambiguous']);
    }

    public function test_products_outside_the_configured_categories_are_ignored(): void
    {
        $tobacco = Category::create(['name' => 'Tabacaria']);
        $juice = Category::create(['name' => 'Suco']);

        $this->product('Caixa de carvão lata 1kg', 5, $tobacco);
        $this->product('Carvão lata 1kg', 0, $tobacco);
        $this->product('Suco Caixinha lata 250ml', 5, $juice);
        $this->product('Suco lata 250ml', 0, $juice);

        $report = (new PackConversion())->report();

        $this->assertSame([], $report['converted']);
        $this->assertSame([], $report['no_unit']);
        $this->assertSame([], $report['no_quantity']);
    }

    public function test_overrides_cover_names_that_do_not_pair_on_their_own(): void
    {
        $pack = $this->product('Caixinha Eisenbah lata 350ml', 5); // typo no cadastro
        $can = $this->product('Eisenbahn lata 350ml', 0);

        $this->assertSame([], (new PackConversion())->map());

        config(['pack_conversions.overrides' => [
            ['pack' => 'Caixinha Eisenbah lata 350ml', 'unit' => 'Eisenbahn lata 350ml', 'units' => 12],
        ]]);

        $this->sell([[$can, 2]])->assertSessionHasNoErrors();

        $this->assertSame(4, $this->stockOf($pack));
        $this->assertSame(10, $this->stockOf($can));
    }

    public function test_adding_a_rule_to_the_config_enables_the_conversion(): void
    {
        $pack = $this->product('Caixinha Skol lata 269ml', 5);
        $can = $this->product('Skol lata 269ml', 0);

        config(['pack_conversions.units_per_pack' => array_merge(
            [['match' => ['skol', '269ml'], 'units' => 15]],
            config('pack_conversions.units_per_pack')
        )]);

        $this->sell([[$can, 1]])->assertSessionHasNoErrors();

        $this->assertSame(14, $this->stockOf($can));
        $this->assertSame(4, $this->stockOf($pack));
    }

    public function test_adjustment_exit_never_opens_packs(): void
    {
        [$pack, $can] = $this->amstel(packs: 5, loose: 0);

        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'ADJUSTMENT',
            'notes' => 'Latas sumiram',
            'items' => [['product_id' => $can->id, 'quantity' => 2, 'direction' => 'OUT']],
        ])->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(5, $this->stockOf($pack));
        $this->assertSame(0, Transition::count());
    }

    // ------------------------------------------------------------------ edição e exclusão

    public function test_editing_a_sale_reuses_cans_already_opened_and_opens_more_only_when_needed(): void
    {
        [$pack, $can] = $this->amstel(packs: 20, loose: 0);

        $this->sell([[$can, 4]]);
        $sale = Transition::where('type', 'SALE')->firstOrFail();
        $this->assertSame(8, $this->stockOf($can));

        // 4 -> 6: a caixinha já aberta cobre (12 avulsas depois de devolver as 4)
        $this->actingAs($this->user)->put(route('transitions.update', $sale->id), [
            'type' => 'SALE',
            'items' => [['product_id' => $can->id, 'quantity' => 6, 'unit_price' => 4]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(6, $this->stockOf($can));
        $this->assertSame(19, $this->stockOf($pack));
        $this->assertCount(1, $this->autoAdjustments());

        // 6 -> 30: 12 avulsas disponíveis; faltam 18 -> abre mais 2 caixinhas
        $this->actingAs($this->user)->put(route('transitions.update', $sale->id), [
            'type' => 'SALE',
            'items' => [['product_id' => $can->id, 'quantity' => 30, 'unit_price' => 4]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(12 + 24 - 30, $this->stockOf($can));
        $this->assertSame(17, $this->stockOf($pack));
        $this->assertCount(2, $this->autoAdjustments());
        $this->assertEquals(120.00, $sale->fresh()->subtotal);
    }

    public function test_editing_a_sale_at_the_exact_reachable_limit_is_allowed(): void
    {
        [$pack, $can] = $this->amstel(packs: 1, loose: 0);

        $this->sell([[$can, 12]])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->stockOf($can));
        $this->assertSame(0, $this->stockOf($pack));

        $sale = Transition::where('type', 'SALE')->firstOrFail();

        $this->actingAs($this->user)->put(route('transitions.update', $sale->id), [
            'type' => 'SALE',
            'items' => [['product_id' => $can->id, 'quantity' => 12, 'unit_price' => 4]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->stockOf($can));
    }

    public function test_deleting_the_sale_returns_the_cans_but_the_opened_pack_stays_open(): void
    {
        [$pack, $can] = $this->amstel(packs: 20, loose: 0);

        $this->sell([[$can, 4]]);
        $sale = Transition::where('type', 'SALE')->firstOrFail();

        $this->actingAs($this->user)->delete(route('transitions.destroy', $sale->id));

        $this->assertSame(12, $this->stockOf($can)); // a caixinha continua aberta
        $this->assertSame(19, $this->stockOf($pack));
        $this->assertCount(1, $this->autoAdjustments());
    }

    // ------------------------------------------------------------------ combos e diagnóstico

    public function test_combo_components_that_are_cans_also_open_packs(): void
    {
        [$pack, $can] = $this->amstel(packs: 5, loose: 0);
        $ice = $this->product('Gelo 2kg', 10, $this->beer);

        $combo = $this->product('Combo Cervejada', 0, $this->comboCategory, 40);
        $combo->components()->create(['component_id' => $can->id, 'quantity' => 6]);
        $combo->components()->create(['component_id' => $ice->id, 'quantity' => 1]);

        $this->sell([[$combo, 1, 40]])->assertSessionHasNoErrors();

        $this->assertSame(4, $this->stockOf($pack));
        $this->assertSame(12 - 6, $this->stockOf($can));
        $this->assertSame(9, $this->stockOf($ice));
        $this->assertEquals(40.00, Transition::where('type', 'SALE')->firstOrFail()->subtotal);
    }

    public function test_packs_check_command_lists_the_pairs(): void
    {
        $this->amstel();
        $this->product('Pack Coronita', 1);

        $this->artisan('packs:check')
            ->expectsOutputToContain('Caixinha Amstel lata 269ml')
            ->expectsOutputToContain('Pack Coronita')
            ->assertExitCode(0);
    }
}
