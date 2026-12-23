<?php

namespace App\Modules\Transportation\Models;

use App\Modules\Transportation\Enums\DocumentSubject;

class DocumentRequirement extends TransportModel
{
    protected $table = 'rt_transport_document_requirements';

    protected $casts = [
        'subject_type' => DocumentSubject::class,
        'is_required' => 'boolean',
        'requires_expiry_date' => 'boolean',
        'is_active' => 'boolean',
    ];
}
