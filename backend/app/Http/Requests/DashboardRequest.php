<?php

namespace App\Http\Requests;

use App\Http\Requests\Tickets\TicketRequest;
use Illuminate\Validation\Rule;

final class DashboardRequest extends TicketRequest
{
    public function rules(): array
    {
        $date = ['bail', 'sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'];

        return [
            'department_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'from' => $date,
            'to' => [...$date, Rule::when($this->filled('from'), 'after_or_equal:from')],
        ];
    }
}
