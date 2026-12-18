<?php

namespace Database\Factories;

use App\Models\Transition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transition>
 */
class TransitionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => fake()->randomElement(\App\Enums\TransitionTypeEnum::selectableValues()),
            'supplier_id' => \App\Models\Supplier::inRandomOrder()->first()?->id ?? \App\Models\Supplier::factory(),
            'subtotal' => fake()->randomFloat(2, 10, 1000),
        ];
    }
}
