<?php

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketVisibility;
use App\Models\Category;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TicketFactory extends Factory
{
    public function definition(): array
    {
        $now = now();

        return [
            'requester_id' => User::factory(),
            'requester_department_id' => fn (array $attributes) => User::findOrFail($attributes['requester_id'])->department_id,
            'destination_department_id' => Department::factory(),
            'category_id' => fn (array $attributes) => Category::factory()->create([
                'department_id' => $attributes['destination_department_id'],
            ])->id,
            'assigned_to_id' => null,
            'subject' => fake()->sentence(5),
            'description' => fake()->paragraph(),
            'status' => TicketStatus::OPEN,
            'priority' => TicketPriority::MEDIUM,
            'visibility' => TicketVisibility::PRIVATE,
            'last_activity_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'resolution' => null,
            'first_response_at' => null,
            'closed_at' => null,
            'closed_by_id' => null,
        ];
    }
}
