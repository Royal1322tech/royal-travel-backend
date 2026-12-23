<?php

namespace App\Modules\Transportation\Enums;

enum InspectionStatus: string
{
    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case Passed = 'passed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
