<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\Bookings\BookingCancellationService;
final class ReconcileBookingCancellations extends Command {
 protected $signature='royal:reconcile-cancellations {--limit=50}';protected $description='Check pending sandbox cancellations without resending cancel';
 public function handle(BookingCancellationService $s): int {$failed=0;foreach(DB::table('rt_cancellation_requests')->where(function($q){$q->where('status','pending_supplier')->orWhere(fn($q)=>$q->whereNotNull('supplier_confirmed_at')->where('refund_status','pending'));})->where('sent_at','<',now()->subMinutes(2))->orderBy('sent_at')->limit(max(1,min(100,(int)$this->option('limit'))))->get() as $c){try{$s->reconcile($c);}catch(\Throwable $e){report($e);$failed++;$this->warn('Pending review: '.$c->id);}}return $failed?1:0;}
}
