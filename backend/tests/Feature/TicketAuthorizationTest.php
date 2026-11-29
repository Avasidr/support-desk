<?php

namespace Tests\Feature;

use App\Enums\TicketContentVisibility;
use App\Enums\TicketMessageType;
use App\Enums\TicketVisibility;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class TicketAuthorizationTest extends TestCase
{
    private bool $transactionStarted = false;
    private Department $origin;
    private Department $destination;
    private User $requester;
    private User $colleague;
    private User $outsider;
    private User $agent;
    private User $peer;
    private User $lead;
    private User $admin;
    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'pgsql'
            || DB::selectOne('SELECT current_database() AS name')->name !== 'support_desk_test') {
            throw new \RuntimeException('Authorization tests require support_desk_test.');
        }
        DB::beginTransaction();
        $this->transactionStarted = true;

        $this->origin = Department::factory()->create();
        $this->destination = Department::factory()->create();
        $this->requester = User::factory()->create(['department_id' => $this->origin->id]);
        $this->colleague = User::factory()->create(['department_id' => $this->origin->id]);
        $this->outsider = User::factory()->create();
        $this->agent = User::factory()->create();
        $this->peer = User::factory()->create();
        $this->lead = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        foreach ([$this->agent, $this->peer] as $agent) {
            DepartmentSupportMembership::factory()->create(['user_id' => $agent->id, 'department_id' => $this->destination->id]);
        }
        DepartmentSupportMembership::factory()->lead()->create(['user_id' => $this->lead->id, 'department_id' => $this->destination->id]);
        $this->ticket = $this->makeTicket(TicketVisibility::PRIVATE);
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function makeTicket(TicketVisibility $visibility, ?User $assignee = null): Ticket
    {
        return Ticket::factory()->create([
            'requester_id' => $this->requester->id,
            'requester_department_id' => $this->origin->id,
            'destination_department_id' => $this->destination->id,
            'visibility' => $visibility,
            'assigned_to_id' => $assignee?->id,
        ]);
    }

    public function test_requester_can_read_and_comment_but_cannot_manage_private_ticket(): void
    {
        $gate = Gate::forUser($this->requester);
        foreach (['view', 'comment', 'attach', 'reopen'] as $ability) {
            $this->assertTrue($gate->allows($ability, $this->ticket));
        }
        foreach (['viewInternal', 'addInternalNote', 'attachInternal', 'manage', 'close', 'changeStatus', 'assign', 'transfer', 'reclassify', 'changePriority', 'claim', 'delete'] as $ability) {
            $this->assertFalse($gate->allows($ability, $this->ticket));
        }
        $this->assertFalse(Gate::forUser($this->colleague)->allows('view', $this->ticket));
        $this->assertFalse(Gate::forUser($this->outsider)->allows('view', $this->ticket));
    }

    public function test_visibility_grants_read_only_access(): void
    {
        $department = $this->makeTicket(TicketVisibility::DEPARTMENT);
        $organization = $this->makeTicket(TicketVisibility::ORGANIZATION);
        $this->assertFalse(Gate::forUser($this->outsider)->allows('view', $department));
        foreach ([[$this->colleague, $department], [$this->outsider, $organization]] as [$user, $ticket]) {
            $gate = Gate::forUser($user);
            $this->assertTrue($gate->allows('view', $ticket));
            foreach (['comment', 'attach', 'viewInternal', 'manage', 'reopen'] as $ability) {
                $this->assertFalse($gate->allows($ability, $ticket));
            }
        }
    }

    public function test_agent_can_claim_and_manage_unassigned_ticket_but_not_supervise(): void
    {
        $gate = Gate::forUser($this->agent);
        foreach (['view', 'manage', 'comment', 'viewInternal', 'addInternalNote', 'attachInternal', 'claim', 'changeStatus', 'close'] as $ability) {
            $this->assertTrue($gate->allows($ability, $this->ticket));
        }
        foreach (['assign', 'transfer', 'reclassify', 'changePriority'] as $ability) {
            $this->assertFalse($gate->allows($ability, $this->ticket));
        }
    }

    public function test_agent_cannot_manage_ticket_assigned_to_another_agent(): void
    {
        $ticket = $this->makeTicket(TicketVisibility::PRIVATE, $this->agent);
        $this->assertTrue(Gate::forUser($this->agent)->allows('manage', $ticket));
        $this->assertFalse(Gate::forUser($this->agent)->allows('claim', $ticket));
        $this->assertFalse(Gate::forUser($this->peer)->allows('view', $ticket));
        $public = $this->makeTicket(TicketVisibility::ORGANIZATION, $this->agent);
        $this->assertTrue(Gate::forUser($this->peer)->allows('view', $public));
        $this->assertFalse(Gate::forUser($this->peer)->allows('manage', $public));
        $this->assertFalse(Gate::forUser($this->peer)->allows('viewInternal', $public));
    }

    public function test_lead_and_admin_can_supervise_but_lead_is_department_scoped(): void
    {
        $ticket = $this->makeTicket(TicketVisibility::PRIVATE, $this->agent);
        foreach ([$this->lead, $this->admin] as $user) {
            foreach (['view', 'manage', 'assign', 'transfer', 'reclassify', 'changePriority', 'viewInternal', 'close'] as $ability) {
                $this->assertTrue(Gate::forUser($user)->allows($ability, $ticket));
            }
            $this->assertFalse(Gate::forUser($user)->allows('delete', $ticket));
        }
        $other = Ticket::factory()->create();
        $this->assertFalse(Gate::forUser($this->lead)->allows('manage', $other));
        $this->assertTrue(Gate::forUser($this->admin)->allows('manage', $other));
    }

    public function test_inactive_users_and_memberships_are_denied(): void
    {
        $inactive = User::factory()->admin()->inactive()->create();
        $gate = Gate::forUser($inactive);
        $this->assertFalse($gate->allows('viewAny', Ticket::class));
        $this->assertFalse($gate->allows('create', Ticket::class));
        $this->assertFalse($gate->allows('view', $this->ticket));
        $this->assertFalse($gate->allows('manage', $this->ticket));
        $this->assertFalse(app(TicketAccess::class)->visibleTickets($inactive)->exists());
        $this->agent->supportMemberships()->update(['is_active' => false]);
        $this->assertFalse(Gate::forUser($this->agent)->allows('manage', $this->ticket));
        $this->assertFalse(Gate::forUser($this->agent)->allows('view', $this->ticket));
    }

    public function test_department_activity_controls_support_and_preserves_independent_rights(): void
    {
        $departmentTicket = $this->makeTicket(TicketVisibility::DEPARTMENT);
        $organizationTicket = $this->makeTicket(TicketVisibility::ORGANIZATION);
        $ownTicket = Ticket::factory()->create([
            'requester_id' => $this->agent->id,
            'destination_department_id' => $this->destination->id,
        ]);
        $note = TicketMessage::factory()->create(['ticket_id' => $this->ticket->id, 'type' => TicketMessageType::INTERNAL]);
        $access = app(TicketAccess::class);
        $this->destination->update(['accepts_tickets' => false]);
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->peer->supportMemberships()->update(['is_active' => false]);

        foreach ([true, false, true] as $active) {
            $this->destination->update(['is_active' => $active]);
            foreach ([$this->lead, $this->agent] as $member) {
                $gate = Gate::forUser($member);
                $this->assertSame($active, $gate->allows('manage', $this->ticket));
                $this->assertSame($active, $gate->allows('view', $note));
                $this->assertSame($active, $access->visibleTickets($member)->whereKey($this->ticket->id)->exists());
                Auth::forgetGuards();
                $response = $this->actingAs($member, 'web')->withHeader('Origin', 'http://127.0.0.1:5173')
                    ->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.id', $member->id)
                    ->assertJsonCount($active ? 1 : 0, 'data.support_memberships');
                if ($active) {
                    $response->assertJsonPath('data.support_memberships.0.department_id', $this->destination->id);
                }
            }
            $this->assertFalse(Gate::forUser($this->peer)->allows('manage', $this->ticket));
            $this->assertTrue(Gate::forUser($this->agent)->allows('comment', $ownTicket));
            $this->assertSame($active, Gate::forUser($this->agent)->allows('viewInternal', $ownTicket));
            $this->assertTrue(Gate::forUser($this->requester)->allows('comment', $this->ticket));
            $this->assertFalse(Gate::forUser($this->requester)->allows('view', $note));
            $this->assertTrue(Gate::forUser($this->colleague)->allows('view', $departmentTicket));
            $this->assertTrue(Gate::forUser($this->outsider)->allows('view', $organizationTicket));
            $this->assertTrue(Gate::forUser($this->admin)->allows('manage', $this->ticket));
        }
    }

    public function test_ticket_query_matches_individual_policy_and_preserves_existing_filters(): void
    {
        $tickets = collect([$this->ticket, $this->makeTicket(TicketVisibility::PRIVATE, $this->agent),
            $this->makeTicket(TicketVisibility::DEPARTMENT), $this->makeTicket(TicketVisibility::ORGANIZATION)]);
        foreach ([$this->requester, $this->colleague, $this->outsider, $this->agent, $this->peer, $this->lead, $this->admin] as $user) {
            $query = app(TicketAccess::class)->visibleTickets($user, Ticket::query()->whereIn('id', $tickets->pluck('id')->all()));
            $actual = $query->pluck('id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $expected = $tickets->filter(fn (Ticket $ticket) => Gate::forUser($user)->allows('view', $ticket))
                ->map(fn (Ticket $ticket) => (string) $ticket->id)->sort()->values()->all();
            $this->assertSame($expected, $actual);
        }
        $this->assertFalse(app(TicketAccess::class)->visibleTickets($this->outsider, Ticket::query()->where('id', $this->ticket->id))->exists());
    }

    public function test_internal_content_and_attachments_never_leak_to_readers(): void
    {
        $ticket = $this->makeTicket(TicketVisibility::ORGANIZATION);
        $public = TicketMessage::factory()->create(['ticket_id' => $ticket->id]);
        $internal = TicketMessage::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $this->agent->id, 'type' => TicketMessageType::INTERNAL]);
        $activity = TicketActivity::factory()->create(['ticket_id' => $ticket->id]);
        $restricted = TicketActivity::factory()->create(['ticket_id' => $ticket->id, 'visibility' => TicketContentVisibility::SUPPORT]);
        $attachment = TicketAttachment::factory()->create(['ticket_id' => $ticket->id, 'message_id' => $public->id]);
        $secret = TicketAttachment::factory()->create(['ticket_id' => $ticket->id, 'visibility' => TicketContentVisibility::SUPPORT]);
        $mislabelled = TicketAttachment::factory()->create(['ticket_id' => $ticket->id, 'message_id' => $internal->id]);
        $access = app(TicketAccess::class);
        foreach ([$this->requester, $this->colleague, $this->outsider] as $user) {
            $gate = Gate::forUser($user);
            foreach ([$public, $activity, $attachment] as $content) {
                $this->assertTrue($gate->allows('view', $content));
            }
            foreach ([$internal, $restricted, $secret, $mislabelled] as $content) {
                $this->assertFalse($gate->allows('view', $content));
            }
            $this->assertFalse($gate->allows('download', $mislabelled));
            $this->assertEquals([$public->id], $access->visibleMessages($user, $ticket)->pluck('id')->all());
            $this->assertEquals([$activity->id], $access->visibleActivities($user, $ticket)->pluck('id')->all());
            $this->assertEquals([$attachment->id], $access->visibleAttachments($user, $ticket)->pluck('id')->all());
        }
        $this->assertTrue(Gate::forUser($this->agent)->allows('download', $mislabelled));
        $this->assertSame(3, $access->visibleAttachments($this->agent, $ticket)->count());
        $this->assertFalse($access->visibleMessages($this->outsider, $this->ticket)->exists());
    }
}
