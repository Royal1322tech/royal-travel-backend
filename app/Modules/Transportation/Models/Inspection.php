<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\InspectionStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inspection extends TransportModel
{
    protected $table = 'rt_transport_inspections';

    protected $casts = [
        'status' => InspectionStatus::class,
        'scheduled_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'checklist' => 'array',
    ];

    protected $hidden = [
        'inspector_user_id',
        'notes',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(PartnerApplication::class, 'application_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }
}
