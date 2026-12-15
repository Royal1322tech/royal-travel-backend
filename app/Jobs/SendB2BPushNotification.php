<?php

namespace App\Jobs;

use App\Models\User;
use App\Modules\Operations\Models\B2BNotification;
use App\Services\Notifications\B2BNotificationContext;
use App\Services\Notifications\FirebaseMessagingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class SendB2BPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public string $notificationId,
        public string $registrationId
    ) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(
        FirebaseMessagingService $firebase,
        B2BNotificationContext $context
    ): void {

        // Check whether Firebase messaging is enabled.
        if (!config('firebase.enabled')) {
            return;
        }

        // Retrieve the original notification.
        $notification = B2BNotification::query()
            ->find($this->notificationId);

        if (!$notification) {
            return;
        }

        // Verify that the recipient account is active.
        $user = User::query()->find($notification->user_id);

        if (
            !$user ||
            !$user->hasVerifiedEmail() ||
            $user->must_change_password
        ) {
            return;
        }

        // Verify active company membership.
        if (!$context->hasActiveAccess(
            (int) $notification->user_id,
            $notification->company_id
        )) {
            return;
        }

        // Retrieve the device belonging to the same user and company.
        $device = DB::table('rt_b2b_device_tokens')
            ->where('id', $this->registrationId)
            ->where('company_id', $notification->company_id)
            ->where('user_id', $notification->user_id)
            ->where('is_active', true)
            ->first();

        if (!$device) {
            return;
        }

        // Retrieve the Sanctum session associated with the device.
        $session = PersonalAccessToken::query()
            ->find($device->personal_access_token_id);

        $expiration = (int) config('sanctum.expiration', 0);

        // Validate session ownership, expiration and company permissions.
        if (
            !$session ||
            $session->tokenable_type !== $user->getMorphClass() ||
            (int) $session->tokenable_id !== (int) $user->id ||
            (
                $session->expires_at &&
                $session->expires_at->isPast()
            ) ||
            (
                $expiration > 0 &&
                $session->created_at->lte(
                    now()->subMinutes($expiration)
                )
            ) ||
            !in_array(
                'b2b:access',
                $session->abilities ?? [],
                true
            ) ||
            !in_array(
                'company:' . $notification->company_id,
                $session->abilities ?? [],
                true
            )
        ) {
            return;
        }

        // Select the notification language.
        $isArabic = $device->locale === 'ar';

        $title = $isArabic
            ? $notification->title_ar
            : $notification->title_en;

        $body = $isArabic
            ? $notification->body_ar
            : $notification->body_en;

        // Send the notification through Firebase HTTP v1.
        $result = $firebase->send(
            deviceToken: Crypt::decryptString($device->fcm_token),

            title: $title,

            body: $body,

            data: [
                'notification_id' => (string) $notification->id,

                'type' => (string) $notification->type,

                'action_url' => (string) (
                    $notification->action_url ?? ''
                ),
            ]
        );

        // Handle successful Firebase submission.
        if ($result['success']) {

            Log::info('B2B Firebase notification sent.', [
                'notification_id' => $notification->id,
                'registration_id' => $device->id,
            ]);

            return;
        }

        // Extract Firebase-specific error codes.
        $errorDetails = data_get(
            $result,
            'response.error.details',
            []
        );

        $errorCodes = collect($errorDetails)
            ->pluck('errorCode')
            ->filter()
            ->values()
            ->all();

        // Remove invalid or expired Firebase registrations.
        if (in_array('UNREGISTERED', $errorCodes, true)) {

            DB::table('rt_b2b_device_tokens')
                ->where('id', $device->id)
                ->where('token_hash', $device->token_hash)
                ->where(
                    'personal_access_token_id',
                    $device->personal_access_token_id
                )
                ->delete();

            return;
        }

        // Log failures without exposing sensitive device tokens.
        Log::warning('B2B Firebase notification failed.', [
            'notification_id' => $notification->id,
            'registration_id' => $device->id,
            'status' => $result['status'],
            'error_codes' => $errorCodes,
        ]);

        // Retry temporary Firebase failures.
        if (
            in_array($result['status'], [408, 429], true) ||
            $result['status'] >= 500
        ) {
            throw new RuntimeException(
                'Temporary Firebase messaging failure.'
            );
        }
    }
}