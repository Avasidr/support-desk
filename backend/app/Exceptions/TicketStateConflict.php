<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

final class TicketStateConflict extends ValidationException
{
    public $status = 409;
}
