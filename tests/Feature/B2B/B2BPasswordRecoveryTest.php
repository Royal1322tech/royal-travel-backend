<?php

namespace Tests\Feature\B2B;

use App\Mail\B2BPasswordRecoveryMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class B2BPasswordRecoveryTest extends TestCase
{
    use DatabaseTransactions;

    private const API = '/api/v1/b2b/auth/';
    private const OLD = 'PreviousPass123!';
    private const NEW = 'Replacement123!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config(['b2b_recovery.reset_url' => 'https://customer.example.test/reset-password']);
        Mail::fake();
    }

    public function test_owner_uses_branded_mail_and_reset_revokes_sanctum_tokens_and_old_web_session(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::OLD)]);
        $account = $this->membership($user);
        $oldToken = $user->createToken('test')->plainTextToken;
        $invitation = Password::broker('b2b_users')->createToken($user);
        $guardKey = Auth::guard('web')->getName();
        $this->withSession([$guardKey => $user->id]);

        $token = $this->issue($account);
        $record = DB::table('b2b_recovery_tokens')->where('email', $user->email)->first();
        $this->assertSame($account['company_id'], $record->company_id);
        $this->assertNotSame($token, $record->token);
        $this->assertTrue(Hash::check($token, $record->token));

        $this->reset($account, $token)->assertOk()
            ->assertExactJson(['message' => 'Password reset successfully. Please sign in.']);
        $this->assertTrue(Hash::check(self::NEW, $user->fresh()->password));
        $this->assertFalse($user->tokens()->exists());
        $this->assertTrue(Password::broker('b2b_users')->tokenExists($user, $invitation));
        $this->withToken($oldToken)->getJson('/api/v1/b2b/me')->assertUnauthorized();
        $this->flushHeaders();
        Auth::shouldUse('web');
        Auth::forgetGuards();
        $this->get(route('b2b.login'))->assertOk()->assertSessionMissing($guardKey);

        $this->post(route('b2b.login.submit'), $account + ['password' => self::NEW])->assertRedirect();
        $this->assertSame($user->fresh()->b2b_session_version, session('b2b_password_session_version'));
        Auth::forgetGuards();
        $this->get(route('b2b.login'))->assertRedirect();

        $this->reset($account, $token)->assertUnprocessable()
            ->assertExactJson(['message' => 'The password reset link is invalid or expired.']);
        $this->postJson(self::API.'login', $account + ['password' => self::OLD, 'channel' => 'website'])->assertUnprocessable();
        $this->postJson(self::API.'login', $account + ['password' => self::NEW, 'channel' => 'website'])->assertOk();
    }

    public function test_employee_token_is_company_bound_and_eligibility_is_rechecked(): void
    {
        $user = User::factory()->create();
        $account = $this->membership($user, 'company_employee');
        $other = $this->membership($user, 'company_employee');
        $token = $this->issue($account);
        $this->reset($other, $token)->assertUnprocessable();
        $this->reset($account, str_repeat('a', 64))->assertUnprocessable();

        DB::table('rt_company_memberships')->where('company_id', $account['company_id'])->update(['approved_at' => null]);
        $this->reset($account, $token)->assertUnprocessable();
        DB::table('rt_company_memberships')->where('company_id', $account['company_id'])->update(['approved_at' => now()]);
        $this->reset($account, $token)->assertOk();
    }

    public function test_expired_tokens_and_weak_or_oversized_passwords_are_rejected(): void
    {
        $account = $this->membership(User::factory()->create());
        $token = $this->issue($account);
        $this->reset($account, $token, 'Weak')->assertJsonValidationErrors('password');
        $this->reset($account, $token, 'Aa1!'.str_repeat('é', 40))->assertJsonValidationErrors('password');
        $this->travel(30)->minutes();
        $this->travel(1)->seconds();
        $this->reset($account, $token)->assertUnprocessable()
            ->assertExactJson(['message' => 'The password reset link is invalid or expired.']);
    }

    public function test_enumeration_resistance_validation_and_account_rate_limits(): void
    {
        $account = $this->membership(User::factory()->create());
        $unknown = ['email' => 'unknown@example.test', 'company_id' => (string) Str::uuid()];
        $unverified = $this->membership(User::factory()->unverified()->create());
        $unapproved = $this->membership(User::factory()->create(), approved: false);
        $wrongCompany = array_replace($account, ['company_id' => (string) Str::uuid()]);
        $knownResponse = $this->postJson(self::API.'forgot-password', $account)->assertAccepted()->json();
        foreach ([$unknown, $unverified, $unapproved, $wrongCompany] as $input) {
            $this->postJson(self::API.'forgot-password', $input)->assertAccepted()->assertExactJson($knownResponse);
        }
        Mail::assertSentCount(1);

        $this->post(self::API.'forgot-password', ['email' => 'invalid', 'company_id' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'company_id']);
        $this->postJson(self::API.'forgot-password', $wrongCompany)->assertAccepted();
        $this->postJson(self::API.'forgot-password', $account)->assertTooManyRequests();
        foreach (range(1, 5) as $attempt) {
            $this->reset($unknown, str_repeat('a', 64))->assertUnprocessable();
        }
        $this->reset($unknown, str_repeat('a', 64))->assertTooManyRequests();
    }

    public function test_mail_failure_keeps_response_generic_and_does_not_log_transport_details(): void
    {
        $account = $this->membership(User::factory()->create());
        Mail::shouldReceive('mailer')->once()->with('smtp')
            ->andThrow(new \RuntimeException('Sensitive transport details'));
        Log::spy();

        $this->postJson(self::API.'forgot-password', $account)->assertAccepted()
            ->assertExactJson(['message' => 'If the account is eligible, a password reset link will be sent.']);
        Log::shouldHaveReceived('warning')->once()->with(
            'B2B password recovery could not issue or deliver a link.',
            ['exception_type' => \RuntimeException::class],
        );
    }

    private function membership(User $user, string $role = 'company_admin', bool $approved = true): array
    {
        $companyId = (string) Str::uuid();
        DB::table('rt_companies')->insert(['id' => $companyId, 'legal_name' => 'Synthetic Recovery', 'status' => $approved ? 'approved' : 'pending']);
        DB::table('rt_company_memberships')->insert([
            'id' => (string) Str::uuid(),
            'company_id' => $companyId,
            'user_id' => $user->id,
            'role_code' => $role,
            'status' => 'active',
            'approved_at' => now(),
        ]);

        return ['email' => $user->email, 'company_id' => $companyId];
    }

    private function issue(array $account): string
    {
        $this->postJson(self::API.'forgot-password', $account)->assertAccepted();
        $token = null;
        Mail::assertSent(B2BPasswordRecoveryMail::class, function (B2BPasswordRecoveryMail $mail) use ($account, &$token): bool {
            $this->assertSame('Royal Vacation | Reset your B2B password', $mail->envelope()->subject);
            $link = $mail->content()->with['link'];
            $this->assertSame('customer.example.test', parse_url($link, PHP_URL_HOST));
            $this->assertSame('/reset-password', parse_url($link, PHP_URL_PATH));
            $this->assertNull(parse_url($link, PHP_URL_QUERY));
            parse_str(parse_url($link, PHP_URL_FRAGMENT), $fields);
            $this->assertSame($account['company_id'], $fields['company_id']);
            $this->assertSame($account['email'], $fields['email']);
            $this->assertStringContainsString('This link expires in 30 minutes', $mail->render());
            $token = $fields['token'];

            return $mail->hasTo($account['email']);
        });

        return $token;
    }

    private function reset(array $account, string $token, string $password = self::NEW): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(self::API.'reset-password', $account + [
            'token' => $token,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }
}
