<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Mail\B2BPasswordRecoveryMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

class B2BPasswordRecovery
{
    public const BROKER = 'b2b_recovery';

    public function requestLink(string $email, string $companyId): void
    {
        $url = config('b2b_recovery.reset_url');

        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) ||
            parse_url($url, PHP_URL_SCHEME) !== 'https' || str_contains($url, '#') ||
            parse_url($url, PHP_URL_USER) !== null) {
            Log::warning('B2B password recovery URL is missing or invalid.');

            return;
        }

        // Every syntactically valid request gets the same response before account lookup or SMTP.
        defer(function () use ($email, $companyId, $url): void {
            try {
                $token = DB::transaction(function () use ($email, $companyId): ?string {
                    $user = $this->eligibleLockedUser($email, $companyId);
                    $broker = Password::broker(self::BROKER);
                    if (! $user || $broker->getRepository()->recentlyCreatedToken($user)) {
                        return null;
                    }

                    $token = $broker->createToken($user);
                    DB::table('b2b_recovery_tokens')->where('email', $user->email)
                        ->update(['company_id' => $companyId]);

                    return $token;
                });

                if ($token !== null) {
                    $link = $url.'#'.http_build_query([
                        'token' => $token,
                        'email' => $email,
                        'company_id' => $companyId,
                    ], '', '&', PHP_QUERY_RFC3986);

                    // Force the existing SMTP transport so a log mailer cannot record the link.
                    Mail::mailer('smtp')->to($email)->send(new B2BPasswordRecoveryMail($link));
                }
            } catch (Throwable $exception) {
                Log::warning('B2B password recovery could not issue or deliver a link.', [
                    'exception_type' => $exception::class,
                ]);
            }
        });
    }

    public function reset(
        string $email,
        string $companyId,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $password,
    ): bool {
        try {
            return DB::transaction(function () use ($email, $companyId, $token, $password): bool {
                $user = $this->eligibleLockedUser($email, $companyId);
                if (! $user || ! DB::table('b2b_recovery_tokens')->where('email', $user->email)
                    ->where('company_id', $companyId)->exists()) {
                    return false;
                }

                $status = Password::broker(self::BROKER)->reset([
                    'email' => $user->email,
                    'token' => $token,
                    'password' => $password,
                ], function (User $account, #[\SensitiveParameter] string $newPassword): void {
                    $account->forceFill([
                        'password' => Hash::make($newPassword),
                        'must_change_password' => false,
                        'temporary_password_expires_at' => null,
                        'password_changed_at' => now(),
                        'remember_token' => Str::random(60),
                        'b2b_session_version' => (string) Str::uuid(),
                    ])->saveOrFail();
                    $account->tokens()->delete();
                });

                return $status === Password::PASSWORD_RESET;
            });
        } catch (Throwable $exception) {
            Log::warning('B2B password recovery could not complete a reset.', [
                'exception_type' => $exception::class,
            ]);

            abort(503, 'Password reset is temporarily unavailable.');
        }
    }

    private function eligibleLockedUser(string $email, string $companyId): ?User
    {
        // Serialize issuance and redemption on the account even before a token row exists.
        $user = User::query()->where('email', $email)->whereNotNull('email_verified_at')->lockForUpdate()->first();

        if (! $user) {
            return null;
        }

        $membership = $user->companyMemberships()
            ->where('company_id', $companyId)
            ->whereIn('role_code', ['company_admin', 'company_employee'])
            ->where('status', 'active')->whereNotNull('approved_at')->lockForUpdate()->first();

        return $membership?->company()->where('status', 'approved')->lockForUpdate()->first()
            ? $user
            : null;
    }
}
