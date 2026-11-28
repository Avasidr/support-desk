<?php

namespace App\Policies;

use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Authorization\TicketAccess;

class TicketMessagePolicy
{
    public function __construct(private TicketAccess $access) {}

    public function view(User $user, TicketMessage $content): bool
    {
        $ticket = $content->ticket;

        return $content->exists && $ticket !== null
            && $this->access->visibleMessages($user, $ticket)->whereKey($content->getKey())->exists();
    }
}
