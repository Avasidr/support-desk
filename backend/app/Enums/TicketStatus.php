<?php

namespace App\Enums;

enum TicketStatus: string
{
    case OPEN = 'OPEN';
    case RECEIVED = 'RECEIVED';
    case IN_PROGRESS = 'IN_PROGRESS';
    case WAITING_REQUESTER = 'WAITING_REQUESTER';
    case WAITING_EXTERNAL = 'WAITING_EXTERNAL';
    case CLOSED = 'CLOSED';
}
