<?php

namespace Database\Factories;

use App\Models\Lot;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Lot> */
class LotFactory extends Factory
{
    protected $model = Lot::class;

    public function definition(): array
    {
        return [
            'display_name' => fake()->date('d/m/Y'),
            'internal_code' => fake()->unique()->bothify('LOT-######'),
            'arrived_on' => now()->toDateString(),
            'source_seller_id' => null,
            'notes' => null,
        ];
    }
}
