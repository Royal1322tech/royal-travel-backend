<?php

namespace App\Services\Notifications;

use App\Events\B2BNotificationChanged;
use App\Modules\Operations\Models\B2BNotification;
use Illuminate\Support\Facades\DB;
use App\Jobs\SendB2BPushNotification;

class B2BNotificationService
{
    public function __construct(
        private readonly B2BNotificationContext $context
    ) {}

    public function sendToUser(
        string $companyId,
        int $userId,
        string $type,
        string $titleEn,
        string $titleAr,
        string $bodyEn,
        string $bodyAr,
        array $data = [],
        ?string $actionUrl = null,
        ?string $deduplicationKey = null
    ): ?B2BNotification {

        if (! $this->context->hasActiveAccess(
            $userId,
            $companyId
        )) {
            return null;
        }

        return DB::transaction(function () use (
            $companyId,
            $userId,
            $type,
            $titleEn,
            $titleAr,
            $bodyEn,
            $bodyAr,
            $data,
            $actionUrl,
            $deduplicationKey
        ) {

            if ($deduplicationKey !== null) {

                DB::select(
                    'SELECT pg_advisory_xact_lock(hashtext(?))',
                    [
                        'b2b-notification:'
                        . $companyId . ':'
                        . $userId . ':'
                        . $deduplicationKey
                    ]
                );

                $existing = B2BNotification::query()
                    ->where('company_id', $companyId)
                    ->where('user_id', $userId)
                    ->where(
                        'deduplication_key',
                        $deduplicationKey
                    )
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $notification = B2BNotification::create([
                'company_id' => $companyId,
                'user_id' => $userId,

                'type' => $type,

                'title_en' => $titleEn,
                'title_ar' => $titleAr,

                'body_en' => $bodyEn,
                'body_ar' => $bodyAr,

                'data' => $data,
                'action_url' => $actionUrl,

                'deduplication_key' => $deduplicationKey,
            ]);

            $this->broadcastChange(
                $companyId,
                $userId
            );
            $this->dispatchFirebasePush($notification);

            return $notification;
        });
    }

    public function sendToCompany(
        string $companyId,
        string $type,
        string $titleEn,
        string $titleAr,
        string $bodyEn,
        string $bodyAr,
        array $data = [],
        ?string $actionUrl = null,
        ?string $deduplicationKey = null,
        bool $ownersOnly = true
    ): void {

        $users = DB::table('rt_company_memberships as m')

            ->join(
                'rt_companies as c',
                'c.id',
                '=',
                'm.company_id'
            )

            ->where('m.company_id', $companyId)
            ->where('m.status', 'active')
            ->whereNotNull('m.approved_at')
            ->where('c.status', 'approved')

            ->when(
                $ownersOnly,
                fn ($query) =>
                    $query->where(
                        'm.role_code',
                        'company_admin'
                    )
            )

            ->distinct()
            ->pluck('m.user_id');

        foreach ($users as $userId) {

            $this->sendToUser(
                companyId: $companyId,
                userId: (int) $userId,
                type: $type,
                titleEn: $titleEn,
                titleAr: $titleAr,
                bodyEn: $bodyEn,
                bodyAr: $bodyAr,
                data: $data,
                actionUrl: $actionUrl,
                deduplicationKey: $deduplicationKey
            );
        }
    }

    public function broadcastChange(
        string $companyId,
        int $userId
    ): void {

        DB::afterCommit(function () use (
            $companyId,
            $userId
        ) {

            try {

                B2BNotificationChanged::dispatch(
                    $companyId,
                    $userId
                );

            } catch (\Throwable $exception) {

                report($exception);
            }
        });
    }


    private function dispatchFirebasePush(
    B2BNotification $notification
): void {

    if (!config('firebase.enabled')) {
        return;
    }

    $notificationId = (string) $notification->id;
    $companyId = $notification->company_id;
    $userId = $notification->user_id;

    DB::afterCommit(function () use (
        $notificationId,
        $companyId,
        $userId
    ) {

        try {

            $devices = DB::table('rt_b2b_device_tokens')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->pluck('id');

            foreach ($devices as $deviceId) {

                SendB2BPushNotification::dispatch(
                    $notificationId,
                    (string) $deviceId
                );
            }

        } catch (\Throwable $exception) {

            report($exception);
        }
    });
}
}