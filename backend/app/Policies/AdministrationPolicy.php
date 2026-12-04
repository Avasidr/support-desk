<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

final class AdministrationPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->is_active && $actor->role === UserRole::ADMIN;
    }
}
