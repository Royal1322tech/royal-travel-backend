<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use Illuminate\Support\Str;
use InvalidArgumentException;

enum RateHawkSandboxScenario: string
{
    case UnknownSuccess = 'unknown_success';
    case UnknownSoldout = 'unknown_soldout';
    case UnknownBookLimit = 'unknown_book_limit';

    public static function verifiedSandbox(): bool
    {
        return config('services.ratehawk.environment') === 'sandbox'
            && config('services.ratehawk.sandbox_url') === 'https://api-sandbox.ratehawk.com';
    }

    public function generateOrderId(): string
    {
        abort_unless(self::verifiedSandbox() && config('services.ratehawk.certification_scenarios') === true, 403);

        return Str::uuid().'_'.$this->value;
    }

    public function matches(string $orderId): bool
    {
        return str_ends_with($orderId, '_'.$this->value);
    }

    public static function assertOrderId(string $id): void
    {
        [$uuid, $suffix] = array_pad(explode('_', $id, 2), 2, null);
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid)
            || ($suffix !== null && (self::tryFrom($suffix) === null || !self::verifiedSandbox()))) {
            throw new InvalidArgumentException('Invalid partner order ID UUID.');
        }
    }
}
