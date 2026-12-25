<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_catalog_in_alphabetical_order_without_creating_stock(): void
    {
        $this->seed(ProductCatalogSeeder::class);

        $this->assertDatabaseCount('categories', 19);
        $this->assertDatabaseCount('products', 203);
        $this->assertDatabaseCount('stocks', 0);
        $this->assertFalse(Schema::hasColumn('products', 'purchase_price'));

        $goldLabel = Product::query()
            ->where('name', 'Gold Label')
            ->whereHas('category', fn ($query) => $query->where('name', 'Whisky'))
            ->firstOrFail();

        $this->assertSame('260.00', $goldLabel->sale_price);

        $this->assertDatabaseHas('products', ['name' => 'Água Mineral C/Gás 1,5L']);
        $this->assertDatabaseHas('products', ['name' => 'Seda Bem Bolado Grande']);

        $namesInInsertionOrder = Product::query()->orderBy('id')->pluck('name')->all();
        $sortedNames = $namesInInsertionOrder;
        usort($sortedNames, static fn (string $left, string $right): int =>
            strnatcasecmp(Str::ascii($left), Str::ascii($right))
        );
        $this->assertSame($sortedNames, $namesInInsertionOrder);

        foreach ([
            'Carteira de Cigarro Chesterfield',
            'Carteira de Cigarro Kent',
            'Cigarro Picado Kent',
            'Pack Skol Beats',
            'Spaten Lata 350ml',
        ] as $excludedProduct) {
            $this->assertDatabaseMissing('products', ['name' => $excludedProduct]);
        }

        $this->assertDatabaseCount('product_components', 51);
    }

    public function test_it_seeds_combo_components_using_only_catalogued_products(): void
    {
        $this->seed(ProductCatalogSeeder::class);

        $combo = Product::query()
            ->where('name', 'Combo Gold Label (5 Red Bull + 1 Gelo 2kg + 1 Água de Coco de 1L)')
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
            ->where('name', "Combo Jack Daniel's (5 Red Bull + 1 Gelo 2kg + 1 Água de Coco de 1L)")
            ->firstOrFail();

        $this->assertSame(0, $jackDanielsCombo->components()->count());
    }

    public function test_it_normalizes_names_of_existing_products_without_creating_duplicates(): void
    {
        $category = Category::create(['name' => 'Água']);
        $existingProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Agua DuCoco 1l',
            'sale_price' => '12.00',
        ]);

        $this->seed(ProductCatalogSeeder::class);

        $this->assertDatabaseCount('products', 203);
        $this->assertDatabaseHas('products', [
            'id' => $existingProduct->id,
            'category_id' => $category->id,
            'name' => 'Água DuCoco 1L',
        ]);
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
