<?php

namespace App\Actions\Tickets;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class ChangeTicketPriority
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, TicketPriority $priority): Ticket
    {
        return $this->workflow->changePriority($actor, $ticket, $priority);
    }
}
