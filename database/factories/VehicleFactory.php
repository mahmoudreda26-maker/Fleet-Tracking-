<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        return [
            'plate_number' => fake()->unique()->regexify('[A-Z]{2}[0-9]{3}'),
            'model' => fake()->word(),
            'type' => fake()->randomElement(['truck', 'van', 'car', 'motorcycle']),
            'status' => fake()->randomElement(['idle', 'active', 'offline']),
            'year' => fake()->randomElement([2020, 2021, 2022, 2023, 2024]),
        ];
    }
}
