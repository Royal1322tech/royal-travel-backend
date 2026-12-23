<?php

declare(strict_types=1);

namespace Tests\Feature\B2B;

use App\Services\Bookings\RateHawkCancellation;
use App\Services\Hotels\RateHawkBookingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class RateHawkSandboxScenarioTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
    }

    public static function scenarios(): array
    {
        return [['unknown_success'], ['unknown_soldout'], ['unknown_book_limit']];
    }

    #[DataProvider('scenarios')]
    public function test_reference_is_unique_and_reused_across_the_flow(string $scenario): void
    {
        // Exercise supplier polling independently of the HTTP endpoint rate limiter.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->freezeTime();
        $company = $this->company();
        [$user, $token] = $this->member($company);
        config(['services.ratehawk.certification_operator_ids' => [(string) $user->id]]);
        $ids = [];
        foreach ([555001, 555002] as $supplierOrder) {
            config(['services.ratehawk.certification_scenarios' => true]);
            $booking = $this->createDraft($user, $token, $company);
            $url = "/api/v1/b2b/bookings/$booking/confirm";
            $this->assertTrue(Str::isUuid($booking));
            $processing = ['status' => 'processing'];
            $terminal = $scenario === 'unknown_success'
                ? ['status' => 'ok']
                : ['status' => 'error', 'error' => $scenario === 'unknown_soldout' ? 'soldout' : 'book_limit'];
            $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [['status' => 'ok']],
                'status' => [$processing, $processing, $terminal]], $supplierOrder);
            $body = ['accept_price' => true, 'certification_scenario' => $scenario];
            $this->withToken($token)->postJson($url, $body)->assertOk();
            $attempt = DB::table('rt_supplier_booking_attempts')->where('booking_id', $booking)->sole();
            $id = $attempt->request_key;
            $this->assertTrue(Str::isUuid(substr($id, 0, 36)));
            $this->assertSame('_'.$scenario, substr($id, 36));
            $this->assertDatabaseHas('rt_supplier_external_refs', ['attempt_id' => $attempt->id,
                'reference_kind' => 'partner_order_id', 'reference_value' => $id]);
            if ($ids === []) {
                $this->postJson($url, ['accept_price' => true,
                    'certification_scenario' => $scenario === 'unknown_success' ? 'unknown_soldout' : 'unknown_success'])->assertConflict();
            }
            config(['services.ratehawk.certification_scenarios' => false]);
            $this->postJson($url, ['accept_price' => true])->assertOk();
            $this->assertSame(['form', 'finish', 'status'], array_column($supplier->calls, 0));
            $this->travel(6)->seconds();
            $this->postJson($url, ['accept_price' => true])->assertOk()->assertJsonPath('confirmation_state', 'processing');
            $this->assertSame(['form', 'finish', 'status', 'status'], array_column($supplier->calls, 0));
            $this->postJson($url, ['accept_price' => true])->assertOk();
            $this->assertCount(4, $supplier->calls);
            $this->travel(6)->seconds();
            $state = $scenario === 'unknown_success' ? 'confirmed' : 'failed';
            $this->postJson($url, ['accept_price' => true])->assertOk()->assertJsonPath('status', $state);
            $this->travel(6)->seconds();
            $this->postJson($url, ['accept_price' => true])->assertOk()->assertJsonPath('status', $state);
            app(\App\Services\Hotels\RateHawkBookingOrchestrator::class)->reconcile($booking);
            $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
            $this->assertSame(['form', 'finish', 'status', 'status', 'status'], array_column($supplier->calls, 0));
            foreach ($supplier->calls as [$kind, $payload]) {
                $this->assertSame($id, ($kind === 'finish' ? $payload['partner'] : $payload)['partner_order_id']);
            }
            $ids[] = $id;
            // Exercise the post-confirmation reference lookup with a local fixture.
            DB::table('rt_supplier_booking_attempts')->where('id', $attempt->id)->update(['state' => 'confirmed']);
            $cancel = $this->fakeSupplier(['other' => [['status' => 'ok']]]);
            $adapter = app(RateHawkCancellation::class);
            $this->assertSame($id, $adapter->partner($booking));
            $adapter->cancel($adapter->partner($booking));
            $this->assertSame(['partner_order_id' => $id], $cancel->calls[0][1]);
            config(['services.ratehawk.environment' => 'production']);
            try {
                app(RateHawkBookingService::class)->checkStatus($id);
                $this->fail('A Sandbox reference reached the production client.');
            } catch (\InvalidArgumentException) {
                $this->assertCount(1, $cancel->calls);
            }
            config(['services.ratehawk.environment' => 'sandbox']);
        }
        $this->assertNotSame(...$ids);
        $this->assertSame(0, (int) $this->wallet($company)->wallet_reserved_cents);
    }

    public function test_default_confirmation_generates_plain_supplier_uuid(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [['status' => 'ok']],
            'status' => [['status' => 'processing']]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])->assertOk();
        $id = $supplier->calls[0][1]['partner_order_id'];
        $this->assertTrue(Str::isUuid($id));
        $this->assertNotSame($booking, $id);
    }

    public static function rejectedSelections(): array
    {
        return [
            'default flag' => [[], true, ['certification_scenario' => 'unknown_success'], 403],
            'ordinary member' => [['certification_scenarios' => true], false, ['certification_scenario' => 'unknown_success'], 403],
            'production' => [['certification_scenarios' => true, 'environment' => 'production'], true, ['certification_scenario' => 'unknown_success'], 403],
            'wrong host' => [['certification_scenarios' => true, 'sandbox_url' => 'https://api.ratehawk.com'], true, ['certification_scenario' => 'unknown_success'], 403],
            'invalid value' => [['certification_scenarios' => true], true, ['certification_scenario' => 'unknown_other'], 422],
            'raw reference' => [['certification_scenarios' => true], true, ['partner_order_id' => 'custom_unknown_success'], 422],
        ];
    }

    #[DataProvider('rejectedSelections')]
    public function test_rejected_before_any_hold_or_attempt(array $settings, bool $operator, array $fields, int $status): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        foreach ($settings as $key => $value) {
            config(["services.ratehawk.$key" => $value]);
        }
        config(['services.ratehawk.certification_operator_ids' => $operator ? [(string) $user->id] : []]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true] + $fields)
            ->assertStatus($status);
        $this->assertNull($this->attemptState($booking));
        $this->assertSame(0, (int) $this->wallet($company)->wallet_reserved_cents);
    }
}
