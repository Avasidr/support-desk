<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\AddTicketMessage;
use App\Enums\TicketMessageType;
use App\Http\Requests\Tickets\TicketOperationRequest;
use App\Http\Requests\Tickets\TicketPageRequest;
use App\Http\Resources\TicketActivityResource;
use App\Http\Resources\TicketMessageResource;
use App\Models\Ticket;
use App\Services\Authorization\TicketAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TicketTimelineController
{
    public function messages(TicketPageRequest $request, Ticket $ticket, TicketAccess $access): AnonymousResourceCollection
    {
        $page = $access->visibleMessages($request->user(), $ticket)->with('author:id,name')
            ->addSelect(['attachments_count' => $access->visibleAttachments($request->user(), $ticket)
                ->whereColumn('ticket_attachments.message_id', 'ticket_messages.id')->selectRaw('count(*)')])
            ->orderBy('created_at')->orderBy('id')->paginate($request->integer('per_page', 25))->appends($request->validated());

        return TicketMessageResource::collection($page);
    }

    public function activities(TicketPageRequest $request, Ticket $ticket, TicketAccess $access): AnonymousResourceCollection
    {
        $page = $access->visibleActivities($request->user(), $ticket)->with('actor:id,name')
            ->orderBy('created_at')->orderBy('id')->paginate($request->integer('per_page', 25))->appends($request->validated());

        return TicketActivityResource::collection($page);
    }

    public function store(TicketOperationRequest $request, Ticket $ticket, AddTicketMessage $action): JsonResponse
    {
        $message = $action->execute($request->user(), $ticket, $request->validated('body'),
            $request->enum('type', TicketMessageType::class) ?? TicketMessageType::PUBLIC);

        return (new TicketMessageResource($message->load('author:id,name')))->response()->setStatusCode(201);
    }
}
