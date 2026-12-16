<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Current time from PostgreSQL. clock_timestamp() advances inside a transaction, so reading it after the
 * row locks are held gives one ordering for competing sessions regardless of application server clocks.
 */
class DatabaseClock
{
    public function now(): CarbonImmutable
    {
        $now = DB::selectOne("SELECT to_char(clock_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US') AS now")->now;

        return CarbonImmutable::parse($now, 'UTC');
    }
}
