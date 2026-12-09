<?php

namespace Database\Factories;

use App\Models\Area;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Area>
 */
class AreaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Office',
            'address' => fake()->address(),
            'latitude' => -6.2915,
            'longitude' => 106.8075,
            'radius_m' => 100,
        ];
    }
}
