<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'speed' => fake()->randomFloat(2, 0, 120),
            'accuracy' => fake()->randomFloat(2, 1, 10),
            'heading' => fake()->randomFloat(2, 0, 360),
            'recorded_at' => now(),
            'received_at' => now(),
        ];
    }
}
