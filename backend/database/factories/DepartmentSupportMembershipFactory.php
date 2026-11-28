<?php

namespace Database\Factories;

use App\Enums\SupportRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentSupportMembershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'user_id' => User::factory(),
            'role' => SupportRole::AGENT,
            'is_active' => true,
        ];
    }
    public function lead(): static
    {
        return $this->state(fn () => ['role' => SupportRole::LEAD]);
    }
}
