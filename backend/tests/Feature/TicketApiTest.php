<?php

namespace Tests\Feature;

use App\Enums\TicketActivityType;
use App\Enums\TicketContentVisibility;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TicketApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $requester;

    private User $agent;

    private User $lead;

    private Department $destination;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->requester = User::factory()->create();
        $this->destination = Department::factory()->create();
        $this->category = Category::factory()->create(['department_id' => $this->destination->id]);
        $this->agent = User::factory()->create();
        $this->lead = User::factory()->create();
        DepartmentSupportMembership::factory()->create(['department_id' => $this->destination->id, 'user_id' => $this->agent->id]);
        DepartmentSupportMembership::factory()->lead()->create(['department_id' => $this->destination->id, 'user_id' => $this->lead->id]);
    }

    private function payload(): array
    {
        return ['subject' => 'Printer 100%_ready', 'description' => 'Public description',
            'destination_department_id' => $this->destination->id, 'category_id' => $this->category->id];
    }

    private function ticket(array $overrides = []): Ticket
    {
        return Ticket::factory()->create($overrides + $this->payload() + [
            'requester_id' => $this->requester->id, 'requester_department_id' => $this->requester->department_id,
        ]);
    }

    public function test_ineligible_assignee_is_calculated_and_filtered_only_within_supervised_destinations(): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = $this->ticket(['assigned_to_id' => $this->agent->id]);
        $detail = '/api/tickets/'.$ticket->public_id;
        $filter = '/api/tickets?assignee_ineligible=1';
        $this->ticket();
        $this->ticket(['assigned_to_id' => $this->agent->id, 'status' => 'CLOSED', 'closed_at' => now(),
            'closed_by_id' => $this->lead->id, 'resolution' => 'Completed']);
        Ticket::factory()->create(['assigned_to_id' => $this->agent->id, 'visibility' => 'ORGANIZATION']);
        $this->actingAs($this->lead)->get($detail)->assertJsonPath('data.assignee_ineligible', false);
        $membership = $this->agent->supportMemberships()->sole();
        foreach ([$membership, $this->agent, $this->destination] as $entity) {
            $entity->forceFill(['is_active' => false])->save();
            $this->actingAs($admin)->get($detail)->assertJsonPath('data.assignee_ineligible', true);
            $this->get($filter)->assertOk()->assertJsonPath('meta.total', 2);
            $this->actingAs($this->lead);
            if ($entity === $this->destination) {
                $this->get($filter)->assertForbidden();
            } else {
                $this->get($filter)->assertOk()->assertJsonPath('meta.total', 1)
                    ->assertJsonPath('data.0.public_id', $ticket->public_id)->assertJsonPath('data.0.assignee_ineligible', true);
            }
            $entity->forceFill(['is_active' => true])->save();
            $this->actingAs($admin)->get($detail)->assertJsonPath('data.assignee_ineligible', false);
        }
        foreach ([$this->agent, $this->requester] as $reader) {
            $this->actingAs($reader)->get($filter)->assertForbidden();
            $this->get($detail)->assertOk()->assertJsonMissingPath('data.assignee_ineligible');
            $this->get('/api/tickets?assigned_to_id='.$this->agent->id)->assertOk()->assertJsonMissingPath('data.0.assignee_ineligible');
        }
    }

    public function test_session_and_public_binding_conceal_private_resources(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id;
        $this->get('/api/tickets')->assertUnauthorized()->assertJsonPath('message', 'Unauthorized');
        $this->get($url)->assertUnauthorized();
        $stranger = User::factory()->create();
        $this->actingAs($stranger);
        $missing = $this->get('/api/tickets/'.Str::ulid())->assertNotFound()->json();
        foreach (['', '/messages', '/activities', '/options/assignees'] as $suffix) {
            $this->get($url.$suffix)->assertNotFound()->assertExactJson($missing);
        }
        $this->postJson($url.'/close', ['resolution' => 'attempt'])->assertNotFound()->assertExactJson($missing);
        $this->actingAs($this->requester)->get('/api/tickets/'.$ticket->id)->assertNotFound();
        $this->patchJson($url, ['status' => 'CLOSED'])->assertMethodNotAllowed();
        $this->assertSame(0, $ticket->activities()->count());
        $this->actingAs(User::factory()->inactive()->create())->get($url)->assertForbidden();
    }

    public function test_creation_and_validation_only_accept_operation_fields(): void
    {
        $this->actingAs($this->requester);
        $before = Ticket::count();
        foreach (['requester_id', 'requester_department_id', 'status', 'assigned_to_id', 'priority', 'metadata', 'public_id'] as $field) {
            $this->postJson('/api/tickets', $this->payload() + [$field => 'unexpected'])
                ->assertUnprocessable()->assertJsonValidationErrors('parameters');
        }
        $this->postJson('/api/tickets?priority=HIGH', $this->payload())->assertUnprocessable();
        $this->post('/api/tickets')->assertUnprocessable()->assertJsonValidationErrors(array_keys($this->payload()));
        $this->assertSame($before, Ticket::count());
        $result = $this->postJson('/api/tickets', $this->payload())->assertCreated()
            ->assertJsonPath('data.status', 'OPEN')->assertJsonPath('data.visibility', 'PRIVATE')
            ->assertJsonPath('data.requester.id', $this->requester->id)->assertJsonPath('data.requester_department.id', $this->requester->department_id)
            ->assertJsonPath('data.actions.comment', true)->assertJsonPath('data.available_statuses', [])
            ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.requester.email');
        $ticket = Ticket::where('public_id', $result->json('data.public_id'))->firstOrFail();
        $result->assertHeader('Location', route('tickets.show', $ticket));
        $this->assertSame(1, $ticket->activities()->count());
        $this->actingAs(User::factory()->create(['department_id' => null]))->postJson('/api/tickets', $this->payload())->assertForbidden();
    }

    public function test_list_search_filters_sort_pagination_and_queue_use_visible_rows(): void
    {
        $first = $this->ticket(['priority' => 'HIGH']);
        $second = $this->ticket(['priority' => 'URGENT']);
        $hidden = $this->ticket(['requester_id' => $this->lead->id, 'assigned_to_id' => $this->lead->id]);
        $this->actingAs($this->requester);
        $filter = ['q' => '100%_', 'requester_id' => $this->requester->id, 'assigned' => '0', 'mine' => '1',
            'destination_department_id' => $this->destination->id, 'requester_department_id' => $this->requester->department_id,
            'category_id' => $this->category->id, 'visibility' => 'PRIVATE', 'status' => 'OPEN',
            'created_from' => now()->toDateString(), 'created_to' => now()->toDateString(),
            'sort' => 'priority', 'direction' => 'asc', 'per_page' => 1];
        $list = '/api/tickets?';
        $this->get($list.http_build_query($filter))->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.public_id', $first->public_id)->assertJsonMissingPath('data.0.description');
        $this->get($list.http_build_query($filter + ['page' => 2]))->assertOk()->assertJsonPath('data.0.public_id', $second->public_id);
        $this->get($list.http_build_query($filter + ['priority' => 'URGENT']))->assertOk()->assertJsonPath('meta.total', 1);
        $this->get($list.'q='.strtolower($second->public_id))->assertOk()->assertJsonPath('meta.total', 1);
        $this->get($list.'q='.$hidden->public_id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->get($list.'assigned_to_id='.$this->lead->id.'&assigned=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->get($list.'manageable=1')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.per_page', 25);
        $this->actingAs($this->agent)->get($list.'manageable=1')->assertOk()->assertJsonPath('meta.total', 2);
        $this->actingAs($this->lead)->get($list.'manageable=1&per_page=100')->assertOk()->assertJsonPath('meta.total', 3);
        foreach (['per_page=101', 'page=0', 'sort=description', 'direction=sideways', 'unknown=1', 'status=BAD',
            'q[]=bad', 'mine=yes', 'created_from=2026-02-31', 'created_from=2026-03-01&created_to=2026-02-01'] as $invalid) {
            $this->get($list.$invalid)->assertUnprocessable();
        }
    }

    public function test_work_queue_excludes_closed_tickets_before_pagination(): void
    {
        $pending = $this->ticket(['status' => 'WAITING_EXTERNAL']);
        $closed = $this->ticket(['status' => 'CLOSED', 'closed_at' => now(), 'closed_by_id' => $this->lead->id,
            'resolution' => 'Completed']);
        $this->actingAs($this->agent)->get('/api/tickets?manageable=1&exclude_closed=1&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.public_id', $pending->public_id);
        $this->get('/api/tickets?manageable=1&status=CLOSED')->assertOk()->assertJsonPath('data.0.public_id', $closed->public_id);
        $this->get('/api/tickets?manageable=1&exclude_closed=1&status=CLOSED')->assertUnprocessable();
        $this->get('/api/tickets?exclude_closed=0')->assertUnprocessable();
    }

    public function test_creation_category_preview_and_ticket_use_the_same_resolved_priority(): void
    {
        $root = $this->category;
        $root->update(['default_priority' => 'HIGH']);
        $child = Category::factory()->childOf($root)->create(['default_priority' => null]);
        $grandchild = Category::factory()->childOf($child)->create(['default_priority' => 'URGENT']);
        $fallback = Category::factory()->create(['department_id' => $this->destination->id, 'default_priority' => null]);
        $url = '/api/tickets/options/categories?destination_department_id='.$this->destination->id;

        $options = $this->actingAs($this->requester)->get($url)->assertOk()->json('data');
        $byId = array_column($options, 'automatic_priority', 'id');
        foreach ([$root->id => 'HIGH', $child->id => 'HIGH', $grandchild->id => 'URGENT', $fallback->id => 'MEDIUM'] as $id => $priority) {
            $this->assertSame($priority, $byId[$id]);
            $response = $this->postJson('/api/tickets', ['category_id' => $id] + $this->payload())
                ->assertCreated()->assertJsonPath('data.priority', $priority)->assertJsonPath('data.visibility', 'PRIVATE');
            $ticket = '/api/tickets/'.$response->json('data.public_id');
            $this->get($ticket)->assertOk()->assertJsonPath('data.priority', $priority);
        }
        $this->actingAs(User::factory()->create(['department_id' => null]))->get($url)->assertForbidden();
    }

    public function test_shared_tickets_include_only_other_requesters_with_a_reader_grant(): void
    {
        $colleague = User::factory()->create(['department_id' => $this->lead->department_id]);
        $department = $this->ticket(['subject' => 'A department', 'visibility' => 'DEPARTMENT',
            'requester_id' => $colleague->id, 'requester_department_id' => $colleague->department_id]);
        $organization = $this->ticket(['subject' => 'B organization', 'visibility' => 'ORGANIZATION']);
        $this->ticket(['visibility' => 'DEPARTMENT']);
        $this->ticket(['visibility' => 'PRIVATE']);
        $this->ticket(['visibility' => 'ORGANIZATION', 'requester_id' => $this->lead->id,
            'requester_department_id' => $this->lead->department_id]);

        $filter = '/api/tickets?shared=1&per_page=1&sort=subject&direction=asc';
        $this->actingAs($this->lead)->get($filter)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.public_id', $department->public_id);
        $this->get($filter.'&page=2')->assertOk()->assertJsonPath('data.0.public_id', $organization->public_id);
        $this->get($filter.'&visibility=PRIVATE')->assertOk()->assertJsonPath('meta.total', 0);
        $this->get($filter.'&mine=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->get('/api/tickets?shared=yes')->assertUnprocessable();
        $admin = User::factory()->admin()->create(['department_id' => null]);
        $this->actingAs($admin)->get($filter)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.public_id', $organization->public_id);
    }

    public function test_notes_counts_activity_metadata_and_reader_rights(): void
    {
        $ticket = $this->ticket(['visibility' => 'DEPARTMENT']);
        $url = '/api/tickets/'.$ticket->public_id;
        $reader = User::factory()->create(['department_id' => $ticket->requester_department_id]);
        $this->actingAs($this->agent);
        $this->postJson($url.'/messages', ['type' => 'INTERNAL', 'body' => 'sensitive phrase'])->assertCreated();
        $this->postJson($url.'/messages', ['body' => 'Public answer'])->assertCreated();
        $this->actingAs($reader)->get($url)->assertOk()->assertJsonPath('data.actions.comment', false);
        $this->postJson($url.'/messages', ['body' => 'Not allowed'])->assertForbidden();
        $this->get($url.'/messages')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.body', 'Public answer')->assertJsonMissingPath('data.0.author.email');
        $entry = TicketActivity::factory()->create(['ticket_id' => $ticket->id, 'visibility' => TicketContentVisibility::PUBLIC,
            'type' => TicketActivityType::CREATED, 'metadata' => ['status' => 'OPEN', 'internal_note' => 'sensitive phrase']]);
        $this->get($url.'/activities')->assertOk()->assertJsonPath('meta.total', 2)->assertDontSee('internal_note')
            ->assertJsonFragment(['id' => $entry->id])->assertDontSee('sensitive phrase');
        $this->get('/api/tickets?q=sensitive')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->requester)->postJson($url.'/messages', ['type' => 'INTERNAL', 'body' => 'Private'])->assertForbidden();
        $this->assertSame(2, $ticket->messages()->count());
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get($url)->assertNotFound();
        $ticket->forceFill(['visibility' => 'ORGANIZATION'])->save();
        $this->get($url)->assertOk()->assertJsonPath('data.actions.add_internal_note', false);
        $this->get($url.'/options/assignees')->assertForbidden();
    }

    public function test_catalogs_apply_admission_hierarchy_and_assignment_rules(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id.'/options';
        $inactiveDestination = Department::factory()->create(['is_active' => false, 'accepts_tickets' => true]);
        $blocked = Category::factory()->create(['department_id' => $this->destination->id, 'is_active' => false]);
        $child = Category::factory()->childOf($blocked)->create();
        $inactive = User::factory()->inactive()->create();
        DepartmentSupportMembership::factory()->create(['department_id' => $this->destination->id, 'user_id' => $inactive->id]);
        $this->actingAs($this->requester)->get('/api/tickets/options/filters')->assertOk()->assertJsonFragment(['URGENT']);
        $this->get('/api/tickets/options/departments')->assertOk()
            ->assertJsonFragment(['id' => $this->destination->id])->assertJsonMissing(['id' => $inactiveDestination->id]);
        $this->get('/api/tickets/options/categories?destination_department_id='.$this->destination->id)
            ->assertOk()->assertJsonFragment(['id' => $this->category->id])->assertJsonMissing(['id' => $child->id]);
        $this->get($url.'/assignees')->assertForbidden();
        $this->actingAs($this->lead)->get($url.'/assignees')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $inactive->id])->assertJsonMissingPath('data.0.email');
        $this->get($url.'/transfer-departments')->assertOk()->assertJsonMissing(['id' => $this->destination->id]);
        $this->get($url.'/transfer-categories?destination_department_id='.$this->destination->id)->assertNotFound();
        $this->destination->update(['accepts_tickets' => false]);
        $this->get('/api/tickets/options/departments')->assertOk()->assertJsonMissing(['id' => $this->destination->id]);
        $this->get('/api/tickets/options/categories?destination_department_id='.$this->destination->id)->assertNotFound();
        $this->get($url.'/categories')->assertOk()->assertJsonFragment(['id' => $this->category->id]);
        $this->destination->update(['is_active' => false]);
        $this->get($url.'/assignees')->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'ADMIN']))->get($url.'/assignees')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_agent_management_requires_an_active_membership_in_each_destination(): void
    {
        $origin = $this->requester->department_id;
        $this->agent->forceFill(['department_id' => $origin])->save();
        $second = Department::factory()->create();
        $inactive = Department::factory()->create();
        DepartmentSupportMembership::factory()->create(['department_id' => $second->id, 'user_id' => $this->agent->id]);
        DepartmentSupportMembership::factory()->create(['department_id' => $inactive->id, 'user_id' => $this->agent->id, 'is_active' => false]);
        $open = $this->ticket(['visibility' => 'ORGANIZATION']);
        $another = Ticket::factory()->create(['destination_department_id' => $second->id, 'visibility' => 'ORGANIZATION']);
        $sameOrigin = Ticket::factory()->create(['requester_id' => $this->requester->id, 'destination_department_id' => $origin, 'visibility' => 'DEPARTMENT']);
        $inactiveMembership = Ticket::factory()->create(['destination_department_id' => $inactive->id, 'visibility' => 'ORGANIZATION']);
        $assignedToPeer = $this->ticket(['visibility' => 'ORGANIZATION', 'assigned_to_id' => $this->lead->id]);
        $url = '/api/tickets/'.$open->public_id;
        $anotherUrl = '/api/tickets/'.$another->public_id;

        $this->actingAs($this->agent)->get('/api/tickets?manageable=1')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['public_id' => $open->public_id])->assertJsonFragment(['public_id' => $another->public_id]);
        foreach ([$sameOrigin, $inactiveMembership, $assignedToPeer] as $readonly) {
            $readonlyUrl = '/api/tickets/'.$readonly->public_id;
            $this->get($readonlyUrl)->assertOk()->assertJsonPath('data.actions.claim', false)
                ->assertJsonPath('data.actions.change_status', false)->assertJsonPath('data.available_statuses', []);
            $this->patchJson($readonlyUrl.'/status', ['status' => 'RECEIVED'])->assertForbidden();
        }

        $this->get($url)->assertOk()->assertJsonPath('data.actions.claim', true);
        $this->post($url.'/claim')->assertNoContent();
        $this->get($url)->assertOk()->assertJsonPath('data.assignee.id', $this->agent->id)
            ->assertJsonPath('data.actions.assign', false)->assertJsonPath('data.actions.unassign', false)
            ->assertJsonPath('data.actions.transfer', false);
        $this->patchJson($url.'/assignment', ['assigned_to_id' => $this->lead->id])->assertForbidden();
        $this->delete($url.'/assignment')->assertForbidden();
        $this->postJson($url.'/transfer', ['destination_department_id' => $second->id, 'category_id' => $another->category_id])->assertForbidden();
        $this->postJson($url.'/messages', ['type' => 'INTERNAL', 'body' => 'Support-only diagnosis'])->assertCreated();

        $membership = $this->agent->supportMemberships()->where('department_id', $this->destination->id)->sole();
        $membership->forceFill(['is_active' => false])->save();
        $this->get($url)->assertOk()->assertJsonPath('data.actions.add_internal_note', false);
        $this->get($url.'/messages')->assertOk()->assertJsonCount(0, 'data');
        $this->get($anotherUrl)->assertOk()->assertJsonPath('data.actions.claim', true);

        $this->actingAs($this->lead)->get($url)->assertOk()->assertJsonPath('data.actions.assign', true);
        $this->get($anotherUrl)->assertOk()->assertJsonPath('data.actions.assign', false);
        $this->patchJson($anotherUrl.'/assignment', ['assigned_to_id' => $this->agent->id])->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get($anotherUrl)->assertOk()
            ->assertJsonPath('data.actions.assign', true)->assertJsonPath('data.actions.claim', false);
        $this->patchJson($anotherUrl.'/assignment', ['assigned_to_id' => $admin->id])->assertUnprocessable()
            ->assertJsonValidationErrors('assigned_to_id');
        $this->patchJson($anotherUrl.'/assignment', ['assigned_to_id' => $this->agent->id])->assertNoContent();
        $this->get($anotherUrl)->assertOk()->assertJsonPath('data.assignee.id', $this->agent->id);
    }

    public function test_status_change_only_auto_assigns_when_it_includes_a_public_support_reply(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id;
        $this->actingAs($this->agent)->patchJson($url.'/status', ['status' => 'RECEIVED'])->assertNoContent();
        $this->get($url)->assertOk()->assertJsonPath('data.assignee', null)->assertJsonPath('data.first_response_at', null);

        $this->patchJson($url.'/status', ['status' => 'IN_PROGRESS', 'body' => 'Support is investigating.'])->assertNoContent();
        $this->get($url)->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.assignee.id', $this->agent->id)->assertJsonPath('data.first_response_at', fn ($value) => is_string($value));
    }

    public function test_commands_recheck_authorization_and_state_and_record_history_atomically(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id;
        $this->actingAs($this->agent)->get($url)->assertOk()->assertJsonPath('data.actions.claim', true)
            ->assertJsonPath('data.available_statuses', ['RECEIVED']);
        $this->post($url.'/claim')->assertNoContent();
        $this->get($url)->assertOk()->assertJsonPath('data.actions.claim', false)->assertJsonPath('data.status', 'RECEIVED');
        $this->patchJson($url.'/assignment', ['assigned_to_id' => $this->agent->id])->assertForbidden();
        $this->actingAs($this->lead)->delete($url.'/assignment')->assertNoContent();
        $this->patchJson($url.'/assignment', ['assigned_to_id' => $this->lead->id])->assertNoContent();
        $this->actingAs($this->agent)->get($url)->assertNotFound();
        $this->actingAs($this->lead);
        $before = $ticket->activities()->count();
        $this->patchJson($url.'/assignment', ['assigned_to_id' => $this->requester->id])->assertUnprocessable();
        $this->patchJson($url.'/status', ['status' => 'WAITING_REQUESTER'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->patchJson($url.'/status', ['status' => 'OPEN', 'body' => 'Rejected'])->assertConflict();
        $this->assertSame($before, $ticket->activities()->count());
        $this->assertSame(0, $ticket->messages()->count());
        $this->patchJson($url.'/status', ['status' => 'WAITING_REQUESTER', 'body' => 'Please confirm'])->assertNoContent();
        $this->patchJson($url.'/priority', ['priority' => 'URGENT'])->assertNoContent();
        $category = Category::factory()->create(['department_id' => $this->destination->id]);
        $this->patchJson($url.'/category', ['category_id' => $category->id])->assertNoContent();
        $this->postJson($url.'/close', ['resolution' => 'Resolved'])->assertNoContent();
        $before = $ticket->activities()->count();
        $this->patchJson($url.'/priority', ['priority' => 'LOW'])->assertConflict()->assertJsonValidationErrors('status');
        $this->assertSame($before, $ticket->activities()->count());
        $this->actingAs($this->requester)->get($url)->assertOk()->assertJsonPath('data.actions.reopen', true)
            ->assertJsonPath('data.actions.comment', false)->assertJsonPath('data.resolution', 'Resolved');
        $this->postJson($url.'/reopen', ['reason' => 'Issue returned'])->assertNoContent();
        $this->postJson($url.'/reopen', ['reason' => 'Duplicate'])->assertConflict();
        $this->get($url)->assertOk()->assertJsonPath('data.status', 'RECEIVED')->assertJsonPath('data.resolution', null);
    }

    public function test_transfer_revokes_old_team_and_preserves_history_for_new_team(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id;
        $destination = Department::factory()->create();
        $category = Category::factory()->create(['department_id' => $destination->id]);
        $next = User::factory()->create();
        DepartmentSupportMembership::factory()->create(['department_id' => $destination->id, 'user_id' => $next->id]);
        $this->actingAs($this->lead)->postJson($url.'/messages', ['type' => 'INTERNAL', 'body' => 'Preserved note'])->assertCreated();
        $this->get($url.'/options/transfer-categories?destination_department_id='.$destination->id)->assertOk()->assertJsonFragment(['id' => $category->id]);
        $this->postJson($url.'/transfer', ['destination_department_id' => $destination->id, 'category_id' => $category->id])->assertNoContent();
        $this->get($url)->assertNotFound();
        $this->get($url.'/messages')->assertNotFound();
        $this->get('/api/tickets?q='.$ticket->public_id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($next)->get($url.'/messages')->assertOk()->assertJsonPath('data.0.body', 'Preserved note');
        $this->actingAs($this->requester)->get($url.'/messages')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_invalid_json_and_unsupported_parameters_do_not_claim_the_ticket(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id.'/claim';
        $this->actingAs($this->agent);
        $origin = ['HTTP_ORIGIN' => 'http://127.0.0.1:5173'];
        $this->call('POST', $url, server: $origin + ['CONTENT_TYPE' => 'application/json'], content: '{')->assertBadRequest();
        $this->call('POST', $url, server: $origin + ['CONTENT_TYPE' => 'text/plain'], content: 'claim')->assertStatus(415);
        $this->postJson($url, ['actor_id' => $this->lead->id])->assertUnprocessable();
        $this->assertNull($ticket->fresh()->assigned_to_id);
        $this->assertSame(0, $ticket->activities()->count());
    }

    public function test_default_page_size_and_literal_search_with_equal_sort_keys(): void
    {
        $this->actingAs($this->requester);
        $time = now()->subMinute();
        $tickets = Ticket::factory()->count(26)->create($this->payload() + [
            'requester_id' => $this->requester->id, 'requester_department_id' => $this->requester->department_id,
            'last_activity_at' => $time, 'created_at' => $time,
        ]);
        $this->ticket(['subject' => 'Printer 100XXready']);
        $url = '/api/tickets?q=100%25_';
        DB::enableQueryLog();
        try {
            $this->get($url)->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26)
                ->assertJsonPath('data.0.public_id', $tickets->last()->public_id);
            $fullPageQueries = count(DB::getQueryLog());
            DB::flushQueryLog();
            $this->get($url.'&page=2')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.public_id', $tickets->first()->public_id);
            $this->assertSame(count(DB::getQueryLog()), $fullPageQueries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_internal_note_does_not_change_reader_timestamp_or_sort_order(): void
    {
        $older = now()->subDays(2)->startOfSecond();
        $newer = now()->subDay()->startOfSecond();
        $ticket = $this->ticket(['created_at' => $older, 'last_activity_at' => $older]);
        $other = $this->ticket(['created_at' => $newer, 'last_activity_at' => $newer]);
        $url = '/api/tickets/'.$ticket->public_id;
        $this->actingAs($this->agent)->postJson($url.'/messages', ['type' => 'INTERNAL', 'body' => 'Support only'])->assertCreated();
        $this->get('/api/tickets?manageable=1')->assertOk()->assertJsonPath('data.0.public_id', $ticket->public_id);
        $this->actingAs($this->requester)->get($url)->assertOk()->assertJsonPath('data.last_activity_at', $older->toJSON());
        $this->get('/api/tickets?mine=1')->assertOk()->assertJsonPath('data.0.public_id', $other->public_id);
        $this->postJson($url.'/messages', ['body' => 'Public update'])->assertCreated();
        $this->get('/api/tickets?mine=1')->assertOk()->assertJsonPath('data.0.public_id', $ticket->public_id);
    }

    public function test_filter_suggestions_only_include_references_from_visible_tickets(): void
    {
        $this->ticket();
        $this->ticket(['requester_id' => $this->lead->id, 'assigned_to_id' => $this->lead->id]);
        $base = '/api/tickets/options/filters/';
        $this->actingAs($this->requester)->get($base.'requester_id')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->requester->id)->assertJsonMissingPath('data.0.email');
        $this->get($base.'assigned_to_id')->assertOk()->assertJsonPath('meta.total', 0);
        $this->get($base.'email')->assertNotFound();
        $this->actingAs($this->lead)->get($base.'requester_id?per_page=1')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_invalid_parameters_on_hidden_and_missing_tickets_have_identical_responses(): void
    {
        $hidden = $this->ticket()->public_id;
        $missing = (string) Str::ulid();
        $this->actingAs(User::factory()->create());
        foreach ([$hidden, $missing] as $id) {
            $url = '/api/tickets/'.$id;
            $this->get($url.'?unknown=1')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
            $this->get($url.'/messages?per_page=101')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
            $this->get($url.'/options/transfer-categories')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
            $this->patchJson($url.'/assignment', ['assigned_to_id' => false])->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        }
    }

    public function test_internal_note_preserves_entire_reader_responses_including_pagination(): void
    {
        $ticket = $this->ticket();
        $url = '/api/tickets/'.$ticket->public_id;
        $this->actingAs($this->requester)->postJson($url.'/messages', ['body' => 'Public question'])->assertCreated();
        $paths = [$url, '/api/tickets?mine=1&per_page=1', $url.'/messages?per_page=1', $url.'/activities',
            '/api/tickets?q=backoffice', '/api/tickets/options/filters/assigned_to_id'];
        $expected = [];
        foreach ($paths as $path) {
            $expected[$path] = $this->get($path)->assertOk()->json();
        }
        $this->actingAs($this->agent)->postJson($url.'/messages', ['type' => 'INTERNAL', 'body' => 'Backoffice follow-up'])->assertCreated();
        $this->actingAs($this->requester);
        foreach ($expected as $path => $json) {
            $this->get($path)->assertOk()->assertExactJson($json);
        }
        $this->get($url)->assertJsonMissingPath('data.updated_at')->assertJsonMissingPath('data.attachments_count')
            ->assertJsonMissingPath('data.messages_count')->assertJsonMissingPath('data.activities_count');
    }

    public function test_date_boundaries_and_literal_search_escape(): void
    {
        $this->actingAs($this->requester);
        $subject = 'Queue !_%';
        foreach (['2024-02-28 23:59:59', '2024-02-29 00:00:00', '2024-02-29 23:59:59', '2024-03-01 00:00:00'] as $date) {
            $this->ticket(['subject' => $subject, 'created_at' => $date.'+00:00']);
        }
        $this->ticket(['subject' => 'Queue !xx', 'created_at' => '2024-02-29 12:00:00+00:00']);
        $query = '/api/tickets?q='.rawurlencode('!_%');
        $this->get($query.'&created_from=2024-02-29&created_to=2024-02-29')->assertOk()->assertJsonPath('meta.total', 2);
        $this->get($query.'&created_from=0001-01-01&created_to=9999-12-31')->assertOk()->assertJsonPath('meta.total', 4);
        foreach (['created_from', 'created_to'] as $field) {
            $this->get($query.'&'.$field.'=0000-01-01')->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->get('/api/tickets?q=%FF')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_json_booleans_cannot_select_numeric_references(): void
    {
        $this->actingAs($this->requester)->postJson('/api/tickets', ['destination_department_id' => true, 'category_id' => true] + $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors(['destination_department_id', 'category_id']);
        $ticket = $this->ticket();
        $this->actingAs($this->lead)->patchJson('/api/tickets/'.$ticket->public_id.'/assignment', ['assigned_to_id' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('assigned_to_id');
        $this->assertSame(0, $ticket->activities()->count());
    }
}
