<?php

namespace App\Actions\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class AssignTicket
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, int $assigneeId): Ticket
    {
        return $this->workflow->assign($actor, $ticket, $assigneeId);
    }
}
