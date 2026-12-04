<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Authorization\TicketAccess;

class TicketPolicy
{
    public function __construct(private TicketAccess $access) {}

    public function viewAny(User $user): bool { return $user->is_active; }

    public function viewDashboard(User $user, string $scope): bool
    {
        return $user->is_active && match ($scope) {
            'personal' => true,
            'department' => $user->supportMemberships()->activeInActiveDepartment()->exists(),
            'global' => $user->role === UserRole::ADMIN,
            default => false,
        };
    }

    public function create(User $user): bool { return $user->is_active && $user->department_id !== null; }
    public function view(User $user, Ticket $ticket): bool { return $this->access->canView($user, $ticket); }
    public function comment(User $user, Ticket $ticket): bool { return $this->access->canComment($user, $ticket); }
    public function addInternalNote(User $user, Ticket $ticket): bool { return $this->access->canManage($user, $ticket); }
    public function viewInternal(User $user, Ticket $ticket): bool { return $this->access->canManage($user, $ticket); }
    public function attach(User $user, Ticket $ticket): bool { return $this->access->canComment($user, $ticket); }
    public function attachInternal(User $user, Ticket $ticket): bool { return $this->access->canManage($user, $ticket); }
    public function manage(User $user, Ticket $ticket): bool { return $this->access->canManage($user, $ticket); }
    public function changeStatus(User $user, Ticket $ticket): bool { return $this->access->canManage($user, $ticket); }
    public function close(User $user, Ticket $ticket): bool { return $this->access->canManage($user, $ticket); }
    public function reopen(User $user, Ticket $ticket): bool { return $this->access->canComment($user, $ticket); }
    public function claim(User $user, Ticket $ticket): bool { return $ticket->assigned_to_id === null && $this->access->canManage($user, $ticket); }
    public function assign(User $user, Ticket $ticket): bool { return $this->access->canSupervise($user, $ticket); }
    public function transfer(User $user, Ticket $ticket): bool { return $this->access->canSupervise($user, $ticket); }
    public function reclassify(User $user, Ticket $ticket): bool { return $this->access->canSupervise($user, $ticket); }
    public function changePriority(User $user, Ticket $ticket): bool { return $this->access->canSupervise($user, $ticket); }
    public function delete(User $user, Ticket $ticket): bool { return false; }
}
