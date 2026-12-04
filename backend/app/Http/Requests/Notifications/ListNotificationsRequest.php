<?php

namespace App\Http\Requests\Notifications;

use App\Http\Requests\Tickets\TicketPageRequest;

final class ListNotificationsRequest extends TicketPageRequest
{
    public function rules(): array
    {
        return parent::rules() + ['status' => ['sometimes', 'string', 'in:read,unread']];
    }
}
