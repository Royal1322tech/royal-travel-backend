<?php
namespace App\Services\Bookings;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use App\Services\Hotels\RateHawkSandboxScenario;
use Illuminate\Support\Facades\DB;
final class RateHawkCancellation {
 public function __construct(private RateHawkClient $client) {}
 public function partner(string $id): string {
  abort_if(DB::table('rt_bookings')->where('id',$id)->where('source','offline')->exists(),409,'Offline bookings cannot use RateHawk.');
  abort_unless(config('services.ratehawk.environment')==='sandbox' && config('services.ratehawk.allow_sandbox_finish'),409,'Sandbox only');
  $env=DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id',$id)->value('environment');
  abort_unless($env==='sandbox',409,'Booking sandbox environment not verified');
  $key=DB::table('rt_supplier_booking_attempts')->where('booking_id',$id)->where('operation','ratehawk_hotel_booking')->where('state','confirmed')->latest('attempt_no')->value('request_key');
  abort_unless(is_string($key)&&strlen($key)>=3,409,'Supplier reference missing');
  if (RateHawkSandboxScenario::tryFrom(explode('_', $key, 2)[1] ?? '') !== null) {
   RateHawkSandboxScenario::assertOrderId($key);
  }
  return $key;
 }
 public function info(string $key): array {
  \App\Services\Hotels\RateHawkBookingPoll::claimOrderInfo($key);
  $r=$this->client->post('/api/b2b/v3/hotel/order/info/',['ordering'=>['ordering_type'=>'desc','ordering_by'=>'created_at'],'search'=>['partner_order_ids'=>[$key]],'pagination'=>['page_size'=>10,'page_number'=>1],'language'=>'en'],60);
  if(($r['status']??null)!=='ok')throw new \RuntimeException('Supplier lookup failed');
  foreach($r['data']['orders']??[] as $o)if(($o['partner_data']['order_id']??null)===$key)return $o;
  throw new \RuntimeException('Matching supplier order not found');
 }
 public function cancel(string $key): array {return $this->client->post('/api/b2b/v3/hotel/order/cancel/',['partner_order_id'=>$key],60);}
 public function refresh(string $id): array {
  $o=$this->info($this->partner($id));$p=$o['cancellation_info']??null;
  $v=RoyalCancellationPolicy::extract(['payment_options'=>['payment_types'=>[['type'=>'deposit','cancellation_penalties'=>$p]]]]);
  abort_unless($v['verified'],409,'Supplier policy missing or ambiguous');
  DB::transaction(function()use($id,$v){$b=DB::table('rt_bookings')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='confirmed',409);abort_if(DB::table('rt_cancellation_requests')->where('booking_id',$id)->exists(),409);$old=DB::table('rt_booking_cancellation_policies')->where('booking_id',$id)->first();abort_if($old&&filter_var($old->verified,FILTER_VALIDATE_BOOLEAN),409,'Existing verified policy preserved');DB::table('rt_booking_cancellation_policies')->updateOrInsert(['booking_id'=>$id],$v+['created_at'=>now()]);});return RoyalCancellationPolicy::forBooking($id);
 }
}
