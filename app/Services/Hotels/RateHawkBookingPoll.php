<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class RateHawkBookingPoll
{
    public const INTERVAL_SECONDS = 5;

    // Session lock spans HTTP and recording its outcome, without an open SQL transaction.
    // PostgreSQL releases it on worker disconnect. Keep the same PDO for unlock.
    public static function exclusive(string $bookingId, callable $work, bool $startingFinish = false): array
    {
        $connection = DB::connection();
        $connection->reconnectIfMissingConnection();
        $pdo = $connection->getPdo();
        $key = 'ratehawk-finish:'.strtolower($bookingId);
        $lock = $pdo->prepare('SELECT pg_try_advisory_lock(hashtextextended(?, 0))');
        $lock->execute([$key]);
        if (!$lock->fetchColumn()) {
            if ($startingFinish) {
                throw new RuntimeException('Supplier booking operation already in progress.');
            }
            return ['booking_id' => $bookingId, 'status' => 'processing'];
        }
        try {
            return $work();
        } finally {
            $pdo->prepare('SELECT pg_advisory_unlock(hashtextextended(?, 0))')->execute([$key]);
        }
    }

    // Commit eligibility and progress before HTTP, including for a worker that never returns.
    public static function claim(string $attemptId): bool
    {
        return DB::transaction(function () use ($attemptId): bool {
            $attempt = DB::table('rt_supplier_booking_attempts')->where('id', $attemptId)->lockForUpdate()->firstOrFail();
            $now = now();
            if (!in_array($attempt->state, ['processing', 'finish_unknown'], true)
                || $attempt->final_status_requested_at !== null) {
                return false;
            }
            $finalAt = $attempt->booking_cutoff_at
                ? \Illuminate\Support\Carbon::parse($attempt->booking_cutoff_at)->subSecond() : null;
            $final = $finalAt !== null && $now->gte($finalAt);
            if (!$final && $attempt->next_status_poll_at !== null
                && $now->lt(\Illuminate\Support\Carbon::parse($attempt->next_status_poll_at))) {
                return false;
            }
            $next = $now->copy()->addSeconds(self::INTERVAL_SECONDS);
            if ($finalAt !== null && $next->gt($finalAt)) {
                $next = $finalAt;
            }
            DB::table('rt_supplier_booking_attempts')->where('id', $attemptId)->update([
                'status_poll_count' => $attempt->status_poll_count + 1,
                'next_status_poll_at' => $next,
                'final_status_requested_at' => $final ? $now : null,
            ]);
            return true;
        });
    }

    public static function cutoff(): mixed
    {
        $seconds = config('etg_booking.maximum_seconds');
        if ($seconds === null || $seconds === '') {
            return null;
        }
        if (filter_var($seconds, FILTER_VALIDATE_INT) === false || (int) $seconds < 2) {
            throw new RuntimeException('ETG_BOOKING_MAXIMUM_SECONDS must be an integer of at least two seconds.');
        }
        return now()->addSeconds((int) $seconds);
    }

    public static function claimOrderInfo(string $key): void
    {
        DB::transaction(function () use ($key): void {
            $attempt = DB::table('rt_supplier_booking_attempts')->where('request_key', $key)
                ->where('operation', 'ratehawk_hotel_booking')->lockForUpdate()->firstOrFail();
            $booking = DB::table('rt_bookings')->where('id', $attempt->booking_id)->firstOrFail();
            $delay = max(0, (int) config('etg_booking.info_delay_seconds'));
            $confirmed = $booking->confirmed_at;
            if ($confirmed === null || now()->lt(\Illuminate\Support\Carbon::parse($confirmed)->addSeconds($delay))
                || ($attempt->next_order_info_at !== null && now()->lt(\Illuminate\Support\Carbon::parse($attempt->next_order_info_at)))) {
                throw new RuntimeException('Supplier order information is not yet due.');
            }
            DB::table('rt_supplier_booking_attempts')->where('id', $attempt->id)->update([
                'next_order_info_at' => now()->addSeconds(max(0, (int) config('etg_booking.info_interval_seconds'))),
            ]);
        });
    }

    public static function definitiveStatusError(?string $code): bool
    {
        return in_array($code, ['block', 'charge', 'soldout', 'provider', 'not_allowed',
            'booking_finish_did_not_succeed', '3ds', 'book_limit'], true);
    }
}
