<?php

namespace App\Http\Resources;

use App\Enums\TicketStatus;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use App\Services\Tickets\TicketTransitions;
use Illuminate\Http\Request;

class TicketDetailResource extends TicketSummaryResource
{
    public function toArray(Request $request): array
    {
        $ticket = $this->resource;
        $actor = $request->user();
        $open = $ticket->status !== TicketStatus::CLOSED;
        $manage = $actor->can('manage', $ticket);
        $supervise = $actor->can('assign', $ticket);
        $participate = $manage || app(TicketAccess::class)->isRequester($actor, $ticket);
        $claim = $open && $manage && $ticket->assigned_to_id === null
            && User::eligibleForAssignment($ticket->destination_department_id)->whereKey($actor->id)->exists();

        return parent::toArray($request) + [
            'description' => $this->description,
            'visible_attachments_count' => app(TicketAccess::class)->visibleAttachments($actor, $ticket)->count(),
            'first_response_at' => $this->first_response_at,
            'resolution' => $this->resolution,
            'closed_at' => $this->closed_at,
            'closed_by' => $this->closedBy ? new CatalogItemResource($this->closedBy) : null,
            'actions' => [
                'comment' => $open && $participate,
                'attach' => $open && $actor->can('attach', $ticket),
                'attach_internal' => $open && $actor->can('attachInternal', $ticket),
                'add_internal_note' => $open && $manage,
                'claim' => $claim,
                'assign' => $open && $supervise,
                'unassign' => $open && $supervise && $ticket->assigned_to_id !== null,
                'change_status' => $open && $manage,
                'change_priority' => $open && $supervise,
                'change_category' => $open && $supervise,
                'transfer' => $open && $supervise,
                'close' => $open && $manage,
                'reopen' => ! $open && $participate,
            ],
            'available_statuses' => $manage ? app(TicketTransitions::class)->allowed($ticket->status) : [],
        ];
    }
}
