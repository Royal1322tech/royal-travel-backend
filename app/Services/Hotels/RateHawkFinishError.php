<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use RuntimeException;

final class RateHawkFinishError extends RuntimeException
{
    public function __construct(public readonly string $supplierCode)
    {
        parent::__construct('RateHawk Finish returned ' . $supplierCode);
    }

    public function isDefinitive(): bool
    {
        return in_array($this->supplierCode, ['booking_form_expired', 'rate_not_found', 'return_path_required'], true);
    }
}
