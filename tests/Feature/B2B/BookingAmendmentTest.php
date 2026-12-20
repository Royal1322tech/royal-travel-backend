<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingAmendments;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class BookingAmendmentTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['booking_amendments.enabled' => true, 'firebase.enabled' => false]);
    }

    private function fixture(): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        DB::table('rt_bookings')->where('id', $booking)->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        return [$company, $user, $token, $booking];
    }

    private function open(string $token, string $booking, string $key = 'amendment-key-123456')
    {
        $this->app['auth']->forgetGuards();
        return $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson("/api/v1/b2b/bookings/$booking/amendments", ['requested_changes' => 'Change check-in date']);
    }

    private function action(string $token, string $id, array $data)
    {
        $this->app['auth']->forgetGuards();
        return $this->withToken($token)->postJson("/api/v1/b2b/amendments/$id/actions", $data);
    }

    private function quote(string $id, int $user): void
    {
        app(BookingAmendments::class)->act($id, 'admin', $user, 'quote', [
            'amount' => '10.50', 'currency' => 'USD', 'description' => 'Manual price',
            'expires_at' => now()->addHour()->toIso8601String(),
        ]);
    }

    public function test_workflow_ownership_versions_and_financial_invariance(): void
    {
        [$company, $user, $token, $booking] = $this->fixture();
        $before = DB::table('rt_bookings')->where('id', $booking)->first();
        $wallet = DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->first();
        $id = $this->open($token, $booking)->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->open($token, $booking)->assertOk()->assertJsonPath('id', $id);
        $this->open($token, $booking, 'amendment-other-123456')->assertConflict();
        [, $other] = $this->member($company);
        $this->open($other, $booking)->assertNotFound();
        $this->action($other, $id, ['action' => 'cancel'])->assertNotFound();
        $this->action($token, $id, ['action' => 'accept', 'version' => 1])->assertConflict();
        $service = app(BookingAmendments::class);
        $service->act($id, 'admin', $user->id, 'review');
        $this->quote($id, $user->id);
        $this->quote($id, $user->id);
        $this->action($token, $id, ['action' => 'accept', 'version' => 1])->assertConflict();
        $this->action($token, $id, ['action' => 'accept', 'version' => 2])->assertOk()->assertJsonPath('status', 'approved');
        $this->action($token, $id, ['action' => 'cancel'])->assertConflict();
        $this->assertEquals($before, DB::table('rt_bookings')->where('id', $booking)->first());
        $this->assertEquals($wallet, DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->first());
        $this->assertDatabaseHas('rt_b2b_notifications', ['user_id' => $user->id, 'type' => 'booking_amendment']);
        $this->assertDatabaseHas('rt_booking_amendment_events', ['amendment_id' => $id, 'action' => 'accept', 'quote_version' => 2]);
    }

    public function test_expiration_rejection_and_flag(): void
    {
        [, $user, $token, $booking] = $this->fixture();
        config(['booking_amendments.enabled' => false]);
        $this->open($token, $booking)->assertNotFound();
        config(['booking_amendments.enabled' => true]);
        $id = $this->open($token, $booking)->assertCreated()->json('id');
        app(BookingAmendments::class)->act($id, 'admin', $user->id, 'review');
        $this->quote($id, $user->id);
        $this->travel(2)->hours();
        $this->action($token, $id, ['action' => 'accept', 'version' => 1])->assertConflict();
        $this->assertDatabaseHas('rt_booking_amendments', ['id' => $id, 'status' => 'expired']);
        $id = $this->open($token, $booking, 'amendment-other-123456')->assertCreated()->json('id');
        app(BookingAmendments::class)->act($id, 'admin', $user->id, 'review');
        $this->quote($id, $user->id);
        $this->action($token, $id, ['action' => 'reject', 'version' => 1])->assertOk()->assertJsonPath('status', 'rejected');
    }

    public function test_admin_permissions_and_manual_quote_form(): void
    {
        [, $user, $token, $booking] = $this->fixture();
        $id = $this->open($token, $booking)->assertCreated()->json('id');
        $url = "/admin/amendments/$id";
        $this->withoutVite();
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->withSession(['auth_portal' => 'admin']);
        $this->actingAs($user, 'web')->get($url)->assertForbidden();
        $admin = \App\Models\User::factory()->create(['must_change_password' => false]);
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rt_user_roles')->insert([
            'user_id' => $admin->id, 'company_id' => null,
            'role_id' => DB::table('rt_roles')->where('code', 'super_admin')->where('portal', 'admin')->value('id'),
        ]);
        $this->actingAs($admin, 'web')->get($url)->assertOk()->assertSee('Requested changes');
        $this->post($url, ['action' => 'review'])->assertRedirect();
        $this->post($url, [
            'action' => 'quote', 'amount' => '15.25', 'currency' => 'USD',
            'description' => 'Manual proposal', 'expires_at' => now()->addHour()->toIso8601String(),
        ])->assertRedirect();
        $this->assertDatabaseHas('rt_booking_amendment_quotes', ['amendment_id' => $id, 'source' => 'manual', 'version' => 1]);
        $this->get($url)->assertOk()->assertSee('Manual proposal');
        $this->post($url, ['action' => 'completed'])->assertSessionHasErrors('action');
    }

    public function test_creation_validation_history_messages_and_cancellation(): void
    {
        [$company, $user, $token, $booking] = $this->fixture();
        DB::table('rt_bookings')->where('id', $booking)->update(['status' => 'draft']);
        $this->open($token, $booking)->assertConflict();
        DB::table('rt_bookings')->where('id', $booking)->update(['status' => 'confirmed']);
        $id = $this->open($token, $booking)->assertCreated()->json('id');
        [, $outsider] = $this->member($this->company());
        $this->action($outsider, $id, ['action' => 'message', 'message' => 'hello'])->assertNotFound();
        $this->action($token, $id, ['action' => 'message', 'message' => 'Please confirm availability'])->assertOk();
        $this->action($token, $id, ['action' => 'message'])->assertUnprocessable();
        $this->action($token, $id, ['action' => 'completed'])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/b2b/amendments/$id")->assertOk()
            ->assertJsonPath('history.data.0.message', 'Please confirm availability');
        $this->action($token, $id, ['action' => 'cancel'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->action($token, $id, ['action' => 'message', 'message' => 'late'])->assertConflict();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->withHeader('Idempotency-Key', 'amendment-key-123456')
            ->postJson("/api/v1/b2b/bookings/$booking/amendments", ['requested_changes' => 'Different request'])->assertConflict();
        $this->open($token, $booking, 'amendment-other-123456')->assertCreated();
    }
}
