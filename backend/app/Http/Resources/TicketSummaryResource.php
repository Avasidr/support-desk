<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'subject' => $this->subject,
            'status' => $this->status,
            'priority' => $this->priority,
            'visibility' => $this->visibility,
            'requester' => new CatalogItemResource($this->requester),
            'requester_department' => new CatalogItemResource($this->requesterDepartment),
            'destination_department' => new CatalogItemResource($this->destinationDepartment),
            'category' => new CatalogItemResource($this->category),
            'assignee' => $this->assignee ? new CatalogItemResource($this->assignee) : null,
            'assignee_ineligible' => $this->when($this->assignee_ineligible !== null, $this->assignee_ineligible),
            'created_at' => $this->created_at,
            'last_activity_at' => $this->visible_last_activity_at,
        ];
    }
}
