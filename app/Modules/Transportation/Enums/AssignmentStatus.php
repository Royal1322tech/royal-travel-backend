<?php

namespace App\Modules\Transportation\Enums;

enum AssignmentStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Ended = 'ended';
}
