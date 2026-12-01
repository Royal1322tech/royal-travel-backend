<?php
namespace App\Services\Bookings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class RoyalCancellationRequest {
 public static function submit(string $id,$actor,string $source,array $data): array {
  return DB::transaction(function()use($id,$actor,$source,$data){
   $b=DB::table('rt_bookings')->where('id',$id)->lockForUpdate()->first(); abort_unless($b&&$b->service_type==='hotel',404);
   $existing=DB::table('rt_cancellation_requests')->where('booking_id',$id)->whereIn('status',['requested','processing','pending_supplier','manual_review'])->first();
   if($existing)return ['id'=>$existing->id,'status'=>$existing->status];
   abort_unless($b->status==='confirmed',409,'Booking is not confirmed.');
   $p=RoyalCancellationPolicy::forBooking($id); abort_unless($p['verified'],409,'Policy unavailable; contact operations.');
   abort_if(!$p['is_refundable']&&empty($data['accept_non_refundable']),409,'Non-refundable cancellation requires explicit acceptance.');
   $request=(string)Str::uuid(); DB::table('rt_cancellation_requests')->insert(['id'=>$request,'booking_id'=>$id,'requested_by'=>$actor,'status'=>'requested','reason'=>$data['reason'],'source'=>$source,'currency'=>$b->currency,'royal_policy_snapshot'=>json_encode($p,JSON_THROW_ON_ERROR),'created_at'=>now()]);
   return ['id'=>$request,'status'=>'requested','message'=>'Request recorded; supplier cancellation and refund are not yet confirmed.'];
  });
 }
}
