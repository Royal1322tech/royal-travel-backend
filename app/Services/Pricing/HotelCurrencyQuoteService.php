<?php
namespace App\Services\Pricing;

final class HotelCurrencyQuoteService
{
    public function __construct(
        private readonly HotelPricingService $pricing,
        private readonly FxConversionService $fx,
    ) {}

    /**
     * Internal use only. Call ONLY after supplier total is independently verified.
     * Do not expose policy IDs or internal FX details to public clients.
     */
    public function quoteVerifiedUsd(
        string $verifiedSupplierTotalUsd,
        string $channel,
        string $displayCurrency,
        ?string $companyId = null
    ): array {
        return $this->quoteWithSettlement($verifiedSupplierTotalUsd, $channel, $displayCurrency, $companyId)['public'];
    }

    /**
     * Keep the verified USD price and exact FX rate together. Settlement is
     * private server-side data; only the public quote may be serialized.
     */
    public function quoteWithSettlement(
        string $verifiedSupplierTotalUsd,
        string $channel,
        string $displayCurrency,
        ?string $companyId = null
    ): array {
        $usd = $this->pricing->quoteUsd($verifiedSupplierTotalUsd,$channel,$companyId);
        $selling = $this->fx->convertUsd($usd['selling_price'],$displayCurrency);
        $public = [
            'currency'=>$selling['currency'],
            'customer_selling_price'=>$selling['amount'],
        ];
        if ($channel === 'b2b') {
            $public['agency_purchase_price'] = self::convertAtRate($usd['company_buy_price'], $selling['effective_rate']);
        }
        return [
            'public' => $public,
            'settlement' => [
                'currency' => 'USD',
                'selling_price' => $usd['selling_price'],
                'agency_purchase_price' => $usd['company_buy_price'] ?? null,
                'exchange_rate' => $selling['effective_rate'],
            ],
        ];
    }

    /** Convert using the already selected rate; round once, half up. */
    public static function convertAtRate(string $usd, string $rate): string
    {
        return bcdiv(bcadd(bcmul($usd, $rate, 12), '0.005', 12), '1', 2);
    }
}
