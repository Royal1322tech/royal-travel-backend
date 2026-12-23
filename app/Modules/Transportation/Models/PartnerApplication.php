<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\ApplicationSource;
use App\Modules\Transportation\Enums\ApplicationStatus;
use App\Modules\Transportation\Enums\ApplicationType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerApplication extends TransportModel
{
    protected $table = 'rt_transport_applications';

    protected $casts = [
        'application_type' => ApplicationType::class,
        'source' => ApplicationSource::class,
        'status' => ApplicationStatus::class,
        'submitted_at' => 'immutable_datetime',
        'review_started_at' => 'immutable_datetime',
        'approved_at' => 'immutable_datetime',
        'rejected_at' => 'immutable_datetime',
        'website_token_expires_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'reviewed_by_user_id',
        'decision_reason',
        'website_token_hash',
        'website_token_expires_at',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'application_id');
    }

    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class, 'application_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TransportDocument::class, 'application_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(PartnerBankAccount::class, 'application_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'application_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'application_id');
    }
}
