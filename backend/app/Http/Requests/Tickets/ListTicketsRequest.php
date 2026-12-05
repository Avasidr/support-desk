<?php

namespace App\Http\Requests\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketVisibility;
use App\Services\Tickets\TicketListing;
use Illuminate\Validation\Rule;

final class ListTicketsRequest extends TicketPageRequest
{
    public function rules(): array
    {
        $id = ['sometimes', 'integer', 'min:1'];
        $date = ['bail', 'sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'];

        return parent::rules() + [
            'q' => ['bail', 'sometimes', 'required', 'string', 'encoding:UTF-8', 'max:180'],
            'status' => ['sometimes', Rule::enum(TicketStatus::class)],
            'exclude_closed' => ['sometimes', 'required', 'in:1', 'prohibits:status'],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
            'visibility' => ['sometimes', Rule::enum(TicketVisibility::class)],
            'requester_department_id' => $id,
            'destination_department_id' => $id,
            'requester_id' => $id,
            'assigned_to_id' => $id,
            'category_id' => $id,
            'assigned' => ['sometimes', 'boolean'],
            'assignee_ineligible' => ['sometimes', 'required', 'in:1'],
            'mine' => ['sometimes', 'boolean'],
            'shared' => ['sometimes', 'boolean'],
            'manageable' => ['sometimes', 'boolean'],
            'created_from' => $date,
            'created_to' => [...$date, Rule::when($this->filled('created_from'), 'after_or_equal:created_from')],
            'sort' => ['sometimes', Rule::in(TicketListing::SORT_FIELDS)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }
}
