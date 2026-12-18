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
        $now = now();
        return DB::table('rt_supplier_booking_attempts')->where('id', $attemptId)
            ->whereIn('state', ['processing', 'finish_unknown'])
            ->where(fn ($q) => $q->whereNull('next_status_poll_at')
                ->orWhere('next_status_poll_at', '<=', $now->format('Y-m-d H:i:s.uP')))
            ->increment('status_poll_count', 1, [
                'next_status_poll_at' => $now->addSeconds(self::INTERVAL_SECONDS)->format('Y-m-d H:i:s.uP'),
            ]) === 1;
    }

    public static function definitiveStatusError(?string $code): bool
    {
        return in_array($code, ['block', 'charge', 'soldout', 'provider', 'not_allowed',
            'booking_finish_did_not_succeed', '3ds', 'book_limit'], true);
    }
}
