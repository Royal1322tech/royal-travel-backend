<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BusinessNotificationService
{
    public static function owners(string $companyId, string $type, string $en, string $ar, string $bodyEn, string $bodyAr, array $data, string $key, ?int $bookingCreator = null): void
    {
        DB::afterCommit(static function () use ($companyId, $type, $en, $ar, $bodyEn, $bodyAr, $data, $key, $bookingCreator): void {
            try {
                $service = app(B2BNotificationService::class);
                $service->sendToCompany($companyId, $type, $en, $ar, $bodyEn, $bodyAr, $data, null, hash('sha256', $key), true);
                if ($bookingCreator !== null && $bookingCreator > 0) {
                    $service->sendToUser($companyId, $bookingCreator, $type, $en, $ar, $bodyEn, $bodyAr, $data, null, hash('sha256', $key));
                }
            } catch (\Throwable $error) {
                Log::error('B2B notification delivery requires review.', ['company_id' => $companyId, 'type' => $type, 'event_key' => hash('sha256', $key), 'error_type' => get_class($error)]);
            }
        });
    }

    public static function booking(object $booking, string $state, ?string $refundId = null, ?int $refundCents = null): void
    {
        if ($booking->channel !== 'b2b' || !$booking->company_id) return;
        [$en, $ar] = match ($state) {
            'confirmed' => ['Booking confirmed', 'تم تأكيد الحجز'],
            'failed' => ['Booking failed', 'لم يكتمل الحجز'],
            'cancelled' => ['Booking cancelled', 'تم إلغاء الحجز'],
            'refunded' => ['Booking refund completed', 'تم استرداد مبلغ الحجز'],
        };
        $number = (string) $booking->booking_no;
        $data = ['booking_id' => (string) $booking->id, 'booking_no' => $number];
        if ($refundId !== null) $data['refund_id'] = $refundId;
        // Refund amounts are financial information: send only to owners.
        if ($refundCents !== null) $data += ['amount_cents' => $refundCents, 'currency' => trim($booking->currency)];
        // Resolve creator after commit so a notification lookup cannot roll back a booking.
        $creator = null;
        if ($state !== 'refunded') {
            $companyId = (string) $booking->company_id;
            $orderId = (string) $booking->order_id;
            $key = 'booking:'.$booking->id.':'.$state.':'.$refundId;
            DB::afterCommit(static function () use ($companyId, $orderId, $state, $en, $ar, $number, $data, $key): void {
                try {
                    $creator = DB::table('rt_orders')->where('id', $orderId)->where('company_id', $companyId)->where('channel', 'b2b')->value('created_by');
                    if ($creator) app(B2BNotificationService::class)->sendToUser($companyId, (int) $creator, 'booking.'.$state, $en, $ar, $en.': '.$number, $ar.': '.$number, $data, null, hash('sha256', $key));
                } catch (\Throwable $error) {
                    Log::error('Booking creator notification requires review.', ['company_id' => $companyId, 'error_type' => get_class($error)]);
                }
            });
        }
        self::owners((string) $booking->company_id, 'booking.'.$state, $en, $ar, $en.': '.$number, $ar.': '.$number, $data, 'booking:'.$booking->id.':'.$state.':'.$refundId, $creator === null ? null : (int) $creator);
    }

    public static function finance(string $companyId, string $operation, ?int $amount, string $reference, ?string $bookingId = null): void
    {
        $message = match ($operation) {
            'wallet_topup' => ['wallet.credited', 'Wallet topped up', 'تم شحن المحفظة'],
            'wallet_booking_capture' => ['wallet.debited', 'Wallet payment completed', 'تم الخصم من المحفظة'],
            'wallet_refund' => ['wallet.refunded', 'Wallet refund completed', 'تم رد المبلغ للمحفظة'],
            'set_credit_limit' => ['credit.limit_updated', 'Credit limit updated', 'تم تعديل الحد الائتماني'],
            'credit_settlement' => ['credit.settled', 'Credit payment recorded', 'تم تسجيل سداد الائتمان'],
            'credit_freeze' => ['credit.frozen', 'Credit frozen', 'تم تجميد الائتمان'],
            'credit_unfreeze' => ['credit.unfrozen', 'Credit reactivated', 'تم إعادة تفعيل الائتمان'],
            default => null,
        };
        if ($message === null) return;
        [$type, $en, $ar] = $message;
        $suffix = $amount === null ? '' : ' — USD '.number_format($amount / 100, 2, '.', '');
        self::owners($companyId, $type, $en, $ar, $en.$suffix, $ar.$suffix, ['amount_cents' => $amount, 'currency' => 'USD', 'booking_id' => $bookingId], 'finance:'.$reference);
    }

    public static function loyalty(string $companyId, ?string $bookingId, string $operation, int $points, string $key): void
    {
        [$type, $en, $ar] = match ($operation) {
            'booking_earn' => ['loyalty.points_earned', 'Loyalty points earned', 'تم اكتساب نقاط الولاء'],
            'booking_void' => ['loyalty.points_deducted', 'Booking points reversed', 'تم إلغاء نقاط الحجز'],
            'booking_release' => ['loyalty.points_available', 'Loyalty points available', 'نقاط الولاء متاحة'],
            'manual_credit' => ['loyalty.points_added', 'Loyalty points added', 'تم إضافة نقاط الولاء'],
            'manual_debit' => ['loyalty.points_deducted', 'Loyalty points deducted', 'تم خصم نقاط الولاء'],
        };
        self::owners($companyId, $type, $en, $ar, $en.': '.abs($points), $ar.': '.abs($points), ['points' => $points, 'booking_id' => $bookingId], 'loyalty:'.$key);
    }
}
