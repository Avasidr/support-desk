<?php

namespace App\Http\Requests\Tickets;

class TicketPageRequest extends TicketRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
