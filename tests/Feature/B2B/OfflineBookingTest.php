<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use App\Services\Offline\OfflineBooking;
use App\Services\Offline\OfflineCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

final class OfflineBookingTest extends TestCase
{
    use B2BBookingApiFixtures,DatabaseTransactions,OfflineFixtures;

    private function setupBooking(int $balance = 50000): array
    {
        $this->setUpB2BFixtures();
        $company = $this->company($balance);
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        $q = app(OfflineCatalog::class)->quote($company, $user->id, $f['input']);
        $d = ['quote_token' => $q['quote_token'], 'accepted_total_minor' => $q['total_minor'], 'accepted_policy_version' => $q['policy_version'],
            'customer' => ['first_name' => 'Synthetic', 'last_name' => 'Customer', 'email' => 'customer@example.test'], 'contact_email' => 'fixture@example.test', 'contact_phone' => '+20100000000',
            'guests' => [['first_name' => 'Synthetic', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => true],
                ['first_name' => 'Second', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => false],
                ['first_name' => 'Child', 'last_name' => 'Fixture', 'guest_type' => 'child', 'room_index' => 0, 'age' => 8, 'is_lead' => false]]];

        return [$company, $user, $token, $f, $d];
    }

    public function test_submit_hold_confirm_capture_snapshot_and_duplicate_decisions(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $r = $this->withToken($t)->withHeader('Idempotency-Key', 'offline-test-idempotency')->postJson('/api/v1/b2b/offline-bookings', $d)->assertCreated();
        $id = $r->json('data.booking_id');
        $service = app(OfflineBooking::class);
        $this->assertSame(1, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
        $this->assertSame(50000, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->postJson('/api/v1/b2b/offline-bookings', $d)->assertCreated()->assertJsonPath('data.booking_id', $id);
        $service->decide($id, $u->id, ['action' => 'under_confirmation']);
        $service->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'HOTEL-TEST-1']);
        $service->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'HOTEL-TEST-1']);
        $this->assertSame('confirmed', $service->status($id)['status']);
        $this->assertSame(36800, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->assertSame(0, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:capture")->count());
        $this->assertSame(0, DB::table('rt_supplier_booking_attempts')->where('booking_id', $id)->count());
        $this->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertConflict();
    }

    public function test_reject_and_customer_pending_cancel_release_exactly_once(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $service = app(OfflineBooking::class);
        $b = $service->submit($c, $u->id, $d, 'reject-booking-fixture');
        $service->decide($b['booking_id'], $u->id, ['action' => 'reject', 'reason' => 'Unavailable']);
        $service->decide($b['booking_id'], $u->id, ['action' => 'reject', 'reason' => 'Unavailable']);
        $this->assertSame('released', $service->status($b['booking_id'])['payment_status']);
        $q = app(OfflineCatalog::class)->quote($c, $u->id, $f['input']);
        $d['quote_token'] = $q['quote_token'];
        $b = $service->submit($c, $u->id, $d, 'cancel-booking-fixture');
        $service->cancel($b['booking_id'], $u->id, 'Changed plans', false);
        $service->cancel($b['booking_id'], $u->id, 'Changed plans', false);
        $this->assertSame('cancelled', $service->status($b['booking_id'])['status']);
        $this->assertSame(50000, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('company_id', $c)->count());
    }

    public function test_insufficient_balance_rolls_back_order_quote_and_customer(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking(1000);
        $orders = DB::table('rt_orders')->count();
        $customers = DB::table('rt_customers')->count();
        $this->withToken($t)->withHeader('Idempotency-Key', 'insufficient-fixture')->postJson('/api/v1/b2b/offline-bookings', $d)->assertStatus(422);
        $this->assertSame($orders, DB::table('rt_orders')->count());
        $this->assertSame($customers, DB::table('rt_customers')->count());
        $this->assertSame(0, DB::table('rt_offline_bookings')->count());
    }

    public function test_review_refund_ceiling_settlement_dedup_and_explicit_restock(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $service = app(OfflineBooking::class);
        $b = $service->submit($c, $u->id, $d, 'refund-fixture-key');
        $id = $b['booking_id'];
        $service->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'HOTEL-REFUND']);
        $preview = $service->preview($id);
        $this->assertArrayNotHasKey('penalty', $preview);
        $this->assertArrayNotHasKey('supplier_deadline', $preview);
        $service->cancel($id, $u->id, 'Cancel requested', true, $preview['preview_token']);
        $this->assertSame('confirmed', $service->status($id)['status']);
        $service->cancelDecision($id, $u->id, ['action' => 'cancel_approve', 'refund_minor' => 10000, 'reason' => 'Verified partial settlement', 'evidence' => 'Contract and hotel approval verified']);
        $service->cancelDecision($id, $u->id, ['action' => 'cancel_approve', 'refund_minor' => 10000, 'reason' => 'Verified partial settlement', 'evidence' => 'Contract and hotel approval verified']);
        $this->assertSame('completed', $service->status($id)['refund_status']);
        $this->assertSame(46800, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $this->assertSame(0, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
        $service->cancelDecision($id, $u->id, ['action' => 'restock', 'reason' => 'Hotel released allotment']);
        $service->cancelDecision($id, $u->id, ['action' => 'restock', 'reason' => 'Hotel released allotment']);
        $this->assertSame(1, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
    }

    public function test_quote_and_booking_company_user_isolation_and_validation(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        [$other,$ot] = $this->member($c, 'company_admin');
        $this->withToken($ot)->withHeader('Idempotency-Key', 'isolated-quote-fixture')->postJson('/api/v1/b2b/offline-bookings', $d)->assertNotFound();
        $id = app(OfflineBooking::class)->submit($c, $u->id, $d, 'owner-only-fixture')['booking_id'];
        $this->withToken($ot)->getJson("/api/v1/b2b/offline-bookings/$id")->assertNotFound();
        $this->getJson("/api/v1/b2b/bookings/$id")->assertNotFound();
        $this->getJson("/api/v1/b2b/bookings/$id/status")->assertNotFound();
        $otherCompany = $this->company();
        [$other,$ot] = $this->member($otherCompany, 'company_admin');
        $this->app['auth']->forgetGuards();
        $this->withToken($ot)->getJson("/api/v1/b2b/offline-properties/{$f['property']}/offers?".http_build_query(['checkin' => $f['input']['checkin'], 'checkout' => $f['input']['checkout'], 'guests' => $f['input']['rooms'], 'residency' => 'eg']))->assertNotFound();
        $this->getJson("/api/v1/b2b/offline-bookings/$id")->assertNotFound();
    }

    public function test_quote_changes_block_submission_but_submitted_snapshot_is_honored(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        DB::table('rt_offline_prices')->where('offer_id', $f['offer'])->update(['net_cents' => 6000]);
        $this->withToken($t)->withHeader('Idempotency-Key', 'changed-price-fixture')->postJson('/api/v1/b2b/offline-bookings', $d)->assertConflict();
        DB::table('rt_offline_prices')->where('offer_id', $f['offer'])->update(['net_cents' => 5000]);
        $service = app(OfflineBooking::class);
        $id = $service->submit($c, $u->id, $d, 'fixed-price-fixture')['booking_id'];
        DB::table('rt_offline_prices')->where('offer_id', $f['offer'])->update(['net_cents' => 9000]);
        DB::table('rt_offline_offers')->where('id', $f['offer'])->increment('version');
        $service->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'FIXED-SNAPSHOT']);
        $this->assertSame(13200, $service->status($id)['total_minor']);
        $this->assertSame('132.000000', (string) DB::table('rt_bookings')->where('id', $id)->value('approved_total'));
    }

    public function test_admin_permissions_safe_rendering_and_audit(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $d['special_requests'] = '<script>alert(1)</script>';
        $id = app(OfflineBooking::class)->submit($c, $u->id, $d, 'admin-permissions-fixture')['booking_id'];
        $admin = User::factory()->create(['must_change_password' => false]);
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        $this->withoutVite();
        $this->actingAs($admin)->withSession(['auth_portal' => 'admin'])->get('/admin/offline-bookings')->assertForbidden();
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'company_id' => null, 'role_id' => $role]);
        foreach (['offline_deals.view', 'offline_deals.manage', 'offline_bookings.manage', 'offline_refunds.manage', 'offline_inventory.restock'] as $permission) {
            DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => DB::table('rt_permissions')->where('code', $permission)->value('id')]);
        }
        $this->get('/admin/offline-deals')->assertOk();
        Storage::fake('local');
        $this->post('/admin/offline-deals/upload', ['property_id' => $f['property'], 'photo' => UploadedFile::fake()->create('bad.png', 10, 'text/plain')])->assertSessionHasErrors('photo');
        $this->post('/admin/offline-deals/upload', ['property_id' => $f['property'], 'photo' => UploadedFile::fake()->image('synthetic.png', 120, 80)])->assertSessionHasNoErrors()->assertRedirect();
        $photo = DB::table('rt_offline_photos')->where('property_id', $f['property'])->firstOrFail();
        Storage::disk('local')->assertExists($photo->path);
        $this->get('/admin/offline-deals/photos/'.$photo->id)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/admin/offline-bookings')->assertOk();
        $this->get('/admin/offline-bookings/'.$id)->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->post('/admin/offline-bookings/'.$id.'/decide', ['action' => 'confirm'])->assertSessionHasErrors('hotel_reference');
        $this->post('/admin/offline-bookings/'.$id.'/decide', ['action' => 'note', 'reason' => 'Internal synthetic note'])->assertRedirect();
        $this->assertDatabaseHas('rt_offline_events', ['booking_id' => $id, 'actor_id' => $admin->id, 'action' => 'internal_note']);
    }

    public function test_refund_failure_rollback_authorized_retry_and_rejection(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $s = app(OfflineBooking::class);
        $id = $s->submit($c, $u->id, $d, 'retry-refund-fixture')['booking_id'];
        $s->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'RETRY']);
        $p = $s->preview($id);
        $s->cancel($id, $u->id, 'Cancellation', true, $p['preview_token']);
        // Corrupt isolated finance account currency to force settlement validation failure (no real records).
        DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->update(['currency' => 'EGP']);
        $s->cancelDecision($id, $u->id, ['action' => 'cancel_approve', 'refund_minor' => 13200, 'reason' => 'Full verified refund', 'evidence' => 'Hotel release verified']);
        $this->assertSame('failed', $s->status($id)['refund_status']);
        $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('type', 'wallet_booking_refund')->count());
        DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->update(['currency' => 'USD']);
        $s->cancelDecision($id, $u->id, ['action' => 'refund_retry', 'reason' => 'Currency consistency verified']);
        $s->settle($id, true);
        $this->assertSame(50000, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('type', 'wallet_booking_refund')->count());
    }

    public function test_refund_over_capture_and_changed_terms_require_new_review(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $s = app(OfflineBooking::class);
        $id = $s->submit($c, $u->id, $d, 'ceiling-refund-fixture')['booking_id'];
        $s->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'CEILING']);
        $this->withToken($t)->postJson("/api/v1/b2b/bookings/$id/cancel", ['reason' => 'Cancel', 'accept_cancellation_terms' => true, 'preview_token' => str_repeat('0', 64)])->assertConflict();
        $p = $s->preview($id);
        $s->cancel($id, $u->id, 'Cancellation', true, $p['preview_token']);
        try {
            $s->cancelDecision($id, $u->id, ['action' => 'cancel_approve', 'refund_minor' => 13201, 'reason' => 'Invalid', 'evidence' => 'Invalid']);
            $this->fail('Exceeded capture');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame('confirmed', $s->status($id)['status']);
        $s->cancelDecision($id, $u->id, ['action' => 'cancel_reject', 'reason' => 'Hotel did not release room']);
        $s->cancelDecision($id, $u->id, ['action' => 'cancel_reject', 'reason' => 'Hotel did not release room']);
        $this->assertSame('rejected', $s->status($id)['cancellation_status']);
        $this->assertSame('confirmed', $s->status($id)['status']);
    }

    public function test_royal_inclusive_deadline_and_contract_penalty_tiers(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $s = app(OfflineBooking::class);
        $id = $s->submit($c, $u->id, $d, 'policy-tiers-fixture')['booking_id'];
        $snapshot = json_decode(DB::table('rt_offline_bookings')->where('booking_id', $id)->value('snapshot'), true);
        $cutoff = Carbon::parse($snapshot['royal_deadline']);
        $this->travelTo($cutoff);
        $this->assertSame('free_cancellation', $s->policy($id)['type']);
        $this->travelTo($cutoff->copy()->addMicrosecond());
        $this->assertSame('conditional', $s->policy($id)['type']);
        $snapshot['policy']['tiers'][0]['penalty_cents'] = 5000;
        DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['snapshot' => json_encode($snapshot)]);
        $this->assertSame('partial_refund', $s->policy($id)['type']);
        $snapshot['policy']['tiers'][0]['penalty_cents'] = 10000;
        DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['snapshot' => json_encode($snapshot)]);
        $this->assertSame('non_refundable', $s->policy($id)['type']);
        $this->travelBack();
    }

    public function test_admin_catalog_form_values_calendar_conflicts_and_zero_refund(): void
    {
        [$c,$u,$t,$f,$d] = $this->setupBooking();
        $admin = User::factory()->create(['must_change_password' => false]);
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'role_id' => $role, 'company_id' => null]);
        foreach (['offline_deals.view', 'offline_deals.manage', 'offline_bookings.manage', 'offline_refunds.manage', 'offline_inventory.restock'] as $permission) {
            DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => DB::table('rt_permissions')->where('code', $permission)->value('id')]);
        }
        $this->withoutVite();
        $this->actingAs($admin)->withSession(['auth_portal' => 'admin']);
        $offer = DB::table('rt_offline_offers')->where('id', $f['offer'])->first();
        $this->post('/admin/offline-deals/offer', ['id' => $f['offer'], 'room_id' => $f['room'], 'board' => 'breakfast', 'sell_from' => $offer->sell_from, 'sell_to' => $offer->sell_to,
            'stay_from' => $offer->stay_from, 'stay_to' => $offer->stay_to, 'published' => '1', 'all_companies' => '1', 'company_ids' => '', 'policy' => $offer->policy])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('rt_offline_offers', ['id' => $f['offer'], 'all_companies' => true]);
        $day = ['offer_id' => $f['offer'], 'date' => $f['input']['checkin'], 'net_cents' => '5000', 'expected_remaining' => '1', 'remaining' => '2', 'reason' => 'Verified two-room allotment'];
        $this->post('/admin/offline-deals/calendar', $day)->assertSessionHasNoErrors()->assertRedirect();
        $this->postJson('/admin/offline-deals/calendar', $day)->assertConflict();
        $this->assertDatabaseHas('rt_admin_audit_logs', ['actor_user_id' => $admin->id, 'action' => 'offline.calendar.saved']);
        $d['quote_token'] = app(OfflineCatalog::class)->quote($c, $u->id, $f['input'])['quote_token'];
        $d['accepted_policy_version'] = 3;
        $s = app(OfflineBooking::class);
        $id = $s->submit($c, $u->id, $d, 'zero-refund-fixture')['booking_id'];
        $s->decide($id, $admin->id, ['action' => 'confirm', 'hotel_reference' => 'ZERO']);
        $s->cancel($id, $u->id, 'Cancellation', true, $s->preview($id)['preview_token']);
        $this->post('/admin/offline-bookings/'.$id.'/cancellation', ['action' => 'cancel_approve', 'refund_minor' => '0', 'reason' => 'Verified no refund under accepted contract', 'evidence' => 'Hotel confirms cancellation with full charge'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, $s->status($id)['settled_refund_minor']);
        $this->assertSame('completed', $s->status($id)['refund_status']);
        $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $this->get('/admin/account-review/bookings/'.$id)->assertOk()->assertSee('Offline contracted booking');
        $this->get('/admin/account-review?cancellation_status=approved')->assertOk()->assertSee($s->status($id)['booking_no']);
    }
}
