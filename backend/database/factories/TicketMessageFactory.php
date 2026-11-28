<?php

namespace Database\Factories;

use App\Enums\TicketMessageType;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

class TicketMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'author_id' => fn (array $attributes) => Ticket::findOrFail($attributes['ticket_id'])->requester_id,
            'type' => TicketMessageType::PUBLIC,
            'body' => fake()->paragraph(),
        ];
    }
}
