<?php

namespace App\Services\Dashboard;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DashboardMetrics
{
    public function __construct(private TicketAccess $access) {}

    private function portfolio(User $user, string $scope, array $filters): Builder
    {
        $query = match ($scope) {
            'personal' => $this->access->visibleTickets($user)->where('requester_id', $user->id),
            'department' => $this->access->manageableTickets($user)->whereIn('destination_department_id',
                $user->supportMemberships()->activeInActiveDepartment()->select('department_id')),
            'global' => $this->access->manageableTickets($user),
        };

        if (isset($filters['department_id'])) {
            $query->where('destination_department_id', $filters['department_id']);
        }

        return $query;
    }

    public function summary(User $user, string $scope, array $filters): array
    {
        $tickets = $this->portfolio($user, $scope, $filters)
            ->select('status', 'priority', 'destination_department_id', 'category_id', 'assigned_to_id', 'created_at', 'first_response_at');
        if (isset($filters['from'])) {
            $tickets->where('created_at', '>=', $filters['from'].' 00:00:00+00');
        }
        if (isset($filters['to'])) {
            $tickets->whereRaw("created_at < (?::date + 1)::timestamp AT TIME ZONE 'UTC'", [$filters['to']]);
        }

        // Every distribution and denominator reads the same PostgreSQL statement snapshot.
        $asOf = now('UTC')->toIso8601String();
        $row = DB::selectOne(<<<SQL
            WITH portfolio AS ({$tickets->toSql()}), measured AS (
                SELECT *, CASE WHEN first_response_at BETWEEN created_at AND instant THEN
                    EXTRACT(EPOCH FROM first_response_at - created_at) END AS response_seconds,
                    CASE WHEN status IN ('WAITING_REQUESTER','WAITING_EXTERNAL') AND created_at <= instant THEN
                    EXTRACT(EPOCH FROM instant - created_at) END AS pending_seconds
                FROM portfolio CROSS JOIN (SELECT ?::timestamptz AS instant) clock
            ), totals AS (
                SELECT count(*) AS total, count(assigned_to_id) AS assigned,
                    count(*) - count(assigned_to_id) AS unassigned,
                    count(response_seconds) AS first_response_samples, round(avg(response_seconds), 2) AS mean_first_response_seconds,
                    count(pending_seconds) AS pending_age_samples, round(avg(pending_seconds), 2) AS mean_pending_age_seconds,
                    max(pending_seconds) AS oldest_pending_age_seconds
                FROM measured
            )
            SELECT row_to_json(totals) AS totals,
                (SELECT json_object_agg(status, n) FROM (SELECT status, count(*) n FROM portfolio GROUP BY status) s) AS statuses,
                (SELECT json_object_agg(priority, n) FROM (SELECT priority, count(*) n FROM portfolio GROUP BY priority) p) AS priorities,
                (SELECT json_agg(d ORDER BY d.id) FROM (
                    SELECT departments.id, departments.name, count(*) AS count FROM portfolio
                    JOIN departments ON departments.id = destination_department_id GROUP BY departments.id
                ) d) AS departments,
                (SELECT json_agg(c ORDER BY c.id) FROM (
                    SELECT categories.id, categories.name, count(*) AS count FROM portfolio
                    JOIN categories ON categories.id = category_id GROUP BY categories.id
                ) c) AS categories,
                (SELECT json_agg(w ORDER BY w.id) FROM (
                    SELECT users.id, users.name, count(*) AS count FROM portfolio
                    JOIN users ON users.id = assigned_to_id WHERE ? = 1 AND status <> 'CLOSED' GROUP BY users.id
                ) w) AS workload
            FROM totals
            SQL, [...$tickets->getBindings(), $asOf, (int) ($scope !== 'personal')]);

        $statuses = array_replace(array_fill_keys(array_column(TicketStatus::cases(), 'value'), 0), json_decode($row->statuses ?? '{}', true));
        $priorities = array_replace(array_fill_keys(array_column(TicketPriority::cases(), 'value'), 0), json_decode($row->priorities ?? '{}', true));
        $result = json_decode($row->totals, true) + [
            'as_of' => $asOf,
            'open' => $statuses['OPEN'] + $statuses['RECEIVED'] + $statuses['IN_PROGRESS'],
            'pending' => $statuses['WAITING_REQUESTER'] + $statuses['WAITING_EXTERNAL'],
            'closed' => $statuses['CLOSED'],
            'by_status' => $statuses, 'by_priority' => $priorities,
            'by_department' => json_decode($row->departments ?? '[]', true),
            'by_category' => json_decode($row->categories ?? '[]', true),
        ];
        if ($scope !== 'personal') {
            $result['workload'] = json_decode($row->workload ?? '[]', true);
        }

        return $result;
    }

    public function history(User $user, string $scope, array $filters): array
    {
        $tickets = $this->portfolio($user, $scope, $filters)->select('id', 'created_at');
        // Pair visible lifecycle events before filtering the reporting period.
        $rows = DB::select(<<<SQL
            WITH portfolio AS ({$tickets->toSql()}), lifecycle AS (
                SELECT a.ticket_id, a.type, a.created_at,
                    lag(a.type) OVER cycle AS previous_type, lag(a.created_at) OVER cycle AS previous_at
                FROM ticket_activities a JOIN portfolio p ON p.id = a.ticket_id
                WHERE a.visibility = 'PUBLIC' AND a.type IN ('CREATED','CLOSED','REOPENED')
                WINDOW cycle AS (PARTITION BY a.ticket_id ORDER BY a.created_at, a.id)
            ), events AS (
                SELECT id AS ticket_id, 'CREATED' AS type, created_at, NULL::numeric AS duration FROM portfolio
                UNION ALL
                SELECT ticket_id, type, created_at, CASE WHEN type = 'CLOSED' AND previous_type IN ('CREATED','REOPENED')
                    THEN EXTRACT(EPOCH FROM created_at - previous_at) END FROM lifecycle WHERE type IN ('CLOSED','REOPENED')
            ), report AS (
                SELECT *, (created_at AT TIME ZONE 'UTC')::date AS day FROM events
                WHERE created_at >= (?::date)::timestamp AT TIME ZONE 'UTC'
                    AND created_at < (?::date + 1)::timestamp AT TIME ZONE 'UTC'
            )
            SELECT day, count(*) FILTER (WHERE type = 'CREATED') AS created,
                count(*) FILTER (WHERE type = 'CLOSED') AS closed, count(*) FILTER (WHERE type = 'REOPENED') AS reopened,
                count(DISTINCT ticket_id) FILTER (WHERE type = 'REOPENED') AS reopened_tickets,
                count(duration) AS resolution_samples, round(avg(duration), 2) AS mean_resolution_seconds
            FROM report GROUP BY GROUPING SETS ((), (day)) ORDER BY day NULLS FIRST
            SQL, [...$tickets->getBindings(), $filters['from'] ?? '-infinity', $filters['to'] ?? 'infinity']);

        $totals = (array) array_shift($rows);
        unset($totals['day']);
        $totals['mean_resolution_seconds'] = $totals['mean_resolution_seconds'] === null ? null : (float) $totals['mean_resolution_seconds'];
        $totals['days'] = array_map(fn ($row) => [
            'date' => $row->day, 'created' => $row->created, 'closed' => $row->closed, 'reopened' => $row->reopened,
        ], $rows);

        return $totals;
    }
}
