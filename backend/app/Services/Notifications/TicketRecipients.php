<?php

namespace App\Services\Notifications;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Support\Facades\DB;

final class TicketRecipients
{
    public function __construct(private TicketAccess $access) {}

    /** A support notice stays tied to the destination and duty that justified it. */
    public function currentTickets(User $user): array
    {
        $memberships = $user->supportMemberships()->activeInActiveDepartment()->select('department_id');
        $team = $this->access->manageableTickets($user)
            ->whereIn('destination_department_id', clone $memberships)
            ->whereColumn('tickets.destination_department_id', DB::raw("((notifications.data::jsonb->>'department_id')::bigint)"));
        $supervised = clone $team;
        if ($user->role->value !== 'ADMIN') {
            $supervised->whereIn('destination_department_id', $memberships->where('role', 'LEAD'));
        }

        return [
            'requester' => $this->access->visibleTickets($user)->where('requester_id', $user->id),
            'team' => $team,
            'supervisor' => $supervised,
            'assignee' => (clone $team)->where('assigned_to_id', $user->id),
            'unassigned_team' => (clone $team)->whereDoesntHave('assignee',
                fn ($assignee) => $assignee->eligibleForAssignment(DB::raw('tickets.destination_department_id'))),
        ];
    }

    /** Candidates are the requester and active members of the current destination. */
    public function audience(User $user, Ticket $ticket, User $actor, TicketChange $change): ?string
    {
        if ($user->is($actor)) {
            return null;
        }
        $requester = $this->access->isRequester($user, $ticket);
        $assigned = $ticket->assigned_to_id === $user->id;
        $fromRequester = $this->access->isRequester($actor, $ticket);
        $publicResponse = in_array($change->kind, ['PUBLIC_REPLY', 'PUBLIC_ATTACHMENT'], true);
        if ($requester && (in_array($change->kind, ['STATUS_CHANGED', 'DEPARTMENT_CHANGED', 'CLOSED'], true)
                || ($publicResponse && ! $fromRequester))) {
            return 'requester';
        }
        if (! User::eligibleForAssignment($ticket->destination_department_id)->whereKey($user->id)->exists()
            || ! $this->access->canManage($user, $ticket)) {
            return null;
        }

        return match ($change->kind) {
            'ASSIGNED', 'CLOSED', 'STATUS_CHANGED' => $assigned ? 'assignee' : null,
            'UNASSIGNED' => $change->previous === $user->id ? 'team'
                : ($this->access->canSupervise($user, $ticket) ? 'supervisor' : null),
            'PUBLIC_REPLY', 'PUBLIC_ATTACHMENT' => $fromRequester ? $this->responsible($ticket, $assigned) : null,
            'REOPENED' => $this->responsible($ticket, $assigned),
            'CREATED', 'DEPARTMENT_CHANGED', 'CATEGORY_CHANGED', 'PRIORITY_CHANGED', 'INTERNAL_NOTE', 'INTERNAL_ATTACHMENT' => 'team',
            default => null,
        };
    }

    private function responsible(Ticket $ticket, bool $assigned): ?string
    {
        if ($assigned) {
            return 'assignee';
        }
        if ($ticket->assigned_to_id && User::eligibleForAssignment($ticket->destination_department_id)->whereKey($ticket->assigned_to_id)->exists()) {
            return null;
        }

        return 'unassigned_team';
    }
}
