<?php
namespace App\Modules\Transportation\Commercial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CommercialWorkflow
{
    public function __construct(
        private readonly JourneyInput $input,
        private readonly CommercialPolicy $policy,
        private readonly RouteEstimator $routes,
        private readonly FleetAvailability $fleet,
    ) {}

    public static function json(mixed $value): string { return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); }
    public static function decode(?string $value): ?array { return $value===null?null:json_decode($value,true,512,JSON_THROW_ON_ERROR); }
    public static function uuid(): string { return (string)Str::uuid(); }

    public function prepare(array $raw): array
    {
        $j=$this->input->normalize($raw);
        $s=$this->policy->settings();
        $this->policy->checkLead($j['service_type'],$j['pickup_at'],$s);
        $route=$j['service_type']==='chauffeur'?$this->routes->estimate($j['legs']):null;
        return [$j,$route,$s];
    }

    public function search(array $raw,int $page=1): array
    {
        [$j,$route,$settings]=$this->prepare($raw);
        $windows=$this->fleet->windows($j,$route);
        // Cap the candidate scan to keep DB workload bounded. Page only eligible vehicles.
        $matches=[]; $truncated=false;
        $vehicles=$this->fleet->candidates($j)->orderBy('v.id')->limit(251)->get();
        if ($vehicles->count()>250) $truncated=true;
        foreach ($vehicles->take(250) as $v) {
            if (!$this->fleet->drivers($v,$windows,(int)$settings->buffer_minutes)) continue;
            $estimate=$j['service_type']==='chauffeur'?$this->policy->estimate($v,$j['currency'],$route['distance_meters']??null):['amount_minor'=>null,'reason'=>'rental_manual'];
            $matches[]=FleetAvailability::snapshot($v)+[
                'availability'=>'subject_to_confirmation',
                'price'=>$estimate+['currency'=>$j['currency'],'price_type'=>'estimated'],
            ];
        }
        return ['vehicles'=>array_slice($matches,($page-1)*20,20),'total_matches'=>count($matches),
            'page'=>$page,'per_page'=>20,'scan_limited'=>$truncated,'route_estimate'=>$route,
            'pickup_at'=>$j['pickup_at'],'dropoff_at'=>$j['dropoff_at'],'price_is_final'=>false,
            'custom_request_allowed'=>true,'availability_requires_confirmation'=>true];
    }

    public function scope(string $company,int $user)
    {
        return DB::table('rt_transport_requests')->where('company_id',$company)->where('created_by',$user);
    }

    public function event(string $id,int $actor,string $event,array $details=[]): void
    {
        DB::table('rt_transport_request_events')->insert(['request_id'=>$id,'actor_id'=>$actor,'event'=>$event,
            'details'=>self::json($details),'created_at'=>now()]);
    }

    public function submit(string $company,int $user,array $raw,array $contact): object
    {
        $hash=hash('sha256',self::json([$raw,$contact]));
        $existing=$this->scope($company,$user)->where('request_key',$contact['request_key'])->first();
        if ($existing) {
            abort_unless(hash_equals($existing->request_hash,$hash),409,'REQUEST_KEY_REUSED');
            return $existing;
        }
        [$j,$route,$settings]=$this->prepare($raw);
        $windows=$this->fleet->windows($j,$route);
        $vehicles=[];
        foreach ($contact['vehicle_ids']??[] as $id) {
            $v=$this->fleet->candidates($j)->where('v.id',$id)->first();
            abort_unless($v && $this->fleet->drivers($v,$windows,(int)$settings->buffer_minutes),409,'VEHICLE_NO_LONGER_MATCHES');
            $vehicles[]=$v;
        }
        return DB::transaction(function() use($company,$user,$contact,$j,$route,$hash,$vehicles) {
            $locked=$this->policy->settings(true);
            $existing=$this->scope($company,$user)->where('request_key',$contact['request_key'])->first();
            if ($existing) { abort_unless(hash_equals($existing->request_hash,$hash),409,'REQUEST_KEY_REUSED'); return $existing; }
            $this->policy->checkLead($j['service_type'],$j['pickup_at'],$locked);
            if ($j['rental_package_id']) {
                $p=DB::table('rt_transport_rental_packages')->where('id',$j['rental_package_id'])->where('is_active',true)->first();
                abort_unless($p,409,'RENTAL_PACKAGE_CHANGED');
                $duration=$j['journey']['duration_minutes'];
                abort_unless($p->duration_type===$j['journey']['package']['duration_type']
                    && ($p->duration_type==='fixed'?(int)$p->duration_minutes===$duration:($duration>=(int)$p->min_duration_minutes && $duration<=(int)$p->max_duration_minutes)),409,'RENTAL_PACKAGE_CHANGED');
            }
            $id=self::uuid(); $prefix=$j['service_type']==='chauffeur'?'CH':'BYC';
            DB::table('rt_transport_requests')->insert([
                'id'=>$id,'request_no'=>$prefix.'-'.strtoupper(Str::random(14)),'company_id'=>$company,'created_by'=>$user,
                'service_type'=>$j['service_type'],'trip_type'=>$j['trip_type'],'rental_package_id'=>$j['rental_package_id'],
                'country_code'=>$j['country_code'],'city'=>$j['city'],'pickup_at'=>$j['pickup_at'],'dropoff_at'=>$j['dropoff_at'],
                'passengers'=>$j['passengers'],'luggage'=>$j['luggage'],'category_code'=>$j['category_code'],'currency'=>$j['currency'],
                'journey'=>self::json($j['journey']),'route_estimate'=>$route?self::json($route):null,
                'contact_name'=>$contact['contact_name'],'contact_phone'=>$contact['contact_phone'],'contact_email'=>$contact['contact_email'],'notes'=>$contact['notes']??null,
                'status'=>'pending_review','request_key'=>$contact['request_key'],'request_hash'=>$hash,'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach ($vehicles?:[null] as $v) {
                $estimate=$v && $j['service_type']==='chauffeur'?$this->policy->estimate($v,$j['currency'],$route['distance_meters']??null):['amount_minor'=>null,'reason'=>$v?'rental_manual':'custom_request'];
                DB::table('rt_transport_request_items')->insert(['id'=>self::uuid(),'request_id'=>$id,'vehicle_id'=>$v?->id,
                    'vehicle_snapshot'=>$v?self::json(FleetAvailability::snapshot($v)):null,'estimate_minor'=>$estimate['amount_minor'],
                    'estimate_reason'=>$estimate['reason'],'created_at'=>now(),'updated_at'=>now()]);
            }
            $this->event($id,$user,'submitted',['options'=>count($vehicles)]);
            return $this->scope($company,$user)->where('id',$id)->firstOrFail();
        },3);
    }

    public function journey(object $request): array
    {
        $data=(array)$request;
        $data['journey']=self::decode($request->journey);
        return $data;
    }

    public function publicQuote(object $q): array
    {
        $status=$q->status==='sent' && CarbonImmutable::parse($q->expires_at)->lte(now())?'expired':$q->status;
        return ['id'=>$q->id,'request_item_id'=>$q->request_item_id,'vehicle'=>self::decode($q->vehicle_snapshot),
            'currency'=>$q->currency,'total_minor'=>(int)$q->total_minor,'terms'=>$q->terms,'status'=>$status,'expires_at'=>$q->expires_at];
    }

    public function publicRequest(object $r,bool $details=true): array
    {
        $status=$r->status;
        if ($status==='awaiting_payment' && $r->hold_expires_at && CarbonImmutable::parse($r->hold_expires_at)->lte(now()) && !$r->booking_id) $status='hold_expired';
        $result=['id'=>$r->id,'request_no'=>$r->request_no,'service_type'=>$r->service_type,'trip_type'=>$r->trip_type,
            'status'=>$status,'currency'=>$r->currency,'pickup_at'=>$r->pickup_at,'dropoff_at'=>$r->dropoff_at,
            'journey'=>self::decode($r->journey),'route_estimate'=>self::decode($r->route_estimate),
            'accepted_quote_id'=>$r->accepted_quote_id,'hold_expires_at'=>$r->hold_expires_at,'booking_id'=>$r->booking_id,'created_at'=>$r->created_at];
        if ($details) {
            $result['items']=DB::table('rt_transport_request_items')->where('request_id',$r->id)->orderBy('created_at')->get()->map(fn($i)=>[
                'id'=>$i->id,'vehicle'=>self::decode($i->vehicle_snapshot),'estimate_minor'=>$i->estimate_minor===null?null:(int)$i->estimate_minor,
                'estimate_reason'=>$i->estimate_reason,'status'=>$i->status,
                'quotations'=>DB::table('rt_transport_quotations')->where('request_item_id',$i->id)->orderByDesc('created_at')->get()->map(fn($q)=>$this->publicQuote($q)),
            ]);
        }
        return $result;
    }

    public function sendQuote(string $requestId,string $itemId,int $actor,array $d): void
    {
        DB::transaction(function() use($requestId,$itemId,$actor,$d) {
            $s=$this->policy->settings(true);
            $r=DB::table('rt_transport_requests')->where('id',$requestId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($r->status,['pending_review','under_review','quotation_sent','rejected'],true),409,'REQUEST_CLOSED');
            $this->policy->checkLead($r->service_type,$r->pickup_at,$s);
            $item=DB::table('rt_transport_request_items')->where('request_id',$r->id)->where('id',$itemId)->firstOrFail();
            $j=$this->journey($r);
            $ends=$d['ends_at']??null;
            if ($r->service_type==='chauffeur' && count($ends??[])!==count($j['journey']['trips'])) throw ValidationException::withMessages(['ends_at'=>['Enter the expected end of every trip in UTC.']]);
            $windows=$this->fleet->windows($j,self::decode($r->route_estimate),$ends);
            $v=$this->fleet->candidates($j)->where('v.id',$d['vehicle_id'])->firstOrFail();
            DB::table('rt_vehicles')->where('id',$v->id)->lockForUpdate()->firstOrFail();
            DB::table('rt_drivers')->where('id',$d['driver_id'])->lockForUpdate()->firstOrFail();
            abort_unless(collect($this->fleet->drivers($v,$windows,(int)$s->buffer_minutes))->contains('id',$d['driver_id']),409,'VEHICLE_OR_DRIVER_UNAVAILABLE');
            $last=CarbonImmutable::parse(collect($windows)->max('end'))->toDateString();
            abort_unless(DB::table('rt_vehicles')->where('id',$v->id)->whereDate('registration_expires_at','>=',$last)->whereDate('insurance_expires_at','>=',$last)->exists(),409,'VEHICLE_DOCUMENTS_EXPIRE');
            $total=(int)$d['supplier_cost_minor']+(int)$d['royal_commission_minor']+(int)($d['extra_minor']??0);
            abort_unless($total>0,422,'Quote total must be positive.');
            $id=self::uuid();
            // Preserve all sent quotes; supersede only the currently selectable version for this item.
            DB::table('rt_transport_quotations')->where('request_item_id',$item->id)->where('status','sent')->update(['status'=>'superseded','updated_at'=>now()]);
            $expires=CarbonImmutable::now('UTC')->addHours((int)$d['valid_hours']);
            $latest=CarbonImmutable::parse($r->pickup_at)->utc()->subMinutes((int)($r->service_type==='chauffeur'?$s->chauffeur_lead_minutes:$s->rental_lead_minutes));
            if ($expires->gt($latest)) $expires=$latest;
            abort_unless($expires->gt(now()),409,'BOOKING_TOO_SOON');
            DB::table('rt_transport_quotations')->insert(['id'=>$id,'request_id'=>$r->id,'request_item_id'=>$item->id,
                'vehicle_id'=>$v->id,'driver_id'=>$d['driver_id'],'created_by'=>$actor,'currency'=>$r->currency,
                'supplier_cost_minor'=>$d['supplier_cost_minor'],'royal_commission_minor'=>$d['royal_commission_minor'],'extra_minor'=>$d['extra_minor']??0,'total_minor'=>$total,
                'vehicle_snapshot'=>self::json(FleetAvailability::snapshot($v)),'windows'=>self::json($windows),'terms'=>$d['terms']??null,
                'status'=>'sent','expires_at'=>$expires,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('rt_transport_request_items')->where('id',$item->id)->update(['status'=>'quoted','updated_at'=>now()]);
            DB::table('rt_transport_requests')->where('id',$r->id)->update(['status'=>'quotation_sent','updated_at'=>now()]);
            $this->event($r->id,$actor,'quotation_sent',['quote_id'=>$id,'item_id'=>$item->id]);
        },3);
    }

    public function unavailable(string $requestId,string $itemId,int $actor): void
    {
        DB::transaction(function() use($requestId,$itemId,$actor) {
            $r=DB::table('rt_transport_requests')->where('id',$requestId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($r->status,['pending_review','under_review','quotation_sent','rejected'],true),409);
            $item=DB::table('rt_transport_request_items')->where('request_id',$requestId)->where('id',$itemId)->firstOrFail();
            DB::table('rt_transport_request_items')->where('id',$item->id)->update(['status'=>'unavailable','updated_at'=>now()]);
            DB::table('rt_transport_quotations')->where('request_item_id',$item->id)->where('status','sent')->update(['status'=>'withdrawn','updated_at'=>now()]);
            if (!DB::table('rt_transport_request_items')->where('request_id',$requestId)->where('status','<>','unavailable')->exists())
                DB::table('rt_transport_requests')->where('id',$requestId)->update(['status'=>'rejected','updated_at'=>now()]);
            $this->event($requestId,$actor,'option_unavailable',['item_id'=>$itemId]);
        },3);
    }

    public function accept(string $company,int $user,string $quoteId,int $amount,string $currency): object
    {
        return DB::transaction(function() use($company,$user,$quoteId,$amount,$currency) {
            $s=$this->policy->settings(true);
            $q=DB::table('rt_transport_quotations')->where('id',$quoteId)->firstOrFail();
            $r=$this->scope($company,$user)->where('id',$q->request_id)->lockForUpdate()->firstOrFail();
            $q=DB::table('rt_transport_quotations')->where('id',$quoteId)->where('request_id',$r->id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$q->total_minor===$amount && $q->currency===$currency,409,'QUOTE_PRICE_MISMATCH');
            if ($r->accepted_quote_id===$q->id && $r->status==='awaiting_payment' && CarbonImmutable::parse($r->hold_expires_at)->gt(now())) return $r;
            abort_unless($r->status==='quotation_sent' && !$r->accepted_quote_id && $q->status==='sent' && CarbonImmutable::parse($q->expires_at)->gt(now()),409,'QUOTE_UNAVAILABLE_OR_EXPIRED');
            $this->policy->checkLead($r->service_type,$r->pickup_at,$s);
            $j=$this->journey($r); $windows=self::decode($q->windows);
            DB::table('rt_vehicles')->where('id',$q->vehicle_id)->lockForUpdate()->firstOrFail();
            DB::table('rt_drivers')->where('id',$q->driver_id)->lockForUpdate()->firstOrFail();
            $v=$this->fleet->candidates($j)->where('v.id',$q->vehicle_id)->first();
            abort_unless($v && collect($this->fleet->drivers($v,$windows,(int)$s->buffer_minutes))->contains('id',$q->driver_id),409,'VEHICLE_OR_DRIVER_UNAVAILABLE');
            $last=CarbonImmutable::parse(collect($windows)->max('end'))->toDateString();
            abort_unless(DB::table('rt_vehicles')->where('id',$q->vehicle_id)->whereDate('registration_expires_at','>=',$last)->whereDate('insurance_expires_at','>=',$last)->exists(),409,'VEHICLE_DOCUMENTS_EXPIRE');
            $expires=CarbonImmutable::now('UTC')->addMinutes((int)$s->hold_minutes);
            if ($expires->gt(CarbonImmutable::parse($q->expires_at))) $expires=CarbonImmutable::parse($q->expires_at);
            // Pending payment is NOT a confirmed core booking. The finance integration must verify settlement before linking one.
            foreach ($windows as $w) DB::table('rt_transport_commercial_blocks')->insert(['id'=>self::uuid(),'vehicle_id'=>$q->vehicle_id,'driver_id'=>$q->driver_id,
                'request_id'=>$r->id,'kind'=>'hold','starts_at'=>$w['start'],'ends_at'=>$w['end'],'expires_at'=>$expires,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('rt_transport_quotations')->where('request_id',$r->id)->where('status','sent')->where('id','<>',$q->id)->update(['status'=>'not_selected','updated_at'=>now()]);
            DB::table('rt_transport_quotations')->where('id',$q->id)->update(['status'=>'accepted','updated_at'=>now()]);
            DB::table('rt_transport_requests')->where('id',$r->id)->update(['status'=>'awaiting_payment','accepted_quote_id'=>$q->id,'hold_expires_at'=>$expires,'updated_at'=>now()]);
            $this->event($r->id,$user,'quotation_accepted',['quote_id'=>$q->id]);
            return $this->scope($company,$user)->where('id',$r->id)->firstOrFail();
        },3);
    }

    public function reject(string $company,int $user,string $quoteId): void
    {
        DB::transaction(function() use($company,$user,$quoteId) {
            $q=DB::table('rt_transport_quotations')->where('id',$quoteId)->firstOrFail();
            $r=$this->scope($company,$user)->where('id',$q->request_id)->lockForUpdate()->firstOrFail();
            abort_unless($r->status==='quotation_sent' && !$r->accepted_quote_id,409);
            DB::table('rt_transport_quotations')->where('id',$quoteId)->where('status','sent')->update(['status'=>'rejected','updated_at'=>now()]);
            $this->event($r->id,$user,'quotation_rejected',['quote_id'=>$quoteId]);
        },3);
    }

    /**
     * Internal hand-off only. Call from a future transport-specific payment and
     * fulfillment transaction AFTER verifying settlement and creating the
     * confirmed core transport booking plus all of its assignments.
     * Never wire this method to a browser-controlled "paid" flag.
     */
    public function linkConfirmedCoreBooking(string $requestId,string $bookingId,int $actor): void
    {
        DB::transaction(function() use($requestId,$bookingId,$actor) {
            $this->policy->settings(true);
            $r=DB::table('rt_transport_requests')->where('id',$requestId)->lockForUpdate()->firstOrFail();
            if ($r->booking_id===$bookingId && $r->status==='confirmed') return;
            abort_unless($r->status==='awaiting_payment' && !$r->booking_id && $r->accepted_quote_id
                && CarbonImmutable::parse($r->hold_expires_at)->gt(now()),409,'TRANSPORT_HOLD_EXPIRED');
            $q=DB::table('rt_transport_quotations')->where('id',$r->accepted_quote_id)->where('request_id',$r->id)->where('status','accepted')->firstOrFail();
            DB::table('rt_vehicles')->where('id',$q->vehicle_id)->lockForUpdate()->firstOrFail();
            DB::table('rt_drivers')->where('id',$q->driver_id)->lockForUpdate()->firstOrFail();
            $b=DB::table('rt_bookings as b')->join('rt_orders as o','o.id','=','b.order_id')
                ->join('rt_transport_booking_details as t','t.booking_id','=','b.id')
                ->where('b.id',$bookingId)->where('b.status','confirmed')->where('b.service_type','transport')
                ->where('b.channel','b2b')->where('b.company_id',$r->company_id)->where('o.company_id',$r->company_id)
                ->where('o.created_by',$r->created_by)->where('b.currency',$q->currency)
                ->where('t.service_mode',$r->service_type)->select('b.approved_total','t.provider_id')->first();
            $provider=DB::table('rt_vehicles')->where('id',$q->vehicle_id)->value('provider_id');
            abort_unless($b && $b->provider_id===$provider && $b->approved_total!==null
                && bccomp((string)$b->approved_total,bcdiv((string)$q->total_minor,'100',2),6)===0,409,'CORE_TRANSPORT_BOOKING_MISMATCH');
            foreach (self::decode($q->windows) as $w) {
                abort_unless(DB::table('rt_transport_assignments')->where('booking_id',$bookingId)->where('vehicle_id',$q->vehicle_id)
                    ->where('driver_id',$q->driver_id)->where('starts_at','<=',$w['start'])->where('ends_at','>=',$w['end'])
                    ->whereNotIn('status',['proposed','cancelled','canceled','rejected','released','completed'])->exists(),409,'CORE_ASSIGNMENT_MISSING');
            }
            DB::table('rt_transport_requests')->where('id',$r->id)->update(['booking_id'=>$bookingId,'status'=>'confirmed','updated_at'=>now()]);
            DB::table('rt_transport_commercial_blocks')->where('request_id',$r->id)->where('kind','hold')->whereNull('released_at')->update(['released_at'=>now(),'updated_at'=>now()]);
            $this->event($r->id,$actor,'core_booking_linked',['booking_id'=>$bookingId]);
        },3);
    }
}
