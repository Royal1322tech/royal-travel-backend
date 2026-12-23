<?php

namespace App\Modules\Transportation\Enums;

enum ApplicationStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case UpdateRequired = 'update_required';
    case InspectionScheduled = 'inspection_scheduled';
    case InspectionFailed = 'inspection_failed';
    case PendingFinalApproval = 'pending_final_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /**
     * Checks graph edges only. An authorized transactional workflow service must
     * also enforce actor, evidence, completeness, expiry and inspection checks.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Pending, self::Withdrawn],
            self::Pending => [self::UnderReview, self::Withdrawn],
            self::UnderReview => [self::UpdateRequired, self::InspectionScheduled, self::PendingFinalApproval, self::Rejected],
            self::UpdateRequired => [self::Pending, self::Withdrawn, self::Rejected],
            self::InspectionScheduled => [self::InspectionFailed, self::PendingFinalApproval, self::UpdateRequired, self::Rejected],
            self::InspectionFailed => [self::InspectionScheduled, self::UpdateRequired, self::Rejected],
            self::PendingFinalApproval => [self::Approved, self::UpdateRequired, self::Rejected],
            self::Approved, self::Rejected, self::Withdrawn => [],
        }, true);
    }
}
