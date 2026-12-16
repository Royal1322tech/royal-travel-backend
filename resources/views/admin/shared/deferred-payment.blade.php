@php($dp=\Illuminate\Support\Facades\DB::table('rt_booking_deferred_payments')->where('booking_id',$bookingId)->first())
@if($dp)
@php($dpEvents=\Illuminate\Support\Facades\DB::table('rt_outbox_events')->where('aggregate_id',$bookingId)->whereNotNull('event_key')->orderBy('created_at')->get())
@php($dpMail=\Illuminate\Support\Facades\DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id',$bookingId)->value('state'))
@php($dpTime=fn($v)=>$v===null?'—':\Carbon\Carbon::parse($v)->utc()->format('Y-m-d H:i:s').' UTC')
<section class="card" style="padding:20px;margin:16px 0;background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow-wrap:anywhere">
<h2>Pay later</h2>
@error('payment')<p role="alert">{{ $message }}</p>@enderror
<dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
@foreach(['Payment state'=>$dp->state,'Frozen amount'=>trim($dp->currency).' '.number_format($dp->amount_minor/100,2),'Royal payment deadline'=>$dpTime($dp->deadline_at),'Accepted'=>$dpTime($dp->accepted_at),'Paid'=>$dpTime($dp->paid_at),'Closed'=>$dpTime($dp->closed_at),'Close reason'=>$dp->closed_reason,'Unpaid cancellation'=>$dp->release_state,'Review reason'=>$dp->review_reason,'Room nights allocated'=>$dpTime($dp->stock_allocated_at),'Hotel release verified'=>$dpTime($dp->hotel_released_at),'Invoice and voucher email'=>$dpMail] as $label=>$value)<div><dt>{{ $label }}</dt><dd><strong>{{ $value===null?'—':str_replace('_',' ',$value) }}</strong></dd></div>@endforeach
</dl>
@if($dp->release_state!==null && $dp->release_state!=='completed')<p role="alert"><strong>Cancellation under verification.</strong> Payment is closed and the customer is not charged automatically.@if($dp->next_attempt_at) Next automatic check {{ $dpTime($dp->next_attempt_at) }} (attempt {{ $dp->attempts }}).@endif</p>@endif
@if($dp->hotel_release_evidence)<p>Hotel release evidence: {{ $dp->hotel_release_evidence }} (actor {{ $dp->hotel_released_by }})</p>@endif
@if($dp->state==='unpaid' && $dp->review_reason!==null && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.manage'))
<form method="POST" action="{{ route('admin.deferred-payments.resume',$bookingId) }}">@csrf<p>Payment is paused. Reopen it only after verifying that the supplier still honours the accepted free cancellation.</p><label>Verification note <input name="reason" required maxlength="1000"></label> <button>Reopen payment until the deadline</button></form>
@endif
<h3>Notices</h3>@forelse($dpEvents as $event)<p>{{ $dpTime($event->created_at) }} · {{ $event->event_type==='booking.confirmed_unpaid' ? 'Customer confirmation with deadline' : 'Operations: '.(\App\Services\Bookings\Deferred\DeferredPaymentOutbox::ALERTS[json_decode($event->payload,true)['reason']??''] ?? 'alert') }} · <strong>{{ str_replace('_',' ',$event->state) }}</strong>@if($event->last_error) · {{ $event->last_error }}@endif @if($event->state==='review') · event {{ $event->id }}@endif</p>@empty<p>No notices.</p>@endforelse
</section>
@endif
