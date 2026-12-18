<?php

namespace Database\\Factories;

use App\\Models\\Product;
use App\\Models\\Transition;
use App\\Models\\TransitionItem;
use Illuminate\\Database\\Eloquent\\Factories\\Factory;

/**
 * @extends Factory<TransitionItem>
 */
class TransitionItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transition_id' => Transition::factory(),
            'parent_item_id' => null,
            'product_id' => Product::factory(),
            'quantity' => fake()->numberBetween(1, 20),
            'direction' => 'IN',
            'unit_price' => fake()->randomFloat(2, 1, 250),
            'affects_stock' => true,
        ];
    }
}
