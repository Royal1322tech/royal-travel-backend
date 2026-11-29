<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class GroupQuotationController extends Controller {
 private const TRANSITIONS=['new'=>['in_review','cancelled'],'in_review'=>['quotation_sent','cancelled'],'quotation_sent'=>['accepted','rejected','cancelled'],'accepted'=>['completed','cancelled'],'rejected'=>[],'completed'=>[],'cancelled'=>[]];
 public function index(Request $r){
  $f=$r->validate(['q'=>'nullable|string|max:100','status'=>['nullable',Rule::in(array_keys(self::TRANSITIONS))]]);
  $q=DB::table('rt_group_quotation_requests');
  if(!empty($f['status'])) $q->where('status',$f['status']);
  if(!empty($f['q'])) { $s='%'.addcslashes($f['q'],'%_\\').'%'; $q->where(function($b)use($s){foreach(['request_no','destination','name','email','agency_company'] as $c) $b->orWhere($c,'ilike',$s);}); }
  return view('admin.group-quotations.index',['rows'=>$q->orderByDesc('created_at')->paginate(20)->withQueryString(),'statuses'=>array_keys(self::TRANSITIONS),'counts'=>DB::table('rt_group_quotation_requests')->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total','status')]);
 }
 public function show(Request $r,string $id){
  $row=DB::table('rt_group_quotation_requests')->where('id',$id)->first(); abort_unless($row,404);
  return view('admin.group-quotations.show',['row'=>$row,'allowed'=>self::TRANSITIONS[$row->status]??[],'events'=>DB::table('rt_group_quotation_request_events')->where('request_id',$id)->orderByDesc('id')->get(),'canManage'=>app(\App\Modules\Identity\Services\PermissionService::class)->adminCan($r->user(),'group_quotations.manage')]);
 }
 public function update(Request $r,string $id){
  $d=$r->validate(['status'=>['required',Rule::in(array_keys(self::TRANSITIONS))],'note'=>'nullable|string|max:2000']);
  DB::transaction(function()use($r,$id,$d){
   $row=DB::table('rt_group_quotation_requests')->where('id',$id)->lockForUpdate()->first(); abort_unless($row,404);
   abort_unless(in_array($d['status'],self::TRANSITIONS[$row->status]??[],true)||($d['status']===$row->status&&!empty($d['note'])),422,'Invalid status transition or empty note.');
   DB::table('rt_group_quotation_requests')->where('id',$id)->update(['status'=>$d['status'],'updated_at'=>now()]);
   DB::table('rt_group_quotation_request_events')->insert(['request_id'=>$id,'actor_user_id'=>$r->user()->id,'from_status'=>$row->status,'to_status'=>$d['status'],'note'=>$d['note']??null,'created_at'=>now()]);
  });
  return redirect()->route('admin.group-quotations.show',$id)->with('success','Request updated.');
 }
}
