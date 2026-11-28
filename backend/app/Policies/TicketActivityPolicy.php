<?php

namespace App\Policies;

use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Authorization\TicketAccess;

class TicketActivityPolicy
{
    public function __construct(private TicketAccess $access) {}

    public function view(User $user, TicketActivity $content): bool
    {
        $ticket = $content->ticket;

        return $content->exists && $ticket !== null
            && $this->access->visibleActivities($user, $ticket)->whereKey($content->getKey())->exists();
    }
}
