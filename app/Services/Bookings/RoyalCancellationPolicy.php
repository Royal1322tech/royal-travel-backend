<?php
namespace App\Services\Bookings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
final class RoyalCancellationPolicy {
 public static function extract(array $rate): array {
  $options=array_values(array_filter($rate['payment_options']['payment_types'] ?? [],fn($p)=>is_array($p)&&($p['type']??null)==='deposit'));
  $p=count($options)===1 ? ($options[0]['cancellation_penalties']??null) : null;
  $raw=is_array($p)?($p['free_cancellation_before']??null):null;
  $deadline=null; $verified=is_array($p)&&array_key_exists('free_cancellation_before',$p)&&$raw===null&&is_array($p['policies']??null)&&count($p['policies'])>0;
  // Supplier timestamps are interpreted in UTC when no offset is supplied.
  if(is_string($raw)&&preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?$/D',$raw)) {
   try {$deadline=CarbonImmutable::parse($raw,'UTC')->utc(); $verified=true;} catch(\Exception $e) {}
  }
  return ['supplier_deadline'=>$deadline?->toIso8601String(),'royal_deadline'=>$deadline?->subHours(48)->toIso8601String(),'verified'=>$verified,'supplier_policy'=>json_encode($p,JSON_THROW_ON_ERROR)];
 }
 public static function save(string $id,array $rate): void { DB::table('rt_booking_cancellation_policies')->insert(['booking_id'=>$id,'created_at'=>now()]+self::extract($rate)); }
 public static function publicPolicy(array|object|null $p): array {
  $p=(array)$p; $verified=filter_var($p['verified']??false,FILTER_VALIDATE_BOOLEAN); $deadline=$p['royal_deadline']??null;
  $free=$verified&&$deadline&&now()->lt(CarbonImmutable::parse($deadline));
  return ['verified'=>$verified,'free_cancellation_until'=>$deadline?CarbonImmutable::parse($deadline)->utc()->toIso8601String():null,'timezone'=>'UTC','type'=>!$verified?'unavailable':($free?'free_cancellation':'non_refundable'),'is_refundable'=>$verified?(bool)$free:null,'message'=>!$verified?'Cancellation policy unavailable; contact support.':($free?'Free cancellation before the stated Royal deadline.':'The free cancellation period has ended. This booking is non-refundable.')];
 }
 public static function forBooking(string $id): array {return self::publicPolicy(DB::table('rt_booking_cancellation_policies')->where('booking_id',$id)->first());}
}
