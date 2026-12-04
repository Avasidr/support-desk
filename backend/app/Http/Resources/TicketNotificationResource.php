<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TicketNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->data['kind'],
            'ticket_public_id' => $this->data['public_id'],
            'created_at' => $this->created_at,
            'read_at' => $this->read_at,
        ];
    }
}
