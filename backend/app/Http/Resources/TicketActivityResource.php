<?php

namespace App\Http\Resources;

use App\Enums\TicketActivityType as Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class TicketActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fields = match ($this->type) {
            Activity::ATTACHMENT_ADDED => ['attachment_id', 'message_id'],
            Activity::CREATED => ['status', 'priority'],
            Activity::ASSIGNED, Activity::UNASSIGNED => ['from', 'to', 'user_id'],
            Activity::CLOSED => ['from', 'to', 'resolution'],
            Activity::REOPENED => ['from', 'to', 'reason'],
            Activity::STATUS_CHANGED, Activity::PRIORITY_CHANGED,
            Activity::DEPARTMENT_CHANGED, Activity::CATEGORY_CHANGED => ['from', 'to'],
        };
        $metadata = Arr::only($this->metadata ?? [], $fields);

        return [
            'id' => $this->id,
            'actor' => $this->actor ? new CatalogItemResource($this->actor) : null,
            'type' => $this->type,
            'visibility' => $this->visibility,
            'metadata' => (object) array_filter($metadata, fn ($value) => $value === null || is_scalar($value)),
            'created_at' => $this->created_at,
        ];
    }
}
