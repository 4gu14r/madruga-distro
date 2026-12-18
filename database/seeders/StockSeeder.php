<?php

namespace Database\\Seeders;

use App\\Models\\Product;
use App\\Models\\Stock;
use Illuminate\\Database\\Seeder;
use Spatie\\Permission\\Models\\Permission;
use Spatie\\Permission\\Models\\Role;

class StockSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'stock.action.list',
            'stock.action.create',
            'stock.action.edit',
            'stock.action.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($permissions);
        }

        // Combos are virtual products whose inventory is represented by their
        // components, so they must not receive independent stock rows.
        $comboCategoryIds = Product::comboCategoryIds();

        $products = Product::query()
            ->when(
                $comboCategoryIds !== [],
                fn ($query) => $query->whereNotIn('category_id', $comboCategoryIds)
            )
            ->get(['id']);

        foreach ($products as $product) {
            Stock::factory()->create(['product_id' => $product->id]);
        }
    }
}
