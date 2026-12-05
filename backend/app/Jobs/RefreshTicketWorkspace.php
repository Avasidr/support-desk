<?php

namespace App\Jobs;

use App\Enums\UserRole;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use App\Services\Notifications\PersonalChannel;
use App\Services\Notifications\TicketInbox;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Broadcast;

/** One authenticated account, no ticket identifiers or operation metadata on the wire. */
final class RefreshTicketWorkspace implements ShouldQueue
{
    public int $tries = 4;

    public int $timeout = 20;

    public array $backoff = [5, 30, 120];

    public bool $accessChanged = false;

    public bool $adminsOnly = false;

    public ?int $membershipDepartment = null;

    public function __construct(public int $userId, public ?int $ticketId = null, public array $changes = [], public bool $revoked = false) {}

    public function handle(TicketInbox $inbox, TicketAccess $access): void
    {
        if (! config('ticket_delivery.realtime')) {
            return;
        }
        $user = User::where('is_active', true)->find($this->userId);
        if (! $user) {
            return;
        }
        if ($this->adminsOnly && $user->role !== UserRole::ADMIN) {
            return;
        }
        if ($this->membershipDepartment !== null && ! DepartmentSupportMembership::where('user_id', $user->id)
            ->where('department_id', $this->membershipDepartment)->where('is_active', true)->exists()) {
            return;
        }
        if ($this->ticketId !== null) {
            $ticket = Ticket::find($this->ticketId);
            if (! $ticket) {
                return;
            }
            $allowed = $this->revoked ? ! $access->canManage($user, $ticket)
                : collect($this->changes)->contains(fn ($change) => $inbox->canSee($user, $ticket, $change));
            if (! $allowed) {
                return;
            }
        }
        $channels = PersonalChannel::sessions()->where('user_id', $user->id)->pluck('id')
            ->map(fn ($session) => new PrivateChannel(PersonalChannel::name($user->id, $session, (int) $user->session_version)));
        if ($channels->isNotEmpty()) {
            try {
                $payload = [
                    'scope' => $this->ticketId === null && ! $this->accessChanged ? 'inbox' : 'workspace',
                ];
                if ($this->revoked || $this->accessChanged) {
                    $payload['recheck_access'] = true;
                }
                Broadcast::connection('reverb')->broadcast($channels->all(), 'desk.refresh', $payload);
            } catch (\Exception) {
                // HTTP client exceptions may contain a signed publication URL.
                throw new \RuntimeException('Ticket broadcast failed. Check the configured Reverb service.');
            }
        }
    }
}
