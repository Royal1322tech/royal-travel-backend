<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\DocumentStatus;
use App\Modules\Transportation\Enums\DocumentSubject;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportDocument extends TransportModel
{
    protected $table = 'rt_transport_documents';

    protected $casts = [
        'subject_type' => DocumentSubject::class,
        'status' => DocumentStatus::class,
        'size_bytes' => 'integer',
        'issued_at' => 'date',
        'expires_at' => 'date',
        'reviewed_at' => 'immutable_datetime',
    ];

    protected $hidden = [
        'disk',
        'storage_path',
        'sha256',
        'reviewed_by_user_id',
        'review_reason',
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

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(PartnerBankAccount::class, 'bank_account_id');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(TransportDocument::class, 'replaces_document_id');
    }
}
