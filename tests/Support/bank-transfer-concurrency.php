<?php

// Standalone PostgreSQL contention acceptance. Refuses all non-isolated databases.
use App\Models\User;
use App\Services\Finance\BankTransferFunding;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.connections.pgsql.host') !== 'royal-funding-test-db'
    || DB::connection()->getDatabaseName() !== 'royal_test') exit(2);
config(['bank_transfer.enabled' => true, 'bank_topup.enabled' => false, 'broadcasting.default' => 'null']);
if (($argv[1] ?? '') === 'worker') {
    DB::statement("SET application_name = 'bank_funding_race'");
    app(BankTransferFunding::class)->review($argv[2], User::findOrFail((int) $argv[3]), [
        'decision' => 'approve', 'funds_received' => true, 'bank_reference' => 'RACE-TEST',
    ]);
    exit(0);
}
$checks = 0;
$check = function (bool $ok, string $message) use (&$checks) {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
};
$app->make(Kernel::class)->call('db:seed', ['--class' => 'RolesAndPermissionsSeeder', '--force' => true]);
$company = (string) Str::uuid();
$user = User::factory()->create();
$admin = User::factory()->create();
DB::table('rt_companies')->insert(['id' => $company, 'legal_name' => 'Concurrent Synthetic', 'status' => 'approved']);
DB::table('rt_company_memberships')->insert(['id' => Str::uuid(), 'company_id' => $company, 'user_id' => $user->id,
    'role_code' => 'company_admin', 'status' => 'active', 'approved_by' => $user->id, 'approved_at' => now()]);
DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
$role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'role_id' => $role]);
foreach (['wallet_topups.view', 'wallet_topups.manage'] as $code) {
    DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role,
        'permission_id' => DB::table('rt_permissions')->where('code', $code)->value('id')]);
}
$bank = DB::table('rt_bank_accounts')->insertGetId(['bank_name' => 'Synthetic', 'account_name' => 'Synthetic',
    'account_number' => 'RACE', 'currency' => 'USD', 'swift' => 'TESTEGCA', 'is_active' => true, 'details_confirmed' => true]);
$row = app(BankTransferFunding::class)->create($company, $user->id, [
    'bank_account_id' => $bank, 'amount_cents' => 7000, 'currency' => 'USD', 'request_key' => Str::random(20),
]);
$file = new UploadedFile(__DIR__.'/../Fixtures/company-logo.png', 'receipt.png', 'image/png', null, true);
app(BankTransferFunding::class)->submit($row->id, $company, $user->id, $file);
DB::beginTransaction();
DB::table('rt_wallet_topup_requests')->where('id', $row->id)->lockForUpdate()->first();
$workers = [];
for ($i = 0; $i < 2; $i++) {
    $process = proc_open([PHP_BINARY, __FILE__, 'worker', $row->id, (string) $admin->id],
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start worker.');
    fclose($pipes[0]);
    $workers[] = [$process, $pipes];
}
$blocked = 0;
for ($i = 0; $i < 50; $i++) {
    DB::select('SELECT pg_stat_clear_snapshot()');
    $blocked = (int) DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name = 'bank_funding_race' AND wait_event_type = 'Lock'")->n;
    if ($blocked === 2) break;
    usleep(100000);
}
DB::commit();
$check($blocked === 2, 'Both real processes must contend on the request lock.');
foreach ($workers as [$process, $pipes]) {
    stream_get_contents($pipes[1]); fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $check(proc_close($process) === 0, 'Worker failed: '.$error);
}
$check(DB::table('rt_b2b_finance_entries')->where('company_id', $company)->where('reference', $row->reference)->count() === 1, 'Duplicate ledger credit.');
$check((int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents') === 7000, 'Incorrect balance.');
$check(DB::table('rt_bank_transfer_events')->where('request_id', $row->id)->where('event', 'approved')->count() === 1, 'Duplicate decision.');
$check(DB::table('rt_b2b_notifications')->where('company_id', $company)->where('type', 'bank_transfer.approved')->count() === 1, 'Duplicate requester notice.');
$check(DB::table('rt_wallet_topup_requests')->where('id', $row->id)->value('confirmation_state') === null, 'Automatic booking resume.');
$check(DB::table('rt_bookings')->where('company_id', $company)->count() === 0, 'Unexpected booking.');
$check(DB::table('rt_bank_transfer_events')->where('request_id', $row->id)->whereNull('notified_at')->count() === 0, 'After-commit notices not delivered.');
$check(DB::table('jobs')->count() === 0, 'Unexpected business job.');
echo "PASS: $checks PostgreSQL concurrency/after-commit checks; one credit and one requester outcome.\n";
