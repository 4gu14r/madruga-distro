<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartAppCatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_artisan_can_issue_a_scoped_token_for_a_terminal(): void
    {
        $user = User::factory()->create();

        $this->artisan('pdv:issue-token', [
            'email' => $user->email,
            '--name' => 'Point Smart 2',
            '--days' => 30,
        ])->assertExitCode(0);

        $token = PersonalAccessToken::query()->firstOrFail();

        $this->assertSame('Point Smart 2', $token->name);
        $this->assertTrue($token->can('catalog:read'));
        $this->assertFalse($token->can('catalog:write'));
        $this->assertTrue($token->can('sales:write'));
        $this->assertTrue($token->expires_at->isFuture());
    }

    public function test_catalog_requires_authentication(): void
    {
        $this->getJson('/api/v1/catalog/products')->assertUnauthorized();
        $this->getJson('/api/v1/catalog/categories')->assertUnauthorized();
    }

    public function test_catalog_requires_the_read_ability(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('wrong-scope', ['profile:read'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/catalog/products')
            ->assertForbidden();
    }

    public function test_products_include_out_of_stock_items_as_unavailable(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('smartapp', ['catalog:read'])->plainTextToken;
        $category = Category::factory()->create(['name' => 'Bebidas']);

        $available = Product::factory()->create([
            'name' => 'Produto com estoque',
            'sale_price' => 12.50,
            'category_id' => $category->id,
        ]);

        Stock::create(['product_id' => $available->id, 'quantity' => 7]);

        Product::factory()->create([
            'name' => 'Produto esgotado',
            'sale_price' => 9.90,
            'category_id' => $category->id,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/v1/catalog/products?per_page=20');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'name' => 'Produto com estoque',
                'sale_price' => '12.50',
                'available_quantity' => 7,
                'is_available' => true,
                'availability' => 'available',
            ])
            ->assertJsonFragment([
                'name' => 'Produto esgotado',
                'sale_price' => '9.90',
                'available_quantity' => 0,
                'is_available' => false,
                'availability' => 'out_of_stock',
            ]);
    }

    public function test_combo_availability_is_limited_by_its_least_available_component(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('smartapp', ['catalog:read'])->plainTextToken;

        $drinks = Category::factory()->create(['name' => 'Bebidas']);
        $combos = Category::factory()->create(['name' => 'Combo']);

        $soda = Product::factory()->create([
            'name' => 'Refrigerante',
            'category_id' => $drinks->id,
        ]);
        Stock::create(['product_id' => $soda->id, 'quantity' => 11]);

        $ice = Product::factory()->create([
            'name' => 'Gelo',
            'category_id' => $drinks->id,
        ]);
        Stock::create(['product_id' => $ice->id, 'quantity' => 3]);

        $combo = Product::factory()->create([
            'name' => 'Combo teste',
            'sale_price' => 25,
            'category_id' => $combos->id,
        ]);

        $combo->components()->create([
            'component_id' => $soda->id,
            'quantity' => 2,
        ]);
        $combo->components()->create([
            'component_id' => $ice->id,
            'quantity' => 1,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/v1/catalog/products?q=Combo');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_combo', true)
            ->assertJsonPath('data.0.available_quantity', 3)
            ->assertJsonPath('data.0.is_available', true)
            ->assertJsonCount(2, 'data.0.components');
    }

    public function test_catalog_supports_category_and_search_filters(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('smartapp', ['catalog:read'])->plainTextToken;

        $drinks = Category::factory()->create(['name' => 'Bebidas']);
        $snacks = Category::factory()->create(['name' => 'Petiscos']);

        Product::factory()->create(['name' => 'Refrigerante', 'category_id' => $drinks->id]);
        Product::factory()->create(['name' => 'Amendoim', 'category_id' => $snacks->id]);

        $response = $this->withToken($token)
            ->getJson('/api/v1/catalog/products?category_id='.$drinks->id.'&q=Refrigerante');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Refrigerante');
    }

    public function test_categories_only_include_categories_with_active_products(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('smartapp', ['catalog:read'])->plainTextToken;

        $used = Category::factory()->create(['name' => 'Bebidas']);
        Category::factory()->create(['name' => 'Sem produtos']);

        Product::factory()->create(['category_id' => $used->id]);

        $this->withToken($token)
            ->getJson('/api/v1/catalog/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Bebidas');
    }

    public function test_catalog_availability_subtracts_active_pending_order_reservations(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('smartapp', ['catalog:read', 'sales:write'])->plainTextToken;
        $category = Category::factory()->create(['name' => 'Bebidas']);
        $product = Product::factory()->create([
            'name' => 'Produto reservado',
            'sale_price' => 10,
            'category_id' => $category->id,
        ]);
        Stock::create(['product_id' => $product->id, 'quantity' => 7]);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'catalog-reservation-001')
            ->postJson('/api/v1/sales/orders', [
                'items' => [['product_id' => $product->id, 'quantity' => 3]],
            ])
            ->assertCreated();

        $this->withToken($token)
            ->getJson('/api/v1/catalog/products')
            ->assertOk()
            ->assertJsonPath('data.0.available_quantity', 4)
            ->assertJsonPath('data.0.is_available', true);
    }

    public function test_combo_catalog_availability_subtracts_component_reservations(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('smartapp', ['catalog:read', 'sales:write'])->plainTextToken;

        $drinks = Category::factory()->create(['name' => 'Bebidas']);
        $combos = Category::factory()->create(['name' => 'Combo']);

        $soda = Product::factory()->create([
            'name' => 'Refrigerante',
            'category_id' => $drinks->id,
        ]);
        Stock::create(['product_id' => $soda->id, 'quantity' => 11]);

        $ice = Product::factory()->create([
            'name' => 'Gelo',
            'category_id' => $drinks->id,
        ]);
        Stock::create(['product_id' => $ice->id, 'quantity' => 3]);

        $combo = Product::factory()->create([
            'name' => 'Combo reservado',
            'sale_price' => 25,
            'category_id' => $combos->id,
        ]);
        $combo->components()->create([
            'component_id' => $soda->id,
            'quantity' => 2,
        ]);
        $combo->components()->create([
            'component_id' => $ice->id,
            'quantity' => 1,
        ]);

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'combo-catalog-reservation-001')
            ->postJson('/api/v1/sales/orders', [
                'items' => [['product_id' => $combo->id, 'quantity' => 1]],
            ])
            ->assertCreated();

        $this->withToken($token)
            ->getJson('/api/v1/catalog/products?q=Combo')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.available_quantity', 2)
            ->assertJsonPath('data.0.is_available', true);
    }

}
