<?php

namespace App\Services\Bookings;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RoyalCancellationPolicy
{
    private static function timestamp(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?$/D', $value)) {
            return null;
        }
        if (!checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            || (int) substr($value, 11, 2) > 23 || (int) substr($value, 14, 2) > 59 || (int) substr($value, 17, 2) > 59) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Exception) {
            return null;
        }
    }

    public static function money(mixed $value, string $currency): ?int
    {
        if (!is_array($value) || ($value['currency_code'] ?? null) !== $currency
            || !is_string($value['amount'] ?? null) || !preg_match('/^\d{1,12}(?:\.\d{1,2}0*)?$/D', $value['amount'])) {
            return null;
        }

        return (int) bcmul($value['amount'], '100', 0);
    }

    public static function extract(array $rate): array
    {
        $option = self::deposit($rate);
        $currency = $option['currency_code'] ?? null;

        return array_replace(self::fromSupplier($option['cancellation_penalties'] ?? null), [
            'rate_currency' => is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) ? $currency : null,
        ]);
    }

    private static function deposit(array $rate): ?array
    {
        $options = array_values(array_filter($rate['payment_options']['payment_types'] ?? [], fn ($p) => is_array($p) && ($p['type'] ?? null) === 'deposit'));

        return count($options) === 1 ? $options[0] : null;
    }

    public static function publicRate(array $rate): array
    {
        $record = self::extract($rate);
        $currency = $record['rate_currency'] ?? 'USD';
        $option = self::deposit($rate);
        $cost = self::money($option, $currency);

        return self::publicPolicy($record, $cost, $currency);
    }

    public static function fromSupplier(mixed $policy): array
    {
        $raw = is_array($policy) ? ($policy['free_cancellation_before'] ?? null) : null;
        $deadline = self::timestamp($raw);
        $verified = $deadline !== null || (is_array($policy) && array_key_exists('free_cancellation_before', $policy)
            && $raw === null && !empty($policy['policies']) && is_array($policy['policies']));

        return [
            'supplier_deadline' => $deadline?->format('Y-m-d\TH:i:s.uP'),
            'royal_deadline' => $deadline?->subHours(48)->format('Y-m-d\TH:i:s.uP'),
            'verified' => $verified,
            'rate_currency' => null,
            'supplier_policy' => json_encode($policy, JSON_THROW_ON_ERROR),
        ];
    }

    public static function save(string $id, array $rate): void
    {
        DB::table('rt_booking_cancellation_policies')->insert(['booking_id' => $id, 'created_at' => now()] + self::extract($rate));
    }

    public static function evaluate(array|object|null $record, ?int $supplierCost, string $currency): array
    {
        $record = (array) $record;
        $deadline = isset($record['royal_deadline']) ? CarbonImmutable::parse($record['royal_deadline'])->utc() : null;
        $verified = filter_var($record['verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $now = CarbonImmutable::now('UTC');
        $penalty = null;
        $type = 'unavailable';
        if ($verified && $deadline && $now->lte($deadline)) {
            $type = 'free_cancellation';
            $penalty = 0;
        } elseif ($verified) {
            $supplierDeadline = isset($record['supplier_deadline']) ? CarbonImmutable::parse($record['supplier_deadline'])->utc() : null;
            $policy = json_decode($record['supplier_policy'] ?? 'null', true);
            $matching = [];
            foreach ((array) ($policy['policies'] ?? []) as $tier) {
                if (!is_array($tier) || !array_key_exists('start_at', $tier) || !array_key_exists('end_at', $tier)) {
                    continue;
                }
                $start = self::timestamp($tier['start_at']);
                $end = self::timestamp($tier['end_at']);
                if (($tier['start_at'] !== null && !$start) || ($tier['end_at'] !== null && !$end)) {
                    continue;
                }
                if ((!$start || $now->gte($start)) && (!$end || $now->lt($end))) {
                    $money = $tier['penalty'] ?? null;
                    if ($money === null && isset($tier['amount_charge'])) {
                        $money = ['amount' => $tier['amount_charge'], 'currency_code' => $record['rate_currency'] ?? null];
                    }
                    $matching[] = self::money($money, $currency);
                }
            }
            $penalty = count($matching) === 1 ? $matching[0] : null;
            if ($matching === [] && $supplierDeadline && $now->lt($supplierDeadline)) {
                $penalty = 0;
            }
            $type = match (true) {
                $penalty === null => 'conditional',
                $penalty === 0 || $supplierCost === null => 'conditional',
                $penalty >= $supplierCost => 'non_refundable',
                default => 'partial_refund',
            };
        }

        return [
            'verified' => $verified && $penalty !== null,
            'free_cancellation_until' => $deadline?->format('Y-m-d\TH:i:s.uP'),
            'timezone' => 'UTC',
            'type' => $type,
            'is_refundable' => match ($type) {
                'free_cancellation', 'partial_refund' => true,
                'non_refundable' => false,
                default => null,
            },
            'message' => match ($type) {
                'free_cancellation' => 'Free cancellation through the stated deadline, subject to confirmation.',
                'partial_refund' => 'A partial refund may apply. The agency wallet amount is subject to Royal review.',
                'non_refundable' => 'The applicable terms indicate no refund. The final outcome will be confirmed after cancellation.',
                'conditional' => $penalty === null
                    ? 'Current charges could not be verified. Please contact Royal support.'
                    : 'Cancellation is subject to confirmation and Royal review of the agency wallet amount.',
                default => 'Cancellation policy unavailable. Please contact Royal support.',
            },
            'penalty' => $penalty,
        ];
    }

    public static function publicPolicy(array|object|null $record, ?int $supplierCost = null, string $currency = 'USD'): array
    {
        $policy = self::evaluate($record, $supplierCost, $currency);
        unset($policy['penalty']);

        return $policy;
    }

    public static function forBooking(string $id): array
    {
        return self::publicPolicy(DB::table('rt_booking_cancellation_policies')->where('booking_id', $id)->first());
    }
}
