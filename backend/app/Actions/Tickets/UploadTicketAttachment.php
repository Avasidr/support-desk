<?php

namespace App\Actions\Tickets;

use App\Enums\TicketContentVisibility;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\Attachments\AttachmentFormat;
use App\Services\Tickets\TicketWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class UploadTicketAttachment
{
    public function __construct(private AttachmentFormat $format, private TicketWorkflow $workflow) {}

    public function execute(User $actor, Ticket $ticket, UploadedFile $file, TicketContentVisibility $visibility, ?int $messageId = null): TicketAttachment
    {
        Gate::forUser($actor)->authorize($visibility === TicketContentVisibility::SUPPORT ? 'attachInternal' : 'attach', $ticket);
        $mime = $this->format->inspect($file);
        $disk = Storage::disk('attachments');
        $key = bin2hex(random_bytes(32));
        $directory = substr($key, 0, 2);
        $path = $directory.'/'.$key;
        $disk->makeDirectory($directory);
        // Exclusive creation prevents a writer from ever replacing an existing object.
        $reservation = @fopen($disk->path($path), 'xb');
        if ($reservation === false) {
            throw new RuntimeException('Cannot reserve private attachment storage.');
        }
        fclose($reservation);
        try {
            if ($disk->putFileAs($directory, $file, $key, 'private') !== $path || $disk->size($path) !== filesize($file->getPathname())) {
                throw new RuntimeException('Incomplete attachment write.');
            }
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }

        try {
            $attachment = $this->workflow->registerAttachment($actor, $ticket, $visibility, $messageId, [
                'original_name' => $file->getClientOriginalName(), 'mime_type' => $mime,
                'size_bytes' => filesize($file->getPathname()), 'storage_path' => $path,
            ]);
        } catch (Throwable $failure) {
            try {
                // A lost COMMIT response can leave the outcome unknown. Wait for that writer.
                DB::transaction(function () use ($path, $disk) {
                    DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$path], false);
                    if (! TicketAttachment::query()->useWritePdo()->where('storage_path', $path)->exists()) {
                        $disk->delete($path);
                    }
                });
            } catch (Throwable $cleanupFailure) {
                report($cleanupFailure);
            }
            throw $failure;
        }

        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(fn () => $disk->delete($path));
        }

        return $attachment;
    }
}
