<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\DepartmentOverseer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepartmentOverseer>
 */
class DepartmentOverseerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
        ];
    }
}
