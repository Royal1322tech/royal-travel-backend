<?php

namespace Tests\Feature\B2B;

use App\Services\Offline\OfflineCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

final class OfflineCatalogTest extends TestCase
{
    use B2BBookingApiFixtures, DatabaseTransactions, OfflineFixtures;

    public function test_quote_visibility_occupancy_and_single_markup_pipeline(): void
    {
        $this->setUpB2BFixtures();
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        $quote = $this->withToken($token)->postJson('/api/v1/b2b/offline-quotes', $f['input'])->assertOk()
            ->assertJsonPath('data.total_minor', 13200)->assertJsonPath('data.currency', 'USD')->json('data');
        $this->assertArrayNotHasKey('net_cents', $quote);
        $this->assertArrayNotHasKey('supplier_deadline', $quote);
        $this->postJson('/api/v1/b2b/offline-quotes', array_replace($f['input'], ['rooms' => [['adults' => 3, 'children' => []]]]))->assertUnprocessable();
        $this->postJson('/api/v1/b2b/offline-quotes', array_replace($f['input'], ['rooms' => [['adults' => 2, 'children' => [13]]]]))->assertUnprocessable();
        $other = $this->company();
        $this->assertSame(0, app(OfflineCatalog::class)->visible($other)->count());
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['all_companies' => true]);
        $this->assertSame(1, app(OfflineCatalog::class)->visible($other)->count());
    }

    public function test_offline_normal_search_has_scoped_collision_free_results_and_pagination(): void
    {
        $this->setUpB2BFixtures();
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', [
            'source' => 'offline', 'checkin' => $f['input']['checkin'], 'checkout' => $f['input']['checkout'],
            'latitude' => 25.2, 'longitude' => 55.3, 'guests' => $f['input']['rooms'], 'residency' => 'eg', 'page' => 1, 'per_page' => 1,
        ])->assertOk()->assertJsonPath('data.hotels.0.source', 'offline')->assertJsonPath('data.hotels.0.hid', null)
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.hotels.0.price_minor', 13200);
    }

    public function test_missing_night_inventory_and_dates_reject_quotes(): void
    {
        $this->setUpB2BFixtures();
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        DB::table('rt_offline_inventory')->where('room_id', $f['room'])->where('date', $f['input']['checkin'])->update(['remaining' => 0]);
        $this->withToken($token)->postJson('/api/v1/b2b/offline-quotes', $f['input'])->assertConflict();
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['sell_to' => now()->subDay()->toDateString()]);
        $this->postJson('/api/v1/b2b/offline-quotes', $f['input'])->assertUnprocessable();
    }

    public function test_multiple_offers_keep_property_level_search_pagination(): void
    {
        $this->setUpB2BFixtures();
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        $copy = (array) DB::table('rt_offline_offers')->where('id', $f['offer'])->first();
        $copy['id'] = (string) Str::uuid();
        $copy['board'] = 'nomeal';
        DB::table('rt_offline_offers')->insert($copy);
        foreach (DB::table('rt_offline_prices')->where('offer_id', $f['offer'])->get() as $price) {
            DB::table('rt_offline_prices')->insert(['offer_id' => $copy['id'], 'date' => $price->date, 'net_cents' => 4000]);
        }
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', ['source' => 'offline', 'checkin' => $f['input']['checkin'], 'checkout' => $f['input']['checkout'],
            'latitude' => 25.2, 'longitude' => 55.3, 'guests' => $f['input']['rooms'], 'residency' => 'eg', 'page' => 1, 'per_page' => 1])
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.hotels.0.price_minor', 10560)->assertJsonPath('data.hotels.0.offer_id', $copy['id']);
        $this->postJson('/api/v1/b2b/hotels/search', ['source' => 'offline', 'destination' => 'region:12345', 'checkin' => $f['input']['checkin'], 'checkout' => $f['input']['checkout'],
            'guests' => $f['input']['rooms'], 'residency' => 'eg'])->assertOk()->assertJsonPath('data.source_status.offline', 'location_required')->assertJsonPath('data.partial_results', true);
    }

    public function test_checkin_must_not_be_in_property_local_past(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13T23:00:00Z'));
        $this->setUpB2BFixtures();
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['stay_from' => '2026-12-13', 'stay_to' => '2027-01-10']);
        $this->withToken($token)->postJson('/api/v1/b2b/offline-quotes', array_replace($f['input'], ['checkin' => '2026-12-13', 'checkout' => '2026-12-15']))->assertUnprocessable();
        $this->travelBack();
    }

    public function test_missing_pricing_fails_quote_safely_and_marks_search_partial(): void
    {
        $this->setUpB2BFixtures();
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        DB::table('rt_pricing_policies')->where('status', 'active')->update(['effective_at' => now()->addYear()]);
        $this->withToken($token)->postJson('/api/v1/b2b/offline-quotes', $f['input'])->assertStatus(503)->assertJsonPath('message', 'OFFLINE_PRICING_UNAVAILABLE');
        $this->postJson('/api/v1/b2b/hotels/search', ['source' => 'offline', 'latitude' => 25.2, 'longitude' => 55.3, 'checkin' => $f['input']['checkin'],
            'checkout' => $f['input']['checkout'], 'guests' => $f['input']['rooms'], 'residency' => 'eg'])->assertOk()->assertJsonPath('data.source_status.offline', 'pricing_unavailable')->assertJsonPath('data.partial_results',true);
    }
}
