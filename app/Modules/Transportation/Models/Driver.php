<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\ApprovalStatus;
use App\Modules\Transportation\Enums\DriverOperationStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Driver extends TransportModel
{
    protected $table = 'rt_drivers';

    protected $casts = [
        'approval_status' => ApprovalStatus::class,
        'operation_status' => DriverOperationStatus::class,
        'is_partner_owner' => 'boolean',
        'date_of_birth' => 'date',
        'identity_number' => 'encrypted',
        'driving_license_number' => 'encrypted',
        'license_issued_at' => 'date',
        'license_expires_at' => 'date',
        'experience_years' => 'integer',
        'spoken_languages' => 'array',
        'emergency_contact_name' => 'encrypted',
        'emergency_contact_phone' => 'encrypted',
        'approved_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'identity_number',
        'driving_license_number',
        'emergency_contact_name',
        'emergency_contact_phone',
        'date_of_birth',
        'address',
        'email',
        'phone',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(PartnerApplication::class, 'application_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TransportDocument::class, 'driver_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DriverAssignment::class, 'driver_id');
    }
}
