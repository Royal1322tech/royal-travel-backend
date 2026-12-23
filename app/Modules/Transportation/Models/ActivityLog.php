<?php

namespace App\Modules\Transportation\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends TransportModel
{
    protected $table = 'rt_transport_activity_logs';
    public $timestamps = false;

    protected $casts = [
        'is_internal' => 'boolean',
        'created_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'actor_user_id',
        'reason',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(PartnerApplication::class, 'application_id');
    }
}
