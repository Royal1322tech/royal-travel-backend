<?php

namespace App\Modules\Transportation\Bus;

use App\Modules\Transportation\Commercial\{CommercialPolicy,CommercialWorkflow,FleetAvailability};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BusInventory
{
    public const CLASSES=['bus','minibus'];
    public const CURRENCIES=['USD','EGP','SAR'];
    public const DATE='Y-m-d\TH:i:sP';

    public function __construct(private FleetAvailability $fleet,private CommercialPolicy $commercial) {}

    public static function json(mixed $v): string { return CommercialWorkflow::json($v); }
    public static function decode(?string $v): ?array { return CommercialWorkflow::decode($v); }
    public static function uuid(): string { return CommercialWorkflow::uuid(); }
    public static function utc(string $v): string { return CarbonImmutable::parse($v)->utc()->toIso8601String(); }
    public static function fail(string $key,string $message): never { throw ValidationException::withMessages([$key=>[$message]]); }

    // Same lock as chauffeur/vehicle hold creation. Always acquire first for mutations.
    public function lock(): object
    {
        $this->commercial->settings(true);
        return DB::table('rt_bus_settings')->where('id',1)->lockForUpdate()->firstOrFail();
    }
    public function settings(): object { return DB::table('rt_bus_settings')->where('id',1)->firstOrFail(); }
    public function earliest(string $mode,?object $s=null): CarbonImmutable
    {
        $s??=$this->settings();
        return CarbonImmutable::now('UTC')->startOfSecond()->addMinutes((int)($mode==='seat'?$s->seat_lead_minutes:$s->charter_lead_minutes));
    }
    public function lead(string $mode,string $start,?object $s=null): void
    {
        $s??=$this->settings(); $min=(int)($mode==='seat'?$s->seat_lead_minutes:$s->charter_lead_minutes);
        $earliest=$this->earliest($mode,$s);
        if (CarbonImmutable::parse($start)->lt($earliest) || CarbonImmutable::parse($start)->lte(now())) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'code'=>'BOOKING_TOO_SOON','message'=>'Pickup is earlier than the minimum advance booking time.',
                'minimum_lead_minutes'=>$min,'earliest_pickup_at'=>$earliest->toIso8601String(),
                'errors'=>['pickup_at'=>['Choose a later pickup.']],
            ],422));
        }
    }
    public function buffer(): int { return (int)$this->commercial->settings()->buffer_minutes; }

    public function candidates(array $j,string $mode)
    {
        // FleetAvailability validates vehicle, provider, category, coverage and expiry.
        return $this->fleet->candidates([
            'pickup_at'=>$j['pickup_at'],'passengers'=>1,'luggage'=>0,'country_code'=>$j['country_code'],
            'city'=>$j['city'],'category_code'=>null,
        ])->whereIn('v.vehicle_class',self::CLASSES)
            ->join('rt_bus_profiles as bp','bp.vehicle_id','=','v.id')
            ->where('bp.'.($mode==='seat'?'seat_enabled':'charter_enabled'),true)
            ->addSelect('bp.amenities');
    }
    public function snapshot(object $v): array
    {
        return FleetAvailability::snapshot($v)+['amenities'=>self::decode($v->amenities??null)??[]];
    }
    public function windows(array $j): array { return [['start'=>$j['pickup_at'],'end'=>$j['end_at']]]; }

    public function eligible(array $j,string $mode,string $id,string $driver,array $ignore=[]): object
    {
        $v=$this->candidates($j,$mode)->where('v.id',$id)->first();
        abort_unless($v && collect($this->fleet->drivers($v,$this->windows($j),$this->buffer(),$ignore))->contains('id',$driver),409,'BUS_OR_DRIVER_UNAVAILABLE');
        return $v;
    }
    public function drivers(object $v,array $j,array $ignore=[]): array
    {
        return $this->fleet->drivers($v,$this->windows($j),$this->buffer(),$ignore);
    }
    public function lockResources(array $vehicles,array $drivers): void
    {
        $vehicles=array_unique($vehicles); sort($vehicles); $drivers=array_unique($drivers); sort($drivers);
        foreach ($vehicles as $v) DB::table('rt_vehicles')->where('id',$v)->lockForUpdate()->firstOrFail();
        foreach ($drivers as $d) DB::table('rt_drivers')->where('id',$d)->lockForUpdate()->firstOrFail();
    }
    public function block(string $vehicle,string $driver,array $j,string $kind,?string $expires=null): string
    {
        $id=self::uuid();
        DB::table('rt_transport_commercial_blocks')->insert([
            'id'=>$id,'vehicle_id'=>$vehicle,'driver_id'=>$driver,'kind'=>$kind,
            'starts_at'=>$j['pickup_at'],'ends_at'=>$j['end_at'],'expires_at'=>$expires,
            'reason'=>$kind==='bus_departure'?'Scheduled bus departure':'Private bus quotation hold',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return $id;
    }
    public function availableSeats(object $dep,int $from,int $to,?string $ignoreRequest=null): int
    {
        $stops=self::decode($dep->stops);
        abort_unless($from>=1 && $to>$from && $to<=count($stops),422,'INVALID_STOP_ORDER');
        $rs=DB::table('rt_bus_seat_reservations')->where('departure_id',$dep->id)
            ->where(fn($q)=>$q->where('status','confirmed')->orWhere(fn($q)=>$q->where('status','held')->where('expires_at','>',now())))
            ->where('from_seq','<',$to)->where('to_seq','>',$from)
            ->when($ignoreRequest,fn($q)=>$q->where('request_id','!=',$ignoreRequest))->get();
        $max=0;
        for($i=$from;$i<$to;$i++) {
            $used=0; foreach($rs as $r) if((int)$r->from_seq<=$i && (int)$r->to_seq>$i) $used+=(int)$r->quantity;
            $max=max($max,$used);
        }
        return max(0,(int)$dep->capacity-$max);
    }
    public function availableLuggage(object $dep,int $from,int $to,int $capacity,?string $ignoreRequest=null): int
    {
        $rs=DB::table('rt_bus_seat_reservations as s')->join('rt_bus_requests as r','r.id','=','s.request_id')
            ->where('s.departure_id',$dep->id)
            ->where(fn($q)=>$q->where('s.status','confirmed')->orWhere(fn($q)=>$q->where('s.status','held')->where('s.expires_at','>',now())))
            ->where('s.from_seq','<',$to)->where('s.to_seq','>',$from)
            ->when($ignoreRequest,fn($q)=>$q->where('s.request_id','!=',$ignoreRequest))->get(['s.from_seq','s.to_seq','r.luggage']);
        $max=0;
        for($i=$from;$i<$to;$i++) {
            $used=0; foreach($rs as $r) if((int)$r->from_seq<=$i && (int)$r->to_seq>$i) $used+=(int)$r->luggage;
            $max=max($max,$used);
        }
        return max(0,$capacity-$max);
    }
    public function departureJourney(object $dep): array
    {
        $stops=self::decode($dep->stops);
        return ['country_code'=>$dep->country_code,'city'=>$stops[0]['city'],'pickup_at'=>self::utc($dep->starts_at),'end_at'=>self::utc($dep->ends_at)];
    }
    public function validateDeparture(object $dep): object
    {
        abort_unless($dep->status==='scheduled' && CarbonImmutable::parse($dep->ends_at)->isFuture(),409,'DEPARTURE_UNAVAILABLE');
        $block=DB::table('rt_transport_commercial_blocks')->where('id',$dep->block_id)->whereNull('released_at')->first();
        abort_unless($block,409,'DEPARTURE_BLOCK_MISSING');
        $v=$this->eligible($this->departureJourney($dep),'seat',$dep->vehicle_id,$dep->driver_id,[$dep->block_id]);
        abort_unless((int)$v->seats >= (int)$dep->capacity,409,'BUS_CAPACITY_CHANGED');
        return $v;
    }
    public function fare(object $dep,int $from,int $to,string $currency): ?int
    {
        $value=DB::table('rt_bus_fares')->where('departure_id',$dep->id)->where('from_seq',$from)->where('to_seq',$to)->where('currency',$currency)->value('amount_minor');
        return $value===null?null:(int)$value;
    }
    public function estimate(object $v,array $j): array
    {
        $base=DB::table('rt_bus_rates')->where('currency',$j['currency'])->where('is_active',true);
        $modes=$j['charter_type']==='duration'?['manual','per_package','per_hour','per_day']:['manual','per_km'];
        $rule=null;
        foreach (['vehicle'=>$v->id,'provider'=>$v->provider_id] as $type=>$id) {
            foreach($modes as $mode) {
                $rule=(clone $base)->where('scope_type',$type)->where('scope_id',$id)->where('pricing_mode',$mode)->when($mode==='per_package',fn($q)=>$q->where('package_id',$j['package_id']??null))->first();
                if($rule) break 2;
            }
        }
        if(!$rule || $rule->pricing_mode==='manual') return ['amount_minor'=>null,'reason'=>$rule?'manual_pricing':'no_rate'];
        $rate=(int)$rule->rate_minor; $min=(int)($rule->minimum_minor??0);
        if($rule->pricing_mode==='per_km') {
            $meters=$j['route_estimate']['distance_meters']??null;
            if(!$meters) return ['amount_minor'=>null,'reason'=>'route_unavailable'];
            if($rule->max_distance_km && $meters>(int)$rule->max_distance_km*1000) return ['amount_minor'=>null,'reason'=>'distance_limit'];
            $amount=CommercialPolicy::calculate($meters,$rate,$min);
        } elseif($rule->pricing_mode==='per_package') {
            $amount=max($min,$rate);
        } else {
            $minutes=(int)((CarbonImmutable::parse($j['end_at'])->timestamp-CarbonImmutable::parse($j['pickup_at'])->timestamp)/60);
            $unit=$rule->pricing_mode==='per_hour'?60:1440;
            $amount=max($min,intdiv($minutes*$rate+intdiv($unit,2),$unit));
        }
        return ['amount_minor'=>max(1,$amount),'reason'=>null];
    }
}
