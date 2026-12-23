<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\BankAccountStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerBankAccount extends TransportModel
{
    protected $table = 'rt_transport_bank_accounts';

    protected $casts = [
        'status' => BankAccountStatus::class,
        'account_number' => 'encrypted',
        'iban' => 'encrypted',
        'verified_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'account_number',
        'iban',
        'account_holder_name',
        'swift_code',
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
        return $this->hasMany(TransportDocument::class, 'bank_account_id');
    }
}
