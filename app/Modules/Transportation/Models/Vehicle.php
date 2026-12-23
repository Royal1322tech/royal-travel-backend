<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\ApprovalStatus;
use App\Modules\Transportation\Enums\VehicleOperationStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends TransportModel
{
    protected $table = 'rt_vehicles';

    protected $casts = [
        'approval_status' => ApprovalStatus::class,
        'operation_status' => VehicleOperationStatus::class,
        'manufacturing_year' => 'integer',
        'seats' => 'integer',
        'luggage_capacity' => 'integer',
        'mileage_km' => 'integer',
        'air_conditioning' => 'boolean',
        'engine_number' => 'encrypted',
        'registration_expires_at' => 'date',
        'insurance_expires_at' => 'date',
        'last_maintenance_at' => 'date',
        'accessibility_features' => 'array',
        'approved_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'vin',
        'plate_number',
        'plate_key',
        'engine_number',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(PartnerApplication::class, 'application_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_class', 'code');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TransportDocument::class, 'vehicle_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'vehicle_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DriverAssignment::class, 'vehicle_id');
    }
}
