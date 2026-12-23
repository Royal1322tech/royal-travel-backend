<?php

namespace App\Modules\Transportation\Enums;

enum ApplicationType: string
{
    case Onboarding = 'onboarding';
    case AddVehicle = 'add_vehicle';
    case AddDriver = 'add_driver';
    case UpdateProfile = 'update_profile';
}
