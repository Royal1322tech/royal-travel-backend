<?php

namespace App\Modules\Transportation\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoverageArea extends TransportModel
{
    protected $table = 'rt_transport_coverage_areas';

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'provider_id');
    }
}
