<?php

namespace App\Modules\Transportation\Services;

use App\Modules\Transportation\Enums\ApplicationSource;
use App\Modules\Transportation\Models\PartnerApplication;

/**
 * A capability for a single website application, never a B2B/admin identity.
 * The presented token is hashed before any database access.
 */
final class WebsiteApplicationActor
{
    private function __construct(
        private readonly string $applicationId,
        private readonly string $tokenHash,
    ) {}

    public static function fromToken(string $applicationId, ?string $token): self
    {
        abort_unless(is_string($token) && preg_match('/^rttr_[a-f0-9]{64}$/D', $token), 401, 'Application access token required.');
        return new self($applicationId, hash('sha256', $token));
    }

    public function authorize(PartnerApplication $app): void
    {
        abort_unless(
            $app->id === $this->applicationId
            && $app->source === ApplicationSource::Website
            && is_string($app->website_token_hash)
            && hash_equals($app->website_token_hash, $this->tokenHash)
            && $app->website_token_expires_at?->isFuture(),
            404,
            'Application not found.'
        );
    }
}
