<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingInvoiceReadService;
use App\Services\Bookings\BookingVoucherService;
use App\Services\Loyalty\B2BLoyaltyService;
use App\Services\Offline\OfflineBooking;
use App\Services\Offline\OfflineCatalog;
use App\Services\Offline\OfflineDelivery;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

/** Real committed fixtures and separate PostgreSQL connections; disposable database only. */
final class OfflineConcurrencyTest extends TestCase
{
    use B2BBookingApiFixtures,OfflineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('pcntl_fork') || ! filter_var(env('ROYAL_OFFLINE_RACE_TEST'), FILTER_VALIDATE_BOOLEAN)
         || DB::connection()->getDatabaseName() !== 'royal_offline_race_test') {
            $this->markTestSkipped('Requires explicitly enabled isolated royal_offline_race_test PostgreSQL.');
        }
        $this->setUpB2BFixtures();
        config(['mail.default' => 'array', 'mail.from.address' => 'qa@example.test', 'offline.operations_mailbox' => 'operations@example.test', 'broadcasting.default' => 'null']);
    }

    private function request(string $c, int $u, array $f): array
    {
        $q = app(OfflineCatalog::class)->quote($c, $u, $f['input']);

        return ['quote_token' => $q['quote_token'], 'accepted_total_minor' => $q['total_minor'], 'accepted_policy_version' => $q['policy_version'],
            'customer' => ['first_name' => 'Synthetic', 'last_name' => 'Customer', 'email' => 'qa@example.test'],
            'contact_email' => 'qa@example.test', 'contact_phone' => '+20100000000',
            'guests' => [['first_name' => 'Synthetic', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => true],
                ['first_name' => 'Second', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => false],
                ['first_name' => 'Child', 'last_name' => 'Fixture', 'guest_type' => 'child', 'room_index' => 0, 'age' => 8, 'is_lead' => false]]];
    }

    private function race(string $table, array $where, callable $work): array
    {
        $dir = sys_get_temp_dir().'/offline-race-'.bin2hex(random_bytes(6));
        mkdir($dir);
        DB::disconnect();
        $pids = [];
        $waiting = 0;
        try {
            for ($i = 0; $i < 2; $i++) {
                $pid = pcntl_fork();
                if ($pid === 0) {
                    try {
                        $until = microtime(true) + 12;
                        while (! is_file($dir.'/go') && microtime(true) < $until) {
                            usleep(10000);
                        }
                        if (! is_file($dir.'/go')) {
                            throw new \RuntimeException('Barrier timeout');
                        }
                        DB::select("select set_config('application_name', ?, false)", ['offline_race_'.$i]);
                        try {
                            $result = $work($i);
                        } catch (HttpException $e) {
                            $result = ['http' => $e->getStatusCode()];
                        }
                        file_put_contents($dir.'/'.$i, json_encode(['result' => $result]));
                        exit(0);
                    } catch (\Throwable $e) {
                        file_put_contents($dir.'/'.$i, json_encode(['error' => get_class($e).':'.$e->getMessage()]));
                        exit(1);
                    }
                }
                $this->assertGreaterThan(0, $pid);
                $pids[] = $pid;
            }
            DB::beginTransaction();
            try {
                DB::table($table)->where($where)->lockForUpdate()->firstOrFail();
                touch($dir.'/go');
                $until = microtime(true) + 10;
                do {
                    DB::select('select pg_stat_clear_snapshot()');
                    $waiting = DB::table('pg_stat_activity')->whereIn('application_name', ['offline_race_0', 'offline_race_1'])->where('wait_event_type', 'Lock')->count();
                    if ($waiting === 2) {
                        break;
                    }usleep(20000);
                } while (microtime(true) < $until);
            } finally {
                DB::commit();
            }
            $out = [];
            foreach ($pids as $i => $pid) {
                pcntl_waitpid($pid, $status);
                $v = json_decode(file_get_contents($dir.'/'.$i), true);
                $this->assertSame(0, pcntl_wexitstatus($status), $v['error'] ?? '');
                $out[] = $v['result'];
            }
            $this->assertSame(2, $waiting, 'Both workers must actually contend on PostgreSQL locks.');

            return $out;
        } finally {
            foreach (glob($dir.'/*') as $file) {
                unlink($file);
            }rmdir($dir);
        }
    }

    public function test_duplicate_submissions_last_unit_and_confirm_cancel_race(): void
    {
        $c = $this->company();
        [$u] = $this->member($c, 'company_admin');
        $f = $this->offlineOffer($c);
        $d = $this->request($c, $u->id, $f);
        $ids = $this->race('rt_offline_quotes', ['id' => $d['quote_token']], fn () => app(OfflineBooking::class)->submit($c, $u->id, $d, 'race-submission-key')['booking_id']);
        $this->assertSame($ids[0], $ids[1]);
        $first = $ids[0];
        $second = app(OfflineBooking::class)->submit($c, $u->id, $this->request($c, $u->id, $f), 'race-second-key')['booking_id'];
        $results = $this->race('rt_b2b_finance_accounts', ['company_id' => $c], function ($i) use ($first, $second, $u) {
            app(OfflineBooking::class)->decide($i ? $second : $first, $u->id, ['action' => 'confirm', 'hotel_reference' => 'RACE-'.$i]);

            return ['http' => 200];
        });
        $codes = array_column($results, 'http');
        sort($codes);
        $this->assertSame([200, 409], $codes);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('company_id', $c)->where('type', 'wallet_booking_capture')->count());
        $this->assertSame(36800, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->assertSame(0, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->min('remaining'));
        $pending = DB::table('rt_bookings')->whereIn('id', [$first, $second])->where('status', 'pending')->value('id');
        app(OfflineBooking::class)->cancel($pending, $u->id, 'Release remaining hold', false);
        $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_reserved_cents'));
        // New independent room pool: the same booking races confirmation against customer cancellation.
        $f = $this->offlineOffer($c);
        $id = app(OfflineBooking::class)->submit($c, $u->id, $this->request($c, $u->id, $f), 'race-confirm-cancel')['booking_id'];
        $this->race('rt_bookings', ['id' => $id], function ($i) use ($id, $u) {
            $s = app(OfflineBooking::class);
            if ($i) {
                $s->cancel($id, $u->id, 'Changed plans', false);
            } else {
                $s->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'RACE-CANCEL']);
            }

            return ['http' => 200];
        });
        $state = app(OfflineBooking::class)->status($id);
        $this->assertContains($state['status'], ['confirmed', 'cancelled']);
        $capture = DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:capture")->count();
        $this->assertSame($state['status'] === 'confirmed' ? 1 : 0, $capture);
        $this->assertSame($state['status'] === 'confirmed' ? 'captured' : 'released', $state['payment_status']);
        $this->assertSame(0, DB::table('rt_supplier_booking_attempts')->whereIn('booking_id', [$first, $second, $id])->count());
    }

    public function test_after_commit_documents_privacy_refund_and_notification_races(): void
    {
        DB::table('rt_loyalty_rules')->whereNull('company_id')->where('currency', 'USD')->update(['effective_from' => now()->subDay()]);
        $c = $this->company();
        [$u,$token] = $this->member($c, 'company_admin');
        $f = $this->offlineOffer($c);
        $d = $this->request($c, $u->id, $f);
        $mail = [];
        Event::listen(MessageSent::class, function (MessageSent $e) use (&$mail) {
            $mail[] = $e->message;
        });
        DB::beginTransaction();
        $id = app(OfflineBooking::class)->submit($c, $u->id, $d, 'after-commit-fixture')['booking_id'];
        $this->assertCount(0, $mail);
        $this->assertSame(0, DB::table('rt_b2b_notifications')->where('company_id', $c)->count());
        DB::rollBack();
        $this->assertFalse(DB::table('rt_bookings')->where('id', $id)->exists());
        $this->assertCount(0, $mail);
        $id = app(OfflineBooking::class)->submit($c, $u->id, $d, 'after-commit-fixture')['booking_id'];
        $this->assertCount(1, $mail); // Explicit configured internal Operations notification.
        $service = app(OfflineBooking::class);
        DB::beginTransaction();
        $service->decide($id, $u->id, ['action' => 'confirm', 'hotel_reference' => 'HOTEL-COMMITTED']);
        $this->assertSame(1, DB::table('rt_invoices')->where('order_id', DB::table('rt_bookings')->where('id', $id)->value('order_id'))->count());
        $this->assertCount(1, $mail, 'Invoice is issued inside confirmation but mail must wait for outer commit.');
        DB::commit();
        $confirmations = array_values(array_filter($mail, fn ($m) => count($m->getAttachments()) === 3));
        $this->assertCount(1, $confirmations);
        $message = $confirmations[0];
        $this->assertSame(['qa@example.test'], array_map(fn ($a) => $a->getAddress(), $message->getTo()));
        $this->assertStringContainsString('132.00', $message->getHtmlBody());
        $dir = sys_get_temp_dir().'/royal-offline-pdfs';
        if (! is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        foreach (array_filter($message->getAttachments(), fn ($part) => $part->getDisposition() === 'attachment') as $part) {
            $this->assertStringStartsWith('%PDF-', $part->getBody());
            file_put_contents($dir.'/'.$part->getFilename(), $part->getBody());
        }
        $this->assertDatabaseHas('rt_b2b_invoice_mail_deliveries', ['booking_id' => $id, 'state' => 'sent']);
        $booking = DB::table('rt_bookings')->where('id', $id)->first();
        $invoice = app(BookingInvoiceReadService::class)->read($booking);
        $voucher = app(BookingVoucherService::class)->read($booking);
        $this->assertSame('132.00', $invoice['total']);
        $this->assertSame('Contracted Apartment', $voucher['hotel_name']);
        $this->assertSame('HOTEL-COMMITTED', $voucher['hotel_confirmation_reference']);
        $this->assertSame('Dubai', $voucher['hotel_address']);
        $this->withToken($token)->getJson('/api/v1/b2b/bookings/'.$id.'/invoice')->assertOk()->assertJsonPath('data.total', '132.00');
        $this->getJson('/api/v1/b2b/bookings/'.$id.'/voucher')->assertOk()->assertJsonPath('data.hotel_confirmation_reference', 'HOTEL-COMMITTED');
        foreach (['invoice', 'voucher'] as $type) {
            $response = $this->get('/api/v1/b2b/bookings/'.$id.'/'.$type.'/download')->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            file_put_contents($dir.'/Download-'.$type.'-'.$booking->booking_no.'.pdf', $response->getContent());
        }
        [$other,$otherToken] = $this->member($c, 'company_admin');
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson('/api/v1/b2b/bookings/'.$id.'/voucher')->assertNotFound();

        foreach (['supplier_cost', 'company_buy_price', 'agency_wallet_refund_cents', 'supplier_deadline'] as $private) {
            $this->assertArrayNotHasKey($private, $invoice);
            $this->assertArrayNotHasKey($private, $voucher);
        }
        $p = $service->preview($id);
        $service->cancel($id, $u->id, 'Verified cancellation', true, $p['preview_token']);
        $decision = ['action' => 'cancel_approve', 'refund_minor' => 13200, 'reason' => 'Hotel cancellation verified; full refund authorized', 'evidence' => 'Synthetic contract release'];
        $this->race('rt_bookings', ['id' => $id], function () use ($id, $u, $decision) {
            app(OfflineBooking::class)->cancelDecision($id, $u->id, $decision);

            return true;
        });
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $this->assertSame(50000, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $c)->value('wallet_cents'));
        $this->assertSame('132.00', app(BookingInvoiceReadService::class)->read(DB::table('rt_bookings')->where('id', $id)->first())['total']);
        $this->assertSame(1, DB::table('rt_offline_events')->where('booking_id', $id)->where('action', 'refund_completed')->count());
        $this->assertSame(1, DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $id)->count());
        $loyalty = DB::table('rt_loyalty_booking_awards')->where('booking_id', $id)->first();
        $this->assertNotNull($loyalty);
        $this->assertGreaterThan(0, (int) $loyalty->points);
        $this->assertSame('void', $loyalty->state);
        app(B2BLoyaltyService::class)->settle($id);
        $this->assertSame(1, DB::table('rt_loyalty_entries')->where('dedupe_key', "void:$id")->count());
    }

    public function test_operations_configuration_recovery_and_concurrent_notification_deduplication(): void
    {
        config(['offline.operations_mailbox' => null]);
        $c = $this->company();
        [$u] = $this->member($c, 'company_admin');
        $f = $this->offlineOffer($c);
        $id = app(OfflineBooking::class)->submit($c, $u->id, $this->request($c, $u->id, $f), 'operations-retry-key')['booking_id'];
        $event = DB::table('rt_offline_events')->where('booking_id', $id)->where('action', 'submitted')->firstOrFail();
        $this->assertSame('configuration_missing', $event->delivery_state);
        $this->assertSame('pending', app(OfflineBooking::class)->status($id)['status']);
        config(['offline.operations_mailbox' => 'operations@example.test']);
        DB::table('rt_offline_events')->where('id', $event->id)->update(['retry_at' => null]);
        $file = storage_path('app/testing/offline-mail-race-'.bin2hex(random_bytes(5)));
        Event::listen(MessageSent::class, function (MessageSent $e) use ($file) {
            file_put_contents($file, $e->message->getSubject()."\n", FILE_APPEND | LOCK_EX);
        });
        $this->race('rt_offline_events', ['id' => $event->id], function () use ($event) {
            app(OfflineDelivery::class)->deliver($event->id);

            return true;
        });
        $this->assertCount(1, file($file, FILE_IGNORE_NEW_LINES));
        unlink($file);
        $this->assertSame(1, DB::table('rt_b2b_notifications')->where('deduplication_key', 'offline:'.$event->id)->count());
        $this->assertSame('delivered', DB::table('rt_offline_events')->where('id', $event->id)->value('delivery_state'));
    }
}
