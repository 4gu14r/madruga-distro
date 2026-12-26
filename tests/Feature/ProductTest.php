<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Schemas\ProductSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUserWithPermissions([
            'product.action.list',
            'product.action.create',
            'product.action.edit',
            'product.action.delete',
        ]);

        $this->category = Category::factory()->create();
    }


    public function test_product_form_fields_follow_name_category_and_sale_price_order(): void
    {
        $visibleFormFields = collect(ProductSchema::fields())
            ->filter(fn ($field) => $field->show_in_form)
            ->pluck('name')
            ->values()
            ->all();

        $this->assertSame(['name', 'category_id', 'sale_price'], $visibleFormFields);
    }

    public function test_can_list_products(): void
    {
        $response = $this->actingAs($this->user)->get(route('products.index'));

        $response->assertOk();
    }


    public function test_can_filter_products_by_category(): void
    {
        $matchingProduct = Product::factory()->create([
            'name' => 'Product in selected category',
            'category_id' => $this->category->id,
        ]);

        $otherCategory = Category::factory()->create();
        Product::factory()->create([
            'name' => 'Product in another category',
            'category_id' => $otherCategory->id,
        ]);

        $response = $this->actingAs($this->user)->get(route('products.index', [
            'category_id' => $this->category->id,
        ]));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $matchingProduct->id)
            ->where('filters.category_id', (string) $this->category->id)
            ->has('categories', 2)
        );
    }

    public function test_can_combine_category_and_advanced_product_filters(): void
    {
        $matchingProduct = Product::factory()->create([
            'name' => 'Matching product',
            'category_id' => $this->category->id,
            'sale_price' => 35.00,
        ]);

        Product::factory()->create([
            'name' => 'Below minimum price',
            'category_id' => $this->category->id,
            'sale_price' => 10.00,
        ]);

        $otherCategory = Category::factory()->create();
        Product::factory()->create([
            'name' => 'Different category',
            'category_id' => $otherCategory->id,
            'sale_price' => 50.00,
        ]);

        $response = $this->actingAs($this->user)->get(route('products.index', [
            'category_id' => $this->category->id,
            'sale_price_min' => 20,
        ]));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $matchingProduct->id)
            ->where('filters.category_id', (string) $this->category->id)
            ->where('filters.sale_price_min', '20')
        );
    }

    public function test_validation_rules_for_creating_products(): void
    {
        $response = $this->actingAs($this->user)->post(route('products.store'), []);

        $response->assertSessionHasErrors(['name', 'category_id', 'sale_price']);
    }

    public function test_can_create_products(): void
    {
        $data = [
            'name' => 'Test Product',
            'category_id' => $this->category->id,
            'sale_price' => '19.90',
        ];

        $response = $this->actingAs($this->user)->post(route('products.store'), $data);

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', $data);
    }

    public function test_can_update_products(): void
    {
        $item = Product::factory()->create(['category_id' => $this->category->id]);

        $updateData = [
            'name' => 'Updated Product',
            'category_id' => $this->category->id,
            'sale_price' => '29.90',
        ];

        $response = $this->actingAs($this->user)->put(route('products.update', $item->id), $updateData);

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', ['id' => $item->id] + $updateData);
    }


    public function test_product_form_exposes_available_packaging_products(): void
    {
        $package = Product::factory()->create(['category_id' => $this->category->id]);
        $unit = Product::factory()->create(['category_id' => $this->category->id]);

        Product::query()->whereKey($unit->id)->update([
            'pack_product_id' => $package->id,
            'units_per_pack' => 12,
        ]);

        $anotherPackage = Product::factory()->create(['category_id' => $this->category->id]);

        $this->actingAs($this->user)
            ->get(route('products.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Form')
                ->where('packProductOptions', [
                    ['value' => $anotherPackage->id, 'label' => $anotherPackage->name],
                ])
            );
    }

    public function test_can_create_a_product_with_a_configured_package_conversion(): void
    {
        $package = Product::factory()->create(['category_id' => $this->category->id]);

        $unitData = [
            'name' => 'Individual unit',
            'category_id' => $this->category->id,
            'sale_price' => '2.50',
            'pack_product_id' => $package->id,
            'units_per_pack' => 12,
        ];

        $this->actingAs($this->user)
            ->post(route('products.store'), $unitData)
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', $unitData);
    }

    public function test_can_update_a_product_while_preserving_its_packaging_conversion(): void
    {
        $package = Product::factory()->create(['category_id' => $this->category->id]);
        $unit = Product::factory()->create([
            'category_id' => $this->category->id,
            'pack_product_id' => $package->id,
            'units_per_pack' => 12,
        ]);

        $this->actingAs($this->user)->put(route('products.update', $unit->id), [
            'name' => 'Updated individual unit',
            'category_id' => $this->category->id,
            'sale_price' => '3.00',
            'pack_product_id' => $package->id,
            'units_per_pack' => 16,
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', [
            'id' => $unit->id,
            'pack_product_id' => $package->id,
            'units_per_pack' => 16,
        ]);
    }

    public function test_a_package_cannot_be_assigned_to_more_than_one_unit_product(): void
    {
        $package = Product::factory()->create(['category_id' => $this->category->id]);

        Product::factory()->create([
            'category_id' => $this->category->id,
            'pack_product_id' => $package->id,
            'units_per_pack' => 12,
        ]);

        $response = $this->actingAs($this->user)->post(route('products.store'), [
            'name' => 'Second individual unit',
            'category_id' => $this->category->id,
            'sale_price' => '2.50',
            'pack_product_id' => $package->id,
            'units_per_pack' => 12,
        ]);

        $response->assertSessionHasErrors('pack_product_id');
    }

    public function test_can_delete_products(): void
    {
        $item = Product::factory()->create(['category_id' => $this->category->id]);

        $response = $this->actingAs($this->user)->delete(route('products.destroy', $item->id));

        $response->assertRedirect(route('products.index'));
        $this->assertSoftDeleted('products', ['id' => $item->id]);
    }
}
