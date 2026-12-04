<?php

namespace Tests\Feature;

use App\Enums\TicketContentVisibility;
use App\Enums\TicketMessageType;
use App\Models\Category;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class DashboardMetricsTest extends TestCase
{
    use DatabaseTransactions;

    private User $requester;

    private User $lead;

    private User $agent;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-03 12:00:00 UTC'));
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        [$this->requester, $this->lead, $this->agent] = User::factory()->count(3)->create();
        $this->category = Category::factory()->create();
        DepartmentSupportMembership::factory()->lead()->create(['user_id' => $this->lead->id, 'department_id' => $this->category->department_id]);
        DepartmentSupportMembership::factory()->create(['user_id' => $this->agent->id, 'department_id' => $this->category->department_id]);
    }

    private function ticket(array $values = []): Ticket
    {
        return Ticket::factory()->create($values + ['requester_id' => $this->requester->id,
            'category_id' => $this->category->id, 'destination_department_id' => $this->category->department_id,
            'created_at' => '2026-03-01 00:00:00+00']);
    }

    private function event(Ticket $ticket, string $type, string $at, string $visibility = 'PUBLIC'): void
    {
        TicketActivity::factory()->create(['ticket_id' => $ticket->id, 'type' => $type, 'created_at' => Carbon::parse($at)->utc(), 'visibility' => $visibility]);
    }

    public function test_snapshot_uses_only_the_current_authorized_creation_cohort(): void
    {
        $this->ticket(['status' => 'WAITING_REQUESTER', 'priority' => 'URGENT', 'assigned_to_id' => $this->agent->id,
            'first_response_at' => '2026-03-01 00:01:00+00']);
        $this->ticket(['status' => 'CLOSED', 'assigned_to_id' => $this->agent->id, 'closed_by_id' => $this->lead->id,
            'closed_at' => '2026-03-02 00:00:00+00', 'resolution' => 'Resolved', 'first_response_at' => '2026-03-01 00:02:00+00']);
        $this->ticket(['created_at' => '2026-03-01 23:59:59+00']);
        $this->ticket(['created_at' => '2026-03-02 00:00:00+00']);
        $url = '/api/dashboard/department/summary?from=2026-03-01&to=2026-03-01&department_id='.$this->category->department_id;
        $data = $this->actingAs($this->lead)->get($url)->assertOk()->json('data');
        $this->assertSame([3, 1, 1, 1, 2, 1], array_map(fn ($k) => $data[$k], ['total', 'open', 'pending', 'closed', 'assigned', 'unassigned']));
        $this->assertSame($data['total'], array_sum($data['by_status']));
        $this->assertSame($data['total'], array_sum($data['by_priority']));
        $this->assertSame(1, $data['by_priority']['URGENT']);
        $this->assertSame([2, 90, 1, 216000, 216000], array_map(fn ($k) => $data[$k], ['first_response_samples', 'mean_first_response_seconds', 'pending_age_samples', 'mean_pending_age_seconds', 'oldest_pending_age_seconds']));
        $this->assertSame([['id' => $this->agent->id, 'name' => $this->agent->name, 'count' => 1]], $data['workload']);
        $this->assertSame(3, $data['by_category'][0]['count']);
        $this->assertSame($this->category->id, $data['by_category'][0]['id']);
        $this->assertSame(3, $data['by_department'][0]['count']);
        $this->assertSame($this->category->department_id, $data['by_department'][0]['id']);
        $this->get($url.'&extra=1')->assertUnprocessable();
    }

    public function test_history_counts_cycles_before_filtering_dates_and_counts_distinct_reopened_tickets(): void
    {
        $ticket = $this->ticket();
        $this->event($ticket, 'CREATED', '2026-03-01 00:00:00+00');
        $this->event($ticket, 'CLOSED', '2026-03-01 23:30:00+00');
        $this->event($ticket, 'REOPENED', '2026-03-01 23:50:00+00');
        $this->event($ticket, 'CLOSED', '2026-03-02 01:00:00+01');
        $this->event($ticket, 'REOPENED', '2026-03-02 00:00:00+00');
        $this->event($ticket, 'CLOSED', '2026-03-02 00:30:00+00');
        $this->event($ticket, 'REOPENED', '2026-03-02 23:59:59+00');
        $this->event($ticket, 'CLOSED', '2026-03-03 00:00:00+00');
        $incomplete = $this->ticket(['created_at' => '2026-03-02 09:00:00+00']);
        $this->event($incomplete, 'CLOSED', '2026-03-02 10:00:00+00');
        $url = '/api/dashboard/personal/history?from=2026-03-02&to=2026-03-02';
        $expected = $this->actingAs($this->requester)->get($url)->assertOk()
            ->assertJsonPath('data.created', 1)->assertJsonPath('data.closed', 3)
            ->assertJsonPath('data.reopened', 2)->assertJsonPath('data.reopened_tickets', 1)
            ->assertJsonPath('data.resolution_samples', 2)->assertJsonPath('data.mean_resolution_seconds', 1200)
            ->assertJsonPath('data.days', [['date' => '2026-03-02', 'created' => 1, 'closed' => 3, 'reopened' => 2]])->json();
        $this->event($ticket, 'REOPENED', '2026-03-02 01:00:00+00', 'SUPPORT');
        $this->assertSame($expected, $this->get($url)->assertOk()->json());
    }

    public function test_operational_scopes_exclude_readable_tickets_outside_current_duty(): void
    {
        $this->ticket();
        $this->ticket(['assigned_to_id' => $this->lead->id, 'visibility' => 'ORGANIZATION']);
        $other = Category::factory()->create();
        $this->ticket(['category_id' => $other->id, 'destination_department_id' => $other->department_id, 'visibility' => 'ORGANIZATION']);
        $admin = User::factory()->admin()->create();
        $this->get('/api/dashboard/global/summary')->assertUnauthorized();
        foreach (['summary' => 'total', 'history' => 'created'] as $view => $count) {
            $url = '/api/dashboard/department/'.$view;
            $this->actingAs($this->requester)->get($url)->assertForbidden();
            $this->get('/api/dashboard/global/'.$view)->assertForbidden();
            $personal = $this->get('/api/dashboard/personal/'.$view)->assertOk()->assertJsonPath('data.'.$count, 3);
            $this->assertArrayNotHasKey('workload', $personal->json('data'));
            $this->actingAs($this->agent)->get($url)->assertOk()->assertJsonPath('data.'.$count, 1);
            $this->get('/api/dashboard/personal/'.$view)->assertOk()->assertJsonPath('data.'.$count, 0);
            $this->get($url.'?department_id='.$other->department_id)->assertOk()->assertJsonPath('data.'.$count, 0);
            $this->actingAs($this->lead)->get($url)->assertOk()->assertJsonPath('data.'.$count, 2);
            $this->actingAs($admin)->get('/api/dashboard/global/'.$view.'?department_id='.$other->department_id)
                ->assertOk()->assertJsonPath('data.'.$count, 1);
        }
        $this->agent->supportMemberships()->update(['is_active' => false]);
        $this->actingAs($this->agent)->get('/api/dashboard/department/history')->assertForbidden();
        $this->category->department->update(['is_active' => false]);
        $this->actingAs($this->lead)->get('/api/dashboard/department/summary')->assertForbidden();
        $admin->forceFill(['is_active' => false])->save();
        $this->actingAs($admin)->get('/api/dashboard/global/summary')->assertForbidden();
    }

    public function test_transfer_moves_current_portfolio_and_does_not_add_lifecycle_events(): void
    {
        $ticket = $this->ticket();
        $this->event($ticket, 'CREATED', '2026-03-01 00:00:00+00');
        $this->event($ticket, 'CLOSED', '2026-03-01 03:00:00+00');
        $this->event($ticket, 'REOPENED', '2026-03-01 05:00:00+00');
        $target = Category::factory()->create();
        $targetLead = User::factory()->create();
        DepartmentSupportMembership::factory()->lead()->create(['user_id' => $targetLead->id, 'department_id' => $target->department_id]);
        app(TicketWorkflow::class)->transfer($this->lead, $ticket, $target->department_id, $target->id);
        $url = '/api/dashboard/department/history';
        $this->actingAs($this->lead)->get($url)->assertOk()->assertJsonPath('data.days', []);
        $this->actingAs($targetLead)->get($url)->assertOk()->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.closed', 1)->assertJsonPath('data.reopened_tickets', 1);
        $this->get($url.'?department_id='.$this->category->department_id)->assertOk()->assertJsonPath('data.days', []);
    }

    public function test_internal_note_and_its_attachment_leave_personal_statistics_unchanged(): void
    {
        $ticket = $this->ticket();
        $this->actingAs($this->requester);
        $summary = '/api/dashboard/personal/summary';
        $history = '/api/dashboard/personal/history';
        $before = $this->get($summary)->assertOk();
        $this->assertStringContainsString('no-store', $before->headers->get('Cache-Control'));
        $events = $this->get($history)->assertOk()->json();
        $workflow = app(TicketWorkflow::class);
        $note = $workflow->addMessage($this->lead, $ticket, 'Internal timing', TicketMessageType::INTERNAL);
        $workflow->registerAttachment($this->lead, $ticket, TicketContentVisibility::SUPPORT, $note->id, [
            'storage_path' => str_repeat('a', 64), 'original_name' => 'internal.txt', 'mime_type' => 'text/plain', 'size_bytes' => 1,
        ]);
        $this->assertSame($before->json(), $this->get($summary)->assertOk()->json());
        $this->assertSame($events, $this->get($history)->assertOk()->json());
    }

    public function test_null_dates_empty_populations_and_invalid_filters(): void
    {
        $ticket = $this->ticket(['status' => 'WAITING_EXTERNAL']);
        Ticket::whereKey($ticket->id)->update(['created_at' => null]);
        $summary = '/api/dashboard/personal/summary';
        $this->actingAs($this->requester)->get($summary)->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.pending_age_samples', 0)->assertJsonPath('data.mean_pending_age_seconds', null)
            ->assertJsonPath('data.mean_first_response_seconds', null);
        $this->get($summary.'?from=2026-03-01')->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.by_department', []);
        $this->get('/api/dashboard/personal/history')->assertOk()->assertJsonPath('data.days', [])
            ->assertJsonPath('data.reopened_tickets', 0)->assertJsonPath('data.mean_resolution_seconds', null);
        foreach (['from=2026-02-30', 'from=2026-03-03&to=2026-03-02', 'department_id=0', 'from=0000-01-01', 'status=CLOSED'] as $invalid) {
            $this->get($summary.'?'.$invalid)->assertUnprocessable();
        }
        $this->get('/api/dashboard/unknown/summary')->assertNotFound();
    }
}
