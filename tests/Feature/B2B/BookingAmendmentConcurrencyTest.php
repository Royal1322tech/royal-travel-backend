<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingAmendments;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class BookingAmendmentConcurrencyTest extends TestCase
{
    use B2BBookingApiFixtures;

    public function test_two_creations_contend_on_booking_lock(): void
    {
        if (!function_exists('pcntl_fork') || !filter_var(env('ROYAL_AMENDMENT_RACE_TEST'), FILTER_VALIDATE_BOOLEAN)
            || DB::connection()->getDatabaseName() !== 'royal_mod01_test') {
            $this->markTestSkipped('Requires explicit disposable royal_mod01_test database and pcntl.');
        }
        $this->setUpB2BFixtures();
        config(['firebase.enabled' => false]);
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        DB::table('rt_bookings')->where('id', $booking)->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        DB::disconnect();
        $dir = sys_get_temp_dir().'/amendment-race-'.bin2hex(random_bytes(6));
        mkdir($dir, 0700);
        $pids = [];
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    $deadline = microtime(true) + 10;
                    while (!is_file("$dir/go") && microtime(true) < $deadline) {
                        usleep(10000);
                    }
                    DB::select("select set_config('application_name', ?, false)", ["amendment_race_$i"]);
                    DB::statement("SET lock_timeout = '15s'");
                    try {
                        app(BookingAmendments::class)->create($booking, $company, $user->id, hash('sha256', "key-$i"), 'Change dates');
                        $result = 201;
                    } catch (HttpException $exception) {
                        $result = $exception->getStatusCode();
                    }
                    file_put_contents("$dir/$i", (string) $result);
                } finally {
                    posix_kill(getmypid(), SIGKILL);
                }
            }
            $pids[] = $pid;
        }
        try {
            DB::beginTransaction();
            DB::table('rt_bookings')->where('id', $booking)->lockForUpdate()->first();
            touch("$dir/go");
            $deadline = microtime(true) + 10;
            do {
                usleep(20000);
                DB::select('select pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name', 'like', 'amendment_race_%')
                    ->where('wait_event_type', 'Lock')->count();
            } while ($waiting < 2 && microtime(true) < $deadline);
            DB::commit();
            foreach ($pids as $pid) {
                pcntl_waitpid($pid, $status);
            }
            $results = [(int) file_get_contents("$dir/0"), (int) file_get_contents("$dir/1")];
            sort($results);
            $this->assertSame(2, $waiting);
            $this->assertSame([201, 409], $results);
            $this->assertSame(1, DB::table('rt_booking_amendments')->where('booking_id', $booking)->count());
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach (glob("$dir/*") as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }
}
