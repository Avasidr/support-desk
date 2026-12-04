<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'author' => new CatalogItemResource($this->author),
            'type' => $this->type,
            'body' => $this->body,
            'created_at' => $this->created_at,
            'visible_attachments_count' => (int) $this->attachments_count,
        ];
    }
}
