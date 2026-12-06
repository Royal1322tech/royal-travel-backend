@php
 $b=\Illuminate\Support\Facades\DB::table('rt_bookings')->where('id',$booking->id)->first();
 $cp=app(\App\Services\Bookings\BookingCancellationService::class)->preview($b);
 $policy=\Illuminate\Support\Facades\DB::table('rt_booking_cancellation_policies')->where('booking_id',$booking->id)->first();
 $price=\Illuminate\Support\Facades\DB::table('rt_booking_price_snapshots')->where('booking_id',$booking->id)->latest('version')->first();
 $requests=\Illuminate\Support\Facades\DB::table('rt_cancellation_requests')->where('booking_id',$booking->id)->latest('created_at')->get();
@endphp
<section style="background:white;border:1px solid #ddd;border-radius:12px;padding:20px;margin:16px 0">
<h2>Cancellation policy</h2><p>{{ $cp['message'] }}</p><p>Royal deadline (UTC): {{ $cp['free_cancellation_until'] ?? 'Unavailable' }}</p>
@if($policy && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel'))
<p>Supplier deadline (UTC): {{ $policy->supplier_deadline ?? 'Unavailable' }}</p>
<details><summary>Original supplier cancellation rules</summary><pre>{{ $policy->supplier_policy }}</pre></details>
@endif
@foreach($requests as $cr)
<p>{{ $cr->status }} · {{ $cr->source ?? 'Unknown' }} · {{ $cr->created_at }} · Refund {{ $cr->refund_status ?? 'Not recorded' }}</p>
@include('admin.bookings.cancellation-actions')
@endforeach
@if($booking->status==='confirmed' && $cp['verified'] && $requests->isEmpty() && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel') && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.view'))
<form method="POST" action="{{ route('admin.bookings.cancel',$booking->id) }}">@csrf
<input type="hidden" name="preview_token" value="{{ $cp['preview_token'] }}">
<label>Reason <input name="reason" required maxlength="1000"></label><br>
<label><input type="checkbox" name="accept_cancellation_terms" value="1" required> Accept cancellation terms</label><br>
@if($cp['type'] === 'non_refundable')<label><input type="checkbox" name="accept_non_refundable" value="1" required> Accept non-refundable cancellation</label><br>@endif
<button type="submit">Cancel booking</button></form>@endif
@if(app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'account_review.finance'))
<dl>
    @foreach(['supplier_cost'=>'Original supplier cost','admin_markup'=>'Royal markup','company_markup'=>'Company markup','customer_total'=>'Customer selling price'] as $field => $label)
        <dt>{{ $label }}</dt><dd>{{ $price?->$field ?? 'Not recorded' }}</dd>
    @endforeach
    <dt>Agency purchase price</dt><dd>{{ $b->approved_total ?? 'Not recorded' }}</dd>
</dl>
<p>Estimated agency refund (USD cents): {{ $cp['estimated_refund_cents'] ?? 'Manual review' }}</p>
@foreach($requests as $cr)<p>Refund: {{ $cr->refund_status ?? 'Not processed' }} · {{ $cr->refund_cents ?? 'Unknown' }} cents</p><pre>{{ $cr->supplier_result }}</pre>@endforeach
@endif
@if(!$cp['verified'] && $booking->status==='confirmed' && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel'))
<form method="POST" action="{{ url('admin/bookings/'.$booking->id.'/cancellation-policy/refresh') }}">@csrf<button>Refresh supplier policy</button></form>@endif
</section>
