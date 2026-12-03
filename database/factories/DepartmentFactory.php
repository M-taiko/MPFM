<?php

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    public function definition(): array
    {
        return ['code' => 'QA-'.fake()->unique()->bothify('???###'), 'name' => fake()->company(), 'is_active' => true, 'display_order' => 1];
    }
}
