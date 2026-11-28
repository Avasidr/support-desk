<?php

namespace Database\Factories;


use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('dept-########'),
            'name' => fake()->words(2, true),
            'color' => '#3366FF',
            'accepts_tickets' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
