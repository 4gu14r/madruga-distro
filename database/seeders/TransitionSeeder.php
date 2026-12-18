<?php

namespace Database\\Seeders;

use App\\Models\\Product;
use App\\Models\\Stock;
use App\\Models\\Transition;
use App\\Models\\TransitionItem;
use Illuminate\\Database\\Seeder;
use Spatie\\Permission\\Models\\Permission;
use Spatie\\Permission\\Models\\Role;

class TransitionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'transition.action.list',
            'transition.action.create',
            'transition.action.edit',
            'transition.action.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($permissions);
        }

        // Keep a small set of generic movements for the dashboard activity cards.
        Transition::factory(10)->create();

        // Every product that owns a stock row needs an acquisition cost so the
        // Dashboard can value its current quantity using the average purchase price.
        $stockedProductIds = Stock::query()
            ->distinct()
            ->pluck('product_id');

        $comboCategoryIds = Product::comboCategoryIds();

        $stockedProducts = Product::query()
            ->whereIn('id', $stockedProductIds)
            ->when(
                $comboCategoryIds !== [],
                fn ($query) => $query->whereNotIn('category_id', $comboCategoryIds)
            )
            ->get();

        foreach ($stockedProducts as $product) {
            $quantity = max(1, (int) Stock::query()
                ->where('product_id', $product->id)
                ->sum('quantity'));

            // Generate money in integer cents so the transition subtotal exactly
            // matches the unit price multiplied by the item quantity.
            $unitPriceCents = fake()->numberBetween(100, 25000);
            $unitPrice = number_format($unitPriceCents / 100, 2, '.', '');
            $subtotal = number_format(($quantity * $unitPriceCents) / 100, 2, '.', '');

            $purchase = Transition::factory()->create([
                'type' => 'PURCHASE',
                'subtotal' => $subtotal,
            ]);

            // Seeded stock rows already represent the current balance. Do not
            // apply the purchase observer again or inflate that balance.
            TransitionItem::withoutEvents(function () use ($purchase, $product, $quantity, $unitPrice): void {
                TransitionItem::factory()->create([
                    'transition_id' => $purchase->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'direction' => 'IN',
                    'unit_price' => $unitPrice,
                    'affects_stock' => true,
                ]);
            });
        }
    }
}
