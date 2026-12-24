<?php
namespace App\Http\Controllers\Api\V1\B2B\Transportation;
use App\Http\Controllers\Controller;
use App\Modules\Transportation\Bus\{BusInventory,BusWorkflow,BusCheckout};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class BusController extends Controller
{
    public function __construct(private BusWorkflow $flow,private BusCheckout $checkout) {}
    private function company(Request $r): string { return $r->attributes->get('authenticated_company_id'); }
    private function user(Request $r): int { return (int)$r->user()->getAuthIdentifier(); }
    private function out($d,int $status=200) { return response()->json(['data'=>$d],$status)->header('Cache-Control','private, no-store'); }
    private function owned(Request $r,string $id): object { return $this->flow->scope($this->company($r),$this->user($r))->where('id',$id)->firstOrFail(); }
    public function options() { return $this->out($this->flow->options()); }
    public function charterSearch(Request $r) { return $this->out($this->flow->charterSearch($r->all())); }
    public function seatSearch(Request $r) { return $this->out($this->flow->seatSearch($r->all())); }
    public function charter(Request $r) { return $this->out($this->flow->publicRequest($this->flow->submit($this->company($r),$this->user($r),'charter',$r->all())),201); }
    public function seat(Request $r) { return $this->out($this->flow->publicRequest($this->flow->submit($this->company($r),$this->user($r),'seat',$r->all())),201); }
    public function index(Request $r)
    {
        $d=$r->validate(['mode'=>['sometimes',Rule::in(['charter','seat'])],'page'=>['sometimes','integer','min:1']]);
        $rows=$this->flow->scope($this->company($r),$this->user($r))->when(isset($d['mode']),fn($q)=>$q->where('mode',$d['mode']))->latest()->paginate(20)->through(fn($row)=>$this->flow->publicRequest($row,false));
        return $this->out($rows);
    }
    public function show(Request $r,string $id) { return $this->out($this->flow->publicRequest($this->owned($r,$id))); }
    public function quotes(Request $r,string $id)
    {
        $row=$this->owned($r,$id);
        return $this->out(DB::table('rt_bus_quotes')->where('request_id',$row->id)->latest()->get()->map(fn($q)=>$this->flow->publicQuote($q)));
    }
    public function accept(Request $r,string $quote)
    {
        $d=$r->validate(['accepted_total_minor'=>['required','integer','min:1','max:3000000000'],'currency'=>['required',Rule::in(BusInventory::CURRENCIES)]]);
        return $this->out($this->flow->publicRequest($this->flow->accept($this->company($r),$this->user($r),$quote,(int)$d['accepted_total_minor'],$d['currency'])));
    }
    public function reject(Request $r,string $quote) { $this->flow->reject($this->company($r),$this->user($r),$quote); return $this->out(['status'=>'rejected']); }
    public function voucher(Request $r,string $id)
    {
        $row=$this->owned($r,$id);
        abort_unless(in_array($row->status,['confirmed','completed'],true) && $row->booking_id,409,'VOUCHER_NOT_AVAILABLE');
        abort_unless(DB::table('rt_bookings')->where('id',$row->booking_id)->where('source','bus')->whereIn('status',['confirmed','completed'])->exists()
            && DB::table('rt_b2b_finance_entries')->where('company_id',$row->company_id)->where('reference','booking:'.$row->booking_id.':wallet:capture')->where('amount_cents',$row->wallet_minor)->exists(),409,'PAYMENT_NOT_VERIFIED');
        $data=$this->flow->publicRequest($row);
        return $this->out([
            'booking_id'=>$row->booking_id,'booking_no'=>$data['booking_no'],'request_no'=>$row->request_no,'mode'=>$row->mode,
            'quotation'=>$data['quotations']->firstWhere('id',$row->accepted_quote_id),'passenger_details'=>$data['passenger_details'],'contact_name'=>$row->contact_name,
            'wallet_currency'=>'USD','paid_wallet_minor'=>(int)$row->wallet_minor,'cancellation_policy'=>$data['cancellation_policy'],
        ]);
    }
    public function paymentOptions(Request $r,string $id) { return $this->out($this->checkout->options($this->owned($r,$id))); }
    public function pay(Request $r,string $id)
    {
        $this->owned($r,$id);
        $d=$r->validate(['method'=>['required',Rule::in(['wallet','card'])],'accepted_wallet_minor'=>['required_if:method,wallet','nullable','integer','min:1','max:900000000000000']]);
        // No PAN, CVV or card details are collected. Card gateway is intentionally unavailable.
        return $this->out($this->flow->publicRequest($this->checkout->pay($this->company($r),$this->user($r),$id,$d['method'],(int)($d['accepted_wallet_minor']??0))));
    }
    public function bank(Request $r,string $id)
    {
        $d=$r->validate(['bank_account_id'=>['required','integer','min:1'],'currency'=>['required',Rule::in(BusInventory::CURRENCIES)],'request_key'=>['required','string','max:100']]);
        $topup=$this->checkout->bank($this->company($r),$this->user($r),$id,(int)$d['bank_account_id'],$d['currency'],$d['request_key']);
        return $this->out(['id'=>$topup->id,'currency'=>$topup->currency,'amount_cents'=>(int)$topup->amount_cents,'wallet_credit_cents'=>(int)$topup->wallet_credit_cents,'reference'=>$topup->reference,'bank_snapshot'=>json_decode($topup->bank_snapshot,true),'status'=>$topup->status,'expires_at'=>$topup->expires_at,'request'=>$this->flow->publicRequest($this->owned($r,$id))],201);
    }
    public function cancel(Request $r,string $id) { return $this->out($this->flow->publicRequest($this->checkout->cancel($this->company($r),$this->user($r),$id))); }
}
