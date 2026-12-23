<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\AssignmentStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverAssignment extends TransportModel
{
    protected $table = 'rt_transport_fleet_assignments';

    protected $casts = [
        'status' => AssignmentStatus::class,
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}
