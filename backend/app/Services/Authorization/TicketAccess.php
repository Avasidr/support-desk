<?php

namespace App\Services\Authorization;

use App\Enums\SupportRole;
use App\Enums\TicketContentVisibility;
use App\Enums\TicketMessageType;
use App\Enums\TicketVisibility;
use App\Enums\UserRole;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

class TicketAccess
{
    private function isAdmin(User $user): bool
    {
        return $user->is_active && $user->role === UserRole::ADMIN;
    }

    private function memberships(User $user, SupportRole $role): Builder
    {
        return DepartmentSupportMembership::query()
            ->where('user_id', $user->id)
            ->activeInActiveDepartment()
            ->where('role', $role->value);
    }

    public function isRequester(User $user, Ticket $ticket): bool
    {
        return $user->is_active && $user->id !== null
            && (string) $user->id === (string) $ticket->requester_id;
    }

    public function canSupervise(User $user, Ticket $ticket): bool
    {
        return $this->supervisedTickets($user)->whereKey($ticket->getKey())->exists();
    }

    public function canFilterAssignments(User $user): bool
    {
        return $user->is_active && ($this->isAdmin($user) || $this->memberships($user, SupportRole::LEAD)->exists());
    }

    public function supervisedTickets(User $user): Builder
    {
        $query = Ticket::query();
        if (! $user->is_active || $user->id === null) {
            return $query->whereRaw('false');
        }

        return $this->isAdmin($user) ? $query : $query->whereIn('destination_department_id',
            $this->memberships($user, SupportRole::LEAD)->select('department_id'));
    }

    public function canManage(User $user, Ticket $ticket): bool
    {
        return $this->manageableTickets($user)->whereKey($ticket->getKey())->exists();
    }

    public function manageableTickets(User $user, ?Builder $query = null): Builder
    {
        $query ??= Ticket::query();
        if (! $user->is_active || $user->id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $this->isAdmin($user) ? $query
            : $query->where(fn (Builder $support) => $this->departmentalSupport($support, $user));
    }

    /** Departmental support predicates, evaluated against the current ticket row. */
    private function departmentalSupport(Builder $query, User $user): void
    {
        $query->whereIn('tickets.destination_department_id', $this->memberships($user, SupportRole::LEAD)->select('department_id'))
            ->orWhere(function (Builder $agent) use ($user): void {
                $agent->whereIn('tickets.destination_department_id', $this->memberships($user, SupportRole::AGENT)->select('department_id'))
                    ->where(function (Builder $assignment) use ($user): void {
                        $assignment->whereNull('tickets.assigned_to_id')->orWhere('tickets.assigned_to_id', $user->id);
                    });
            });
    }

    /** Apply before pagination, counts, search or export. Use the tickets table without alias. */
    public function visibleTickets(User $user, ?Builder $query = null): Builder
    {
        $query ??= Ticket::query();

        if (! $user->is_active || $user->id === null) {
            return $query->whereRaw('1 = 0');
        }
        if ($this->isAdmin($user)) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible->where('tickets.requester_id', $user->id)
                ->orWhere(fn (Builder $shared) => $this->sharedVisibility($shared, $user))
                ->orWhere(fn (Builder $support) => $this->departmentalSupport($support, $user));
        });
    }

    public function sharedWith(User $user, Builder $query): Builder
    {
        return $query->where('tickets.requester_id', '<>', $user->id)
            ->where(fn (Builder $shared) => $this->sharedVisibility($shared, $user));
    }

    private function sharedVisibility(Builder $query, User $user): void
    {
        $query->where('tickets.visibility', TicketVisibility::ORGANIZATION->value);
        if ($user->department_id !== null) {
            $query->orWhere(fn (Builder $department) => $department
                ->where('tickets.visibility', TicketVisibility::DEPARTMENT->value)
                ->where('tickets.requester_department_id', $user->department_id));
        }
    }

    public function canView(User $user, Ticket $ticket): bool
    {
        return $ticket->exists && $this->visibleTickets($user)->whereKey($ticket->getKey())->exists();
    }

    public function canComment(User $user, Ticket $ticket): bool
    {
        return $this->isRequester($user, $ticket) || $this->canManage($user, $ticket);
    }

    private function visibleContent(User $user, ?Ticket $ticket, Builder $query, Closure $public): Builder
    {
        if ($ticket !== null) {
            $query->where('ticket_id', $ticket->getKey());
        }
        $query->whereIn('ticket_id', $this->visibleTickets($user)->select('tickets.id'));
        if ($this->isAdmin($user)) {
            return $query;
        }

        return $query->where(function (Builder $content) use ($user, $public): void {
            $content->where($public)->orWhereHas('ticket', function (Builder $ticket) use ($user): void {
                $ticket->where(fn (Builder $support) => $this->departmentalSupport($support, $user));
            });
        });
    }

    public function visibleMessages(User $user, ?Ticket $ticket = null): Builder
    {
        return $this->visibleContent($user, $ticket, TicketMessage::query(),
            fn (Builder $public) => $public->where('type', TicketMessageType::PUBLIC->value));
    }

    public function visibleActivities(User $user, ?Ticket $ticket = null): Builder
    {
        return $this->visibleContent($user, $ticket, TicketActivity::query(),
            fn (Builder $public) => $public->where('visibility', TicketContentVisibility::PUBLIC->value));
    }

    public function visibleAttachments(User $user, ?Ticket $ticket = null): Builder
    {
        return $this->visibleContent($user, $ticket, TicketAttachment::query(), function (Builder $public): void {
            $public->where('visibility', TicketContentVisibility::PUBLIC->value)
                ->where(function (Builder $attachment): void {
                    // An internal message must never leak through a public attachment flag.
                    $attachment->whereNull('message_id')->orWhereHas('message', function (Builder $message): void {
                        $message->where('type', TicketMessageType::PUBLIC->value);
                    });
                });
        });
    }
}
