<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingSpecialRequests;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class BookingSpecialRequestsTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['mail.default' => 'array', 'mail.from.address' => 'qa@example.test', 'booking_mail.royal_inbox' => 'royal@example.test']);
    }

    private function draft(mixed $text): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $this->supplierId();
        $review = $this->review($user, $company);
        $body = $this->draftBody($review) + ['special_requests' => $text];
        $key = 'special-' . Str::random(20);
        $response = $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/b2b/bookings/draft', $body);
        return [$response, $company, $user, $token, $body, $key];
    }

    public static function invalidRequests(): array
    {
        return [['x' . str_repeat('a', 256)], [['array']], [123]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidRequests')]
    public function test_invalid_text_is_rejected(mixed $text): void
    {
        [$response] = $this->draft($text);
        $response->assertUnprocessable()->assertJsonValidationErrors('special_requests');
        $this->assertSame(0, DB::table('rt_special_requests')->where('delivery_version', 1)->count());
    }

    public static function emptyRequests(): array
    {
        return [[null], [''], ['   ']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emptyRequests')]
    public function test_empty_text_creates_no_request(?string $text): void
    {
        [$response] = $this->draft($text);
        $id = $response->assertCreated()->json('booking_id');
        $this->assertNull(app(BookingSpecialRequests::class)->read($id));
    }

    public function test_saved_text_is_scoped_escaped_and_idempotent(): void
    {
        $text = '<script>alert("request")</script> غرفة هادئة';
        [$response, , , $token, $body, $key] = $this->draft($text);
        $id = $response->assertCreated()->json('booking_id');
        $this->postJson('/api/v1/b2b/bookings/draft', $body)->assertCreated()->assertJsonPath('booking_id', $id);
        $body['special_requests'] = 'Changed terms';
        $this->postJson('/api/v1/b2b/bookings/draft', $body)->assertConflict();
        $this->assertSame(1, DB::table('rt_special_requests')->where('booking_id', $id)->count());
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$id")->assertOk()
            ->assertJsonPath('data.special_requests.text', $text)
            ->assertJsonPath('data.special_requests.delivery_status', 'saved')
            ->assertJsonPath('data.special_requests.hotel_confirmed', false);
        [, $other] = $this->member($this->company());
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson("/api/v1/b2b/bookings/$id")->assertNotFound();
        $html = view('shared.booking-special-requests', ['booking' => (object) ['id' => $id]])->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString(BookingSpecialRequests::DISCLAIMER_EN, $html);
    }

    public static function confirmationModes(): array
    {
        return [[false], [true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('confirmationModes')]
    public function test_documented_payload_and_immediate_or_delayed_confirmation(bool $delayed): void
    {
        $text = str_repeat('س', 256);
        [$response, , , $token] = $this->draft($text);
        $id = $response->assertCreated()->json('booking_id');
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok],
            'status' => $delayed ? [['status' => 'processing'], $ok] : [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertOk();
        if ($delayed) {
            $this->travel(5)->seconds();
            app(RateHawkBookingOrchestrator::class)->reconcile($id);
        }
        app(RateHawkBookingOrchestrator::class)->reconcile($id);
        $finish = array_values(array_filter($supplier->calls, fn ($call) => $call[0] === 'finish'));
        $this->assertCount(1, $finish);
        $this->assertSame($text, $finish[0][1]['user']['comment']);
        $this->assertArrayNotHasKey('comment', $finish[0][1]['partner']);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
        $request = app(BookingSpecialRequests::class)->read($id);
        $this->assertSame('supplier_accepted', $request['delivery_status']);
        $this->assertFalse($request['hotel_confirmed']);
        $customer = Mail::mailer()->getSymfonyTransport()->messages()
            ->filter(fn ($mail) => $mail->getOriginalMessage()->getTo()[0]->getAddress() === 'agent@example.com');
        $this->assertCount(1, $customer);
        $this->assertCount(2, $customer->first()->getOriginalMessage()->getAttachments());
        app(BookingSpecialRequests::class)->recoverAndNotify();
        $this->assertNull($request['follow_up']);
    }

    public function test_timeout_then_confirmation_keeps_unknown_delivery_and_creates_one_follow_up(): void
    {
        [$response, , , $token] = $this->draft('Quiet room please');
        $id = $response->assertCreated()->json('booking_id');
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [new \RuntimeException('Synthetic timeout')], 'status' => [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertConflict();
        app(RateHawkBookingOrchestrator::class)->reconcile($id);
        $service = app(BookingSpecialRequests::class);
        $service->followUp($id);
        $service->recoverAndNotify();
        $service->recoverAndNotify();
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
        $this->assertSame('delivery_unknown', $service->read($id)['delivery_status']);
        $this->assertSame(1, DB::table('rt_support_tickets')->where('booking_id', $id)->count());
        $this->assertCount(1, array_filter($supplier->calls, fn ($call) => $call[0] === 'finish'));
        $internal = Mail::mailer()->getSymfonyTransport()->messages()->filter(fn ($mail) =>
            $mail->getOriginalMessage()->getSubject() === 'Royal internal | Special request follow-up');
        $this->assertCount(1, $internal);
        $this->assertSame('royal@example.test', $internal->first()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertFalse($service->read($id)['hotel_confirmed']);
    }

    public function test_unsupported_comments_leave_booking_confirmed_and_have_operations_follow_up(): void
    {
        config(['services.ratehawk.special_requests_enabled' => false]);
        [$response, , , $token] = $this->draft('High floor');
        $id = $response->assertCreated()->json('booking_id');
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok], 'status' => [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertOk()->assertJsonPath('status', 'confirmed');
        $finish = array_values(array_filter($supplier->calls, fn ($call) => $call[0] === 'finish'));
        $this->assertArrayNotHasKey('comment', $finish[0][1]['user']);
        $service = app(BookingSpecialRequests::class);
        $this->assertSame('unsupported', $service->read($id)['delivery_status']);
        $this->assertNotNull($service->read($id)['follow_up']);
        $service->recoverAndNotify();
        $this->assertSame(1, DB::table('rt_support_tickets')->where('booking_id', $id)->count());
    }

    public function test_admin_account_review_and_company_portal_escape_request_text(): void
    {
        $text = '<script>alert("special")</script>';
        [$response, $company, $owner] = $this->draft($text);
        $id = $response->assertCreated()->json('booking_id');
        $this->withoutVite()->withoutToken();
        $this->app['auth']->forgetGuards();
        $admin = \App\Models\User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'role_id' =>
            DB::table('rt_roles')->where('code', 'super_admin')->where('portal', 'admin')->value('id')]);
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web');
        foreach (['admin.bookings.show', 'admin.account-review.show'] as $route) {
            $page = $this->get(route($route, $id))->assertOk()->assertSee($text);
            $this->assertStringNotContainsString($text, $page->getContent());
            $this->assertStringContainsString('&lt;script&gt;', $page->getContent());
        }
        $this->actingAs($owner, 'web')->get(route('admin.bookings.show', $id))->assertForbidden();
        DB::table('rt_company_contacts')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $company, 'user_id' => $owner->id,
            'contact_type' => 'primary', 'full_name' => $owner->name, 'phone' => '+201000000009',
            'nationality' => 'Egyptian', 'id_number_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('synthetic-id'),
        ]);
        $this->withSession(['auth_portal' => 'b2b', 'active_company_id' => $company])->actingAs($owner, 'web')
            ->get(route('company-portal.bookings.show', $id))->assertOk()->assertSee($text);
    }

    public function test_notification_retry_and_crash_recovery_never_replay_finish(): void
    {
        [$response, , , $token] = $this->draft('Late arrival');
        $id = $response->assertCreated()->json('booking_id');
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok], 'status' => [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertOk();
        // Simulate process death after Finish and before its acceptance could be recorded.
        $query = DB::table('rt_special_requests')->where('booking_id', $id);
        $query->update(['status' => 'submitted', 'supplier_accepted_at' => null, 'submitted_at' => now()->subMinutes(3)]);
        config(['booking_mail.royal_inbox' => 'invalid']);
        $service = app(BookingSpecialRequests::class);
        $service->recoverAndNotify();
        $this->assertSame('pending', (clone $query)->value('notification_state'));
        config(['booking_mail.royal_inbox' => 'royal@example.test']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, function ($event) {
            if ($event->message->getSubject() === 'Royal internal | Special request follow-up') {
                throw new \RuntimeException('Synthetic ambiguous SMTP result');
            }
        });
        $service->recoverAndNotify();
        $this->assertSame('review', (clone $query)->value('notification_state'));
        $service->recoverAndNotify();
        $this->assertSame('review', (clone $query)->value('notification_state'));
        $this->artisan('bookings:follow-up-special-requests', ['--retry' => (clone $query)->value('id')])->assertFailed();
        $this->assertSame(1, DB::table('rt_support_tickets')->where('booking_id', $id)->count());
        $this->assertCount(1, array_filter($supplier->calls, fn ($call) => $call[0] === 'finish'));
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
    }

    public function test_historical_requests_are_not_automatically_submitted_or_notified(): void
    {
        [$response] = $this->draft(null);
        $id = $response->assertCreated()->json('booking_id');
        DB::table('rt_special_requests')->insert(['booking_id' => $id, 'request_text' => 'Historical request']);
        $service = app(BookingSpecialRequests::class);
        $service->recoverAndNotify();
        $this->assertNull($service->text($id));
        $this->assertSame(0, DB::table('rt_support_tickets')->where('booking_id', $id)->count());
    }
}
