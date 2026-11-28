<?php

namespace Database\Factories;

use App\Enums\TicketActivityType;
use App\Enums\TicketContentVisibility;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

class TicketActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'actor_id' => null,
            'type' => TicketActivityType::CREATED,
            'visibility' => TicketContentVisibility::PUBLIC,
            'metadata' => ['source' => 'factory'],
        ];
    }
}
