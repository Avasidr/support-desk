<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\UploadTicketAttachment;
use App\Enums\TicketContentVisibility;
use App\Http\Requests\Tickets\TicketPageRequest;
use App\Http\Requests\Tickets\TicketRequest;
use App\Http\Requests\Tickets\UploadAttachmentRequest;
use App\Http\Resources\TicketAttachmentResource;
use App\Models\Ticket;
use App\Services\Authorization\TicketAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TicketAttachmentController
{
    public function index(TicketPageRequest $request, Ticket $ticket, TicketAccess $access): AnonymousResourceCollection
    {
        $page = $access->visibleAttachments($request->user(), $ticket)->orderBy('id')
            ->paginate($request->integer('per_page', 25))->appends($request->validated());

        return TicketAttachmentResource::collection($page);
    }

    public function store(UploadAttachmentRequest $request, Ticket $ticket, UploadTicketAttachment $action): JsonResponse
    {
        $attachment = $action->execute($request->user(), $ticket, $request->file('file'),
            $request->enum('visibility', TicketContentVisibility::class) ?? TicketContentVisibility::PUBLIC,
            $request->has('message_id') ? $request->integer('message_id') : null);

        return (new TicketAttachmentResource($attachment))->response()->setStatusCode(201);
    }

    public function download(TicketRequest $request, Ticket $ticket, string $attachment, TicketAccess $access): StreamedResponse
    {
        $item = $access->visibleAttachments($request->user(), $ticket)->where('public_id', $attachment)->firstOrFail();
        abort_unless($request->user()->can('download', $item), 404);
        $disk = Storage::disk('attachments');
        abort_unless($disk->fileExists($item->storage_path) && $disk->size($item->storage_path) === $item->size_bytes, 404);

        return $disk->download($item->storage_path, $item->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
