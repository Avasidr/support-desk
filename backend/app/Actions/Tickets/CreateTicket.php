<?php

namespace App\Actions\Tickets;

use App\Enums\TicketVisibility;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class CreateTicket
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, int $departmentId, int $categoryId, string $subject, string $description, TicketVisibility $visibility = TicketVisibility::PRIVATE): Ticket
    {
        return $this->workflow->create($actor, $departmentId, $categoryId, $subject, $description, $visibility);
    }
}
