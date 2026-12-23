<?php

namespace App\Modules\Transportation\Enums;

enum DocumentStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case UpdateRequired = 'update_required';
    case Superseded = 'superseded';
}
