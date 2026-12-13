<?php

namespace Database\Factories;

use App\Models\Congregation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Congregation>
 */
class CongregationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' Congregation',
            'email' => fake()->optional()->safeEmail(),
        ];
    }
}
