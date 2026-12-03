<?php

namespace App\Http\Requests\Tickets;

use App\Enums\TicketMessageType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketVisibility;
use Illuminate\Validation\Rule;

final class TicketOperationRequest extends TicketRequest
{
    public function rules(): array
    {
        $id = ['bail', 'required', 'numeric', 'integer', 'min:1'];
        $text = ['required', 'string', 'max:10000'];
        $target = ['destination_department_id' => $id, 'category_id' => $id];

        return match ($this->route()->getName()) {
            'tickets.store' => $target + [
                'subject' => ['required', 'string', 'min:3', 'max:180'],
                'description' => $text,
                'visibility' => ['sometimes', Rule::enum(TicketVisibility::class)],
            ],
            'tickets.messages.store' => ['body' => $text, 'type' => ['sometimes', Rule::enum(TicketMessageType::class)]],
            'tickets.assign' => ['assigned_to_id' => $id],
            'tickets.status' => ['status' => ['required', Rule::enum(TicketStatus::class)], 'body' => ['sometimes', ...$text]],
            'tickets.priority' => ['priority' => ['required', Rule::enum(TicketPriority::class)]],
            'tickets.category' => ['category_id' => $id],
            'tickets.transfer' => $target,
            'tickets.close' => ['resolution' => $text],
            'tickets.reopen' => ['reason' => $text],
        };
    }
}
