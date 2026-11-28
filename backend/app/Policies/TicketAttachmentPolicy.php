<?php

namespace App\Policies;

use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\Authorization\TicketAccess;

class TicketAttachmentPolicy
{
    public function __construct(private TicketAccess $access) {}

    public function view(User $user, TicketAttachment $content): bool
    {
        $ticket = $content->ticket;

        return $content->exists && $ticket !== null
            && $this->access->visibleAttachments($user, $ticket)->whereKey($content->getKey())->exists();
    }

    public function download(User $user, TicketAttachment $attachment): bool
    {
        return $this->view($user, $attachment);
    }
}
