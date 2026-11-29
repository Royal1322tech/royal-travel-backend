<?php
namespace App\Http\Controllers\Api\V1\B2B;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class GroupQuotationController extends Controller {
 private function scoped(Request $r) {
  $company = $r->attributes->get('authenticated_company_id');
  abort_unless(is_string($company) && Str::isUuid($company) && $r->user(),403);
  return DB::table('rt_group_quotation_requests')->where('company_id',$company)->where('customer_user_id',$r->user()->id);
 }
 public function store(Request $r) {
  $this->scoped($r);
  $data=$r->validate([
   'destination'=>'required|string|max:255','travel_start_date'=>'required|date_format:Y-m-d|after_or_equal:today',
   'travel_end_date'=>'required|date_format:Y-m-d|after_or_equal:travel_start_date',
   'passengers'=>'required|integer|min:1|max:10000','rooms_needed'=>'required|integer|min:0|max:10000',
   'requested_services'=>'required|string|max:500','name'=>'required|string|max:255','email'=>'required|email|max:255',
   'agency_company'=>'required|string|max:255','subject'=>'required|string|max:255','message'=>'required|string|max:10000',
  ]);
  $id=(string)Str::uuid(); $no='GQ-'.strtoupper(str_replace('-','',$id));
  DB::transaction(function() use($r,$data,$id,$no){
   DB::table('rt_group_quotation_requests')->insert(array_merge($data,[
    'id'=>$id,'request_no'=>$no,'company_id'=>$r->attributes->get('authenticated_company_id'),
    'customer_user_id'=>$r->user()->id,'status'=>'new','created_at'=>now(),'updated_at'=>now()]));
   DB::table('rt_group_quotation_request_events')->insert(['request_id'=>$id,'actor_user_id'=>$r->user()->id,'to_status'=>'new','created_at'=>now()]);
  });
  return response()->json(['success'=>true,'data'=>['id'=>$id,'request_no'=>$no,'status'=>'new']],201)->header('Cache-Control','no-store');
 }
 public function index(Request $r) { return response()->json(['success'=>true,'data'=>$this->scoped($r)->orderByDesc('created_at')->paginate(20)])->header('Cache-Control','no-store'); }
 public function show(Request $r,string $id) { $row=$this->scoped($r)->where('id',$id)->first(); abort_unless($row,404); return response()->json(['success'=>true,'data'=>$row])->header('Cache-Control','no-store'); }
}
