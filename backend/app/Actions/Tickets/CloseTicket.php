<?php

namespace App\Actions\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class CloseTicket
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, string $resolution): Ticket
    {
        return $this->workflow->close($actor, $ticket, $resolution);
    }
}
