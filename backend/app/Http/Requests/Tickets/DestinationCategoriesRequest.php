<?php

namespace App\Http\Requests\Tickets;

final class DestinationCategoriesRequest extends TicketRequest
{
    public function rules(): array
    {
        return ['destination_department_id' => ['required', 'integer', 'min:1']];
    }
}
