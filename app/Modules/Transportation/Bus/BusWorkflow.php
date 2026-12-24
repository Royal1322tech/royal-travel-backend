<?php
namespace App\Modules\Transportation\Bus;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BusWorkflow
{
    public function __construct(private BusInventory $inventory,private BusInput $input) {}

    public function scope(string $company,int $user)
    {
        return DB::table('rt_bus_requests')->where('company_id',$company)->where('created_by',$user);
    }
    public function event(string $id,int $actor,string $event,array $info=[]): void
    {
        DB::table('rt_bus_events')->insert(['request_id'=>$id,'actor_id'=>$actor,'event'=>$event,'details'=>BusInventory::json($info),'created_at'=>now()]);
    }
    public function options(): array
    {
        $s=$this->inventory->settings();
        return [
            'modes'=>['charter','seat'],'charter_types'=>['duration','one_way','round_trip','multi_city'],'currencies'=>BusInventory::CURRENCIES,
            'packages'=>DB::table('rt_bus_packages')->where('is_active',true)->orderBy('name_en')->get(),
            'vehicle_categories'=>DB::table('rt_transport_vehicle_categories')->whereIn('code',BusInventory::CLASSES)->where('is_active',true)->get(['id','code','name_en','name_ar']),
            'coverage_cities'=>DB::table('rt_transport_coverage_areas as a')->join('rt_vehicles as v','v.provider_id','=','a.provider_id')->join('rt_bus_profiles as bp','bp.vehicle_id','=','v.id')->join('rt_transport_providers as p','p.id','=','a.provider_id')->where('a.is_active',true)->where('p.status','active')->where('v.status','active')->where('v.approval_status','approved')->where('v.operation_status','available')->whereIn('v.vehicle_class',BusInventory::CLASSES)->where(fn($q)=>$q->where('bp.charter_enabled',true)->orWhere('bp.seat_enabled',true))->distinct()->orderBy('a.city')->get(['a.country_code','a.city']),
            'booking_policy'=>[
                'charter'=>['minimum_lead_minutes'=>(int)$s->charter_lead_minutes,'earliest_pickup_at'=>$this->inventory->earliest('charter',$s)->toIso8601String()],
                'seat'=>['minimum_lead_minutes'=>(int)$s->seat_lead_minutes,'earliest_pickup_at'=>$this->inventory->earliest('seat',$s)->toIso8601String()],
            ],'max_buses'=>config('transportation_bus.max_buses'),'max_stops'=>config('transportation_bus.max_stops'),
            'max_seats'=>config('transportation_bus.max_seats'),'payment'=>['wallet'=>((bool)config('transportation_bus.wallet_checkout_enabled') && !app()->environment('production')),'card'=>false],
        ];
    }
    public function charterSearch(array $raw): array
    {
        $j=$this->input->charter($raw); $rows=[];
        $candidates=$this->inventory->candidates($j,'charter')->orderBy('v.id')->limit(251)->get();
        foreach($candidates->take(250) as $v) {
            if($j['bus_count']===1 && ((int)$v->seats<$j['passengers'] || ($j['luggage']>0 && (int)$v->luggage_capacity<$j['luggage']))) continue;
            if(!$this->inventory->drivers($v,$j)) continue;
            $rows[]=$this->inventory->snapshot($v)+['price'=>$this->inventory->estimate($v,$j)+['currency'=>$j['currency'],'price_type'=>'estimated','unit'=>'bus'],'availability'=>'subject_to_confirmation'];
        }
        return ['vehicles'=>$rows,'total_matches'=>count($rows),'scan_limited'=>$candidates->count()>250,'route_estimate'=>$j['route_estimate'],'pickup_at'=>$j['pickup_at'],'end_at'=>$j['end_at'],'price_is_final'=>false,'custom_request_allowed'=>true];
    }
    private function stopMatches(array $stop,string $city,?string $address): bool
    {
        return mb_strtolower(trim($stop['city']))===mb_strtolower(trim($city))
            && (!$address || mb_strtolower(trim($stop['address']))===mb_strtolower(trim($address)));
    }
    public function seatSearch(array $raw): array
    {
        $j=$this->input->seat($raw); $result=[];
        $deps=DB::table('rt_bus_departures')->where('country_code',$j['country_code'])->where('status','scheduled')->where('ends_at','>',$j['pickup_at'])->where('starts_at','<=',$j['latest_pickup_at'])->orderBy('starts_at')->limit(251)->get();
        foreach($deps->take(250) as $dep) {
            try { $v=$this->inventory->validateDeparture($dep); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { if($e->getStatusCode()===409) continue; throw $e; }
            $stops=BusInventory::decode($dep->stops);
            foreach($stops as $i=>$from) {
                if(!$this->stopMatches($from,$j['from_city'],$j['from_address']??null) || empty($from['departure_at'])) continue;
                $time=CarbonImmutable::parse($from['departure_at']);
                if($time->lt(CarbonImmutable::parse($j['pickup_at'])) || $time->gt(CarbonImmutable::parse($j['latest_pickup_at']))) continue;
                for($k=$i+1;$k<count($stops);$k++) {
                    $to=$stops[$k];
                    if(!$this->stopMatches($to,$j['to_city'],$j['to_address']??null)) continue;
                    $remaining=$this->inventory->availableSeats($dep,$i+1,$k+1);
                    if($remaining<$j['passengers'] || $this->inventory->availableLuggage($dep,$i+1,$k+1,(int)$v->luggage_capacity)<$j['luggage']) continue;
                    $fare=$this->inventory->fare($dep,$i+1,$k+1,$j['currency']);
                    $result[]=['departure_id'=>$dep->id,'vehicle'=>$this->inventory->snapshot($v),'from_seq'=>$i+1,'to_seq'=>$k+1,
                        'from'=>$from,'to'=>$to,'available_seats'=>$remaining,'capacity'=>(int)$dep->capacity,'price'=>['unit_minor'=>$fare,'amount_minor'=>$fare===null?null:$fare*$j['passengers'],'currency'=>$j['currency'],'price_type'=>'estimated','reason'=>$fare===null?'manual_pricing':null],'availability'=>'subject_to_confirmation'];
                }
            }
        }
        return ['departures'=>$result,'total_matches'=>count($result),'scan_limited'=>$deps->count()>250,'custom_request_allowed'=>true,'price_is_final'=>false];
    }
    public function submit(string $company,int $user,string $mode,array $raw): object
    {
        $d=Validator::make($raw,[
            'request_key'=>['required','string','max:100'],'contact_name'=>['required','string','max:150'],
            'contact_phone'=>['required','string','max:40'],'contact_email'=>['required','email:rfc','max:254'],'notes'=>['nullable','string','max:2000'],
            'vehicle_ids'=>['sometimes','array','list','max:10'],'vehicle_ids.*'=>['uuid','distinct:ignore_case'],
            'departure_id'=>['nullable','uuid'],'from_seq'=>['required_with:departure_id','nullable','integer','min:1','max:20'],
            'to_seq'=>['required_with:departure_id','nullable','integer','min:2','max:20'],
            'passenger_details'=>['sometimes','array','list','max:600'],'passenger_details.*'=>['array:full_name,phone'],
            'passenger_details.*.full_name'=>['required','string','max:150'],'passenger_details.*.phone'=>['nullable','string','max:40'],
        ])->validate();
        if($mode==='charter' && !empty($d['departure_id'])) BusInventory::fail('departure_id','Not applicable to charter.');
        if($mode==='seat' && !empty($d['vehicle_ids'])) BusInventory::fail('vehicle_ids','Use departure_id for a shared seat request.');
        $hash=hash('sha256',BusInventory::json([$mode,$raw]));
        if($old=$this->scope($company,$user)->where('request_key',$d['request_key'])->first()) {
            abort_unless(hash_equals($old->request_hash,$hash),409,'REQUEST_KEY_REUSED'); return $old;
        }
        $j=$mode==='charter'?$this->input->charter($raw):$this->input->seat($raw);
        if(($mode==='seat' || !empty($d['passenger_details'])) && count($d['passenger_details']??[])!==$j['passengers']) BusInventory::fail('passenger_details','Provide a name for each passenger.');
        return DB::transaction(function() use($company,$user,$mode,$d,$j,$hash) {
            $settings=$this->inventory->lock();
            if($old=$this->scope($company,$user)->where('request_key',$d['request_key'])->first()) { abort_unless(hash_equals($old->request_hash,$hash),409,'REQUEST_KEY_REUSED'); return $old; }
            $this->inventory->lead($mode,$j['pickup_at'],$settings);
            if($mode==='charter') {
                // Re-check package under settings lock, without re-calling maps.
                if($j['charter_type']==='duration') {
                    $p=DB::table('rt_bus_packages')->where('id',$j['package_id'])->where('is_active',true)->first();
                    $minutes=intdiv(CarbonImmutable::parse($j['end_at'])->timestamp-CarbonImmutable::parse($j['pickup_at'])->timestamp,60);
                    abort_unless($p && $p->duration_type===$j['package']['duration_type'] && ($p->duration_type==='fixed'?(int)$p->duration_minutes===$minutes:($minutes>=(int)$p->min_duration_minutes && $minutes<=(int)$p->max_duration_minutes)),409,'PACKAGE_CHANGED');
                }
                foreach($d['vehicle_ids']??[] as $id) {
                    $v=$this->inventory->candidates($j,'charter')->where('v.id',$id)->first();
                    abort_unless($v && $this->inventory->drivers($v,$j) && ($j['bus_count']>1 || ((int)$v->seats>=$j['passengers'] && ($j['luggage']===0 || (int)$v->luggage_capacity>=$j['luggage']))),409,'BUS_NO_LONGER_AVAILABLE');
                }
            } elseif(!empty($d['departure_id'])) {
                $dep=DB::table('rt_bus_departures')->where('id',$d['departure_id'])->lockForUpdate()->firstOrFail();
                $v=$this->inventory->validateDeparture($dep);
                $this->seatPair($dep,(int)$d['from_seq'],(int)$d['to_seq'],$j,true);
                abort_unless($this->inventory->availableSeats($dep,(int)$d['from_seq'],(int)$d['to_seq'])>=$j['passengers'],409,'SEATS_NO_LONGER_AVAILABLE');
                abort_unless($this->inventory->availableLuggage($dep,(int)$d['from_seq'],(int)$d['to_seq'],(int)$v->luggage_capacity)>=$j['luggage'],409,'LUGGAGE_CAPACITY_UNAVAILABLE');
                $j['preferred_departure_id']=$dep->id; $j['preferred_from_seq']=(int)$d['from_seq']; $j['preferred_to_seq']=(int)$d['to_seq'];
            }
            $id=BusInventory::uuid();
            DB::table('rt_bus_requests')->insert([
                'id'=>$id,'request_no'=>($mode==='seat'?'BST-':'BUS-').strtoupper(Str::random(14)),'company_id'=>$company,'created_by'=>$user,'mode'=>$mode,'currency'=>$j['currency'],
                'journey'=>BusInventory::json($j),'passengers'=>$j['passengers'],'luggage'=>$j['luggage'],'bus_count'=>$j['bus_count']??1,'preferred_vehicles'=>BusInventory::json($d['vehicle_ids']??[]),
                'pickup_at'=>$j['pickup_at'],'end_at'=>$j['end_at']??null,'contact_name'=>$d['contact_name'],'contact_phone'=>$d['contact_phone'],'contact_email'=>$d['contact_email'],'notes'=>$d['notes']??null,
                'request_key'=>$d['request_key'],'request_hash'=>$hash,'status'=>'pending_review','created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($d['passenger_details']??[] as $p) DB::table('rt_bus_passengers')->insert(['id'=>BusInventory::uuid(),'request_id'=>$id,'full_name'=>$p['full_name'],'phone'=>$p['phone']??null,'created_at'=>now(),'updated_at'=>now()]);
            $this->event($id,$user,'submitted');
            return DB::table('rt_bus_requests')->where('id',$id)->firstOrFail();
        },3);
    }
    public function seatPair(object $dep,int $from,int $to,array $j,bool $exactAddress=false): array
    {
        $stops=BusInventory::decode($dep->stops);
        abort_unless($from>=1 && $to>$from && $to<=count($stops) && $dep->country_code===$j['country_code'],422,'INVALID_STOP_PAIR');
        $a=$stops[$from-1]; $b=$stops[$to-1]; $pickup=CarbonImmutable::parse($a['departure_at']);
        abort_unless($this->stopMatches($a,$j['from_city'],$exactAddress?($j['from_address']??null):null)
            && $this->stopMatches($b,$j['to_city'],$exactAddress?($j['to_address']??null):null)
            && $pickup->gte(CarbonImmutable::parse($j['pickup_at'])) && $pickup->lte(CarbonImmutable::parse($j['latest_pickup_at'])),409,'DEPARTURE_DOES_NOT_MATCH');
        return ['from'=>$a,'to'=>$b,'pickup_at'=>BusInventory::utc($a['departure_at']),'end_at'=>BusInventory::utc($b['arrival_at'])];
    }
    public function status(object $r): string
    {
        return $r->status==='awaiting_payment' && $r->hold_expires_at && CarbonImmutable::parse($r->hold_expires_at)->lte(now())?'hold_expired':$r->status;
    }
    private function expiry(string $mode,string $pickup,int $hours,object $settings): string
    {
        $this->inventory->lead($mode,$pickup,$settings);
        $latest=CarbonImmutable::parse($pickup)->subMinutes((int)($mode==='seat'?$settings->seat_lead_minutes:$settings->charter_lead_minutes));
        $end=CarbonImmutable::now('UTC')->addHours($hours);
        if($latest->lt($end)) $end=$latest;
        abort_unless($end->gt(now()),409,'BOOKING_TOO_SOON');
        return $end->toIso8601String();
    }
    public function charterAllocation(object $r,array $items,array $ignore=[]): array
    {
        $j=BusInventory::decode($r->journey);
        abort_unless(count($items)===(int)$r->bus_count && count(array_unique(array_column($items,'vehicle_id')))===count($items) && count(array_unique(array_column($items,'driver_id')))===count($items),422,'ALLOCATE_DISTINCT_BUSES_AND_DRIVERS');
        $this->inventory->lockResources(array_column($items,'vehicle_id'),array_column($items,'driver_id'));
        $capacity=0; $luggage=0; $result=[];
        foreach($items as $a) {
            $v=$this->inventory->eligible($j,'charter',$a['vehicle_id'],$a['driver_id'],$ignore);
            $capacity+=(int)$v->seats; $luggage+=(int)$v->luggage_capacity;
            $result[]=['vehicle_id'=>$v->id,'driver_id'=>$a['driver_id'],'vehicle'=>$this->inventory->snapshot($v)];
        }
        abort_unless($capacity>=(int)$r->passengers && $luggage>=(int)$r->luggage,422,'GROUP_CAPACITY_INSUFFICIENT');
        return ['vehicles'=>$result,'pickup_at'=>$j['pickup_at'],'end_at'=>$j['end_at']];
    }
    public function seatAllocation(object $r,array $a,?string $ignore=null): array
    {
        $dep=DB::table('rt_bus_departures')->where('id',$a['departure_id'])->lockForUpdate()->firstOrFail();
        $this->inventory->lockResources([$dep->vehicle_id],[$dep->driver_id]);
        $v=$this->inventory->validateDeparture($dep);
        $pair=$this->seatPair($dep,(int)$a['from_seq'],(int)$a['to_seq'],BusInventory::decode($r->journey));
        abort_unless($this->inventory->availableSeats($dep,(int)$a['from_seq'],(int)$a['to_seq'],$ignore)>=(int)$r->passengers,409,'SEATS_NO_LONGER_AVAILABLE');
        abort_unless($this->inventory->availableLuggage($dep,(int)$a['from_seq'],(int)$a['to_seq'],(int)$v->luggage_capacity,$ignore)>=(int)$r->luggage,409,'LUGGAGE_CAPACITY_UNAVAILABLE');
        return ['departure_id'=>$dep->id,'from_seq'=>(int)$a['from_seq'],'to_seq'=>(int)$a['to_seq'],'vehicle'=>$this->inventory->snapshot($v)]+$pair;
    }
    public function sendQuote(string $id,int $actor,array $raw): object
    {
        return DB::transaction(function() use($id,$actor,$raw) {
            $s=$this->inventory->lock(); $r=DB::table('rt_bus_requests')->where('id',$id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($this->status($r),['pending_review','quotation_sent','hold_expired'],true),409,'REQUEST_CLOSED');
            $d=Validator::make($raw,[
                'total_minor'=>['nullable','integer','min:1','max:3000000000'],'valid_hours'=>['required','integer','min:1','max:168'],
                'terms'=>['nullable','string','max:4000'],'vehicles'=>['sometimes','array','list','max:10'],
                'vehicles.*'=>['array:vehicle_id,driver_id'],'vehicles.*.vehicle_id'=>['required','uuid'],'vehicles.*.driver_id'=>['required','uuid'],
                'departure_id'=>['nullable','uuid'],'from_seq'=>['nullable','integer','min:1','max:20'],'to_seq'=>['nullable','integer','min:2','max:20'],
            ])->validate();
            if($r->mode==='charter') {
                $allocation=$this->charterAllocation($r,$d['vehicles']??[]);
                $total=$d['total_minor']??null;
            } else {
                if(empty($d['departure_id']) || empty($d['from_seq']) || empty($d['to_seq'])) BusInventory::fail('departure_id','Select departure and ordered stops.');
                $allocation=$this->seatAllocation($r,$d);
                $dep=DB::table('rt_bus_departures')->where('id',$allocation['departure_id'])->firstOrFail();
                $fare=$this->inventory->fare($dep,$allocation['from_seq'],$allocation['to_seq'],$r->currency);
                $total=$d['total_minor']??($fare===null?null:$fare*(int)$r->passengers);
            }
            if(!$total || $total>3000000000) BusInventory::fail('total_minor','Enter a valid final quotation total.');
            $expires=$this->expiry($r->mode,$allocation['pickup_at'],(int)$d['valid_hours'],$s);
            DB::table('rt_bus_quotes')->where('request_id',$id)->where('status','sent')->update(['status'=>'superseded','updated_at'=>now()]);
            $quoteId=BusInventory::uuid();
            DB::table('rt_bus_quotes')->insert(['id'=>$quoteId,'request_id'=>$id,'created_by'=>$actor,'currency'=>$r->currency,'total_minor'=>$total,'allocation'=>BusInventory::json($allocation),'cancellation_policy'=>BusInventory::json(['free_cancel_minutes'=>(int)$s->free_cancel_minutes,'late_refund_percent'=>(int)$s->late_refund_percent]),'terms'=>$d['terms']??null,'expires_at'=>$expires,'status'=>'sent','created_at'=>now(),'updated_at'=>now()]);
            DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'quotation_sent','updated_at'=>now()]);
            $this->event($id,$actor,'quotation_sent',['quote_id'=>$quoteId]);
            return DB::table('rt_bus_quotes')->where('id',$quoteId)->firstOrFail();
        },3);
    }
    public function accept(string $company,int $user,string $quoteId,int $amount,string $currency): object
    {
        return DB::transaction(function() use($company,$user,$quoteId,$amount,$currency) {
            $s=$this->inventory->lock();
            $q=DB::table('rt_bus_quotes')->where('id',$quoteId)->firstOrFail();
            $r=$this->scope($company,$user)->where('id',$q->request_id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$q->total_minor===$amount && $q->currency===$currency,409,'QUOTE_PRICE_CHANGED');
            if($r->accepted_quote_id===$q->id && in_array($this->status($r),['awaiting_payment','confirmed'],true)) return $r;
            abort_unless($r->status==='quotation_sent' && $q->status==='sent' && CarbonImmutable::parse($q->expires_at)->gt(now()),409,'QUOTE_NOT_SELECTABLE');
            $a=BusInventory::decode($q->allocation); $this->inventory->lead($r->mode,$a['pickup_at'],$s);
            $expires=CarbonImmutable::now('UTC')->addMinutes((int)$s->hold_minutes);
            if($expires->gt(CarbonImmutable::parse($q->expires_at))) $expires=CarbonImmutable::parse($q->expires_at);
            abort_unless($expires->gt(now()),409,'QUOTE_EXPIRED');
            // FX is frozen at acceptance. Do not accept a client's wallet amount.
            try { $rate=(string)app(\App\Services\Pricing\FxConversionService::class)->convertUsd('1',$currency)['effective_rate']; } catch (\App\Services\Pricing\FxRateUnavailableException $e) { abort(409,'FX_RATE_UNAVAILABLE'); }
            $usd=bcdiv(bcadd(bcdiv((string)$amount,$rate,12),'0.5',12),'1',0);
            abort_unless(bccomp($usd,'1',0)>=0 && bccomp($usd,'900000000000000',0)<=0,409,'WALLET_AMOUNT_OUT_OF_RANGE');
            $usdMinor=(int)$usd;
            if($r->mode==='charter') {
                $a=$this->charterAllocation($r,$a['vehicles']);
                foreach($a['vehicles'] as $v) {
                    $block=$this->inventory->block($v['vehicle_id'],$v['driver_id'],['pickup_at'=>$a['pickup_at'],'end_at'=>$a['end_at']],'bus_charter_hold',$expires->toIso8601String());
                    DB::table('rt_bus_charter_blocks')->insert(['block_id'=>$block,'request_id'=>$r->id,'quote_id'=>$q->id]);
                }
            } else {
                $a=$this->seatAllocation($r,$a,$r->id);
                $existing=DB::table('rt_bus_seat_reservations')->where('request_id',$r->id)->first();
                if($existing && $existing->status==='confirmed') abort(409,'SEAT_ALREADY_CONFIRMED');
                $values=['departure_id'=>$a['departure_id'],'from_seq'=>$a['from_seq'],'to_seq'=>$a['to_seq'],'quantity'=>$r->passengers,'status'=>'held','expires_at'=>$expires->toIso8601String(),'updated_at'=>now()];
                if($existing) DB::table('rt_bus_seat_reservations')->where('id',$existing->id)->update($values);
                else DB::table('rt_bus_seat_reservations')->insert($values+['id'=>BusInventory::uuid(),'request_id'=>$r->id,'created_at'=>now()]);
            }
            DB::table('rt_bus_quotes')->where('id',$q->id)->update(['status'=>'accepted','updated_at'=>now()]);
            DB::table('rt_bus_requests')->where('id',$r->id)->update([
                'status'=>'awaiting_payment','accepted_quote_id'=>$q->id,'hold_expires_at'=>$expires->toIso8601String(),'wallet_minor'=>$usdMinor,'wallet_fx_rate'=>$rate,
                'cancellation_policy'=>$q->cancellation_policy,
                'updated_at'=>now(),
            ]);
            $this->event($r->id,$user,'quote_accepted',['quote_id'=>$q->id]);
            return DB::table('rt_bus_requests')->where('id',$r->id)->firstOrFail();
        },3);
    }
    public function release(object $r): void
    {
        $ids=DB::table('rt_bus_charter_blocks')->where('request_id',$r->id)->pluck('block_id');
        DB::table('rt_transport_commercial_blocks')->whereIn('id',$ids)->whereNull('released_at')->update(['released_at'=>now(),'updated_at'=>now()]);
        DB::table('rt_bus_seat_reservations')->where('request_id',$r->id)->where('status','held')->update(['status'=>'released','updated_at'=>now()]);
    }
    public function reject(string $company,int $user,string $quote): void
    {
        DB::transaction(function() use($company,$user,$quote) {
            $this->inventory->lock(); $q=DB::table('rt_bus_quotes')->where('id',$quote)->firstOrFail();
            $r=$this->scope($company,$user)->where('id',$q->request_id)->lockForUpdate()->firstOrFail();
            if($q->status==='rejected') return;
            abort_unless($r->status==='quotation_sent' && $q->status==='sent' && CarbonImmutable::parse($q->expires_at)->gt(now()),409,'QUOTE_NOT_SELECTABLE');
            DB::table('rt_bus_quotes')->where('id',$q->id)->update(['status'=>'rejected','updated_at'=>now()]);
            DB::table('rt_bus_requests')->where('id',$r->id)->update(['status'=>'pending_review','updated_at'=>now()]);
            $this->event($r->id,$user,'quote_rejected');
        },3);
    }
    public function publicQuote(object $q): array
    {
        $a=BusInventory::decode($q->allocation);
        if(isset($a['vehicles'])) $a['vehicles']=array_map(fn($v)=>$v['vehicle'],$a['vehicles']);
        return ['id'=>$q->id,'status'=>$q->status==='sent' && CarbonImmutable::parse($q->expires_at)->lte(now())?'expired':$q->status,
            'currency'=>$q->currency,'total_minor'=>(int)$q->total_minor,'allocation'=>$a,'cancellation_policy'=>BusInventory::decode($q->cancellation_policy),'terms'=>$q->terms,'expires_at'=>$q->expires_at];
    }
    public function publicRequest(object $r,bool $details=true): array
    {
        $result=['id'=>$r->id,'request_no'=>$r->request_no,'mode'=>$r->mode,'status'=>$this->status($r),'currency'=>$r->currency,
            'journey'=>BusInventory::decode($r->journey),'passengers'=>(int)$r->passengers,'luggage'=>(int)$r->luggage,'bus_count'=>(int)$r->bus_count,
            'accepted_quote_id'=>$r->accepted_quote_id,'wallet_currency'=>'USD','wallet_amount_minor'=>$r->wallet_minor===null?null:(int)$r->wallet_minor,
            'hold_expires_at'=>$r->hold_expires_at,'booking_id'=>$r->booking_id,'refund_minor'=>$r->refund_minor===null?null:(int)$r->refund_minor,'created_at'=>$r->created_at];
        if($details) {
            $result['contact']=['name'=>$r->contact_name,'phone'=>$r->contact_phone,'email'=>$r->contact_email,'notes'=>$r->notes];
            $result['quotations']=DB::table('rt_bus_quotes')->where('request_id',$r->id)->orderByDesc('created_at')->get()->map(fn($q)=>$this->publicQuote($q));
            $result['passenger_details']=DB::table('rt_bus_passengers')->where('request_id',$r->id)->get(['full_name','phone']);
            $result['cancellation_policy']=BusInventory::decode($r->cancellation_policy);
            $result['bank_transfers']=DB::table('rt_bus_bank_topups as b')->join('rt_wallet_topup_requests as t','t.id','=','b.topup_id')->where('b.request_id',$r->id)->get(['t.id','t.status','t.currency','t.amount_cents','t.wallet_credit_cents','t.expires_at','t.reference']);
            if($r->booking_id) $result['booking_no']=DB::table('rt_bookings')->where('id',$r->booking_id)->value('booking_no');
        }
        return $result;
    }
}
