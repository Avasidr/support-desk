<?php

namespace App\Actions\Tickets;

use App\Enums\TicketMessageType;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;

final class AddTicketMessage
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, string $body, TicketMessageType $type = TicketMessageType::PUBLIC): TicketMessage
    {
        return $this->workflow->addMessage($actor, $ticket, $body, $type);
    }
}
