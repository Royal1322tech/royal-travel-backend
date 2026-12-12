<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Finance\BankTopupService;
use App\Services\Finance\B2BFinanceService;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BankAccountManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName());
        config(['bank_topup.enabled' => false, 'services.ratehawk.environment' => 'sandbox']);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        Bus::fake();
        foreach ([B2BFinanceService::class, RateHawkBookingOrchestrator::class] as $service) {
            $this->app->beforeResolving($service, fn () => throw new \LogicException('Financial/provider service must not be resolved.'));
        }
        \Illuminate\Support\Facades\Http::preventStrayRequests();
    }

    private function admin(bool $authorized = true): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        DB::table('rt_admin_access')->insert(['user_id' => $user->id, 'is_enabled' => true]);
        if ($authorized) {
            $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
            // These grants belong to the bank migration; the clean fixture seeds roles afterward.
            foreach (['bank_accounts.manage', 'wallet_topups.view', 'wallet_topups.manage'] as $code) {
                DB::table('rt_role_permissions')->insertOrIgnore([
                    'role_id' => $role,
                    'permission_id' => DB::table('rt_permissions')->where('code', $code)->value('id'),
                ]);
            }
            DB::table('rt_user_roles')->insert([
                'user_id' => $user->id, 'company_id' => null,
                'role_id' => DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id'),
            ]);
        }
        $this->actingAs($user)->withSession(['auth_portal' => 'admin']);

        return $user;
    }

    private function fields(): array
    {
        return ['bank_name' => '<script>bank</script>', 'account_name' => 'Synthetic',
            'account_number' => 'TEST-123', 'iban' => 'TEST-IBAN', 'is_active' => true, 'details_confirmed' => true];
    }

    public function test_authorized_management_is_audited_and_cannot_move_money_or_confirm_bookings(): void
    {
        $user = $this->admin();
        $tables = ['rt_bookings', 'rt_b2b_finance_accounts', 'rt_wallet_topup_requests', 'rt_b2b_finance_entries'];
        // Compare persisted records as well as preventing calls to financial/provider services.
        $before = array_map(fn ($table) => DB::table($table)->get()->toJson(), $tables);
        $this->get('/admin/bank-accounts')->assertOk()->assertSee('Bank transfer funding is disabled.');
        $this->post('/admin/bank-accounts', $this->fields())->assertRedirect();
        $id = DB::table('rt_bank_accounts')->where('account_number', 'TEST-123')->value('id');
        $this->post('/admin/bank-accounts/'.$id, ['bank_name' => 'Updated'] + $this->fields())->assertRedirect();
        $this->assertDatabaseHas('rt_bank_accounts', ['id' => $id, 'bank_name' => 'Updated', 'currency' => 'USD']);
        $this->assertDatabaseHas('rt_admin_audit_logs', ['actor_user_id' => $user->id, 'action' => 'bank_account.created', 'target_id' => (string) $id]);
        $this->assertDatabaseHas('rt_admin_audit_logs', ['actor_user_id' => $user->id, 'action' => 'bank_account.updated', 'target_id' => (string) $id]);
        $audit = DB::table('rt_admin_audit_logs')->where('target_type', 'bank_account')->get()->toJson();
        $this->assertStringNotContainsString('TEST-123', $audit);
        $this->assertStringNotContainsString('TEST-IBAN', $audit);
        $this->assertSame($before, array_map(fn ($table) => DB::table($table)->get()->toJson(), $tables));
        $this->assertFalse(config('bank_topup.enabled'));
        Bus::assertNothingDispatched();
    }

    public function test_guest_missing_permission_and_wrong_portal_are_denied(): void
    {
        $this->get('/admin/bank-accounts')->assertRedirect();
        $this->admin(false);
        $this->get('/admin/bank-accounts')->assertForbidden();
        $this->post('/admin/bank-accounts', $this->fields())->assertForbidden();
        $this->admin();
        $this->withSession(['auth_portal' => 'b2b'])->get('/admin/bank-accounts')->assertForbidden();
        $this->withSession(['auth_portal' => 'b2b'])->post('/admin/bank-accounts', $this->fields())->assertForbidden();
        $this->assertDatabaseCount('rt_bank_accounts', 0);
    }

    public function test_validation_safe_rendering_and_disabled_navigation(): void
    {
        $this->admin();
        $this->postJson('/admin/bank-accounts', ['bank_name' => str_repeat('x', 256)])->assertUnprocessable()
            ->assertJsonValidationErrors(['bank_name', 'account_name', 'account_number', 'is_active']);
        $this->post('/admin/bank-accounts', $this->fields())->assertRedirect();
        $this->get('/admin/bank-accounts')->assertOk()
            ->assertSee('&lt;script&gt;bank&lt;/script&gt;', false)
            ->assertDontSee('<script>bank</script>', false)
            ->assertSee('Wallet Top-up Requests — unavailable')
            ->assertDontSee('href="'.route('admin.wallet-topups.index').'"', false);
        Bus::assertNothingDispatched();
    }

    public function test_eligible_b2b_api_submission_stays_disabled(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $company = (string) Str::uuid();
        DB::table('rt_companies')->insert(['id' => $company, 'legal_name' => 'Synthetic Bank Test', 'status' => 'approved']);
        DB::table('rt_company_memberships')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $company, 'user_id' => $user->id,
            'role_code' => 'company_admin', 'status' => 'active', 'approved_by' => $user->id, 'approved_at' => now(),
        ]);
        DB::table('rt_user_roles')->insert([
            'user_id' => $user->id, 'company_id' => $company,
            'role_id' => DB::table('rt_roles')->where('portal', 'b2b')->where('code', 'company_admin')->value('id'),
        ]);
        $this->withToken($user->createToken('test', ['b2b:access', "company:$company"])->plainTextToken);
        $this->getJson('/api/v1/b2b/wallet-topups/bank-accounts')->assertForbidden()->assertJsonPath('message', 'Bank transfer funding is unavailable.');
        $this->postJson('/api/v1/b2b/wallet-topups/instructions', [])->assertForbidden()->assertJsonPath('message', 'Bank transfer funding is unavailable.');
        $this->postJson('/api/v1/b2b/wallet-topups/'.Str::uuid().'/submit', [])->assertForbidden()->assertJsonPath('message', 'Bank transfer funding is unavailable.');
        $this->assertDatabaseCount('rt_wallet_topup_requests', 0);
        Bus::assertNothingDispatched();
    }

    public function test_financial_routes_and_direct_service_entry_points_remain_disabled(): void
    {
        $this->admin();
        $id = (string) Str::uuid();
        $this->get('/admin/wallet-topups')->assertOk()->assertSee('Funding is disabled.');
        $this->post('/admin/wallet-topups/'.$id.'/review', ['decision' => 'approve'])->assertForbidden();
        foreach ([
            fn () => app(BankTopupService::class)->instructions($id, 1, []),
            fn () => app(BankTopupService::class)->review($id, 1, true, null),
        ] as $call) {
            try {
                $call();
                $this->fail('Disabled financial operation was accepted.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('rt_wallet_topup_requests', 0);
        Bus::assertNothingDispatched();
    }
}
