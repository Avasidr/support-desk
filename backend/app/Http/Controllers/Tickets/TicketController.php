<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\CreateTicket;
use App\Enums\TicketVisibility;
use App\Http\Requests\Tickets\ListTicketsRequest;
use App\Http\Requests\Tickets\TicketOperationRequest;
use App\Http\Requests\Tickets\TicketRequest;
use App\Http\Resources\TicketDetailResource;
use App\Http\Resources\TicketSummaryResource;
use App\Models\Ticket;
use App\Services\Tickets\TicketListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TicketController
{
    public function index(ListTicketsRequest $request, TicketListing $listing): AnonymousResourceCollection
    {
        return TicketSummaryResource::collection($listing->page($request->user(), $request->validated()));
    }

    public function show(TicketRequest $request, Ticket $ticket, TicketListing $listing): TicketDetailResource
    {
        return new TicketDetailResource($listing->detail($request->user(), $ticket));
    }

    public function store(TicketOperationRequest $request, CreateTicket $action, TicketListing $listing): JsonResponse
    {
        $ticket = $action->execute($request->user(), $request->integer('destination_department_id'),
            $request->integer('category_id'), $request->validated('subject'), $request->validated('description'),
            $request->enum('visibility', TicketVisibility::class) ?? TicketVisibility::PRIVATE);

        return (new TicketDetailResource($listing->detail($request->user(), $ticket)))
            ->response()->setStatusCode(201)->header('Location', route('tickets.show', $ticket));
    }
}
