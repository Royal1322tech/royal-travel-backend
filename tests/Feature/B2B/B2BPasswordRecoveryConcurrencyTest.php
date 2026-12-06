<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class B2BPasswordRecoveryConcurrencyTest extends TestCase
{
    public function test_two_requests_cannot_redeem_the_same_token(): void
    {
        if (! function_exists('pcntl_fork') || env('B2B_RECOVERY_RACE_TEST') !== '1'
            || DB::connection()->getDatabaseName() !== 'royal_test') {
            $this->markTestSkipped('Requires pcntl and an explicitly enabled disposable royal_test database.');
        }

        Mail::fake();
        $user = User::factory()->create();
        $company = (string) Str::uuid();
        DB::table('rt_companies')->insert(['id' => $company, 'legal_name' => 'Synthetic race', 'status' => 'approved']);
        DB::table('rt_company_memberships')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $company, 'user_id' => $user->id,
            'role_code' => 'company_admin', 'status' => 'active', 'approved_at' => now(),
        ]);
        $token = Password::broker('b2b_recovery')->createToken($user);
        DB::table('b2b_recovery_tokens')->where('email', $user->email)->update(['company_id' => $company]);

        $dir = sys_get_temp_dir().'/b2b-recovery-'.Str::random(16);
        mkdir($dir, 0700);
        $workers = [];

        try {
            DB::disconnect();
            $tag = 'recovery_'.Str::random(12);

            foreach (['FirstNewPassword123!', 'SecondNewPassword123!'] as $index => $newPassword) {
                $pid = pcntl_fork();
                if ($pid === 0) {
                    $deadline = microtime(true) + 10;
                    while (! is_file("$dir/start") && microtime(true) < $deadline) {
                        usleep(10000);
                    }
                    if (! is_file("$dir/start")) {
                        exit(1);
                    }

                    DB::select("select set_config('application_name', ?, false)", ["$tag-$index"]);
                    DB::statement("set statement_timeout = '10s'");
                    $response = $this->postJson('/api/v1/b2b/auth/reset-password', [
                        'email' => $user->email, 'company_id' => $company, 'token' => $token,
                        'password' => $newPassword, 'password_confirmation' => $newPassword,
                    ]);
                    file_put_contents("$dir/$index", (string) $response->status());
                    exit(0);
                }

                $this->assertGreaterThan(0, $pid);
                $workers[] = $pid;
            }

            DB::beginTransaction();
            User::query()->lockForUpdate()->findOrFail($user->id);
            touch("$dir/start");
            $deadline = microtime(true) + 5;
            do {
                DB::select('select pg_stat_clear_snapshot()');
                $waiting = (int) DB::scalar("select count(*) from pg_stat_activity where application_name like ? and wait_event_type = 'Lock'", ["$tag-%"]);
                usleep(10000);
            } while ($waiting < 2 && microtime(true) < $deadline);
            DB::commit();

            $this->assertSame(2, $waiting);
            foreach ($workers as $pid) {
                pcntl_waitpid($pid, $status);
                $this->assertSame(0, pcntl_wexitstatus($status));
            }
            $workers = [];

            $results = [file_get_contents("$dir/0"), file_get_contents("$dir/1")];
            $this->assertEqualsCanonicalizing(['200', '422'], $results);
            $winner = $results[0] === '200' ? 'FirstNewPassword123!' : 'SecondNewPassword123!';
            $this->assertTrue(Hash::check($winner, $user->fresh()->password));
            $this->assertDatabaseMissing('b2b_recovery_tokens', ['email' => $user->email]);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $pid) {
                pcntl_waitpid($pid, $status);
            }
            foreach (glob("$dir/*") as $file) {
                unlink($file);
            }
            rmdir($dir);
            DB::table('b2b_recovery_tokens')->where('email', $user->email)->delete();
            DB::table('rt_company_memberships')->where('company_id', $company)->delete();
            DB::table('rt_companies')->where('id', $company)->delete();
            $user->delete();
        }
    }
}
