<?php

namespace App\Services\Notifications;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

final class TicketInbox
{
    public const TYPE = 'support-desk.ticket.v1';

    public function __construct(private TicketAccess $access, private TicketRecipients $recipients) {}

    /** Apply ownership, current duty and content visibility before any aggregate, write or pagination. */
    public function visible(User $user): Builder
    {
        $field = static fn (string $name) => DB::raw("(notifications.data::jsonb->>'{$name}')");
        $ticket = DB::raw("((notifications.data::jsonb->>'ticket_id')::bigint)");
        $source = DB::raw("((notifications.data::jsonb->>'source_id')::bigint)");

        return DatabaseNotification::query()->where('type', self::TYPE)
            ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
            ->whereIn('notifiable_id', User::whereKey($user->id)->where('is_active', true)->select('id'))
            ->where(function ($roles) use ($field, $ticket, $user) {
                foreach ($this->recipients->currentTickets($user) as $audience => $query) {
                    $roles->orWhere(fn ($q) => $q->where($field('audience'), $audience)
                        ->whereIn($ticket, $query->select('tickets.id')));
                }
            })
            ->where(function ($sources) use ($user, $source, $field, $ticket) {
                $activity = DB::raw("((notifications.data::jsonb->>'activity_id')::bigint)");
                foreach ($this->sourceQueries($user, $activity) as $name => $query) {
                    $sources->orWhere(fn ($q) => $q->where($field('source'), $name)
                        ->whereIn($source, $query->whereColumn('ticket_id', $ticket)->select('id')));
                }
            });
    }

    private function sourceQueries(User $user, int|Expression|null $attachmentActivity): array
    {
        $history = $this->access->visibleActivities($user)->where('ticket_activities.id', $attachmentActivity)
            ->where('type', 'ATTACHMENT_ADDED')->whereColumn('ticket_activities.ticket_id', 'ticket_attachments.ticket_id');

        return [
            'message' => $this->access->visibleMessages($user),
            'activity' => $this->access->visibleActivities($user),
            'attachment' => $this->access->visibleAttachments($user)->whereExists($history->selectRaw('1')->toBase()),
        ];
    }

    public function canSee(User $user, Ticket $ticket, TicketChange $change): bool
    {
        return $this->sourceQueries($user, $change->attachmentActivity)[$change->source]
            ->where('ticket_id', $ticket->id)->whereKey($change->id)->exists();
    }
}
