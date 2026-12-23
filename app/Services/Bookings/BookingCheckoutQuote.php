<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Services\Pricing\HotelCurrencyQuoteService;
use Illuminate\Support\Facades\DB;

/**
 * Original accepted display quote. The booking/price snapshots and wallet
 * continue to use the verified USD customer selling price.
 */
final class BookingCheckoutQuote
{
    private static function money(mixed $value, int $wholeDigits): string
    {
        abort_unless(is_string($value) || is_int($value), 409, 'Invalid review price.');
        $amount = (string) $value;
        abort_unless(
            preg_match('/^\d{1,'.$wholeDigits.'}(?:\.\d{1,2})?$/D', $amount) === 1
            && bccomp($amount, '0', 2) > 0,
            409,
            'Invalid review price.'
        );
        return bcadd($amount, '0', 2);
    }

    /** Only call with the server-owned, tenant-verified review cache entry. */
    public static function fromReview(array $price, mixed $settlement): array
    {
        $currency = strtoupper(trim((string) ($price['currency'] ?? '')));
        abort_unless(in_array($currency, ['USD', 'EGP', 'SAR'], true), 409, 'Invalid review currency.');

        $display = self::money($price['selling_price'] ?? null, 13);
        $displayPurchase = self::money($price['agency_purchase_price'] ?? null, 13);
        if ($settlement === null) {
            // Outstanding USD review tokens created before the deployment
            // remain usable; a non-USD price must never be treated as USD.
            abort_unless($currency === 'USD', 409, 'Checkout quote unavailable. Please prebook again.');
            abort_unless(bccomp($display, '999999999', 2) <= 0, 409, 'Invalid review price.');
            return [
                'selling_price_usd' => self::money($display, 9),
                'agency_purchase_price_usd' => self::money($displayPurchase, 9),
                'snapshot' => null,
            ];
        }
        abort_unless(is_array($settlement) && ($settlement['currency'] ?? null) === 'USD', 409, 'Invalid settlement quote.');
        $usd = self::money($settlement['selling_price'] ?? null, 9);
        $purchase = self::money($settlement['agency_purchase_price'] ?? null, 9);
        abort_unless(bccomp($usd, '999999999', 2) <= 0, 409, 'Invalid review price.');
        $rate = $settlement['exchange_rate'] ?? null;
        abort_unless(is_string($rate)
            && preg_match('/^\d{1,12}(?:\.\d{1,12})?$/D', $rate) === 1
            && bccomp($rate, '0', 12) > 0
            && ($currency !== 'USD' || bccomp($rate, '1', 12) === 0),
            409, 'Invalid checkout exchange rate.');
        abort_unless(
            bccomp(HotelCurrencyQuoteService::convertAtRate($usd, $rate), $display, 2) === 0
            && bccomp(HotelCurrencyQuoteService::convertAtRate($purchase, $rate), $displayPurchase, 2) === 0,
            409, 'Checkout price does not match the accepted quote.'
        );
        return [
            'selling_price_usd' => $usd,
            'agency_purchase_price_usd' => $purchase,
            'snapshot' => [
                'currency' => $currency,
                'amount_minor' => (int) bcmul($display, '100', 0),
                'wallet_amount_minor' => (int) bcmul($usd, '100', 0),
                'exchange_rate' => $rate,
            ],
        ];
    }

    public static function store(string $bookingId, array $snapshot): void
    {
        DB::table('rt_booking_checkout_quotes')->insert([
            'booking_id' => $bookingId,
            ...$snapshot,
            'created_at' => now(),
        ]);
    }

    public static function find(string $bookingId): ?object
    {
        return DB::table('rt_booking_checkout_quotes')->where('booking_id', $bookingId)->first();
    }

    /** Public projection; not a new wallet balance or supplier settlement. */
    public static function publicData(object $quote): array
    {
        return [
            'currency' => trim((string) $quote->currency),
            'amount' => bcdiv((string) $quote->amount_minor, '100', 2),
            'amount_minor' => (int) $quote->amount_minor,
            'wallet_currency' => 'USD',
            'wallet_amount_minor' => (int) $quote->wallet_amount_minor,
        ];
    }
}
