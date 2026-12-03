<?php

namespace Database\Factories;

use App\Models\MonthlyPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MonthlyPlanFactory extends Factory
{
    protected $model = MonthlyPlan::class;

    public function definition(): array
    {
        return ['plan_name' => 'Test plan', 'plan_month' => now()->format('F Y'), 'created_by' => User::factory(), 'status' => 'draft'];
    }
}
