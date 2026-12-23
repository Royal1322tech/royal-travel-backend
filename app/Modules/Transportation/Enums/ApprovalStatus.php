<?php

namespace App\Modules\Transportation\Enums;

enum ApprovalStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case UpdateRequired = 'update_required';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
