<?php

namespace Database\Seeders;

use App\Enums\SupportRole;
use App\Enums\TicketActivityType as Activity;
use App\Enums\TicketContentVisibility as Content;
use App\Enums\TicketMessageType as Message;
use App\Enums\TicketPriority as Priority;
use App\Enums\TicketStatus as Status;
use App\Enums\TicketVisibility as Visibility;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is only available in local and testing environments.');
        }

        $password = getenv('SUPPORT_DESK_DEMO_PASSWORD');
        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Set SUPPORT_DESK_DEMO_PASSWORD to a local demo password of at least 12 characters.');
        }

        DB::transaction(function () use ($password): void {
            $departments = [];
            foreach ([
                'it' => ['IT Support', '#2563EB', true],
                'hr' => ['Human Resources', '#9333EA', true],
                'facilities' => ['Facilities', '#059669', true],
                'sales' => ['Sales', '#EA580C', false],
                'operations' => ['Operations', '#475569', false],
            ] as $key => [$name, $color, $accepts]) {
                $departments[$key] = Department::firstOrCreate(
                    ['code' => 'demo-'.$key],
                    ['name' => $name, 'color' => $color, 'accepts_tickets' => $accepts],
                );
            }

            $users = [];
            foreach ([
                'admin' => ['Morgan Admin', 'operations', UserRole::ADMIN, true],
                'requester' => ['Jamie Rivera', 'sales', UserRole::USER, true],
                'colleague' => ['Taylor Brooks', 'sales', UserRole::USER, true],
                'outsider' => ['Casey Wilson', 'operations', UserRole::USER, true],
                'it-agent' => ['Alex Chen', 'it', UserRole::USER, true],
                'it-peer' => ['Robin Patel', 'it', UserRole::USER, true],
                'it-lead' => ['Sam Ellis', 'it', UserRole::USER, true],
                'hr-agent' => ['Jordan Reed', 'hr', UserRole::USER, true],
                'hr-lead' => ['Avery Kim', 'hr', UserRole::USER, true],
                'facilities-agent' => ['Drew Park', 'facilities', UserRole::USER, true],
                'facilities-lead' => ['Riley Stone', 'facilities', UserRole::USER, true],
                'inactive' => ['Cameron Gray', 'it', UserRole::USER, false],
            ] as $key => [$name, $department, $role, $active]) {
                $email = $key.'@example.test';
                $users[$key] = User::where('email', $email)->first() ?? User::factory()->create([
                    'name' => $name, 'email' => $email, 'department_id' => $departments[$department]->id,
                    'role' => $role, 'is_active' => $active, 'password' => $password,
                    'remember_token' => null,
                ]);
            }

            foreach ([
                ['it', 'it-agent', SupportRole::AGENT], ['it', 'it-peer', SupportRole::AGENT],
                ['it', 'it-lead', SupportRole::LEAD], ['hr', 'hr-agent', SupportRole::AGENT],
                ['hr', 'hr-lead', SupportRole::LEAD], ['facilities', 'facilities-agent', SupportRole::AGENT],
                ['facilities', 'facilities-lead', SupportRole::LEAD], ['facilities', 'it-agent', SupportRole::AGENT],
            ] as [$department, $user, $role]) {
                $keys = ['department_id' => $departments[$department]->id, 'user_id' => $users[$user]->id];
                if (! DepartmentSupportMembership::where($keys)->exists()) {
                    DepartmentSupportMembership::factory()->create($keys + ['role' => $role, 'is_active' => true]);
                }
            }

            $catalog = [
                'it' => [
                    ['hardware', 'Hardware', Priority::MEDIUM, 'printer', 'Printer', null, 'Office printer does not respond'],
                    ['software', 'Software', Priority::MEDIUM, 'access', 'Access issue', Priority::HIGH, 'Unable to sign in to the internal portal'],
                    ['network', 'Network', Priority::HIGH, 'outage', 'Network outage', Priority::URGENT, 'Office network is unavailable'],
                ],
                'hr' => [
                    ['payroll', 'Payroll', Priority::HIGH, 'payslip', 'Payslip', null, 'Payslip is missing from the portal'],
                    ['leave', 'Leave', Priority::LOW, 'balance', 'Leave balance', null, 'Question about annual leave balance'],
                    ['documents', 'Documents', Priority::MEDIUM, 'certificate', 'Certificate', null, 'Request for employment certificate'],
                ],
                'facilities' => [
                    ['building', 'Building', Priority::MEDIUM, 'lighting', 'Lighting', Priority::LOW, 'Meeting room lights need replacing'],
                    ['equipment', 'Equipment', Priority::MEDIUM, 'desk', 'Desk equipment', null, 'Desk equipment needs inspection'],
                    ['safety', 'Safety', Priority::HIGH, 'door', 'Access door', Priority::URGENT, 'Office access door is not working'],
                ],
            ];

            $number = 0;
            foreach ($catalog as $department => $entries) {
                foreach ($entries as [$parentCode, $parentName, $parentPriority, $code, $name, $priority, $subject]) {
                    $parentKeys = ['department_id' => $departments[$department]->id, 'code' => $parentCode];
                    $parent = Category::where($parentKeys)->first() ?? Category::factory()->create(
                        $parentKeys + ['name' => $parentName, 'default_priority' => $parentPriority],
                    );
                    $childKeys = ['department_id' => $departments[$department]->id, 'code' => $code];
                    $category = Category::where($childKeys)->first() ?? Category::factory()->create(
                        $childKeys + ['name' => $name, 'default_priority' => $priority, 'parent_id' => $parent->id],
                    );
                    foreach (range(0, 5) as $offset) {
                        $number++;
                        // Reserved deterministic ULIDs make demo ticket creation repeatable.
                        $publicId = sprintf('01J%023d', $number);
                        if (Ticket::where('public_id', $publicId)->exists()) {
                            continue;
                        }
                        $status = Status::cases()[$offset];
                        $requester = $users[['requester', 'colleague', 'outsider'][($offset + intdiv($number - 1, 6)) % 3]];
                        $agent = $users[$department.'-agent'];
                        $visibility = Visibility::cases()[($offset + intdiv($number - 1, 6) * 2) % 3];
                        $created = now()->subDays(($number * 7) % 120 + 1)->subHours(2);
                        $claimed = $created->copy()->addMinutes(5);
                        $response = $created->copy()->addMinutes(15 + ($number % 40));
                        $work = $status === Status::WAITING_REQUESTER ? $response : $response->copy()->addMinutes(5);
                        $last = $status === Status::OPEN ? $created : ($status === Status::RECEIVED ? $response : $work);
                        $closed = $status === Status::CLOSED ? $created->copy()->addHours(2) : null;
                        $resolution = $closed ? 'The support team verified the issue and confirmed the service is working.' : null;
                        $ticket = Ticket::factory()->create([
                            'public_id' => $publicId, 'requester_id' => $requester->id,
                            'requester_department_id' => $requester->department_id,
                            'destination_department_id' => $departments[$department]->id,
                            'category_id' => $category->id, 'assigned_to_id' => $status === Status::OPEN ? null : $agent->id,
                            'subject' => $subject.' #'.$number, 'description' => 'Demo request: '.$subject.'. Please review and advise.',
                            'status' => $status, 'priority' => $category->default_priority ?? $parent->default_priority ?? Priority::MEDIUM,
                            'visibility' => $visibility, 'resolution' => $resolution,
                            'first_response_at' => $status === Status::OPEN ? null : $response,
                            'last_activity_at' => $closed ?? $last, 'closed_at' => $closed,
                            'closed_by_id' => $closed ? $agent->id : null,
                            'created_at' => $created, 'updated_at' => $closed ?? $last,
                        ]);
                        $this->activity($ticket, $requester, Activity::CREATED, Content::PUBLIC, ['priority' => $ticket->priority->value], $created);
                        if ($status === Status::OPEN) {
                            continue;
                        }
                        $this->activity($ticket, $agent, Activity::ASSIGNED, Content::SUPPORT, ['user_id' => $agent->id], $claimed);
                        $this->activity($ticket, $agent, Activity::STATUS_CHANGED, Content::PUBLIC, ['from' => 'OPEN', 'to' => 'RECEIVED'], $claimed);
                        TicketMessage::factory()->create([
                            'ticket_id' => $ticket->id, 'author_id' => $agent->id, 'type' => Message::PUBLIC,
                            'body' => $status === Status::WAITING_REQUESTER ? 'Could you confirm when the issue first occurred?' : 'Thank you for reporting this. We are reviewing your request.',
                            'created_at' => $response,
                        ]);
                        TicketMessage::factory()->create([
                            'ticket_id' => $ticket->id, 'author_id' => $agent->id, 'type' => Message::INTERNAL,
                            'body' => 'Internal demo note: check the relevant support checklist.', 'created_at' => $claimed,
                        ]);
                        if ($status === Status::CLOSED) {
                            $this->activity($ticket, $agent, Activity::STATUS_CHANGED, Content::PUBLIC, ['from' => 'RECEIVED', 'to' => 'IN_PROGRESS'], $work);
                            $this->activity($ticket, $agent, Activity::CLOSED, Content::PUBLIC, ['from' => 'IN_PROGRESS', 'to' => 'CLOSED', 'resolution' => $resolution], $closed);
                        } elseif ($status !== Status::RECEIVED) {
                            $this->activity($ticket, $agent, Activity::STATUS_CHANGED, Content::PUBLIC, ['from' => 'RECEIVED', 'to' => $status->value], $work);
                            if ($status === Status::WAITING_EXTERNAL) {
                                TicketMessage::factory()->create([
                                    'ticket_id' => $ticket->id, 'author_id' => $agent->id, 'type' => Message::INTERNAL,
                                    'body' => 'Waiting for confirmation from an external provider.', 'created_at' => $work,
                                ]);
                            }
                        }
                    }
                }
            }
        });
    }

    private function activity(Ticket $ticket, User $actor, Activity $type, Content $visibility, array $metadata, $at): void
    {
        TicketActivity::factory()->create([
            'ticket_id' => $ticket->id, 'actor_id' => $actor->id, 'type' => $type,
            'visibility' => $visibility, 'metadata' => $metadata, 'created_at' => $at,
        ]);
    }
}
