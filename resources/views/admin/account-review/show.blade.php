@extends('admin.layouts.app')
@section('title','Account Review Details')
@section('content')
@include('admin.account-review.style')
<div class="ar"><a href="{{ route('admin.account-review.index') }}">← Account Review</a><h1>{{ $booking->booking_no }}</h1>
<div class="ar-grid"><section class="ar-panel"><h2>Booking details</h2><dl>@foreach(['company'=>'Company','channel'=>'Channel','hotel'=>'Hotel','rooms_count'=>'Rooms','check_in'=>'Check-in','check_out'=>'Check-out','status'=>'Royal status','created_at'=>'Created','updated_at'=>'Royal last updated'] as $key=>$label)<dt>{{ $label }}</dt><dd>{{ $booking->$key??'Not recorded' }}</dd>@endforeach<dt>Nights</dt><dd>{{ $booking->check_in && $booking->check_out ? (int)\Carbon\Carbon::parse($booking->check_in)->diffInDays(\Carbon\Carbon::parse($booking->check_out)) : '—' }}</dd></dl></section>
<section class="ar-panel"><h2>Supplier information</h2><dl>@foreach(['supplier'=>'Supplier','supplier_reference'=>'API Booking ID','supplier_state'=>'Recorded attempt state','attempt_finished_at'=>'Attempt finished','last_error_code'=>'Last error code'] as $key=>$label)<dt>{{ $label }}</dt><dd>{{ $booking->$key??'Not recorded' }}</dd>@endforeach</dl><p>Live supplier status and last sync are not verified by this page.</p></section></div>
<section class="ar-panel"><h2>Guests</h2><div class="ar-scroll"><table><thead><tr><th>Name</th><th>Type</th><th>Nationality</th><th>Room index</th><th>Lead guest</th></tr></thead><tbody>@forelse($guests as $g)<tr><td>{{ $g->first_name }} {{ $g->last_name }}</td><td>{{ $g->guest_type }}</td><td>{{ $g->nationality_code??'—' }}</td><td>{{ $g->room_index??'—' }}</td><td>{{ $g->is_lead?'Yes':'No' }}</td></tr>@empty<tr><td colspan="5">No guest records stored.</td></tr>@endforelse</tbody></table></div></section>
<section class="ar-panel"><h2>Existing support requests</h2>@forelse($tickets as $t)<p><a href="{{ route('admin.support.show',$t->id) }}">{{ $t->ticket_no }}</a> · {{ $t->category }} · {{ $t->subject }} · {{ $t->status }} · {{ $t->updated_at }}</p>@empty<p>No support tickets.</p>@endforelse</section>
<section class="ar-panel"><h2>Recorded reconciliation cases</h2>@forelse($cases as $c)<p>{{ $c->case_type }} · {{ $c->status }} · {{ $c->created_at }}</p>@empty<p>No recorded cases. This does not establish a successful reconciliation.</p>@endforelse</section>
@if($finance)<section class="ar-panel"><h2>Financial snapshot</h2>@if($price)<dl>@foreach(['currency','supplier_cost','admin_markup','company_markup','discount_amount','fee_amount','tax_amount','customer_total','approved_at'] as $key)<dt>{{ ucfirst(str_replace('_',' ',$key)) }}</dt><dd>{{ $price->$key??'Not recorded' }}</dd>@endforeach</dl>@else<p>No price snapshot.</p>@endif @foreach($fx as $f)<p>{{ $f->base_currency }}/{{ $f->quote_currency }}: {{ $f->commercial_rate }} ({{ $f->observed_at }})</p>@endforeach<h3>Recorded refunds</h3>@forelse($refunds as $r)<p>{{ $r->amount }} {{ $r->currency }} · {{ $r->status }} · {{ $r->completed_at??'Not completed' }}</p>@empty<p>No refund records.</p>@endforelse</section>@endif
<section class="ar-panel"><h2>Cancellation requests</h2>
@php
    $cancellationPolicy = \App\Services\Bookings\RoyalCancellationPolicy::forBooking($booking->id);
    $cancellationRequests = \Illuminate\Support\Facades\DB::table('rt_cancellation_requests')->where('booking_id', $booking->id)->latest('created_at')->get();
@endphp
<p>{{ $cancellationPolicy['message'] }}</p>
<p>Royal deadline (UTC): {{ $cancellationPolicy['free_cancellation_until'] ?? 'Unavailable' }}</p>
@forelse($cancellationRequests as $cr)
<p>{{ $cr->status }} · {{ $cr->source ?? 'Unknown' }} · {{ $cr->created_at }}</p>
@empty<p>No cancellation requests recorded.</p>@endforelse
</section></div>
@endsection
