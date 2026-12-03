<?php

namespace App\Services\Tickets;

use App\Enums\TicketPriority;
use App\Models\Category;
use Illuminate\Validation\ValidationException;

final class TicketPriorityResolver
{
    public function resolve(Category $category): TicketPriority
    {
        $seen = [];
        $priority = null;
        $department = (int) $category->department_id;
        do {
            if (isset($seen[$category->id]) || ! $category->is_active || (int) $category->department_id !== $department) {
                throw ValidationException::withMessages(['category_id' => 'Invalid or inactive category hierarchy.']);
            }
            $seen[$category->id] = true;
            $priority ??= $category->default_priority;
            $category = $category->parent;
        } while ($category !== null);

        return $priority ?? TicketPriority::MEDIUM;
    }
}
