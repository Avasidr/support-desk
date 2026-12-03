<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\ChangeTicketCategory;
use App\Actions\Tickets\ChangeTicketPriority;
use App\Actions\Tickets\ChangeTicketStatus;
use App\Actions\Tickets\ClaimTicket;
use App\Actions\Tickets\CloseTicket;
use App\Actions\Tickets\ReopenTicket;
use App\Actions\Tickets\TransferTicket;
use App\Actions\Tickets\UnassignTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Requests\Tickets\TicketOperationRequest;
use App\Http\Requests\Tickets\TicketRequest;
use App\Models\Ticket;
use Illuminate\Http\Response;

final class TicketWorkflowController
{
    public function claim(TicketRequest $request, Ticket $ticket, ClaimTicket $action): Response
    {
        $action->execute($request->user(), $ticket);

        return response()->noContent();
    }

    public function assign(TicketOperationRequest $request, Ticket $ticket, AssignTicket $action): Response
    {
        $action->execute($request->user(), $ticket, $request->integer('assigned_to_id'));

        return response()->noContent();
    }

    public function unassign(TicketRequest $request, Ticket $ticket, UnassignTicket $action): Response
    {
        $action->execute($request->user(), $ticket);

        return response()->noContent();
    }

    public function status(TicketOperationRequest $request, Ticket $ticket, ChangeTicketStatus $action): Response
    {
        $action->execute($request->user(), $ticket, $request->enum('status', TicketStatus::class), $request->validated('body'));

        return response()->noContent();
    }

    public function priority(TicketOperationRequest $request, Ticket $ticket, ChangeTicketPriority $action): Response
    {
        $action->execute($request->user(), $ticket, $request->enum('priority', TicketPriority::class));

        return response()->noContent();
    }

    public function category(TicketOperationRequest $request, Ticket $ticket, ChangeTicketCategory $action): Response
    {
        $action->execute($request->user(), $ticket, $request->integer('category_id'));

        return response()->noContent();
    }

    public function transfer(TicketOperationRequest $request, Ticket $ticket, TransferTicket $action): Response
    {
        $action->execute($request->user(), $ticket, $request->integer('destination_department_id'), $request->integer('category_id'));

        return response()->noContent();
    }

    public function close(TicketOperationRequest $request, Ticket $ticket, CloseTicket $action): Response
    {
        $action->execute($request->user(), $ticket, $request->validated('resolution'));

        return response()->noContent();
    }

    public function reopen(TicketOperationRequest $request, Ticket $ticket, ReopenTicket $action): Response
    {
        $action->execute($request->user(), $ticket, $request->validated('reason'));

        return response()->noContent();
    }
}
