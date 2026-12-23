<?php

namespace App\Modules\Transportation\Enums;

enum BankAccountStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
}
