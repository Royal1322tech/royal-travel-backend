@if(($booking->source ?? null)==='offline')
@php($offlineState=app(\App\Services\Offline\OfflineBooking::class)->status($booking->id))
<section class="card" style="padding:20px;margin:16px 0;border:1px solid #e2e8f0;border-radius:12px">
<h2>Offline contracted booking</h2><p>Royal confirmation required. No room is reserved until confirmation.</p>
<dl>@foreach(['fulfillment_status','payment_status','cancellation_status','refund_status','hotel_confirmation_reference'] as $field)<dt>{{ ucwords(str_replace('_',' ',$field)) }}</dt><dd>{{ $offlineState[$field] ?? 'Not applicable' }}</dd>@endforeach</dl>
@if($offlineState['special_requests'])<p>Special requests: {{ $offlineState['special_requests']['text'] }}</p><p>{{ $offlineState['special_requests']['disclaimer'] }}</p>@endif
@if(request()->is('admin/*'))<a href="{{ route('admin.offline-bookings.show',$booking->id) }}">Open decisions, wallet review and history</a>@endif
</section>
@endif
