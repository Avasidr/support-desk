<?php

namespace App\Actions\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class TransferTicket
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, int $departmentId, int $categoryId): Ticket
    {
        return $this->workflow->transfer($actor, $ticket, $departmentId, $categoryId);
    }
}
