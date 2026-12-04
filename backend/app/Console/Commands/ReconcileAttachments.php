<?php

namespace App\Console\Commands;

use App\Models\TicketAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class ReconcileAttachments extends Command
{
    protected $signature = 'attachments:reconcile';

    protected $description = 'Report missing, unexpected and size-mismatched private files (read only)';

    public function handle(): int
    {
        $disk = Storage::disk('attachments');
        $issues = 0;
        foreach (TicketAttachment::query()->select('id', 'storage_path', 'size_bytes')->lazyById() as $item) {
            if (! $disk->fileExists($item->storage_path)) {
                $this->warn("Missing file for attachment {$item->id}");
                $issues++;
            } elseif ($disk->size($item->storage_path) !== $item->size_bytes) {
                $this->warn("Size mismatch for attachment {$item->id}");
                $issues++;
            }
        }
        foreach ($disk->getDriver()->listContents('', true) as $entry) {
            if ($entry->isFile() && ! TicketAttachment::where('storage_path', $entry->path())->exists()) {
                $this->warn('Unreferenced file '.json_encode($entry->path(), JSON_INVALID_UTF8_SUBSTITUTE));
                $issues++;
            }
        }
        $this->info("Findings: $issues");

        return $issues ? self::FAILURE : self::SUCCESS;
    }
}
