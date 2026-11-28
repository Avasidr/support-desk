<?php

namespace Database\Factories;

use App\Enums\TicketContentVisibility;
use App\Models\Ticket;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

class TicketAttachmentFactory extends Factory
{
    // Metadata only: create the physical file explicitly in storage tests.
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'message_id' => null,
            'uploaded_by_id' => fn (array $attributes) => Ticket::findOrFail($attributes['ticket_id'])->requester_id,
            'visibility' => TicketContentVisibility::PUBLIC,
            'original_name' => 'example.txt',
            'storage_path' => 'tests/'.Str::uuid().'.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 12,
        ];
    }
}
