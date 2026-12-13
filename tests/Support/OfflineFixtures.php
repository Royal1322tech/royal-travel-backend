<?php

namespace Tests\Support;

use App\Services\Pricing\HotelPricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait OfflineFixtures
{
    private function offlineOffer(string $company, int $remaining = 1): array
    {
        app(HotelPricingService::class)->saveRule('royal_b2b', $company, '10', '0');
        app(HotelPricingService::class)->saveRule('company_b2b', $company, '20', '0');
        $property = (string) Str::uuid();
        $room = (string) Str::uuid();
        $offer = (string) Str::uuid();
        DB::table('rt_hotels')->insert(['id' => $property, 'name_en' => 'Contracted Apartment', 'address_en' => 'Dubai',
            'latitude' => 25.2, 'longitude' => 55.3, 'star_rating' => 4]);
        DB::table('rt_offline_properties')->insert(['id' => $property, 'kind' => 'apartment', 'timezone' => 'Asia/Dubai', 'published' => true]);
        DB::table('rt_offline_rooms')->insert(['id' => $room, 'property_id' => $property, 'name' => 'Suite', 'max_adults' => 2, 'max_children' => 1, 'max_child_age' => 12]);
        $in = now()->addDays(10)->toDateString();
        $out = now()->addDays(12)->toDateString();
        DB::table('rt_offline_offers')->insert(['id' => $offer, 'room_id' => $room, 'board' => 'breakfast', 'sell_from' => now()->subDay()->toDateString(),
            'sell_to' => now()->addMonth()->toDateString(), 'stay_from' => $in, 'stay_to' => $out, 'published' => true,
            'all_companies' => false, 'company_ids' => json_encode([$company]), 'policy' => json_encode([
                'contract_deadline' => now()->addDays(6)->toISOString(), 'public_terms' => 'Free through Royal cutoff; later reviewed.',
                'tiers' => [['start_at' => null, 'end_at' => null, 'penalty_cents' => 0]]])]);
        foreach ([$in, now()->addDays(11)->toDateString()] as $date) {
            DB::table('rt_offline_prices')->insert(['offer_id' => $offer, 'date' => $date, 'net_cents' => 5000]);
            DB::table('rt_offline_inventory')->insert(['room_id' => $room, 'date' => $date, 'remaining' => $remaining]);
        }

        return ['property' => $property, 'room' => $room, 'offer' => $offer, 'input' => [
            'offer_id' => $offer, 'checkin' => $in, 'checkout' => $out, 'residency' => 'eg', 'rooms' => [['adults' => 2, 'children' => [8]]]]];
    }
}
