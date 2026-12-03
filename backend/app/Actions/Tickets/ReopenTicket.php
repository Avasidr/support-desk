<?php

namespace App\Actions\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class ReopenTicket
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, string $reason): Ticket
    {
        return $this->workflow->reopen($actor, $ticket, $reason);
    }
}
