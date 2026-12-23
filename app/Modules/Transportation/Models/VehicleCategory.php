<?php

namespace App\Modules\Transportation\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleCategory extends TransportModel
{
    protected $table = 'rt_transport_vehicle_categories';

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'vehicle_class', 'code');
    }
}
