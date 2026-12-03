<?php

namespace App\Services\Tickets;

use App\Enums\TicketStatus as Status;
use Illuminate\Validation\ValidationException;

final class TicketTransitions
{
    /** Ordinary transitions only: closing, reopening and transfer are separate operations. */
    public function allowed(Status $from): array
    {
        return match ($from) {
            Status::OPEN => [Status::RECEIVED],
            Status::RECEIVED => [Status::IN_PROGRESS, Status::WAITING_REQUESTER, Status::WAITING_EXTERNAL],
            Status::IN_PROGRESS => [Status::RECEIVED, Status::WAITING_REQUESTER, Status::WAITING_EXTERNAL],
            Status::WAITING_REQUESTER => [Status::RECEIVED, Status::IN_PROGRESS, Status::WAITING_EXTERNAL],
            Status::WAITING_EXTERNAL => [Status::RECEIVED, Status::IN_PROGRESS, Status::WAITING_REQUESTER],
            Status::CLOSED => [],
        };
    }

    public function ensure(Status $from, Status $to): void
    {
        if (! in_array($to, $this->allowed($from), true)) {
            throw ValidationException::withMessages(['status' => 'Invalid ticket status transition.']);
        }
    }
}
