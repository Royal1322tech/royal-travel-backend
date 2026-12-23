<?php

namespace Tests\Feature\B2B;

use App\Services\Hotels\HotelCatalogService;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

final class OfflineDiscoveryTest extends TestCase
{
    use B2BBookingApiFixtures, DatabaseTransactions, OfflineFixtures;

    private const NAME = '/api/v1/b2b/hotels/suggest';

    private const DESTINATION = '/api/v1/b2b/destinations';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        Http::preventStrayRequests();
        config(['services.ratehawk.destination_scope' => 'sandbox_known']);
    }

    private function fixture(): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $catalog = $this->offlineOffer($company);
        DB::table('rt_hotels')->where('id', $catalog['property'])->update([
            'name_en' => '* The Contracted Hotel', 'address_en' => 'Example Road, Outside Sandbox',
            'latitude' => 55.7574662, 'longitude' => 37.6130731,
        ]);

        return [$token, $catalog];
    }

    private function switchToken(string $token): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($token);
    }

    public function test_partial_name_and_location_find_the_same_property_without_dates_or_supplier_mapping(): void
    {
        [$token, $f] = $this->fixture();
        // Discovery does not require availability, pricing, or current sale dates.
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['sell_from' => now()->addDay()->toDateString()]);
        DB::table('rt_offline_inventory')->where('room_id', $f['room'])->update(['remaining' => 0]);
        $secondOffer = (array) DB::table('rt_offline_offers')->where('id', $f['offer'])->first();
        $secondOffer['id'] = (string) Str::uuid();
        $secondOffer['board'] = 'nomeal';
        DB::table('rt_offline_offers')->insert($secondOffer);
        $hotel = $this->withToken($token)->getJson(self::NAME.'?q=ntraCTed')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.property_id', $f['property'])->json('data.0');
        $this->assertSame('offline', $hotel['source']);
        $this->assertSame('* The Contracted Hotel', $hotel['name']);
        $this->assertSame(55.7574662, $hotel['latitude']);
        $this->assertSame(37.6130731, $hotel['longitude']);
        $this->assertArrayNotHasKey('hid', $hotel);
        $this->assertArrayNotHasKey('id', $hotel);
        $this->getJson(self::DESTINATION.'?q=outside+sandbox')->assertOk()->assertJsonPath('scope', 'sandbox_known')
            ->assertJsonPath('data', [])->assertJsonPath('offline_properties.0', $hotel);
        $this->getJson(self::NAME.'?q=outside+sandbox')->assertOk()->assertJsonPath('data', []);
        $this->getJson(self::NAME.'?q=%25%25')->assertOk()->assertJsonPath('data', []);
        $this->getJson(self::DESTINATION.'?q=Moscow')->assertOk()->assertJsonPath('data.0.id', 'moscow')
            ->assertJsonPath('data.0.type', 'city');
        Http::assertNothingSent();
    }

    public function test_company_audience_and_publication_are_enforced_in_both_suggestion_paths(): void
    {
        [$token, $f] = $this->fixture();
        [, $otherToken] = $this->member($this->company(), 'company_admin');
        foreach ([self::NAME => 'data', self::DESTINATION => 'offline_properties'] as $url => $field) {
            $this->switchToken($token);
            $this->getJson($url.'?q=contracted&source=offline')->assertOk()->assertJsonPath($field.'.0.property_id', $f['property']);
            $this->switchToken($otherToken);
            $this->getJson($url.'?q=contracted&source=offline')->assertOk()->assertJsonPath($field, []);
        }
        $this->switchToken($token);
        foreach (['rt_offline_properties' => $f['property'], 'rt_offline_offers' => $f['offer']] as $table => $id) {
            DB::table($table)->where('id', $id)->update(['published' => false]);
            $this->getJson(self::NAME.'?q=contracted')->assertOk()->assertJsonPath('data', []);
            $this->getJson(self::DESTINATION.'?q=contracted&source=offline')->assertOk()->assertJsonPath('offline_properties', []);
            DB::table($table)->where('id', $id)->update(['published' => true]);
        }
        $this->app['auth']->forgetGuards();
        foreach ([self::NAME, self::DESTINATION] as $url) {
            $this->withoutToken()->getJson($url.'?q=contracted')->assertUnauthorized();
        }
        [, $unscopedToken] = $this->member($this->company(), 'company_admin', []);
        $this->switchToken($unscopedToken);
        foreach ([self::NAME, self::DESTINATION] as $url) {
            $this->getJson($url.'?q=contracted&source=offline')->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_offline_only_skips_provider_and_destination_outage_can_return_property_matches(): void
    {
        [$token, $f] = $this->fixture();
        config(['services.ratehawk.destination_scope' => 'all']);
        $this->withToken($token)->getJson(self::DESTINATION.'?q=contracted&source=offline')->assertOk()
            ->assertJsonPath('source_status.ratehawk', 'excluded')->assertJsonPath('offline_properties.0.property_id', $f['property']);
        $client = Mockery::mock(RateHawkClient::class);
        $client->shouldReceive('post')->once()->andThrow(new \RuntimeException('Synthetic outage'));
        $this->app->instance(RateHawkClient::class, $client);
        $this->getJson(self::DESTINATION.'?q=contracted')->assertOk()->assertJsonPath('source_status.ratehawk', 'unavailable')
            ->assertJsonPath('data', [])->assertJsonPath('offline_properties.0.property_id', $f['property']);
        [, $otherToken] = $this->member($this->company(), 'company_admin');
        $this->switchToken($otherToken);
        $this->getJson(self::DESTINATION.'?q=contracted')->assertStatus(503)->assertJsonMissingPath('offline_properties');
        Http::assertNothingSent();
    }

    public function test_supplier_suggestion_shape_order_and_limit_are_preserved(): void
    {
        [$token, $f] = $this->fixture();
        $this->supplierId();
        app(HotelCatalogService::class)->persist(87001, 'en', ['name' => 'Contracted Supplier Hotel', 'address' => 'Dubai',
            'latitude' => 25.2048, 'longitude' => 55.2708, 'region' => ['name' => 'Dubai', 'country_code' => 'AE']]);
        $supplier = app(HotelCatalogService::class)->suggest('contracted', 'en', 10, true);
        $this->assertSame([87001], array_column($supplier, 'hid'));
        $this->withToken($token)->getJson(self::NAME.'?q=contracted&limit=1')->assertOk()->assertJsonPath('data', $supplier);
        $this->getJson(self::NAME.'?q=contracted')->assertOk()->assertJsonPath('data.0', $supplier[0])
            ->assertJsonPath('data.1.property_id', $f['property']);
        $this->getJson(self::NAME.'?q=contracted&limit=1&source=offline')->assertOk()->assertJsonPath('data.0.property_id', $f['property']);
        $this->getJson(self::DESTINATION.'?q=dubai')->assertOk()->assertJsonPath('data.0.id', 'dubai')->assertJsonMissingPath('offline_properties');
        Http::assertNothingSent();
    }

    public function test_selected_property_offers_and_quote_support_adults_only_and_validate_availability(): void
    {
        [$token, $f] = $this->fixture();
        $base = '/api/v1/b2b/offline-properties/'.$f['property'].'/offers';
        $params = ['checkin' => $f['input']['checkin'], 'checkout' => $f['input']['checkout'], 'residency' => 'eg', 'guests' => [['adults' => 2]]];
        $this->withToken($token)->getJson($base.'?'.http_build_query($params))->assertOk()->assertJsonPath('data.0.offer_id', $f['offer']);
        $quote = array_replace($f['input'], ['rooms' => [['adults' => 2, 'children' => []]]]);
        $this->postJson('/api/v1/b2b/offline-quotes', $quote)->assertOk()->assertJsonPath('data.total_minor', 13200);
        $this->postJson('/api/v1/b2b/offline-quotes', array_replace($quote, ['rooms' => [['adults' => 2]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('rooms.0.children');
        $this->getJson($base.'?'.http_build_query(array_replace($params, ['guests' => [['adults' => 3]]])))->assertOk()->assertJsonPath('data', []);
        $this->getJson($base.'?'.http_build_query(array_replace($params, ['guests' => [['adults' => 2, 'children' => [18]]]])))->assertUnprocessable();
        DB::table('rt_hotels')->where('id', $f['property'])->update(['latitude' => null, 'longitude' => null]);
        $this->getJson($base.'?'.http_build_query($params))->assertOk()->assertJsonPath('data.0.offer_id', $f['offer'])
            ->assertJsonPath('data.0.latitude', null)->assertJsonPath('data.0.longitude', null);
        DB::table('rt_offline_inventory')->where('room_id', $f['room'])->update(['remaining' => 0]);
        $this->getJson($base.'?'.http_build_query($params))->assertOk()->assertJsonPath('data', []);
        $this->postJson('/api/v1/b2b/offline-quotes', $quote)->assertConflict();
        Http::assertNothingSent();
    }
}
