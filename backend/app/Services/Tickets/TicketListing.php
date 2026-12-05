<?php

namespace App\Services\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TicketListing
{
    private const SUMMARY_RELATIONS = ['requester:id,name', 'requesterDepartment:id,name',
        'destinationDepartment:id,name', 'category:id,name', 'assignee:id,name'];

    public const SORT_FIELDS = ['last_activity_at', 'created_at', 'subject', 'priority'];

    public function __construct(private TicketAccess $access) {}

    private function summary(User $actor, array $columns): Builder
    {
        $managed = $this->access->manageableTickets($actor)->select('tickets.id');
        $supervised = $this->access->supervisedTickets($actor)->select('tickets.id');
        $ineligible = $this->ineligibleAssignments()->select('tickets.id');

        // A support-only note must not move a reader's ticket up the list.
        return $this->access->visibleTickets($actor)->select($columns)->selectRaw("
            CASE WHEN tickets.id IN ({$managed->toSql()}) THEN tickets.last_activity_at
            ELSE GREATEST(tickets.created_at,
                (SELECT max(m.created_at) FROM ticket_messages m WHERE m.ticket_id = tickets.id AND m.type = 'PUBLIC'),
                (SELECT max(a.created_at) FROM ticket_activities a WHERE a.ticket_id = tickets.id AND a.visibility = 'PUBLIC')
            ) END AS visible_last_activity_at", $managed->getBindings())
            ->selectRaw("CASE WHEN tickets.id IN ({$supervised->toSql()}) THEN tickets.id IN ({$ineligible->toSql()}) END AS assignee_ineligible",
                [...$supervised->getBindings(), ...$ineligible->getBindings()])
            ->withCasts(['visible_last_activity_at' => 'datetime', 'assignee_ineligible' => 'boolean'])->with(self::SUMMARY_RELATIONS);
    }

    private function ineligibleAssignments(): Builder
    {
        return Ticket::query()->where('status', '<>', 'CLOSED')->whereNotNull('assigned_to_id')
            ->whereNotExists(User::eligibleForAssignment(DB::raw('tickets.destination_department_id'))
                ->whereColumn('users.id', 'tickets.assigned_to_id')->selectRaw('1')->toBase());
    }

    public function detail(User $actor, Ticket $ticket): Ticket
    {
        return $this->summary($actor, ['tickets.*'])->with('closedBy:id,name')->findOrFail($ticket->getKey());
    }

    public function page(User $actor, array $filters): LengthAwarePaginator
    {
        $query = $this->summary($actor, ['id', 'public_id', 'subject', 'status', 'priority',
            'visibility', 'requester_id', 'requester_department_id', 'destination_department_id',
            'category_id', 'assigned_to_id', 'created_at']);
        if ($filters['manageable'] ?? false) {
            $this->access->manageableTickets($actor, $query);
        }
        if (isset($filters['exclude_closed'])) {
            $query->where('tickets.status', '<>', TicketStatus::CLOSED->value);
        }
        if (isset($filters['assignee_ineligible'])) {
            abort_unless($this->access->canFilterAssignments($actor), 403);
            $query->whereIn('tickets.id', $this->access->supervisedTickets($actor)->select('tickets.id'))
                ->whereIn('tickets.id', $this->ineligibleAssignments()->select('tickets.id'));
        }
        foreach (['status', 'priority', 'visibility', 'requester_department_id', 'destination_department_id',
            'requester_id', 'assigned_to_id', 'category_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($filters['mine'] ?? false) {
            $query->where('requester_id', $actor->id);
        }
        if ($filters['shared'] ?? false) {
            $this->access->sharedWith($actor, $query);
        }
        if (isset($filters['assigned'])) {
            $filters['assigned'] ? $query->whereNotNull('assigned_to_id') : $query->whereNull('assigned_to_id');
        }
        if (isset($filters['created_from'])) {
            $query->where('created_at', '>=', $filters['created_from'].'T00:00:00Z');
        }
        if (isset($filters['created_to'])) {
            $query->where('created_at', '<', Carbon::parse($filters['created_to'], 'UTC')->addDay()->toIso8601String());
        }
        if (isset($filters['q'])) {
            $term = $filters['q'];
            $query->where(function (Builder $search) use ($term): void {
                $search->whereRaw("subject ILIKE ? ESCAPE '!'", ['%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
                if (Str::isUlid($term)) {
                    $search->orWhere('public_id', strtoupper($term));
                }
            });
        }

        $sort = $filters['sort'] ?? 'last_activity_at';
        $direction = $filters['direction'] ?? 'desc';
        if ($sort === 'priority') {
            $query->orderBy(DB::raw("CASE priority WHEN 'LOW' THEN 1 WHEN 'MEDIUM' THEN 2 WHEN 'HIGH' THEN 3 WHEN 'URGENT' THEN 4 END"), $direction);
        } else {
            $query->orderBy($sort === 'last_activity_at' ? 'visible_last_activity_at' : $sort, $direction);
        }

        return $query->orderBy('id', $direction)->paginate($filters['per_page'] ?? 25)->appends($filters);
    }
}
