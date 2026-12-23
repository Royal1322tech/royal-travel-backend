<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\PartnerType;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends TransportModel
{
    protected $table = 'rt_transport_providers';

    protected $casts = [
        'partner_type' => PartnerType::class,
        'owner_is_driver' => 'boolean',
        'date_of_birth' => 'date',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'identity_number' => 'encrypted',
        'tax_registration_number' => 'encrypted',
        'representative_identity_number' => 'encrypted',
        'activated_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'identity_number',
        'tax_registration_number',
        'representative_identity_number',
        'date_of_birth',
        'email',
        'phone',
        'whatsapp',
        'address',
        'latitude',
        'longitude',
    ];

    public function applications(): HasMany
    {
        return $this->hasMany(PartnerApplication::class, 'provider_id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'provider_id');
    }

    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class, 'provider_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TransportDocument::class, 'provider_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(PartnerBankAccount::class, 'provider_id');
    }

    public function coverageAreas(): HasMany
    {
        return $this->hasMany(CoverageArea::class, 'provider_id');
    }
}
