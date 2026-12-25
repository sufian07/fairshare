<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Waiting = 'waiting';
    case Offered = 'offered';
    case Assigned = 'assigned';
    case NeedsPerson = 'needs_person';
    case Cancelled = 'cancelled';
}
