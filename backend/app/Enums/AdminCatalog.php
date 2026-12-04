<?php

namespace App\Enums;

use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\User;

enum AdminCatalog: string
{
    case Users = 'users';
    case Departments = 'departments';
    case Memberships = 'memberships';
    case Categories = 'categories';

    public function model(): string
    {
        return match ($this) {
            self::Users => User::class,
            self::Departments => Department::class,
            self::Memberships => DepartmentSupportMembership::class,
            self::Categories => Category::class,
        };
    }

    public function fields(): array
    {
        return match ($this) {
            self::Users => ['id', 'name', 'email', 'department_id', 'role', 'is_active'],
            self::Departments => ['id', 'code', 'name', 'color', 'sort_order', 'is_active', 'accepts_tickets'],
            self::Memberships => ['id', 'department_id', 'user_id', 'role', 'is_active'],
            self::Categories => ['id', 'department_id', 'parent_id', 'code', 'name', 'default_priority', 'sort_order', 'is_active'],
        };
    }
}
