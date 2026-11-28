<?php

namespace Tests\Unit;

use App\Enums\SupportRole;
use App\Enums\TicketActivityType;
use App\Enums\TicketContentVisibility;
use App\Enums\TicketMessageType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketVisibility;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use Tests\TestCase;

class DomainModelsTest extends TestCase
{
    public function test_ticket_casts_and_public_route_key(): void
    {
        $ticket = new Ticket;
        $ticket->priority = 'HIGH';

        $this->assertSame(TicketStatus::OPEN, $ticket->status);
        $this->assertSame(TicketVisibility::PRIVATE, $ticket->visibility);
        $this->assertSame(TicketPriority::HIGH, $ticket->priority);
        $this->assertSame('HIGH', $ticket->getAttributes()['priority']);
        $this->assertSame('id', $ticket->getKeyName());
        $this->assertSame('public_id', $ticket->getRouteKeyName());
    }

    public function test_user_normalizes_email_and_guards_privileged_attributes(): void
    {
        $user = new User(['email' => '  TEST@Example.com  ']);

        $this->assertSame('test@example.com', $user->email);
        $this->assertSame(UserRole::USER, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->isFillable('role'));
        $this->assertFalse($user->isFillable('is_active'));
        $this->assertFalse($user->isFillable('department_id'));
        $this->assertContains('password', $user->getHidden());
    }

    public function test_support_and_content_casts(): void
    {
        $membership = new DepartmentSupportMembership;
        $membership->role = 'AGENT';
        $category = new Category;
        $category->default_priority = 'URGENT';
        $message = new TicketMessage;
        $message->type = 'INTERNAL';
        $activity = new TicketActivity;
        $activity->type = 'STATUS_CHANGED';
        $activity->visibility = 'SUPPORT';
        $activity->metadata = ['from' => 'OPEN', 'to' => 'RECEIVED'];
        $attachment = new TicketAttachment;
        $attachment->visibility = 'SUPPORT';

        $this->assertSame(SupportRole::AGENT, $membership->role);
        $this->assertSame(TicketPriority::URGENT, $category->default_priority);
        $this->assertSame(TicketMessageType::INTERNAL, $message->type);
        $this->assertSame(TicketActivityType::STATUS_CHANGED, $activity->type);
        $this->assertSame(TicketContentVisibility::SUPPORT, $activity->visibility);
        $this->assertSame('OPEN', $activity->metadata['from']);
        $this->assertSame(TicketContentVisibility::SUPPORT, $attachment->visibility);
        $this->assertContains('storage_path', $attachment->getHidden());
        foreach ([$message, $activity, $attachment] as $model) {
            $this->assertNull($model->getUpdatedAtColumn());
        }
    }

    public function test_relationships_use_expected_foreign_keys(): void
    {
        $ticket = new Ticket;
        $user = new User;
        $department = new Department;
        $category = new Category;
        $message = new TicketMessage;
        $attachment = new TicketAttachment;

        $this->assertSame('requester_id', $ticket->requester()->getForeignKeyName());
        $this->assertSame('assigned_to_id', $ticket->assignee()->getForeignKeyName());
        $this->assertSame('requester_department_id', $ticket->requesterDepartment()->getForeignKeyName());
        $this->assertSame('destination_department_id', $ticket->destinationDepartment()->getForeignKeyName());
        $this->assertSame('assigned_to_id', $user->assignedTickets()->getForeignKeyName());
        $this->assertSame('user_id', $user->supportMemberships()->getForeignKeyName());
        $this->assertSame('destination_department_id', $department->incomingTickets()->getForeignKeyName());
        $this->assertSame('parent_id', $category->children()->getForeignKeyName());
        $this->assertSame('message_id', $message->attachments()->getForeignKeyName());
        $this->assertSame('uploaded_by_id', $attachment->uploadedBy()->getForeignKeyName());
    }
}
