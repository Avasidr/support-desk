<?php

namespace App\Services\Notifications;

use App\Jobs\RefreshTicketWorkspace;
use App\Jobs\SendTicketMail;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use LogicException;

final class TicketDelivery
{
    public function __construct(private TicketInbox $inbox, private TicketRecipients $recipients, private TicketAccess $access) {}

    /** The caller holds the ticket row lock. Other workflow writers cannot interleave their history. */
    public function snapshot(Ticket $ticket): array
    {
        $managers = [];
        foreach ($this->onlineUsers() as $user) {
            if ($this->access->canManage($user, $ticket)) {
                $managers[] = $user->id;
            }
        }

        return [$ticket->activities()->max('id') ?? 0, $ticket->messages()->max('id') ?? 0, $managers];
    }

    private function onlineUsers()
    {
        return config('ticket_delivery.realtime')
            ? User::where('is_active', true)->whereIn('id', PersonalChannel::sessions()->select('user_id'))->get()
            : collect();
    }

    public function record(Ticket $ticket, User $actor, array $before = [0, 0, []]): void
    {
        [$activityId, $messageId, $previousManagers] = $before;
        $changes = [];
        foreach ($ticket->activities()->where('id', '>', $activityId)->get() as $activity) {
            if ($activity->type->value === 'ATTACHMENT_ADDED') {
                $attachment = TicketAttachment::where('ticket_id', $ticket->id)->where('public_id', $activity->metadata['attachment_id'])->firstOrFail();
                $changes[] = new TicketChange($attachment->visibility->value === 'PUBLIC' ? 'PUBLIC_ATTACHMENT' : 'INTERNAL_ATTACHMENT',
                    'attachment', $attachment->id, attachmentActivity: $activity->id);
            } else {
                $changes[] = TicketChange::activity($activity);
            }
        }
        foreach ($ticket->messages()->where('id', '>', $messageId)->get() as $message) {
            $changes[] = TicketChange::message($message);
        }
        if (! $changes) {
            return;
        }

        usort($changes, fn ($a, $b) => $b->precedence() <=> $a->precedence());
        $candidates = User::where('is_active', true)->where(function ($query) use ($ticket) {
            $query->whereKey($ticket->requester_id)->orWhereIn('id', User::eligibleForAssignment($ticket->destination_department_id)->select('id'));
        })->where('id', '<>', $actor->id)->get();
        foreach ($candidates as $user) {
            foreach ($changes as $change) {
                $audience = $this->recipients->audience($user, $ticket, $actor, $change);
                if ($audience && $this->inbox->canSee($user, $ticket, $change)) {
                    $id = (string) Str::uuid();
                    $notice = $user->notifications()->create([
                        'id' => $id, 'type' => TicketInbox::TYPE,
                        'data' => ['kind' => $change->kind, 'source' => $change->source, 'source_id' => $change->id,
                            'ticket_id' => $ticket->id, 'activity_id' => $change->attachmentActivity, 'department_id' => $ticket->destination_department_id,
                            'public_id' => $ticket->public_id, 'audience' => $audience],
                    ]);
                    if (! $notice->exists) {
                        throw new LogicException('Ticket notification write was cancelled.');
                    }
                    if ($change->sendsMail() && config('ticket_delivery.mail')) {
                        self::enqueue(new SendTicketMail($user->id, $id));
                    }
                    break;
                }
            }
        }

        foreach ($this->onlineUsers() as $user) {
            if (in_array($user->id, $previousManagers, true) && ! $this->access->canManage($user, $ticket)) {
                self::enqueue(new RefreshTicketWorkspace($user->id, $ticket->id, revoked: true));

                continue;
            }
            $visible = array_values(array_filter($changes, fn ($change) => $this->inbox->canSee($user, $ticket, $change)));
            if ($visible) {
                self::enqueue(new RefreshTicketWorkspace($user->id, $ticket->id, $visible));
            }
        }
    }

    public static function enqueue(ShouldQueue $job): void
    {
        if (config('queue.connections.ticket-delivery.after_commit') !== false) {
            throw new LogicException('Ticket jobs must be inserted before commit.');
        }
        $queue = Queue::connection('ticket-delivery');
        if (! $queue instanceof DatabaseQueue || $queue->getDatabase() !== DB::connection()
            || DB::connection()->getDriverName() !== 'pgsql' || DB::transactionLevel() < 1) {
            throw new LogicException('Ticket delivery requires the active PostgreSQL writer transaction.');
        }
        if (! $queue->push($job)) {
            throw new LogicException('A durable job ID is required before committing the ticket.');
        }
    }
}
