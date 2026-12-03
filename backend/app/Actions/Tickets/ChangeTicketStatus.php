<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class ChangeTicketStatus
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, TicketStatus $next, ?string $publicMessage = null): Ticket
    {
        return $this->workflow->changeStatus($actor, $ticket, $next, $publicMessage);
    }
}
