<?php
namespace App\Modules\Transportation\Commercial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CommercialPolicy
{
    public function settings(bool $lock = false): object
    {
        $q=DB::table('rt_transport_commercial_settings')->where('id',1);
        return ($lock ? $q->lockForUpdate() : $q)->firstOrFail();
    }

    public function earliest(string $service, ?object $settings=null): CarbonImmutable
    {
        $s=$settings ?? $this->settings();
        return CarbonImmutable::now('UTC')->startOfSecond()->addMinutes((int)($service==='book_your_car'?$s->rental_lead_minutes:$s->chauffeur_lead_minutes));
    }

    public function checkLead(string $service, string $pickup, ?object $settings=null): void
    {
        $settings=$settings ?? $this->settings();
        $earliest=$this->earliest($service,$settings);
        if (CarbonImmutable::parse($pickup)->lt($earliest)) {
            throw new LeadTimeViolation($earliest->toIso8601String(),(int)($service==='book_your_car'?$settings->rental_lead_minutes:$settings->chauffeur_lead_minutes));
        }
    }

    // Integer minor-unit arithmetic: nearest minor unit, half up, no floats.
    public static function calculate(int $meters,int $rateMinor,int $minimumMinor=0): int
    {
        return max($minimumMinor,intdiv($meters*$rateMinor+500,1000));
    }

    public function estimate(object $vehicle,string $currency,?int $meters): array
    {
        if ($meters===null || $meters<=0) return ['amount_minor'=>null,'reason'=>'route_unavailable'];
        $base=DB::table('rt_transport_distance_rates')->where('currency',$currency)->where('is_active',true);
        $rule=(clone $base)->where('scope_type','vehicle')->where('scope_id',$vehicle->id)->first()
            ?? (clone $base)->where('scope_type','provider')->where('scope_id',$vehicle->provider_id)->first();
        if (!$rule) return ['amount_minor'=>null,'reason'=>'no_rate'];
        if ($rule->pricing_mode!=='per_km' || $rule->rate_minor===null) return ['amount_minor'=>null,'reason'=>'manual_pricing'];
        if ($rule->max_distance_km!==null && $meters>(int)$rule->max_distance_km*1000) return ['amount_minor'=>null,'reason'=>'distance_limit'];
        return ['amount_minor'=>max(1,self::calculate($meters,(int)$rule->rate_minor,(int)($rule->minimum_minor??0))),
            'reason'=>null,'currency'=>$currency,'price_type'=>'estimated'];
    }
}
