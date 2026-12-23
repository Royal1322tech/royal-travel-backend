<?php

namespace App\Modules\Transportation\Enums;

enum VehicleOperationStatus: string
{
    case Inactive = 'inactive';
    case Available = 'available';
    case OnTrip = 'on_trip';
    case Maintenance = 'maintenance';
    case Suspended = 'suspended';
}
