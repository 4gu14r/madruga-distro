<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Transition;
use App\Models\TransitionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TransitionAggregateAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Category $drinks;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = $this->createUserWithPermissions([
            'transition.action.list',
            'transition.action.create',
            'transition.action.edit',
            'transition.action.delete',
        ]);
        $this->drinks = Category::create(['name' => 'Bebidas']);
    }

    public function test_purchase_and_sale_are_logged_as_one_parent_event_with_the_real_display_direction(): void
    {
        $supplier = Supplier::factory()->create();
        $purchaseProduct = $this->product('Cerveja Original 269ml');
        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $purchaseProduct->id, 'quantity' => 3, 'unit_price' => 4.50]],
        ])->assertSessionHasNoErrors();

        $purchase = Transition::query()->where('type', 'PURCHASE')->firstOrFail();
        $purchaseSnapshot = $this->activityFor($purchase, 'created')->properties->get('movement');
        $this->assertSame('PURCHASE', $purchaseSnapshot['type']);
        $this->assertSame('Cerveja Original 269ml', $purchaseSnapshot['items'][0]['product_name']);
        $this->assertSame('IN', $purchaseSnapshot['items'][0]['direction']);
        $this->assertTrue($purchaseSnapshot['items'][0]['affects_stock']);

        $saleProduct = $this->product('Refrigerante 2L', 10);
        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => [['product_id' => $saleProduct->id, 'quantity' => 2, 'unit_price' => 8]],
        ])->assertSessionHasNoErrors();

        $sale = Transition::query()->where('type', 'SALE')->firstOrFail();
        $saleItem = $sale->items()->firstOrFail();
        $saleSnapshot = $this->activityFor($sale, 'created')->properties->get('movement');
        $this->assertSame('IN', $saleItem->direction);
        $this->assertSame('OUT', $saleSnapshot['items'][0]['direction']);
        $this->assertSame('Refrigerante 2L', $saleSnapshot['items'][0]['product_name']);
        $this->assertSame(0, Activity::query()->where('subject_type', TransitionItem::class)->count());
        $this->assertSame(1, Activity::query()->where('subject_type', Transition::class)->where('subject_id', $purchase->id)->count());
    }

    public function test_adjustment_snapshot_preserves_each_items_individual_entry_and_exit(): void
    {
        $entryProduct = $this->product('Produto de entrada');
        $exitProduct = $this->product('Produto de saída', 10);
        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'ADJUSTMENT',
            'notes' => 'Conferência do estoque',
            'items' => [
                ['product_id' => $entryProduct->id, 'quantity' => 5, 'direction' => 'IN', 'unit_price' => 0],
                ['product_id' => $exitProduct->id, 'quantity' => 2, 'direction' => 'OUT', 'unit_price' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $transition = Transition::query()->where('type', 'ADJUSTMENT')->firstOrFail();
        $snapshot = $this->activityFor($transition, 'created')->properties->get('movement');
        $this->assertSame(['IN', 'OUT'], array_column($snapshot['items'], 'direction'));
        $this->assertSame(['Produto de entrada', 'Produto de saída'], array_column($snapshot['items'], 'product_name'));
        $this->assertSame('Conferência do estoque', $snapshot['notes']);
    }

    public function test_update_and_delete_are_single_aggregate_events_with_historical_snapshots(): void
    {
        $oldProduct = $this->product('Produto antigo', 10);
        $newProduct = $this->product('Produto novo', 10);
        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => [['product_id' => $oldProduct->id, 'quantity' => 1, 'unit_price' => 5]],
        ])->assertSessionHasNoErrors();

        $transition = Transition::query()->where('type', 'SALE')->firstOrFail();
        $this->actingAs($this->user)->put(route('transitions.update', $transition->id), [
            'type' => 'ADJUSTMENT',
            'notes' => 'Correção de inventário',
            'items' => [['product_id' => $newProduct->id, 'quantity' => 3, 'direction' => 'IN', 'unit_price' => 0]],
        ])->assertSessionHasNoErrors();

        $updateActivity = $this->activityFor($transition, 'updated');
        $before = $updateActivity->properties->get('movement_before');
        $after = $updateActivity->properties->get('movement_after');
        $this->assertSame('SALE', $before['type']);
        $this->assertSame('Produto antigo', $before['items'][0]['product_name']);
        $this->assertSame('ADJUSTMENT', $after['type']);
        $this->assertSame('Produto novo', $after['items'][0]['product_name']);
        $this->assertSame(2, Activity::query()->where('subject_type', Transition::class)->where('subject_id', $transition->id)->count());

        $newProduct->update(['name' => 'Produto renomeado']);
        $this->assertSame('Produto novo', $after['items'][0]['product_name']);

        $this->actingAs($this->user)->delete(route('transitions.destroy', $transition->id))->assertSessionHasNoErrors();
        $deletedSnapshot = $this->activityFor($transition, 'deleted')->properties->get('movement');
        $this->assertSame('ADJUSTMENT', $deletedSnapshot['type']);
        $this->assertSame('Produto renomeado', $deletedSnapshot['items'][0]['product_name']);
        $this->assertSoftDeleted('transitions', ['id' => $transition->id]);
        $this->assertSame(0, Activity::query()->where('subject_type', TransitionItem::class)->count());
    }

    public function test_return_and_transfer_keep_existing_stock_semantics_without_a_direction_label(): void
    {
        $this->actingAs($this->user);

        $return = Transition::create(['type' => 'RETURN', 'subtotal' => 0]);
        $returnProduct = $this->product('Produto devolvido');
        $return->items()->create(['product_id' => $returnProduct->id, 'quantity' => 1, 'unit_price' => 0]);
        app(\App\Services\Audit\TransitionAuditLogger::class)->recordCreated($return);

        $transfer = Transition::create(['type' => 'TRANSFER', 'subtotal' => 0]);
        $transferProduct = $this->product('Produto transferido');
        $transfer->items()->create(['product_id' => $transferProduct->id, 'quantity' => 1, 'unit_price' => 0]);
        app(\App\Services\Audit\TransitionAuditLogger::class)->recordCreated($transfer);

        $returnSnapshot = $this->activityFor($return, 'created')->properties->get('movement');
        $transferSnapshot = $this->activityFor($transfer, 'created')->properties->get('movement');
        $this->assertNull($returnSnapshot['items'][0]['direction']);
        $this->assertTrue($returnSnapshot['items'][0]['affects_stock']);
        $this->assertNull($transferSnapshot['items'][0]['direction']);
        $this->assertFalse($transferSnapshot['items'][0]['affects_stock']);
    }

    public function test_combo_components_are_grouped_and_automatic_pack_opening_has_its_own_event(): void
    {
        $comboCategory = Category::create(['name' => 'Combo']);
        $smirnoff = $this->product('Smirnoff 1L', 10);
        $baly = $this->product('Baly 2L', 10);
        $combo = Product::create(['name' => 'Combo Smirnoff', 'sale_price' => 55, 'category_id' => $comboCategory->id]);
        $combo->components()->create(['component_id' => $smirnoff->id, 'quantity' => 1]);
        $combo->components()->create(['component_id' => $baly->id, 'quantity' => 2]);

        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => [['product_id' => $combo->id, 'quantity' => 1, 'unit_price' => 55]],
        ])->assertSessionHasNoErrors();

        $sale = Transition::query()->where('type', 'SALE')->firstOrFail();
        $comboSnapshot = $this->activityFor($sale, 'created')->properties->get('movement');
        $comboRow = $comboSnapshot['items'][0];
        $this->assertSame('Combo Smirnoff', $comboRow['product_name']);
        $this->assertFalse($comboRow['affects_stock']);
        $this->assertCount(2, $comboRow['components']);
        $this->assertSame(['Smirnoff 1L', 'Baly 2L'], array_column($comboRow['components'], 'product_name'));
        $this->assertSame(['OUT', 'OUT'], array_column($comboRow['components'], 'direction'));

        $beerCategory = Category::create(['name' => 'Cerveja']);
        config(['pack_conversions' => [
            'categories' => ['Cerveja'],
            'pack_words' => ['caixinha'],
            'unit_words' => ['lata'],
            'units_per_pack' => [['match' => ['amstel', '269ml'], 'units' => 6]],
            'overrides' => [],
        ]]);
        $beerPack = $this->product('Caixinha Amstel 269ml', 1, $beerCategory);
        $beerUnit = $this->product('Amstel lata 269ml', 0, $beerCategory);

        $this->actingAs($this->user)->post(route('transitions.store'), [
            'type' => 'SALE',
            'items' => [['product_id' => $beerUnit->id, 'quantity' => 1, 'unit_price' => 5]],
        ])->assertSessionHasNoErrors();

        $opening = Transition::query()->where('type', 'ADJUSTMENT')->where('notes', 'like', '%venda #%')->firstOrFail();
        $openingSnapshot = $this->activityFor($opening, 'created')->properties->get('movement');
        $this->assertStringContainsString('venda #', $openingSnapshot['notes']);
        $this->assertSame(['OUT', 'IN'], array_column($openingSnapshot['items'], 'direction'));
        $this->assertSame(['Caixinha Amstel 269ml', 'Amstel lata 269ml'], array_column($openingSnapshot['items'], 'product_name'));
        $this->assertSame(0, Stock::query()->where('product_id', $beerPack->id)->value('quantity'));
        $this->assertSame(5, Stock::query()->where('product_id', $beerUnit->id)->value('quantity'));
    }

    private function product(string $name, int $stock = 0, ?Category $category = null): Product
    {
        $product = Product::create([
            'name' => $name,
            'sale_price' => 10,
            'category_id' => ($category ?? $this->drinks)->id,
        ]);
        if ($stock > 0) {
            Stock::create(['product_id' => $product->id, 'quantity' => $stock]);
        }
        return $product;
    }

    private function activityFor(Transition $transition, string $description): Activity
    {
        return Activity::query()
            ->where('subject_type', Transition::class)
            ->where('subject_id', $transition->id)
            ->where('description', $description)
            ->latest('id')
            ->firstOrFail();
    }
}
