<?php

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Models\Category;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'parent_id' => null,
            'code' => fake()->unique()->bothify('cat-########'),
            'name' => fake()->words(2, true),
            'default_priority' => TicketPriority::MEDIUM,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function childOf(Category $parent): static
    {
        return $this->state(fn () => [
            'department_id' => $parent->department_id,
            'parent_id' => $parent->id,
        ]);
    }
}
