<?php

namespace App\Modules\Transportation\Enums;

enum DriverOperationStatus: string
{
    case Offline = 'offline';
    case Available = 'available';
    case OnTrip = 'on_trip';
    case Suspended = 'suspended';
}
