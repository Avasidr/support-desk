<?php

namespace App\Actions\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class ClaimTicket
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket): Ticket
    {
        return $this->workflow->claim($actor, $ticket);
    }
}
