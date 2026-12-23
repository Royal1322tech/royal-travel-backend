<?php

namespace App\Modules\Transportation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

abstract class TransportModel extends Model
{
    use HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    // Never mass-assign browser payloads or review/operation status.
    // Use explicit assignment in authorized application services.
    protected $guarded = ['*'];
}
