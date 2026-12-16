<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccountReviewController extends Controller
{
    private function query(bool $finance = false)
    {
        $attempt = DB::table('rt_supplier_booking_attempts')->selectRaw('DISTINCT ON (booking_id) booking_id,id,supplier_id,state,finished_at,last_error_code')->where('operation','ratehawk_hotel_booking')->orderBy('booking_id')->orderByDesc('attempt_no');
        $guest = DB::table('rt_booking_guests')->selectRaw("DISTINCT ON (booking_id) booking_id, concat_ws(' ',first_name,last_name) as guest_name")->orderBy('booking_id')->orderByDesc('is_lead')->orderBy('id');
        $q = DB::table('rt_bookings as b')->leftJoin('rt_companies as c','c.id','=','b.company_id')->leftJoin('rt_hotel_booking_details as d','d.booking_id','=','b.id')->leftJoin('rt_hotels as h','h.id','=','d.hotel_id')->leftJoinSub($attempt,'a','a.booking_id','=','b.id')->leftJoin('rt_suppliers as s',function($j){$j->on('s.id','=',DB::raw('coalesce(a.supplier_id,b.supplier_id)'));})->leftJoin('rt_supplier_external_refs as r',function($j){$j->on('r.attempt_id','=','a.id')->where('r.reference_kind','ratehawk_order_id');})->leftJoinSub($guest,'g','g.booking_id','=','b.id')->where('b.service_type','hotel')->select('b.source','b.id','b.booking_no','b.channel','b.status','b.currency','b.approved_total','b.created_at','b.updated_at','c.legal_name as company','h.name_en as hotel','d.check_in','d.check_out','d.rooms_count','g.guest_name','s.name as supplier','a.state as supplier_state','a.finished_at as attempt_finished_at','a.last_error_code','r.reference_value as supplier_reference');
        $cancel = DB::table('rt_cancellation_requests')->selectRaw('DISTINCT ON (booking_id) booking_id,status,source,created_at,refund_status'.($finance?',refund_cents,approved_refund_cents,settled_refund_cents,currency':''))->orderBy('booking_id')->orderByDesc('created_at')->orderByDesc('id');
        $q->leftJoinSub($cancel,'cr','cr.booking_id','=','b.id')->leftJoin('rt_offline_bookings as od','od.booking_id','=','b.id')->addSelect(DB::raw('coalesce(cr.status,od.cancellation) as cancellation_status'),'cr.source as cancellation_source','cr.created_at as cancellation_requested_at',DB::raw('coalesce(cr.refund_status,od.refund) as refund_status'));
        if ($finance) $q->addSelect('cr.refund_cents',DB::raw('coalesce(cr.approved_refund_cents,od.approved_refund_cents) as approved_refund_cents'),DB::raw('coalesce(cr.settled_refund_cents,od.settled_refund_cents) as settled_refund_cents'),DB::raw("coalesce(cr.currency,case when b.source='offline' then b.currency end) as refund_currency"));
        return $q;

    }
    public function index(Request $request)
    {
        $f=$request->validate(['search'=>'nullable|string|max:150','status'=>'nullable|string|max:32','channel'=>'nullable|in:b2b,b2c','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','cancellation_status'=>'nullable|in:none,approved,completed,pending_admin_approval,release_pending,requested,pending_admin,awaiting_acceptance,pending_supplier,cancelled,rejected,failed,manual_review','refund_status'=>'nullable|in:approved,not_applicable,pending,pending_review,full_approved,partial_approved,processing,completed,not_required,rejected,failed,manual_review']);
        $finance=app(PermissionService::class)->adminCan($request->user(),'account_review.finance');
        $q=$this->query($finance);
        if (($f['cancellation_status']??null)==='none') $q->whereRaw('coalesce(cr.status,od.cancellation) is null');
        elseif (!empty($f['cancellation_status'])) $q->whereRaw('coalesce(cr.status,od.cancellation) = ?',[$f['cancellation_status']]);
        if (!empty($f['refund_status'])) { abort_unless($finance,403); $q->whereRaw('coalesce(cr.refund_status,od.refund) = ?',[$f['refund_status']]); }
        if(!empty($f['search'])) { $term='%'.$f['search'].'%'; $q->where(function($w)use($term){foreach(['b.booking_no','r.reference_value','c.legal_name','h.name_en','s.name'] as $col) $w->orWhere($col,'ilike',$term); $w->orWhereExists(function($g)use($term){$g->selectRaw('1')->from('rt_booking_guests as gg')->whereColumn('gg.booking_id','b.id')->whereRaw("concat_ws(' ',gg.first_name,gg.last_name) ilike ?",[$term]);});}); }
        foreach(['status','channel'] as $key) if(!empty($f[$key])) $q->where('b.'.$key,$f[$key]);
        if(!empty($f['from'])) $q->whereDate('b.created_at','>=',$f['from']);
        if(!empty($f['to'])) $q->whereDate('b.created_at','<=',$f['to']);
        return view('admin.account-review.index',['bookings'=>$q->orderByDesc('b.created_at')->orderBy('b.id')->paginate(20)->withQueryString(),'filters'=>$f,'finance'=>$finance]);
    }
    public function show(Request $request,string $id)
    {
        $booking=$this->query()->where('b.id',$id)->first(); abort_unless($booking,404);
        $guests=DB::table('rt_booking_guests')->where('booking_id',$id)->orderBy('room_index')->orderByDesc('is_lead')->get(['first_name','last_name','guest_type','nationality_code','room_index','is_lead','age']);
        $tickets=DB::table('rt_support_tickets')->where('booking_id',$id)->orderByDesc('created_at')->get(['id','ticket_no','category','subject','status','updated_at']);
        $cases=DB::table('rt_reconciliation_cases')->where('booking_id',$id)->get(['case_type','status','created_at']);
        $finance=app(PermissionService::class)->adminCan($request->user(),'account_review.finance');
        $price=$finance?DB::table('rt_booking_price_snapshots')->where('booking_id',$id)->orderByDesc('version')->first():null;
        $fx=$price?DB::table('rt_booking_fx_snapshots')->where('price_snapshot_id',$price->id)->get(['base_currency','quote_currency','commercial_rate','observed_at']):collect();
        $refunds=$finance?DB::table('rt_refunds')->where('booking_id',$id)->get(['amount','currency','status','completed_at']):collect();
        $policy=DB::table('rt_booking_cancellation_policies')->where('booking_id',$id)->first(['verified','supplier_deadline','royal_deadline','supplier_policy']);
        $columns=['id','status','source','reason','requested_by','created_at','sent_at','supplier_confirmed_at','completed_at','refund_status','workflow_version'];
        if ($finance) $columns=array_merge($columns,['currency','paid_cents','refund_cents','penalty_amount','supplier_result','supplier_charge_cents','supplier_refund_cents','supplier_currency','approved_refund_cents','settled_refund_cents']);
        $cancellations=DB::table('rt_cancellation_requests')->where('booking_id',$id)->orderByDesc('created_at')->orderByDesc('id')->get($columns);
        $walletEntries=collect();
        $purchasePrice=null;
        if ($finance) {
            $purchasePrice=DB::table('rt_booking_price_snapshots')->where('booking_id',$id)->whereNotNull('approved_at')->orderBy('version')->first();
            $companyId=DB::table('rt_bookings')->where('id',$id)->value('company_id');
            if ($companyId) $walletEntries=DB::table('rt_b2b_finance_entries')->where('company_id',$companyId)->whereIn('reference',['booking:'.$id.':wallet:capture','booking:'.$id.':wallet:refund'])->whereIn('type',['wallet_booking_capture','wallet_booking_refund'])->orderBy('created_at')->get(['type','amount_cents','wallet_after_cents','reference','created_at']);
        }
        return view('admin.account-review.show',compact('booking','guests','tickets','cases','finance','price','fx','refunds','policy','cancellations','walletEntries','purchasePrice'));
    }
}
