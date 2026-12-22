<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Offline\OfflineBooking;
use App\Services\Offline\OfflineCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\DeferredPaymentFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

/** Pay later for Offline bookings: stock, hotel release and restock rules. */
final class OfflineDeferredPaymentTest extends TestCase
{
    use B2BBookingApiFixtures, DatabaseTransactions, DeferredPaymentFixtures, OfflineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDeferred();
        $this->withoutVite();
    }

    private function fixture(int $wallet = 50000): array
    {
        $company = $this->company($wallet);
        [$user, $token] = $this->member($company, 'company_admin');

        return [$company, $user, $token, $this->offlineOffer($company)];
    }

    private function body(string $company, User $user, array $offer): array
    {
        $q = app(OfflineCatalog::class)->quote($company, $user->id, $offer['input']);

        return ['quote_token' => $q['quote_token'], 'accepted_total_minor' => $q['total_minor'], 'accepted_policy_version' => $q['policy_version'],
            'customer' => ['first_name' => 'Synthetic', 'last_name' => 'Customer', 'email' => 'customer@example.test'],
            'contact_email' => 'fixture@example.test', 'contact_phone' => '+20100000000',
            'guests' => [['first_name' => 'Synthetic', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => true],
                ['first_name' => 'Second', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => false],
                ['first_name' => 'Child', 'last_name' => 'Fixture', 'guest_type' => 'child', 'room_index' => 0, 'age' => 8, 'is_lead' => false]]];
    }

    private function submit(array $fixture, ?string $key = null): string
    {
        [$company, $user, , $offer] = $fixture;

        return app(OfflineBooking::class)->submit($company, $user->id, $this->body($company, $user, $offer) + ['payment_mode' => 'pay_later'],
            $key ?? 'offline-'.Str::random(16))['booking_id'];
    }

    private function confirm(string $id, User $user): void
    {
        app(OfflineBooking::class)->decide($id, $user->id, ['action' => 'confirm', 'hotel_reference' => 'HOTEL-1', 'hotel_terms_verified' => true]);
    }

    private function stock(array $fixture): int
    {
        return (int) DB::table('rt_offline_inventory')->where('room_id', $fixture[3]['room'])->min('remaining');
    }

    private function refused(callable $work, int $status): void
    {
        try {
            $work();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode(), $e->getMessage());

            return;
        }
        $this->fail('Expected HTTP '.$status);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['must_change_password' => false]);
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        foreach (DB::table('rt_permissions')->where('code', 'like', 'offline_%')->pluck('id') as $permission) {
            DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
        }
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'role_id' => $role]);
        $this->app['auth']->forgetGuards();

        return $admin;
    }

    public function test_quote_submit_confirm_and_pay_through_the_api(): void
    {
        $f = [$company, $user, $token, $offer] = $this->fixture();
        $quote = $this->withToken($token)->postJson('/api/v1/b2b/offline-quotes', $offer['input']);
        $this->assertContains($quote->status(), [200, 201], $quote->getContent());
        $options = array_column($quote->json('data.payment_options') ?? $quote->json('payment_options'), 'deadline_at', 'mode');
        $this->assertSame(['pay_now', 'pay_later'], array_keys($options));

        $body = $this->body($company, $user, $offer) + ['payment_mode' => 'pay_later'];
        $this->withHeader('Idempotency-Key', 'offline-pay-later-key');
        $response = $this->postJson('/api/v1/b2b/offline-bookings', $body)->assertCreated()
            ->assertJsonPath('data.payment_status', 'unpaid')->assertJsonPath('data.payment.status', 'unpaid')->assertJsonPath('data.payment.can_pay', false);
        $id = $response->json('data.booking_id');
        $this->postJson('/api/v1/b2b/offline-bookings', $body)->assertCreated()->assertJsonPath('data.booking_id', $id);
        $this->assertNoMoneyMoved($id, $company);
        $this->pay($id, $token)->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_PAYABLE');

        $service = app(OfflineBooking::class);
        $this->refused(fn () => $service->decide($id, $user->id, ['action' => 'confirm', 'hotel_reference' => 'HOTEL-1']), 422);
        $this->assertSame(1, $this->stock($f));
        $this->confirm($id, $user);
        $this->confirm($id, $user);
        $this->assertSame(0, $this->stock($f), 'An unpaid confirmation consumes stock once.');
        $this->assertNoMoneyMoved($id, $company);
        $mail = $this->mailTo('fixture@example.test');
        $this->assertCount(1, array_filter($mail, fn ($s) => str_contains($s, 'payment due')));
        $this->assertSame([], array_filter($this->sentMail, fn ($m) => $m->getAttachments() !== []));

        $this->pay($id, $token)->assertOk()->assertJsonPath('data.payment.status', 'paid');
        $this->pay($id, $token)->assertOk();
        $this->assertSame(36800, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame('captured', DB::table('rt_offline_bookings')->where('booking_id', $id)->value('payment'));
        $this->assertSame(1, DB::table('rt_loyalty_entries')->where('dedupe_key', "earn:$id")->count());
        $this->assertCount(1, array_filter($this->sentMail, fn ($m) => count($m->getAttachments()) === 3));
        $this->assertSame(0, $this->stock($f));

        // Paid bookings keep the reviewed cancellation and refund workflow.
        $preview = $service->preview($id);
        $service->cancel($id, $user->id, 'Plans changed', true, $preview['preview_token']);
        $service->cancelDecision($id, $user->id, ['action' => 'cancel_approve', 'refund_minor' => 13200, 'reason' => 'Verified', 'evidence' => 'Hotel approval']);
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
    }

    public function test_disabled_gate_contradictory_or_changed_terms_are_refused(): void
    {
        $f = [$company, $user, , $offer] = $this->fixture();
        config(['deferred_payment.offline_enabled' => false]);
        $this->refused(fn () => $this->submit($f), 409);
        config(['deferred_payment.offline_enabled' => true]);
        $id = $this->submit($f);

        $policy = json_decode(DB::table('rt_offline_offers')->where('id', $offer['offer'])->value('policy'), true);
        DB::table('rt_offline_offers')->where('id', $offer['offer'])->update(['policy' => json_encode(['tiers' => [['start_at' => null, 'end_at' => null, 'penalty_cents' => 100]]] + $policy)]);
        $this->refused(fn () => $this->confirm($id, $user), 409);
        $this->refused(fn () => $this->submit($f), 409);
        DB::table('rt_offline_offers')->where('id', $offer['offer'])->update(['policy' => json_encode(['contract_deadline' => now()->addDays(5)->toISOString()] + $policy)]);
        $this->refused(fn () => $this->confirm($id, $user), 409);
        $this->assertSame('pending', DB::table('rt_bookings')->where('id', $id)->value('status'));
        $this->assertSame(1, $this->stock($f));
        $this->assertNoMoneyMoved($id, $company);
        DB::table('rt_offline_offers')->where('id', $offer['offer'])->update(['policy' => json_encode($policy)]);
        $this->confirm($id, $user);
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $id)->value('status'));
    }

    public function test_admin_confirmation_needs_one_remaining_hour(): void
    {
        $f = $this->fixture();
        $id = $this->submit($f);
        $deadline = DeferredPayments::time($this->deferred($id)->deadline_at);
        $this->setClock($deadline->subSeconds(3599));
        $this->refused(fn () => $this->confirm($id, $f[1]), 409);
        $this->setClock($deadline->subSeconds(3600));
        $this->confirm($id, $f[1]);
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $id)->value('status'));
    }

    public function test_unstarted_pending_request_closes_at_the_deadline(): void
    {
        $f = $this->fixture();
        $id = $this->submit($f);
        $this->passDeadline($id);
        $this->refused(fn () => $this->confirm($id, $f[1]), 409);
        $this->process();
        $this->process();
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $id)->value('status'));
        $this->assertSame(['expired', 'completed'], [$this->deferred($id)->state, $this->deferred($id)->release_state]);
        $this->assertSame(1, $this->stock($f));
        $this->refused(fn () => $this->confirm($id, $f[1]), 409);
        $this->refused(fn () => app(OfflineBooking::class)->cancelDecision($id, $f[1]->id, ['action' => 'restock', 'reason' => 'Nothing was allocated']), 409);
        $this->assertSame(1, $this->stock($f));
        $this->assertNoMoneyMoved($id, $f[0]);
        $this->assertSame(1, DB::table('rt_offline_events')->where('booking_id', $id)->where('action', 'payment_expired')->count());
    }

    public function test_expired_confirmed_booking_keeps_stock_until_verified_release_and_explicit_restock(): void
    {
        $f = [$company, $user, $token] = $this->fixture();
        $id = $this->submit($f);
        $this->confirm($id, $user);
        $this->passDeadline($id, '2 days');
        $this->process();
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $id)->value('status'), 'No invented hotel release.');
        $this->assertSame(['expired', 'hotel_release'], [$this->deferred($id)->state, $this->deferred($id)->release_state]);
        $this->assertSame(0, $this->stock($f));
        $this->pay($id, $token)->assertStatus(409)->assertJsonPath('code', 'PAYMENT_WINDOW_EXPIRED');
        $this->assertNotEmpty(array_filter($this->mailTo('operations@example.test'), fn ($s) => str_contains($s, 'hotel release')));

        $service = app(OfflineBooking::class);
        $restock = fn () => $service->cancelDecision($id, $user->id, ['action' => 'restock', 'reason' => 'Returned to sale']);
        $this->refused($restock, 409);
        $this->refused(fn () => $service->cancelDecision($id, $user->id, ['action' => 'cancel_approve', 'refund_minor' => 13200, 'reason' => 'x', 'evidence' => 'x']), 409);

        $admin = $this->admin();
        $http = fn (array $data) => $this->flushHeaders()->actingAs($admin)->withSession(['auth_portal' => 'admin'])->post("/admin/offline-bookings/$id/release", $data);
        $this->post("/admin/offline-bookings/$id/release", ['action' => 'unresolved', 'reason' => 'x'])->assertForbidden();
        $http(['action' => 'released', 'reason' => 'Called'])->assertSessionHasErrors('evidence');
        $http(['action' => 'unresolved', 'reason' => 'Hotel did not answer'])->assertRedirect();
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $id)->value('status'));
        $this->assertSame(0, $this->stock($f));
        $this->actingAs($admin)->withSession(['auth_portal' => 'admin'])->get("/admin/offline-bookings/$id")->assertOk()->assertSee('Hotel release (unpaid booking)')->assertSee('System');
        $http(['action' => 'released', 'reason' => 'Hotel released the rooms', 'evidence' => 'Email from the hotel, ref 1'])->assertSessionHasNoErrors();
        $http(['action' => 'released', 'reason' => 'Hotel released the rooms', 'evidence' => 'Email from the hotel, ref 1'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $id)->value('status'));
        $this->assertSame(0, $this->stock($f), 'Release alone does not restock.');
        $restock();
        $restock();
        $this->assertSame(1, $this->stock($f));
        $this->assertNoMoneyMoved($id, $company);
        $this->assertSame('not_applicable', DB::table('rt_offline_bookings')->where('booking_id', $id)->value('refund'));
        $this->assertSame(1, DB::table('rt_offline_events')->where('booking_id', $id)->where('action', 'hotel_released')->count());

        $customer = array_filter($this->sentMail, fn ($m) => $m->getTo()[0]->getAddress() === 'fixture@example.test' && str_contains($m->getSubject(), 'Cancellation outcome'));
        $this->assertCount(1, $customer);
        $this->assertStringContainsString('No payment was taken', end($customer)->getHtmlBody());
        $this->assertStringNotContainsString('132.00', end($customer)->getHtmlBody());
    }

    public function test_deadline_during_hotel_contact_also_requires_a_verified_release(): void
    {
        $f = $this->fixture();
        $id = $this->submit($f);
        $service = app(OfflineBooking::class);
        $service->decide($id, $f[1]->id, ['action' => 'under_confirmation']);
        $this->passDeadline($id);
        $this->process();
        $this->assertSame('hotel_release', $this->deferred($id)->release_state);
        $this->refused(fn () => $this->confirm($id, $f[1]), 409);
        $this->refused(fn () => $service->decide($id, $f[1]->id, ['action' => 'reject', 'reason' => 'No']), 409);
        $service->hotelRelease($id, $f[1]->id, ['action' => 'released', 'reason' => 'Never booked', 'evidence' => 'Hotel call']);
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $id)->value('status'));
        $this->refused(fn () => $service->cancelDecision($id, $f[1]->id, ['action' => 'restock', 'reason' => 'x']), 409);
        $this->assertSame(1, $this->stock($f));
    }

    public function test_customer_cancellation_and_rejection_of_unpaid_bookings_move_no_money(): void
    {
        $f = [$company, $user, $token] = $this->fixture();
        $service = app(OfflineBooking::class);
        $rejected = $this->submit($f);
        $service->decide($rejected, $user->id, ['action' => 'reject', 'reason' => 'Unavailable']);
        $this->assertSame(['void', 'completed'], [$this->deferred($rejected)->state, $this->deferred($rejected)->release_state]);
        $pending = $this->submit($f);
        $service->cancel($pending, $user->id, 'Changed plans', false);
        $service->cancel($pending, $user->id, 'Changed plans', false);
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $pending)->value('status'));
        $confirmed = $this->submit($f);
        $this->confirm($confirmed, $user);
        $preview = $service->preview($confirmed);
        $service->cancel($confirmed, $user->id, 'Changed plans', true, $preview['preview_token']);
        $this->assertSame(['void', 'hotel_release'], [$this->deferred($confirmed)->state, $this->deferred($confirmed)->release_state]);
        $this->pay($confirmed, $token)->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_PAYABLE');
        $this->assertSame(0, $this->stock($f));
        foreach ([$rejected, $pending, $confirmed] as $id) {
            $this->assertNoMoneyMoved($id, $company);
        }
    }
}
