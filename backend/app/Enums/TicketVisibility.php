<?php

namespace App\Enums;

enum TicketVisibility: string
{
    case PRIVATE = 'PRIVATE';
    case DEPARTMENT = 'DEPARTMENT';
    case ORGANIZATION = 'ORGANIZATION';
}
