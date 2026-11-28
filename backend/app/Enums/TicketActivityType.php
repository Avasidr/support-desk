<?php

namespace App\Enums;

enum TicketActivityType: string
{
    case CREATED = 'CREATED';
    case STATUS_CHANGED = 'STATUS_CHANGED';
    case ASSIGNED = 'ASSIGNED';
    case UNASSIGNED = 'UNASSIGNED';
    case DEPARTMENT_CHANGED = 'DEPARTMENT_CHANGED';
    case CATEGORY_CHANGED = 'CATEGORY_CHANGED';
    case PRIORITY_CHANGED = 'PRIORITY_CHANGED';
    case CLOSED = 'CLOSED';
    case REOPENED = 'REOPENED';
}
