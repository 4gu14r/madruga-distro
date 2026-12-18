<?php

namespace Tests\\Feature;

use App\\Models\\Category;
use App\\Models\\Product;
use App\\Models\\Stock;
use App\\Models\\Supplier;
use App\\Models\\Transition;
use App\\Models\\TransitionItem;
use App\\Services\\Dashboard\\DashboardService;
use Database\\Seeders\\TransitionSeeder;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class DashboardStockValueTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_value_uses_average_cost_from_active_purchase_items_only(): void
    {
        $category = Category::create(['name' => 'Beverages']);
        $product = Product::factory()->create(['category_id' => $category->id]);
        Stock::create(['product_id' => $product->id, 'quantity' => 10]);
        $supplier = Supplier::factory()->create();

        $firstPurchase = Transition::factory()->create([
            'type' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'subtotal' => '48.00',
        ]);
        $secondPurchase = Transition::factory()->create([
            'type' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'subtotal' => '108.00',
        ]);
        $sale = Transition::factory()->create([
            'type' => 'SALE',
            'supplier_id' => null,
            'subtotal' => '999.00',
        ]);
        $deletedPurchase = Transition::factory()->create([
            'type' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'subtotal' => '999.00',
        ]);

        TransitionItem::withoutEvents(function () use ($firstPurchase, $secondPurchase, $sale, $deletedPurchase, $product): void {
            TransitionItem::factory()->create([
                'transition_id' => $firstPurchase->id,
                'product_id' => $product->id,
                'quantity' => 4,
                'unit_price' => '12.00',
            ]);
            TransitionItem::factory()->create([
                'transition_id' => $secondPurchase->id,
                'product_id' => $product->id,
                'quantity' => 6,
                'unit_price' => '18.00',
            ]);
            TransitionItem::factory()->create([
                'transition_id' => $sale->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => '999.00',
            ]);
            TransitionItem::factory()->create([
                'transition_id' => $deletedPurchase->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => '999.00',
            ]);
        });

        $deletedPurchase->delete();

        $stockValue = app(DashboardService::class)->build()['kpis']['stock_value'];

        // Average purchase cost: (12 + 18) / 2 = R$ 15; 10 units = R$ 150.
        $this->assertEquals(150.00, $stockValue);
    }

    public function test_stock_without_purchase_history_contributes_zero_without_breaking_dashboard(): void
    {
        $category = Category::create(['name' => 'Beverages']);
        $product = Product::factory()->create(['category_id' => $category->id]);
        Stock::create(['product_id' => $product->id, 'quantity' => 7]);

        $widgets = app(DashboardService::class)->build();

        $this->assertSame(0.0, (float) $widgets['kpis']['stock_value']);
    }

    public function test_transition_seeder_creates_a_consistent_purchase_item_for_each_stocked_product(): void
    {
        $category = Category::create(['name' => 'Beverages']);
        $supplier = Supplier::factory()->create();
        $products = Product::factory()->count(3)->create(['category_id' => $category->id]);

        foreach ($products as $product) {
            Stock::create(['product_id' => $product->id, 'quantity' => 12]);
        }

        $this->seed(TransitionSeeder::class);

        $stockedProductIds = Stock::query()
            ->distinct()
            ->orderBy('product_id')
            ->pluck('product_id')
            ->all();

        $purchaseItems = TransitionItem::query()
            ->with('transition')
            ->whereHas('transition', fn ($query) => $query->where('type', 'PURCHASE')->whereNull('deleted_at'))
            ->get();

        $costedProductIds = $purchaseItems
            ->pluck('product_id')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertSame($stockedProductIds, $costedProductIds);
        $this->assertCount(3, $purchaseItems);

        foreach ($purchaseItems as $item) {
            $this->assertEquals(
                round((float) $item->quantity * (float) $item->unit_price, 2),
                round((float) $item->transition->subtotal, 2)
            );
        }

        $this->assertGreaterThan(
            0,
            app(DashboardService::class)->build()['kpis']['stock_value']
        );
    }
}
