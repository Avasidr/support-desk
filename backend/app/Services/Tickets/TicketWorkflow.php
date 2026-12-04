<?php

namespace App\Services\Tickets;

use App\Enums\TicketActivityType as Activity;
use App\Enums\TicketContentVisibility as ContentVisibility;
use App\Enums\TicketMessageType as MessageType;
use App\Enums\TicketPriority as Priority;
use App\Enums\TicketStatus as Status;
use App\Enums\TicketVisibility as Visibility;
use App\Exceptions\TicketStateConflict;
use App\Models\Category;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use App\Services\Authorization\DomainLocks;
use App\Services\Notifications\TicketDelivery;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Shared transactional implementation. Actions expose individual use cases. */
final class TicketWorkflow
{
    public function __construct(
        private TicketAccess $access,
        private TicketPriorityResolver $priorities,
        private TicketTransitions $transitions,
        private TicketDelivery $delivery,
    ) {}

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function text(string $value, string $field, int $min = 1, int $max = 10000): string
    {
        $value = trim($value);
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            $this->fail($field, "Must contain between {$min} and {$max} characters.");
        }

        return $value;
    }

    private function activity(Ticket $ticket, User $actor, Activity $type, array $metadata, ContentVisibility $visibility = ContentVisibility::SUPPORT): void
    {
        $entry = new TicketActivity;
        $entry->forceFill([
            'ticket_id' => $ticket->id, 'actor_id' => $actor->id,
            'type' => $type, 'visibility' => $visibility, 'metadata' => $metadata,
        ]);
        if (! $entry->save()) {
            throw new \RuntimeException('Activity write was cancelled.');
        }
    }

    private function message(Ticket $ticket, User $actor, string $body, MessageType $type): TicketMessage
    {
        $message = new TicketMessage;
        $message->forceFill([
            'ticket_id' => $ticket->id, 'author_id' => $actor->id,
            'type' => $type, 'body' => $this->text($body, 'body'),
        ]);
        if (! $message->save()) {
            throw new \RuntimeException('Message write was cancelled.');
        }

        return $message;
    }

    private function persist(Ticket $ticket): void
    {
        $ticket->last_activity_at = now();
        if (! $ticket->save()) {
            throw new \RuntimeException('Ticket write was cancelled.');
        }
    }

    private function status(Ticket $ticket, User $actor, Status $next): void
    {
        $previous = $ticket->status;
        if ($previous === $next) {
            return;
        }
        $ticket->status = $next;
        $this->activity($ticket, $actor, Activity::STATUS_CHANGED, [
            'from' => $previous->value, 'to' => $next->value,
        ], ContentVisibility::PUBLIC);
    }

    private function activeTicket(Ticket $ticket): void
    {
        if ($ticket->status === Status::CLOSED) {
            throw TicketStateConflict::withMessages(['status' => 'Closed tickets must be reopened before modification.']);
        }
    }

    private function eligible(int $userId, int $departmentId): bool
    {
        return User::eligibleForAssignment($departmentId)->whereKey($userId)->exists();
    }

    private function assignment(Ticket $ticket, User $actor, ?int $assigneeId): void
    {
        $previous = $ticket->assigned_to_id === null ? null : (int) $ticket->assigned_to_id;
        if ($assigneeId !== null && ! $this->eligible($assigneeId, (int) $ticket->destination_department_id)) {
            $this->fail('assigned_to_id', 'Assignee must be an active member of destination support.');
        }
        if ($previous !== $assigneeId) {
            $ticket->assigned_to_id = $assigneeId;
            $this->activity($ticket, $actor, $assigneeId === null ? Activity::UNASSIGNED : Activity::ASSIGNED, [
                'from' => $previous, 'to' => $assigneeId,
            ]);
        }
        if ($assigneeId !== null && $ticket->status === Status::OPEN) {
            $this->status($ticket, $actor, Status::RECEIVED);
        }
    }

    private function autoClaim(Ticket $ticket, User $actor): void
    {
        // Global admins can act without a membership, but cannot be assigned without one.
        if ($ticket->assigned_to_id === null && $this->eligible((int) $actor->id, (int) $ticket->destination_department_id)) {
            $this->assignment($ticket, $actor, (int) $actor->id);
        }
    }

    private function recordSupportResponse(Ticket $ticket, User $actor): void
    {
        $this->autoClaim($ticket, $actor);
        if ($ticket->status === Status::OPEN) {
            $this->status($ticket, $actor, Status::RECEIVED);
        }
        $ticket->first_response_at ??= now();
    }

    private function target(int $departmentId, int $categoryId): Category
    {
        $department = Department::query()->find($departmentId);
        if (! $department || ! $department->is_active || ! $department->accepts_tickets) {
            $this->fail('destination_department_id', 'Department is not accepting tickets.');
        }

        return $this->category($departmentId, $categoryId);
    }

    private function category(int $departmentId, int $categoryId): Category
    {
        $category = Category::query()->find($categoryId);
        if (! $category || (int) $category->department_id !== $departmentId || ! $category->is_active) {
            $this->fail('category_id', 'Category must be active and belong to destination department.');
        }

        return $category;
    }

    /** Lock and reload before checking the policy: never authorize against a stale ticket. */
    private function mutate(User $actor, Ticket $ticket, string $ability, Closure $operation, bool $allowClosed = false, ?int $assigneeId = null, ?int $targetDepartment = null): mixed
    {
        return DB::transaction(function () use ($actor, $ticket, $ability, $operation, $allowClosed, $assigneeId, $targetDepartment) {
            $current = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            DomainLocks::users([$actor->id, $current->assigned_to_id, $assigneeId, $current->requester_id]);
            DomainLocks::departments([$current->destination_department_id, $targetDepartment]);
            $actor = $this->currentActor($actor);
            $decision = Gate::forUser($actor)->inspect($ability, $current);
            if ($decision->denied() && ! $this->access->canView($actor, $current)) {
                $decision->asNotFound();
            }
            $decision->authorize();
            if (! $allowClosed) {
                $this->activeTicket($current);
            }

            $before = $this->delivery->snapshot($current);
            $result = $operation($current, $actor);
            $this->delivery->record($current, $actor, $before);

            return $result;
        }, 3);
    }

    public function create(User $actor, int $departmentId, int $categoryId, string $subject, string $description, Visibility $visibility = Visibility::PRIVATE): Ticket
    {
        return DB::transaction(function () use ($actor, $departmentId, $categoryId, $subject, $description, $visibility) {
            DomainLocks::users([$actor->id]);
            DomainLocks::departments([$departmentId]);
            $actor = $this->currentActor($actor);
            Gate::forUser($actor)->authorize('create', Ticket::class);
            $category = $this->target($departmentId, $categoryId);
            $ticket = new Ticket;
            $ticket->forceFill([
                'requester_id' => $actor->id, 'requester_department_id' => $actor->department_id,
                'destination_department_id' => $departmentId, 'category_id' => $categoryId,
                'subject' => $this->text($subject, 'subject', 3, 180),
                'description' => $this->text($description, 'description', 1, 10000),
                'status' => Status::OPEN, 'priority' => $this->priorities->resolve($category),
                'visibility' => $visibility, 'created_at' => now(),
            ]);
            $this->persist($ticket);
            $this->activity($ticket, $actor, Activity::CREATED, ['status' => Status::OPEN->value], ContentVisibility::PUBLIC);
            $this->delivery->record($ticket, $actor);

            return $ticket;
        }, 3);
    }

    public function registerAttachment(User $actor, Ticket $ticket, ContentVisibility $visibility, ?int $messageId, array $metadata): TicketAttachment
    {
        $ability = $visibility === ContentVisibility::SUPPORT ? 'attachInternal' : 'attach';

        return $this->mutate($actor, $ticket, $ability, function (Ticket $current, User $actor) use ($visibility, $messageId, $metadata) {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$metadata['storage_path']], false);
            if ($messageId !== null) {
                $message = $this->access->visibleMessages($actor, $current)->findOrFail($messageId);
                if ($message->type === MessageType::INTERNAL) {
                    Gate::forUser($actor)->authorize('attachInternal', $current);
                    $visibility = ContentVisibility::SUPPORT;
                }
            }
            $attachment = new TicketAttachment;
            $attachment->forceFill([
                'public_id' => (string) Str::uuid(),
                'ticket_id' => $current->id, 'uploaded_by_id' => $actor->id,
                'message_id' => $messageId, 'visibility' => $visibility,
            ] + $metadata);
            if (! $attachment->save()) {
                throw new \RuntimeException('Attachment write was cancelled.');
            }
            $this->activity($current, $actor, Activity::ATTACHMENT_ADDED, [
                'attachment_id' => $attachment->public_id, 'message_id' => $messageId,
            ], $visibility);
            $this->persist($current);

            return $attachment;
        });
    }

    private function currentActor(User $actor): User
    {
        $current = User::findOrFail($actor->getKey());
        abort_unless((int) $actor->session_version === (int) $current->session_version, 401);

        return $current;
    }

    public function claim(User $actor, Ticket $ticket): Ticket
    {
        return $this->mutate($actor, $ticket, 'claim', function (Ticket $current, User $actor) {
            $this->assignment($current, $actor, (int) $actor->id);
            $this->persist($current);

            return $current;
        });
    }

    public function assign(User $actor, Ticket $ticket, int $assigneeId): Ticket
    {
        return $this->mutate($actor, $ticket, 'assign', function (Ticket $current, User $actor) use ($assigneeId) {
            $this->assignment($current, $actor, $assigneeId);
            $this->persist($current);

            return $current;
        }, assigneeId: $assigneeId);
    }

    public function unassign(User $actor, Ticket $ticket): Ticket
    {
        return $this->mutate($actor, $ticket, 'assign', function (Ticket $current, User $actor) {
            $this->assignment($current, $actor, null);
            $this->persist($current);

            return $current;
        });
    }

    public function addMessage(User $actor, Ticket $ticket, string $body, MessageType $type = MessageType::PUBLIC): TicketMessage
    {
        return $this->mutate($actor, $ticket, $type === MessageType::INTERNAL ? 'addInternalNote' : 'comment', function (Ticket $current, User $actor) use ($body, $type) {
            $message = $this->message($current, $actor, $body, $type);
            if ($type === MessageType::PUBLIC) {
                if ($this->access->isRequester($actor, $current)) {
                    if ($current->status === Status::WAITING_REQUESTER) {
                        $this->status($current, $actor, Status::RECEIVED);
                    }
                } else {
                    // The comment policy already authorized this non-requester as support.
                    $this->recordSupportResponse($current, $actor);
                }
            }
            $this->persist($current);

            return $message;
        });
    }

    public function changeStatus(User $actor, Ticket $ticket, Status $next, ?string $publicMessage = null): Ticket
    {
        return $this->mutate($actor, $ticket, 'changeStatus', function (Ticket $current, User $actor) use ($next, $publicMessage) {
            $this->transitions->ensure($current->status, $next);
            if ($next === Status::WAITING_REQUESTER && $publicMessage === null) {
                $this->fail('body', 'A public message is required when waiting for the requester.');
            }
            if ($publicMessage !== null) {
                $this->message($current, $actor, $publicMessage, MessageType::PUBLIC);
                if (! $this->access->isRequester($actor, $current)) {
                    $this->recordSupportResponse($current, $actor);
                }
            }
            $this->status($current, $actor, $next);
            $this->persist($current);

            return $current;
        });
    }

    private function priority(Ticket $ticket, User $actor, Priority $priority): void
    {
        if ($ticket->priority === $priority) {
            return;
        }
        $previous = $ticket->priority;
        $ticket->priority = $priority;
        $this->activity($ticket, $actor, Activity::PRIORITY_CHANGED, ['from' => $previous->value, 'to' => $priority->value]);
    }

    public function changePriority(User $actor, Ticket $ticket, Priority $priority): Ticket
    {
        return $this->mutate($actor, $ticket, 'changePriority', function (Ticket $current, User $actor) use ($priority) {
            $this->priority($current, $actor, $priority);
            $this->persist($current);

            return $current;
        });
    }

    public function changeCategory(User $actor, Ticket $ticket, int $categoryId): Ticket
    {
        return $this->mutate($actor, $ticket, 'reclassify', function (Ticket $current, User $actor) use ($categoryId) {
            $category = $this->category((int) $current->destination_department_id, $categoryId);
            // Reclassification retains the current priority snapshot; transfer recalculates it.
            $this->priorities->resolve($category);
            if ((int) $current->category_id !== $categoryId) {
                $this->activity($current, $actor, Activity::CATEGORY_CHANGED, ['from' => $current->category_id, 'to' => $categoryId]);
                $current->category_id = $categoryId;
            }
            $this->persist($current);

            return $current;
        });
    }

    public function transfer(User $actor, Ticket $ticket, int $departmentId, int $categoryId): Ticket
    {
        return $this->mutate($actor, $ticket, 'transfer', function (Ticket $current, User $actor) use ($departmentId, $categoryId) {
            if ((int) $current->destination_department_id === $departmentId) {
                $this->fail('destination_department_id', 'Transfer requires a different department.');
            }
            $category = $this->target($departmentId, $categoryId);
            $priority = $this->priorities->resolve($category);
            $this->assignment($current, $actor, null);
            $this->activity($current, $actor, Activity::DEPARTMENT_CHANGED, ['from' => $current->destination_department_id, 'to' => $departmentId], ContentVisibility::PUBLIC);
            $this->activity($current, $actor, Activity::CATEGORY_CHANGED, ['from' => $current->category_id, 'to' => $categoryId]);
            $current->destination_department_id = $departmentId;
            $current->category_id = $categoryId;
            $this->priority($current, $actor, $priority);
            $this->status($current, $actor, Status::OPEN);
            $this->persist($current);

            return $current;
        }, targetDepartment: $departmentId);
    }

    public function close(User $actor, Ticket $ticket, string $resolution): Ticket
    {
        return $this->mutate($actor, $ticket, 'close', function (Ticket $current, User $actor) use ($resolution) {
            $resolution = $this->text($resolution, 'resolution');
            $this->autoClaim($current, $actor);
            $previous = $current->status;
            $current->forceFill(['status' => Status::CLOSED, 'resolution' => $resolution, 'closed_at' => now(), 'closed_by_id' => $actor->id]);
            $this->persist($current);
            $this->activity($current, $actor, Activity::CLOSED, ['from' => $previous->value, 'to' => Status::CLOSED->value, 'resolution' => $resolution], ContentVisibility::PUBLIC);

            return $current;
        });
    }

    public function reopen(User $actor, Ticket $ticket, string $reason): Ticket
    {
        return $this->mutate($actor, $ticket, 'reopen', function (Ticket $current, User $actor) use ($reason) {
            if ($current->status !== Status::CLOSED) {
                throw TicketStateConflict::withMessages(['status' => 'Only closed tickets can be reopened.']);
            }
            $reason = $this->text($reason, 'reason');
            if ($current->assigned_to_id !== null && ! $this->eligible((int) $current->assigned_to_id, (int) $current->destination_department_id)) {
                $this->assignment($current, $actor, null);
            }
            $current->forceFill(['status' => Status::RECEIVED, 'resolution' => null, 'closed_at' => null, 'closed_by_id' => null]);
            $this->persist($current);
            $this->activity($current, $actor, Activity::REOPENED, ['from' => Status::CLOSED->value, 'to' => Status::RECEIVED->value, 'reason' => $reason], ContentVisibility::PUBLIC);

            return $current;
        }, true);
    }
}
