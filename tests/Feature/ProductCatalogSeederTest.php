<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_catalog_without_inventing_missing_prices_or_stock(): void
    {
        $this->seed(ProductCatalogSeeder::class);

        $this->assertDatabaseCount('categories', 19);
        $this->assertDatabaseCount('products', 203);
        $this->assertDatabaseCount('stocks', 0);

        $goldLabel = Product::query()
            ->where('name', 'Gold Label')
            ->whereHas('category', fn ($query) => $query->where('name', 'Whisky'))
            ->firstOrFail();

        $this->assertSame('207.00', $goldLabel->purchase_price);
        $this->assertSame('260.00', $goldLabel->sale_price);

        $aguaDeCoco = Product::query()
            ->where('name', 'Agua DuCoco 1l')
            ->firstOrFail();

        $this->assertNull($aguaDeCoco->purchase_price);

        foreach ([
            'Carteira de Cigarro Chesterfield',
            'Carteira de Cigarro Kent',
            'Cigarro picado Kent',
            'Pack Skol Beats',
            'Spaten lata 350ml',
        ] as $excludedProduct) {
            $this->assertDatabaseMissing('products', ['name' => $excludedProduct]);
        }

        $this->assertDatabaseCount('product_components', 51);
    }

    public function test_it_seeds_combo_components_using_only_catalogued_products(): void
    {
        $this->seed(ProductCatalogSeeder::class);

        $combo = Product::query()
            ->where('name', 'Combo Gold Label (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)')
            ->firstOrFail();

        $redBull = Product::query()
            ->where('name', 'Red Bull')
            ->whereHas('category', fn ($query) => $query->where('name', 'Energético'))
            ->firstOrFail();

        $this->assertDatabaseHas('product_components', [
            'product_id' => $combo->id,
            'component_id' => $redBull->id,
            'quantity' => 5,
        ]);

        $jackDanielsCombo = Product::query()
            ->where('name', "Combo Jack Daniel's (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)")
            ->firstOrFail();

        $this->assertSame(0, $jackDanielsCombo->components()->count());
    }

    public function test_running_the_catalog_seeder_twice_does_not_duplicate_records(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $this->seed(ProductCatalogSeeder::class);

        $this->assertDatabaseCount('categories', 19);
        $this->assertDatabaseCount('products', 203);
        $this->assertDatabaseCount('product_components', 51);
        $this->assertDatabaseCount('stocks', 0);
    }
}
