<?php

namespace App\Services\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class B2BNotificationContext
{
    public function resolve(Request $request): array
    {
        $user = $request->user();

        abort_unless($user, 401, 'Unauthenticated.');

        $token = $user->currentAccessToken();

        abort_unless(
            $token instanceof PersonalAccessToken,
            403,
            'B2B API token required.'
        );

        abort_unless(
            in_array('b2b:access', $token->abilities ?? [], true),
            403,
            'B2B access required.'
        );

        $companyScopes = collect($token->abilities ?? [])
            ->filter(
                fn ($ability) =>
                    is_string($ability)
                    && str_starts_with($ability, 'company:')
            )
            ->values();

        abort_unless(
            $companyScopes->count() === 1,
            403,
            'Invalid company scope.'
        );

        $companyId = strtolower(
            Str::after($companyScopes->first(), 'company:')
        );

        abort_unless(
            Str::isUuid($companyId),
            403,
            'Invalid company scope.'
        );

        abort_unless(
            $user->hasVerifiedEmail()
                && ! $user->must_change_password,
            403,
            'Account is not activated.'
        );

        abort_unless(
            $this->hasActiveAccess($user->id, $companyId),
            403,
            'Company access denied.'
        );

        return [
            'user_id' => (int) $user->id,
            'company_id' => $companyId,
        ];
    }

    public function hasActiveAccess(
        int $userId,
        string $companyId
    ): bool {

        return DB::table('rt_company_memberships as m')

            ->join(
                'rt_companies as c',
                'c.id',
                '=',
                'm.company_id'
            )

            ->where('m.user_id', $userId)
            ->where('m.company_id', $companyId)

            ->where('m.status', 'active')
            ->whereNotNull('m.approved_at')

            ->where('c.status', 'approved')

            ->exists();
    }
}