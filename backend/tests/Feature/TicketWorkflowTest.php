<?php

namespace Tests\Feature;

use App\Actions\Tickets\AddTicketMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\ChangeTicketCategory;
use App\Actions\Tickets\ChangeTicketPriority;
use App\Actions\Tickets\ChangeTicketStatus;
use App\Actions\Tickets\ClaimTicket;
use App\Actions\Tickets\CloseTicket;
use App\Actions\Tickets\CreateTicket;
use App\Actions\Tickets\ReopenTicket;
use App\Actions\Tickets\TransferTicket;
use App\Actions\Tickets\UnassignTicket;
use App\Enums\TicketActivityType as Activity;
use App\Enums\TicketMessageType as MessageType;
use App\Enums\TicketPriority as Priority;
use App\Enums\TicketStatus as Status;
use App\Enums\TicketVisibility;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TicketWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private Department $destination;

    private Category $category;

    private User $requester;

    private User $agent;

    private User $peer;

    private User $lead;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->destination = Department::factory()->create();
        $this->category = Category::factory()->create(['department_id' => $this->destination->id]);
        $this->requester = User::factory()->create();
        $this->agent = User::factory()->create();
        $this->peer = User::factory()->create();
        $this->lead = User::factory()->create();
        foreach ([$this->agent, $this->peer] as $agent) {
            DepartmentSupportMembership::factory()->create(['user_id' => $agent->id, 'department_id' => $this->destination->id]);
        }
        DepartmentSupportMembership::factory()->lead()->create(['user_id' => $this->lead->id, 'department_id' => $this->destination->id]);
        $this->ticket = app(CreateTicket::class)->execute($this->requester, $this->destination->id, $this->category->id, 'Printer problem', 'Printer is offline.');
    }

    private function reject(callable $operation, string $exception, ?string $field = null): void
    {
        try {
            $operation();
            $this->fail('Expected operation to be rejected.');
        } catch (\Throwable $e) {
            if (! $e instanceof $exception) {
                throw $e;
            }
            $this->assertInstanceOf($exception, $e);
            if ($field !== null) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
    }

    public function test_creation_sets_identity_priority_and_history(): void
    {
        $this->category->forceFill(['default_priority' => Priority::HIGH])->save();
        $child = Category::factory()->childOf($this->category)->create(['default_priority' => null]);
        $ticket = app(CreateTicket::class)->execute($this->requester, $this->destination->id, $child->id, 'Access problem', 'Cannot access application.', TicketVisibility::DEPARTMENT);
        $this->assertSame(Status::OPEN, $ticket->status);
        $this->assertSame(Priority::HIGH, $ticket->priority);
        $this->assertSame(TicketVisibility::DEPARTMENT, $ticket->visibility);
        $this->assertEquals($this->requester->id, $ticket->requester_id);
        $this->assertEquals($this->requester->department_id, $ticket->requester_department_id);
        $this->assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i', $ticket->public_id);
        $this->assertSame(Activity::CREATED, $ticket->activities()->sole()->type);
        $this->assertNull($ticket->assigned_to_id);
    }

    public function test_confirming_an_existing_assignment_receives_an_open_ticket(): void
    {
        // The schema also permits imported OPEN tickets with an existing assignee.
        $this->ticket->forceFill(['assigned_to_id' => $this->agent->id])->save();
        $received = app(AssignTicket::class)->execute($this->lead, $this->ticket, $this->agent->id);
        $this->assertSame(Status::RECEIVED, $received->status);
        $this->assertEquals($this->agent->id, $received->assigned_to_id);
        $this->assertSame(0, $received->activities()->where('type', Activity::ASSIGNED)->count());
        $this->assertEquals(['from' => 'OPEN', 'to' => 'RECEIVED'], $received->activities()->where('type', Activity::STATUS_CHANGED)->sole()->metadata);
    }

    public function test_ordinary_status_changes_follow_the_complete_transition_matrix(): void
    {
        $allowed = [
            'OPEN' => ['RECEIVED'],
            'RECEIVED' => ['IN_PROGRESS', 'WAITING_REQUESTER', 'WAITING_EXTERNAL'],
            'IN_PROGRESS' => ['RECEIVED', 'WAITING_REQUESTER', 'WAITING_EXTERNAL'],
            'WAITING_REQUESTER' => ['RECEIVED', 'IN_PROGRESS', 'WAITING_EXTERNAL'],
            'WAITING_EXTERNAL' => ['RECEIVED', 'IN_PROGRESS', 'WAITING_REQUESTER'],
            'CLOSED' => [],
        ];
        foreach (Status::cases() as $from) {
            foreach (Status::cases() as $to) {
                $ticket = Ticket::factory()->create([
                    'requester_id' => $this->requester->id,
                    'destination_department_id' => $this->destination->id,
                    'category_id' => $this->category->id,
                    'assigned_to_id' => $this->lead->id,
                    'status' => $from,
                    'closed_at' => $from === Status::CLOSED ? now() : null,
                    'closed_by_id' => $from === Status::CLOSED ? $this->lead->id : null,
                    'resolution' => $from === Status::CLOSED ? 'Resolved.' : null,
                ]);
                $change = fn () => app(ChangeTicketStatus::class)->execute($this->lead, $ticket, $to, 'Public update.');
                if (in_array($to->value, $allowed[$from->value], true)) {
                    $this->assertSame($to, $change()->status);
                    $this->assertEquals(['from' => $from->value, 'to' => $to->value], $ticket->activities()->sole()->metadata);
                } else {
                    $this->reject($change, ValidationException::class, 'status');
                    $this->assertSame($from, $ticket->fresh()->status);
                    $this->assertSame(0, $ticket->activities()->count());
                    $this->assertSame(0, $ticket->messages()->count());
                }
            }
        }
    }

    public function test_public_timeline_contains_only_the_documented_event_payloads(): void
    {
        $admin = User::factory()->admin()->create();
        $target = Department::factory()->create();
        $category = Category::factory()->create(['department_id' => $target->id]);
        app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'Support eyes only.', MessageType::INTERNAL);
        app(ClaimTicket::class)->execute($this->agent, $this->ticket);
        app(ChangeTicketPriority::class)->execute($this->lead, $this->ticket, Priority::URGENT);
        app(TransferTicket::class)->execute($this->lead, $this->ticket, $target->id, $category->id);
        app(CloseTicket::class)->execute($admin, $this->ticket, 'Public resolution.');
        app(ReopenTicket::class)->execute($this->requester, $this->ticket, 'Public reason.');

        $events = app(TicketAccess::class)->visibleActivities($this->requester, $this->ticket)->orderBy('id')->get();
        $this->assertEquals([
            [Activity::CREATED, ['status' => 'OPEN']],
            [Activity::STATUS_CHANGED, ['from' => 'OPEN', 'to' => 'RECEIVED']],
            [Activity::DEPARTMENT_CHANGED, ['from' => $this->destination->id, 'to' => $target->id]],
            [Activity::STATUS_CHANGED, ['from' => 'RECEIVED', 'to' => 'OPEN']],
            [Activity::CLOSED, ['from' => 'OPEN', 'to' => 'CLOSED', 'resolution' => 'Public resolution.']],
            [Activity::REOPENED, ['from' => 'CLOSED', 'to' => 'RECEIVED', 'reason' => 'Public reason.']],
        ], $events->map(fn ($event) => [$event->type, $event->metadata])->all());
    }

    public function test_creation_rejects_wrong_category_and_inactive_target(): void
    {
        $other = Category::factory()->create();
        $this->reject(fn () => app(CreateTicket::class)->execute($this->requester, $this->destination->id, $other->id, 'Bad category', 'Description'), ValidationException::class, 'category_id');
        $this->destination->update(['accepts_tickets' => false]);
        $this->reject(fn () => app(CreateTicket::class)->execute($this->requester, $this->destination->id, $this->category->id, 'Bad destination', 'Description'), ValidationException::class, 'destination_department_id');
        $this->assertSame(1, Ticket::query()->where('requester_id', $this->requester->id)->count());
    }

    public function test_claim_reloads_ticket_and_rejects_second_claim(): void
    {
        $stale = $this->ticket->fresh();
        $claimed = app(ClaimTicket::class)->execute($this->agent, $this->ticket);
        $this->assertSame(Status::RECEIVED, $claimed->status);
        $this->assertEquals($this->agent->id, $claimed->assigned_to_id);
        $this->assertNull($claimed->first_response_at);
        $this->reject(fn () => app(ClaimTicket::class)->execute($this->peer, $stale), AuthorizationException::class);
        $this->assertEquals($this->agent->id, $this->ticket->fresh()->assigned_to_id);
        $this->assertSame(1, $claimed->activities()->where('type', Activity::ASSIGNED->value)->count());
    }

    public function test_supervisor_assignment_and_unassignment_validate_membership(): void
    {
        $this->reject(fn () => app(AssignTicket::class)->execute($this->agent, $this->ticket, $this->peer->id), AuthorizationException::class);
        $this->reject(fn () => app(AssignTicket::class)->execute($this->lead, $this->ticket, $this->requester->id), ValidationException::class, 'assigned_to_id');
        $assigned = app(AssignTicket::class)->execute($this->lead, $this->ticket, $this->peer->id);
        $this->assertEquals($this->peer->id, $assigned->assigned_to_id);
        $this->assertSame(Status::RECEIVED, $assigned->status);
        $unassigned = app(UnassignTicket::class)->execute($this->lead, $this->ticket);
        $this->assertNull($unassigned->assigned_to_id);
        $this->assertSame(Status::RECEIVED, $unassigned->status);
        $this->assertSame(1, $unassigned->activities()->where('type', Activity::UNASSIGNED->value)->count());
    }

    public function test_public_support_response_claims_and_sets_first_response_only_once(): void
    {
        app(AddTicketMessage::class)->execute($this->requester, $this->ticket, 'More details.');
        $this->assertNull($this->ticket->fresh()->first_response_at);
        app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'Investigating.', MessageType::INTERNAL);
        $this->assertNull($this->ticket->fresh()->first_response_at);
        $this->assertNull($this->ticket->fresh()->assigned_to_id);
        app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'We are working on it.');
        $current = $this->ticket->fresh();
        $this->assertEquals($this->agent->id, $current->assigned_to_id);
        $this->assertSame(Status::RECEIVED, $current->status);
        $this->assertNotNull($current->first_response_at);
        $this->travel(5)->minutes();
        app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'An update.');
        $this->assertTrue($current->first_response_at->equalTo($this->ticket->fresh()->first_response_at));
        $this->assertSame(4, $current->messages()->count());
    }

    public function test_waiting_requester_requires_public_message_and_reply_resumes(): void
    {
        app(ClaimTicket::class)->execute($this->agent, $this->ticket);
        $this->reject(fn () => app(ChangeTicketStatus::class)->execute($this->agent, $this->ticket, Status::WAITING_REQUESTER), ValidationException::class, 'body');
        $this->assertSame(Status::RECEIVED, $this->ticket->fresh()->status);
        $this->assertSame(0, $this->ticket->messages()->count());
        $waiting = app(ChangeTicketStatus::class)->execute($this->agent, $this->ticket, Status::WAITING_REQUESTER, 'Which printer?');
        $this->assertSame(Status::WAITING_REQUESTER, $waiting->status);
        $this->assertSame(MessageType::PUBLIC, $waiting->messages()->sole()->type);
        $this->assertNotNull($waiting->first_response_at);
        app(AddTicketMessage::class)->execute($this->requester, $this->ticket, 'Printer 2.');
        $this->assertSame(Status::RECEIVED, $this->ticket->fresh()->status);
    }

    public function test_invalid_transitions_do_not_write_history(): void
    {
        foreach ([Status::IN_PROGRESS, Status::CLOSED, Status::OPEN] as $status) {
            $this->reject(fn () => app(ChangeTicketStatus::class)->execute($this->agent, $this->ticket, $status), ValidationException::class, 'status');
        }
        $this->assertSame(Status::OPEN, $this->ticket->fresh()->status);
        $this->assertSame(1, $this->ticket->activities()->count());
        $this->assertSame(0, $this->ticket->messages()->count());
    }

    public function test_priority_and_reclassification_require_supervision(): void
    {
        $category = Category::factory()->create(['department_id' => $this->destination->id, 'default_priority' => Priority::LOW]);
        $this->reject(fn () => app(ChangeTicketPriority::class)->execute($this->agent, $this->ticket, Priority::URGENT), AuthorizationException::class);
        app(ChangeTicketPriority::class)->execute($this->lead, $this->ticket, Priority::URGENT);
        $changed = app(ChangeTicketCategory::class)->execute($this->lead, $this->ticket, $category->id);
        $this->assertEquals($category->id, $changed->category_id);
        $this->assertSame(Priority::URGENT, $changed->priority);
        $this->assertSame(3, $changed->activities()->count());
    }

    public function test_transfer_recalculates_priority_and_clears_assignment(): void
    {
        app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'We will transfer it.');
        $first = $this->ticket->fresh()->first_response_at;
        $department = Department::factory()->create();
        $category = Category::factory()->create(['department_id' => $department->id, 'default_priority' => Priority::HIGH]);
        $moved = app(TransferTicket::class)->execute($this->lead, $this->ticket, $department->id, $category->id);
        $this->assertEquals($department->id, $moved->destination_department_id);
        $this->assertEquals($category->id, $moved->category_id);
        $this->assertNull($moved->assigned_to_id);
        $this->assertSame(Status::OPEN, $moved->status);
        $this->assertSame(Priority::HIGH, $moved->priority);
        $this->assertTrue($first->equalTo($moved->first_response_at));
        $this->assertSame(1, $moved->messages()->count());
        $this->reject(fn () => app(ClaimTicket::class)->execute($this->agent, $this->ticket), AuthorizationException::class);
    }

    public function test_close_and_reopen_preserve_history_and_valid_assignment(): void
    {
        $this->reject(fn () => app(CloseTicket::class)->execute($this->agent, $this->ticket, '   '), ValidationException::class, 'resolution');
        $closed = app(CloseTicket::class)->execute($this->agent, $this->ticket, 'Replaced cable.');
        $this->assertSame(Status::CLOSED, $closed->status);
        $this->assertEquals($this->agent->id, $closed->closed_by_id);
        $this->assertEquals($this->agent->id, $closed->assigned_to_id);
        $this->assertNotNull($closed->closed_at);
        $this->assertNull($closed->first_response_at);
        $this->reject(fn () => app(AddTicketMessage::class)->execute($this->requester, $this->ticket, 'Still broken.'), ValidationException::class, 'status');
        $this->reject(fn () => app(ReopenTicket::class)->execute($this->requester, $this->ticket, ''), ValidationException::class, 'reason');
        $reopened = app(ReopenTicket::class)->execute($this->requester, $this->ticket, 'Issue returned.');
        $this->assertSame(Status::RECEIVED, $reopened->status);
        $this->assertEquals($this->agent->id, $reopened->assigned_to_id);
        $this->assertNull($reopened->closed_at);
        $this->assertNull($reopened->closed_by_id);
        $this->assertNull($reopened->resolution);
        $this->assertSame('Replaced cable.', $reopened->activities()->where('type', Activity::CLOSED->value)->sole()->metadata['resolution']);
        $this->assertSame('Issue returned.', $reopened->activities()->where('type', Activity::REOPENED->value)->sole()->metadata['reason']);
    }

    public function test_reopen_clears_inactive_assignee(): void
    {
        app(CloseTicket::class)->execute($this->agent, $this->ticket, 'Resolved.');
        $this->agent->forceFill(['is_active' => false])->save();
        $reopened = app(ReopenTicket::class)->execute($this->requester, $this->ticket, 'Still broken.');
        $this->assertSame(Status::RECEIVED, $reopened->status);
        $this->assertNull($reopened->assigned_to_id);
    }

    public function test_stale_actor_cannot_mutate_after_deactivation(): void
    {
        $stale = $this->agent->fresh();
        $this->agent->forceFill(['is_active' => false])->save();
        $this->reject(fn () => app(ClaimTicket::class)->execute($stale, $this->ticket), AuthorizationException::class);
        $this->assertNull($this->ticket->fresh()->assigned_to_id);
        $this->assertSame(1, $this->ticket->activities()->count());
    }

    public function test_priority_fallback_and_validation_above_a_defined_priority(): void
    {
        $this->category->update(['default_priority' => null]);
        $child = Category::factory()->childOf($this->category)->create(['default_priority' => null]);
        $create = fn () => app(CreateTicket::class)->execute($this->requester, $this->destination->id, $child->id, 'Hierarchy test', 'Description');
        $this->assertSame(Priority::MEDIUM, $create()->priority);
        $child->update(['default_priority' => Priority::URGENT]);
        $this->category->update(['default_priority' => Priority::LOW]);
        $this->assertSame(Priority::URGENT, $create()->priority);
        $this->category->update(['is_active' => false]);
        $this->reject($create, ValidationException::class, 'category_id');
        $this->category->forceFill(['is_active' => true, 'parent_id' => $child->id])->save();
        $this->reject($create, ValidationException::class, 'category_id');
        $this->assertSame(3, Ticket::where('requester_id', $this->requester->id)->count());
    }

    public function test_requester_with_support_membership_retains_requester_message_semantics(): void
    {
        DepartmentSupportMembership::factory()->create(['user_id' => $this->requester->id, 'department_id' => $this->destination->id]);
        app(AddTicketMessage::class)->execute($this->requester, $this->ticket, 'Requester speaking.');
        $current = app(ChangeTicketStatus::class)->execute($this->requester, $this->ticket, Status::RECEIVED, 'More information.');
        $this->assertNull($current->assigned_to_id);
        $this->assertNull($current->first_response_at);
        $this->reject(fn () => app(ChangeTicketStatus::class)->execute($this->agent, $current, Status::WAITING_REQUESTER, '  '), ValidationException::class, 'body');
        $current = app(ChangeTicketStatus::class)->execute($this->agent, $current, Status::WAITING_EXTERNAL);
        $this->assertNull($current->assigned_to_id);
        $this->assertNull($current->first_response_at);
        app(AddTicketMessage::class)->execute($this->requester, $current, 'Another detail.');
        $this->assertSame(Status::WAITING_EXTERNAL, $current->fresh()->status);
        $waiting = app(ChangeTicketStatus::class)->execute($this->agent, $current, Status::WAITING_REQUESTER, 'Can you confirm?');
        $this->assertEquals($this->agent->id, $waiting->assigned_to_id);
        $this->assertNotNull($waiting->first_response_at);
    }

    public function test_admission_is_independent_of_existing_ticket_management(): void
    {
        $other = Department::factory()->create();
        $category = Category::factory()->create(['department_id' => $other->id]);
        foreach ([['accepts_tickets' => false], ['accepts_tickets' => true, 'is_active' => false]] as $settings) {
            $other->update($settings);
            $this->reject(fn () => app(TransferTicket::class)->execute($this->lead, $this->ticket, $other->id, $category->id), ValidationException::class, 'destination_department_id');
            $this->reject(fn () => app(CreateTicket::class)->execute($this->requester, $other->id, $category->id, 'Blocked admission', 'Details'), ValidationException::class, 'destination_department_id');
        }
        $this->assertSame(1, $this->ticket->activities()->count());
        $this->destination->update(['accepts_tickets' => false]);
        $replacement = Category::factory()->childOf($this->category)->create();
        $current = app(ChangeTicketCategory::class)->execute($this->lead, $this->ticket, $replacement->id);
        $this->assertEquals($replacement->id, $current->category_id);
        $admin = User::factory()->admin()->create();
        $this->reject(fn () => app(ClaimTicket::class)->execute($admin, $current), ValidationException::class, 'assigned_to_id');
        $this->destination->update(['is_active' => false]);
        $this->reject(fn () => app(AssignTicket::class)->execute($admin, $current, $this->agent->id), ValidationException::class, 'assigned_to_id');
        $this->reject(fn () => app(ClaimTicket::class)->execute($this->agent, $current), AuthorizationException::class);
        app(AddTicketMessage::class)->execute($admin, $current, 'Global support reply.');
        $current->refresh();
        $this->assertNull($current->assigned_to_id);
        $this->assertNotNull($current->first_response_at);
        $this->assertSame(Status::RECEIVED, $current->status);
    }

    public function test_transfer_changes_access_to_existing_content_even_with_cached_relations(): void
    {
        $this->ticket->forceFill(['visibility' => TicketVisibility::ORGANIZATION])->save();
        $note = app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'Internal handover.', MessageType::INTERNAL);
        $attachment = TicketAttachment::factory()->create(['ticket_id' => $this->ticket->id, 'message_id' => $note->id]);
        $assigned = app(ClaimTicket::class)->execute($this->agent, $this->ticket);
        $activity = $assigned->activities()->where('type', Activity::ASSIGNED)->sole();
        $public = app(AddTicketMessage::class)->execute($this->agent, $assigned, 'Public update.');
        $other = Department::factory()->create();
        $category = Category::factory()->create(['department_id' => $other->id]);
        $newAgent = User::factory()->create();
        DepartmentSupportMembership::factory()->create(['user_id' => $newAgent->id, 'department_id' => $other->id]);
        $access = app(TicketAccess::class);
        $oldQuery = $access->visibleAttachments($this->agent, $assigned);
        foreach ([$note, $activity, $attachment] as $content) {
            $content->load('ticket');
            $this->assertTrue(Gate::forUser($this->agent)->allows('view', $content));
        }
        app(TransferTicket::class)->execute($this->lead, $assigned, $other->id, $category->id);
        $this->assertSame(0, $oldQuery->count());
        foreach ([$note, $activity, $attachment] as $content) {
            $this->assertFalse(Gate::forUser($this->agent)->allows('view', $content));
            $this->assertTrue(Gate::forUser($newAgent)->allows('view', $content));
        }
        $this->assertFalse(Gate::forUser($this->agent)->allows('download', $attachment));
        $this->assertTrue(Gate::forUser($this->agent)->allows('view', $public));
        $this->assertSame(2, $access->visibleMessages($newAgent, $assigned)->count());
        $this->assertSame(1, $access->visibleMessages($this->agent, $assigned)->count());
        $this->assertFalse(Gate::forUser($this->lead)->allows('transfer', $assigned));
        $this->assertFalse(Gate::forUser($this->agent)->allows('viewInternal', $assigned));
        $change = $assigned->activities()->where('type', Activity::DEPARTMENT_CHANGED)->sole()->metadata;
        $this->assertSame($this->destination->id, $change['from']);
        $this->assertSame($other->id, $change['to']);
    }

    public function test_failure_after_writing_message_and_history_rolls_back_whole_response(): void
    {
        $before = $this->ticket->fresh()->getRawOriginal();
        Ticket::updating(static function (): never {
            throw new \RuntimeException('Simulated ticket update failure.');
        });
        try {
            app(AddTicketMessage::class)->execute($this->agent, $this->ticket, 'A response.');
            $this->fail('The simulated failure must escape the transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated ticket update failure.', $exception->getMessage());
        }
        $this->assertSame($before, $this->ticket->fresh()->getRawOriginal());
        $this->assertSame(0, $this->ticket->messages()->count());
        $this->assertSame(Activity::CREATED, $this->ticket->activities()->sole()->type);
    }

    public function test_creation_and_messages_validate_input_without_an_http_request(): void
    {
        $create = fn (string $subject, string $description) => app(CreateTicket::class)->execute(
            $this->requester, $this->destination->id, $this->category->id, $subject, $description
        );
        foreach ([' ab ', str_repeat('é', 181)] as $subject) {
            $this->reject(fn () => $create($subject, 'Details'), ValidationException::class, 'subject');
        }
        foreach ([" \t ", str_repeat('x', 10001)] as $body) {
            $this->reject(fn () => $create('Subject', $body), ValidationException::class, 'description');
            $this->reject(fn () => app(AddTicketMessage::class)->execute($this->requester, $this->ticket, $body), ValidationException::class, 'body');
        }
        $this->reject(fn () => app(AddTicketMessage::class)->execute($this->requester, $this->ticket, 'Internal', MessageType::INTERNAL), AuthorizationException::class);
        $this->requester->forceFill(['department_id' => null])->save();
        $this->reject(fn () => $create('No origin', 'Details'), AuthorizationException::class);
        $this->assertSame(1, Ticket::where('requester_id', $this->requester->id)->count());
        $this->assertSame(0, $this->ticket->messages()->count());
        $this->assertSame(TicketVisibility::PRIVATE, $this->ticket->visibility);
    }

    public function test_only_explicit_reopening_can_modify_a_closed_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $closed = app(CloseTicket::class)->execute($admin, $this->ticket, 'Resolved by administrator.');
        $before = $closed->fresh()->getRawOriginal();
        foreach ([
            fn () => app(ClaimTicket::class)->execute($this->agent, $closed),
            fn () => app(AssignTicket::class)->execute($this->lead, $closed, $this->peer->id),
            fn () => app(UnassignTicket::class)->execute($this->lead, $closed),
            fn () => app(ChangeTicketStatus::class)->execute($this->lead, $closed, Status::RECEIVED),
            fn () => app(ChangeTicketPriority::class)->execute($this->lead, $closed, Priority::HIGH),
            fn () => app(ChangeTicketCategory::class)->execute($this->lead, $closed, $this->category->id),
            fn () => app(TransferTicket::class)->execute($this->lead, $closed, $this->destination->id, $this->category->id),
            fn () => app(AddTicketMessage::class)->execute($this->lead, $closed, 'A note', MessageType::INTERNAL),
            fn () => app(CloseTicket::class)->execute($admin, $closed, 'Again'),
        ] as $mutation) {
            $this->reject($mutation, ValidationException::class, 'status');
        }
        $this->assertSame($before, $closed->fresh()->getRawOriginal());
        $this->assertSame(2, $closed->activities()->count());
        $this->assertSame(0, $closed->messages()->count());
        $reopened = app(ReopenTicket::class)->execute($this->requester, $closed, 'Still affected.');
        $this->reject(fn () => app(ReopenTicket::class)->execute($this->requester, $reopened, 'Again'), ValidationException::class, 'status');
        $access = app(TicketAccess::class);
        foreach ([[Activity::CLOSED, 'resolution'], [Activity::REOPENED, 'reason']] as [$type, $field]) {
            $event = $access->visibleActivities($this->requester, $reopened)->where('type', $type)->sole();
            $this->assertNotEmpty($event->metadata[$field]);
        }
    }
}
