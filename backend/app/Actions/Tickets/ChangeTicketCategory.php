<?php

namespace App\Actions\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class ChangeTicketCategory
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, int $categoryId): Ticket
    {
        return $this->workflow->changeCategory($actor, $ticket, $categoryId);
    }
}
