<?php
namespace App\Modules\Transportation\Bus;

use App\Services\Finance\{B2BFinanceService,B2BWalletReservationService,BankTopupService};
use App\Services\Pricing\FxConversionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BusCheckout
{
    public function __construct(private BusInventory $inventory,private BusWorkflow $workflow,private B2BWalletReservationService $wallet) {}
    private function enabled(): void
    {
        abort_unless(config('transportation_bus.wallet_checkout_enabled') && !app()->environment('production'),503,'BUS_WALLET_CHECKOUT_DISABLED');
    }
    private function bankEnabled(): bool
    {
        return config('transportation_bus.wallet_checkout_enabled') && config('bank_topup.enabled') && !app()->environment('production') && config('services.ratehawk.environment')==='sandbox';
    }
    public function options(object $r): array
    {
        $snapshot=app(B2BFinanceService::class)->snapshot($r->company_id);
        return ['status'=>$this->workflow->status($r),'wallet_currency'=>'USD','wallet_amount_minor'=>$r->wallet_minor===null?null:(int)$r->wallet_minor,
            'wallet_available_minor'=>$snapshot['wallet_available_cents'],'hold_expires_at'=>$r->hold_expires_at,
            'methods'=>['wallet'=>['available'=>(bool)config('transportation_bus.wallet_checkout_enabled') && !app()->environment('production')],'bank_transfer'=>['available'=>$this->bankEnabled(),'mode'=>'wallet_topup_then_pay'],'card'=>['available'=>false,'reason'=>'CARD_GATEWAY_NOT_CONFIGURED']]];
    }
    private function quote(object $r): object
    {
        abort_unless($this->workflow->status($r)==='awaiting_payment' && $r->accepted_quote_id && $r->wallet_minor>0,409,'HOLD_EXPIRED_OR_NOT_ACCEPTED');
        return DB::table('rt_bus_quotes')->where('id',$r->accepted_quote_id)->where('request_id',$r->id)->where('status','accepted')->firstOrFail();
    }
    private function verifyHeld(object $r,object $q): array
    {
        $a=BusInventory::decode($q->allocation);
        $this->inventory->lead($r->mode,$a['pickup_at']);
        if($r->mode==='charter') {
            $ids=DB::table('rt_bus_charter_blocks as x')->join('rt_transport_commercial_blocks as b','b.id','=','x.block_id')->where('x.request_id',$r->id)->where('x.quote_id',$q->id)->whereNull('b.released_at')->where('b.expires_at','>',now())->pluck('b.id')->all();
            abort_unless(count($ids)===(int)$r->bus_count,409,'CHARTER_HOLD_MISSING');
            return $this->workflow->charterAllocation($r,$a['vehicles'],$ids);
        }
        $hold=DB::table('rt_bus_seat_reservations')->where('request_id',$r->id)->where('status','held')->where('expires_at','>',now())->first();
        abort_unless($hold && $hold->departure_id===$a['departure_id'] && (int)$hold->from_seq===(int)$a['from_seq'] && (int)$hold->to_seq===(int)$a['to_seq'] && (int)$hold->quantity===(int)$r->passengers,409,'SEAT_HOLD_MISSING');
        return $this->workflow->seatAllocation($r,$a,$r->id);
    }
    public function pay(string $company,int $user,string $id,string $method,int $acceptedWalletMinor): object
    {
        if($method==='card') abort(503,'CARD_GATEWAY_NOT_CONFIGURED');
        // Bank receipt approval credits the same existing USD wallet. Explicitly pay from it.
        if($method!=='wallet') abort(422,'Use bank transfer instructions, then wallet checkout.');
        $this->enabled();
        return DB::transaction(function() use($company,$user,$id,$acceptedWalletMinor) {
            $this->inventory->lock();
            $r=$this->workflow->scope($company,$user)->where('id',$id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$r->wallet_minor===$acceptedWalletMinor && $acceptedWalletMinor>0,409,'WALLET_AMOUNT_CHANGED');
            if($r->status==='confirmed' && $r->booking_id) return $r;
            $q=$this->quote($r); $a=$this->verifyHeld($r,$q);
            $order=BusInventory::uuid(); $booking=BusInventory::uuid();
            $usd=bcdiv((string)$r->wallet_minor,'100',2);
            DB::table('rt_orders')->insert(['id'=>$order,'order_no'=>'ORD-'.strtoupper(Str::random(16)),'channel'=>'b2b','company_id'=>$company,'customer_user_id'=>$user,'created_by'=>$user,'status'=>'confirmed','currency'=>'USD','created_at'=>now(),'updated_at'=>now()]);
            DB::table('rt_bookings')->insert(['id'=>$booking,'order_id'=>$order,'booking_no'=>($r->mode==='seat'?'BST-':'BUS-').strtoupper(Str::random(16)),'service_type'=>'transport','channel'=>'b2b','company_id'=>$company,'customer_user_id'=>$user,'status'=>'confirmed','currency'=>'USD','approved_total'=>$usd,'confirmed_at'=>now(),'source'=>'bus','selling_price_wallet'=>true,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('rt_booking_price_snapshots')->insert(['id'=>BusInventory::uuid(),'booking_id'=>$booking,'version'=>1,'currency'=>'USD','customer_total'=>$usd,'approved_by'=>$q->created_by,'approved_at'=>now(),'created_at'=>now()]);
            $j=BusInventory::decode($r->journey);
            $provider=null;
            if($r->mode==='charter') {
                $providers=DB::table('rt_vehicles')->whereIn('id',array_column($a['vehicles'],'vehicle_id'))->distinct()->pluck('provider_id');
                if($providers->count()===1) $provider=$providers->first();
                $pickup=$j['pickup_location']['address']; $dropoff=$j['dropoff_location']['address'];
            } else {
                $provider=DB::table('rt_vehicles')->where('id',$a['vehicle']['id'])->value('provider_id');
                $pickup=$a['from']['address']; $dropoff=$a['to']['address'];
            }
            DB::table('rt_transport_booking_details')->insert(['booking_id'=>$booking,'provider_id'=>$provider,'pickup_at'=>$a['pickup_at'],'pickup_address'=>$pickup,'dropoff_address'=>$dropoff,'service_mode'=>$r->mode==='seat'?'bus_seat':'bus_charter','passengers'=>$r->passengers]);
            if($r->mode==='charter') foreach($a['vehicles'] as $v) DB::table('rt_transport_assignments')->insert(['id'=>BusInventory::uuid(),'booking_id'=>$booking,'vehicle_id'=>$v['vehicle_id'],'driver_id'=>$v['driver_id'],'starts_at'=>$a['pickup_at'],'ends_at'=>$a['end_at'],'status'=>'confirmed']);
            // A scheduled departure already owns a fleet block. Individual tickets must not
            // create competing transport assignments for the same bus.
            if($r->mode==='seat') DB::table('rt_bus_seat_reservations')->where('request_id',$r->id)->update(['status'=>'confirmed','expires_at'=>null,'updated_at'=>now()]);
            else $this->workflow->release($r);
            // Reuse existing company wallet, balance account, reservation, capture ledger, and notification.
            // Any insufficient-balance/error rolls back the core booking, resource conversion and debit.
            $this->wallet->payConfirmedBus($booking,(int)$r->wallet_minor,$user);
            DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'confirmed','booking_id'=>$booking,'hold_expires_at'=>null,'updated_at'=>now()]);
            $this->workflow->event($id,$user,'wallet_paid',['booking_id'=>$booking,'wallet_minor'=>(int)$r->wallet_minor]);
            return DB::table('rt_bus_requests')->where('id',$id)->firstOrFail();
        },3);
    }
    public function bank(string $company,int $user,string $id,int $account,string $currency,string $key): object
    {
        $this->enabled(); BankTopupService::enabled();
        return DB::transaction(function() use($company,$user,$id,$account,$currency,$key) {
            $s=$this->inventory->lock(); $r=$this->workflow->scope($company,$user)->where('id',$id)->lockForUpdate()->firstOrFail();
            $link=DB::table('rt_bus_bank_topups as l')->join('rt_wallet_topup_requests as t','t.id','=','l.topup_id')->where('l.request_id',$id)->where('t.request_key',$key)->select('t.*')->first();
            if($link) {
                abort_unless((int)$link->bank_account_id===$account && $link->currency===$currency,409,'REQUEST_KEY_REUSED');
                return $link;
            }
            $q=$this->quote($r); $this->verifyHeld($r,$q);
            abort_if(DB::table('rt_bus_bank_topups as l')->join('rt_wallet_topup_requests as t','t.id','=','l.topup_id')->where('l.request_id',$id)->where(fn($q)=>$q->whereIn('t.status',['pending','approved'])->orWhere(fn($q)=>$q->where('t.status','instructions')->where('t.expires_at','>',now())))->exists(),409,'BANK_TRANSFER_ALREADY_EXISTS');
            // This is a regular top-up, not the hotel-linked transfer path. Round UP so
            // the current FX conversion does not underfund the locked USD wallet amount.
            try { $rate=(string)app(FxConversionService::class)->convertUsd('1',$currency)['effective_rate']; } catch (\App\Services\Pricing\FxRateUnavailableException $e) { abort(409,'FX_RATE_UNAVAILABLE'); }
            $raw=bcmul((string)$r->wallet_minor,$rate,12);
            $rounded=bcdiv($raw,'1',0);
            if(bccomp($raw,$rounded,12)>0) $rounded=bcadd($rounded,'1',0);
            abort_unless(bccomp($rounded,'1',0)>=0 && bccomp($rounded,'100000000',0)<=0,422,'BANK_TRANSFER_AMOUNT_OUT_OF_RANGE');
            $amount=(int)$rounded;
            abort_if(DB::table('rt_wallet_topup_requests')->where('company_id',$company)->where('user_id',$user)->where('request_key',$key)->exists(),409,'REQUEST_KEY_REUSED');
            $topup=app(BankTopupService::class)->instructions($company,$user,['bank_account_id'=>$account,'currency'=>$currency,'amount_cents'=>$amount,'request_key'=>$key]);
            abort_unless((int)$topup->wallet_credit_cents>=(int)$r->wallet_minor,409,'TOPUP_FX_CHANGED');
            DB::table('rt_bus_bank_topups')->insert(['topup_id'=>$topup->id,'request_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
            $expiry=CarbonImmutable::now('UTC')->addMinutes((int)$s->bank_hold_minutes);
            if($expiry->gt(CarbonImmutable::parse($q->expires_at))) $expiry=CarbonImmutable::parse($q->expires_at);
            if($expiry->lt(CarbonImmutable::parse($r->hold_expires_at))) $expiry=CarbonImmutable::parse($r->hold_expires_at);
            DB::table('rt_bus_requests')->where('id',$id)->update(['hold_expires_at'=>$expiry->toIso8601String(),'updated_at'=>now()]);
            DB::table('rt_bus_seat_reservations')->where('request_id',$id)->where('status','held')->update(['expires_at'=>$expiry->toIso8601String(),'updated_at'=>now()]);
            DB::table('rt_transport_commercial_blocks')->whereIn('id',DB::table('rt_bus_charter_blocks')->where('quote_id',$q->id)->select('block_id'))->whereNull('released_at')->update(['expires_at'=>$expiry->toIso8601String(),'updated_at'=>now()]);
            $this->workflow->event($id,$user,'bank_topup_created',['topup_id'=>$topup->id]);
            return $topup;
        },3);
    }
    public function cancel(string $company,int $user,string $id): object
    {
        return DB::transaction(function() use($company,$user,$id) {
            $this->inventory->lock(); $r=$this->workflow->scope($company,$user)->where('id',$id)->lockForUpdate()->firstOrFail();
            if(in_array($r->status,['cancelled','cancel_requested'],true)) return $r;
            if($r->status==='confirmed') {
                $a=BusInventory::decode(DB::table('rt_bus_quotes')->where('id',$r->accepted_quote_id)->value('allocation'));
                abort_unless(CarbonImmutable::parse($a['pickup_at'])->gt(now()),409,'TRIP_ALREADY_STARTED');
                DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'cancel_requested','updated_at'=>now()]);
                $this->workflow->event($id,$user,'cancellation_requested');
            } else {
                abort_unless(in_array($this->workflow->status($r),['pending_review','quotation_sent','awaiting_payment','hold_expired'],true),409,'REQUEST_CLOSED');
                $this->workflow->release($r);
                DB::table('rt_bus_quotes')->where('request_id',$id)->where('status','sent')->update(['status'=>'withdrawn','updated_at'=>now()]);
                DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'cancelled','hold_expires_at'=>null,'updated_at'=>now()]);
                $this->workflow->event($id,$user,'cancelled_before_payment');
            }
            return DB::table('rt_bus_requests')->where('id',$id)->firstOrFail();
        },3);
    }
    // Authorized finance/admin decision. Refund only previously captured wallet funds.
    public function reviewCancellation(string $id,int $actor,bool $approve): void
    {
        DB::transaction(function() use($id,$actor,$approve) {
            $this->inventory->lock(); $r=DB::table('rt_bus_requests')->where('id',$id)->lockForUpdate()->firstOrFail();
            if($r->status==='cancelled' && $approve) return;
            abort_unless($r->status==='cancel_requested' && $r->booking_id,409,'NO_CANCELLATION_REQUEST');
            if(!$approve) {
                DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'confirmed','updated_at'=>now()]);
                $this->workflow->event($id,$actor,'cancellation_denied'); return;
            }
            $q=DB::table('rt_bus_quotes')->where('id',$r->accepted_quote_id)->firstOrFail();
            $a=BusInventory::decode($q->allocation); $policy=BusInventory::decode($r->cancellation_policy);
            $requested=DB::table('rt_bus_events')->where('request_id',$id)->where('event','cancellation_requested')->latest('id')->value('created_at');
            abort_unless($requested && $policy && CarbonImmutable::parse($a['pickup_at'])->gt(now()),409,'CANCELLATION_REQUIRES_MANUAL_REVIEW');
            $delta=CarbonImmutable::parse($a['pickup_at'])->timestamp-CarbonImmutable::parse($requested)->timestamp;
            $percent=$delta >= (int)$policy['free_cancel_minutes']*60?100:(int)$policy['late_refund_percent'];
            abort_unless($percent>=0 && $percent<=100,409,'INVALID_CANCELLATION_POLICY');
            $refund=intdiv((int)$r->wallet_minor*$percent,100);
            DB::table('rt_companies')->where('id',$r->company_id)->lockForUpdate()->firstOrFail();
            $account=DB::table('rt_b2b_finance_accounts')->where('company_id',$r->company_id)->lockForUpdate()->firstOrFail();
            $b=DB::table('rt_bookings')->where('id',$r->booking_id)->where('source','bus')->where('status','confirmed')->lockForUpdate()->firstOrFail();
            $capture='booking:'.$b->id.':wallet:capture'; $ref='booking:'.$b->id.':wallet:refund';
            abort_unless(DB::table('rt_b2b_finance_entries')->where('company_id',$r->company_id)->where('reference',$capture)->where('amount_cents',$r->wallet_minor)->exists(),409,'CAPTURE_NOT_VERIFIED');
            abort_if(DB::table('rt_b2b_finance_entries')->where('company_id',$r->company_id)->where('reference',$ref)->exists(),409,'ALREADY_REFUNDED');
            if($refund>0) {
                $wallet=(int)$account->wallet_cents+$refund; abort_if($wallet>900000000000000,409,'WALLET_LIMIT_EXCEEDED');
                DB::table('rt_b2b_finance_accounts')->where('company_id',$r->company_id)->update(['wallet_cents'=>$wallet,'updated_at'=>now()]);
                DB::table('rt_b2b_finance_entries')->insert(['id'=>BusInventory::uuid(),'company_id'=>$r->company_id,'type'=>'wallet_booking_refund','amount_cents'=>$refund,'wallet_after_cents'=>$wallet,'limit_after_cents'=>$account->credit_limit_cents,'used_after_cents'=>$account->credit_used_cents,'frozen_after'=>$account->credit_frozen,'reference'=>$ref,'reason'=>'Admin approved bus cancellation '.$b->id,'actor_id'=>$actor,'created_at'=>now()]);
            }
            DB::table('rt_bookings')->where('id',$b->id)->update(['status'=>'cancelled','updated_at'=>now()]);
            DB::table('rt_orders')->where('id',$b->order_id)->update(['status'=>'cancelled','updated_at'=>now()]);
            DB::table('rt_transport_assignments')->where('booking_id',$b->id)->update(['status'=>'cancelled']);
            DB::table('rt_bus_seat_reservations')->where('request_id',$id)->update(['status'=>'released','updated_at'=>now()]);
            DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'cancelled','refund_minor'=>$refund,'updated_at'=>now()]);
            $this->workflow->event($id,$actor,'cancellation_approved',['refund_wallet_minor'=>$refund]);
        },3);
    }
}
