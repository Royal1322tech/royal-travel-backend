<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Modules\Identity\Services\PermissionService;
use App\Notifications\BankTransferSubmitted;
use App\Services\Notifications\B2BNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BankTransferNotices
{
    public function deliver(string $id): void
    {
        if (!config('bank_transfer.enabled')) return;
        try {
            DB::transaction(function () use ($id) {
                $event = DB::table('rt_bank_transfer_events')->where('id', $id)->lockForUpdate()->first();
                if (!$event || $event->notified_at || ($event->retry_at && now()->lt($event->retry_at))) return;
                $row = DB::table('rt_wallet_topup_requests')->where('id', $event->request_id)
                    ->where('workflow_version', BankTransferFunding::VERSION)->firstOrFail();
                if ($event->event === 'submitted') {
                    $permissions = app(PermissionService::class);
                    $staff = User::whereIn('id', DB::table('rt_admin_access')->where('is_enabled', true)->select('user_id'))
                        ->get()->filter(fn ($user) => $permissions->adminCan($user, 'wallet_topups.view')
                            && $permissions->adminCan($user, 'wallet_topups.manage'));
                    if ($staff->isEmpty()) throw new \RuntimeException('No authorized finance recipient.');
                    foreach ($staff as $user) $user->notify(new BankTransferSubmitted($row->id, $row->reference));
                } elseif (in_array($event->event, ['approved', 'rejected'], true)) {
                    $approved = $event->event === 'approved';
                    $notice = app(B2BNotificationService::class)->sendToUser(
                        $row->company_id, (int) $row->user_id, 'bank_transfer.'.$event->event,
                        $approved ? 'Bank transfer approved' : 'Bank transfer rejected',
                        $approved ? 'تم اعتماد التحويل البنكي' : 'تم رفض التحويل البنكي',
                        $approved ? 'Your wallet funding is complete. Confirm any booking separately.' : 'Your transfer was rejected. Open the request for details.',
                        $approved ? 'تم تمويل المحفظة. تأكيد الحجز خطوة منفصلة.' : 'تم رفض الطلب. راجع تفاصيله.',
                        ['request_id' => $row->id, 'reference' => $row->reference, 'currency' => 'USD',
                            'credited_amount_cents' => (int) $row->credited_amount_cents],
                        null, 'bank-transfer:'.$id,
                    );
                    if (!$notice) throw new \RuntimeException('Requester is currently ineligible.');
                }
                DB::table('rt_bank_transfer_events')->where('id', $id)->update([
                    'notified_at' => now(), 'notification_error' => null, 'retry_at' => null,
                ]);
            });
        } catch (\Throwable $error) {
            // Database notifications and outbox acknowledgement roll back together, safe to retry.
            try {
                DB::table('rt_bank_transfer_events')->where('id', $id)->whereNull('notified_at')->update([
                    'notification_error' => 'delivery_pending', 'retry_at' => now()->addMinutes(5),
                ]);
            } catch (\Throwable) {
                // A database outage leaves the durable event pending for the next scheduler pass.
            }
            Log::warning('Bank transfer notification pending.', ['event_id' => $id]);
        }
    }

    public function pending(): void
    {
        DB::table('rt_bank_transfer_events')->whereNull('notified_at')
            ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
            ->orderBy('created_at')->limit(100)->pluck('id')->each(fn ($id) => $this->deliver($id));
    }
}
