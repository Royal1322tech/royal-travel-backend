@extends('admin.transportation.commercial.layout')
@section('title',$row->request_no)
@section('commercial-breadcrumb',$row->request_no)
@section('commercial-content')
@php
$canManage=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.manage');
$canRefund=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.refund');
$j=$data['journey']; $status=$data['status'];
@endphp
<div class="tr-head"><div><h1>{{ $row->request_no }}</h1><p>{{ $row->mode==='charter'?'Private Bus':'Shared Seat' }} · {{ $row->currency }} · {{ $row->passengers }} passenger(s)</p></div><a class="tr-btn" href="{{ route('admin.transportation.bus.'.$row->mode) }}">Back</a></div>
<div class="tr-card"><div class="tc-row"><h2>Request Details</h2><span class="tc-status {{ $status==='confirmed'?'completed':$status }}">{{ str($status)->replace('_',' ')->title() }}</span></div>
 <div class="tr-grid">
 <div><strong>Contact</strong><p>{{ $row->contact_name }}<br>{{ $row->contact_phone }}<br>{{ $row->contact_email }}</p></div>
 <div><strong>Requested pickup (UTC)</strong><p>{{ $row->pickup_at }}</p><strong>Requested end</strong><p>{{ $row->end_at??'—' }}</p></div>
 <div><strong>From / To</strong><p>{{ $j['pickup_location']['address']??$j['from_city']??'—' }} → {{ $j['dropoff_location']['address']??$j['to_city']??'—' }}</p>
 @if($row->mode==='charter')<p>Type: {{ $j['charter_type'] }} · {{ $row->bus_count }} bus(es)</p>@else<p>Preferred station: {{ $j['from_address']??'Any' }} → {{ $j['to_address']??'Any' }}</p>@endif</div>
 <div><strong>Luggage</strong><p>{{ $row->luggage }}</p><strong>Notes</strong><p>{{ $row->notes??'—' }}</p></div>
 </div>
 @foreach($j['trips']??[] as $trip)<div class="tc-trip">{{ $trip['from']['address'] }} → {{ $trip['to']['address'] }} · {{ $trip['departure_at'] }}</div>@endforeach
 @if(!empty($j['route_estimate']['distance_meters']))<p>Estimated road distance: {{ number_format($j['route_estimate']['distance_meters']/1000,1) }} km</p>@endif
 @if($data['booking_id'])<p>Confirmed core booking: <strong>{{ $data['booking_no']??$data['booking_id'] }}</strong></p>@endif
 @if($data['wallet_amount_minor'])<p>Locked wallet amount: USD {{ number_format($data['wallet_amount_minor']/100,2) }} · Hold: {{ $data['hold_expires_at']??'—' }}</p>@endif
</div>
@if(count($data['passenger_details']))<div class="tr-card"><h2>Passengers</h2><div class="tr-table-wrap"><table class="tr-table"><thead><tr><th>Name</th><th>Phone</th></tr></thead><tbody>@foreach($data['passenger_details'] as $p)<tr><td>{{ $p->full_name }}</td><td>{{ $p->phone??'—' }}</td></tr>@endforeach</tbody></table></div></div>@endif
<div class="tr-card"><h2>Quotations</h2>
 @forelse($data['quotations'] as $q)
 <div class="tc-option"><div class="tc-row"><strong>{{ number_format($q['total_minor']/100,2) }} {{ $q['currency'] }}</strong><span class="tc-status {{ $q['status'] }}">{{ $q['status'] }}</span></div>
 @if($row->mode==='charter')@foreach($q['allocation']['vehicles'] as $v)<p>{{ $v['brand'] }} {{ $v['model'] }} — {{ $v['seats'] }} seats</p>@endforeach
 @else<p>{{ $q['allocation']['from']['address'] }} → {{ $q['allocation']['to']['address'] }}</p><p>{{ $q['allocation']['pickup_at'] }} — {{ $q['allocation']['end_at'] }}</p>@endif
 <p>Expires {{ $q['expires_at'] }} · {{ $q['terms']??'No additional terms' }}</p><p>Free cancellation cutoff: {{ $q['cancellation_policy']['free_cancel_minutes'] }} minutes; late wallet refund: {{ $q['cancellation_policy']['late_refund_percent'] }}%</p></div>
 @empty<p class="tr-muted">No quotations yet.</p>@endforelse
 @if($canManage && in_array($status,['pending_review','quotation_sent','hold_expired']))
 <h3>Send Final Quotation</h3>
 <form method="POST" action="{{ route('admin.transportation.bus.requests.quote',$row->id) }}">@csrf
 @if($row->mode==='charter')
 <p class="tc-note">Select exactly {{ $row->bus_count }} distinct buses and drivers. Their combined seats and luggage must fit the group. The full requested period will be reserved upon acceptance.</p>
 @for($i=0;$i<$row->bus_count;$i++)
 <div class="tr-grid">
 <label class="tr-field">Bus {{ $i+1 }}<select name="vehicles[{{ $i }}][vehicle_id]" required><option value="">Choose</option>@foreach($buses as $v)@if($v->charter_enabled)<option value="{{ $v->id }}">{{ $v->brand }} {{ $v->model }} · {{ $v->seats }} seats · {{ $v->company_name }}</option>@endif @endforeach</select></label>
 <label class="tr-field">Assigned driver<select name="vehicles[{{ $i }}][driver_id]" required><option value="">Choose</option>@foreach($drivers as $driver)<option value="{{ $driver->id }}">{{ $driver->full_name }} · {{ substr($driver->id,-6) }}</option>@endforeach</select></label>
 </div>@endfor
 @else
 <p class="tc-note">Select the scheduled departure and the exact boarding/alighting stops. The actual offered station addresses are sent to the customer. A saved fare is used if the total is blank.</p>
 <div class="tr-grid"><label class="tr-field">Departure<select name="departure_id" required><option value="">Choose</option>@foreach($departures as $dep)@php $stops=json_decode($dep->stops,true); @endphp<option value="{{ $dep->id }}">{{ $stops[0]['city'] }} → {{ $stops[count($stops)-1]['city'] }} · {{ $dep->starts_at }} · {{ substr($dep->id,-6) }}</option>@endforeach</select></label>
 <label class="tr-field">From stop #<input name="from_seq" type="number" min="1" max="20" value="{{ $j['preferred_from_seq']??1 }}" required></label>
 <label class="tr-field">To stop #<input name="to_seq" type="number" min="2" max="20" value="{{ $j['preferred_to_seq']??2 }}" required></label></div>
 @endif
 <div class="tr-grid"><label class="tr-field">Final customer total ({{ $row->currency }})<input name="total" type="number" min="0.01" step="0.01" @if($row->mode==='charter') required @endif></label><label class="tr-field">Valid hours<input name="valid_hours" type="number" min="1" max="168" value="24" required></label><label class="tr-field">Terms<textarea name="terms" maxlength="4000"></textarea></label></div>
 <button class="tr-btn primary">Send Quotation</button></form>
 <form method="POST" action="{{ route('admin.transportation.bus.requests.decline',$row->id) }}" style="margin-top:20px">@csrf<label class="tr-field">Decline reason<input name="reason" maxlength="1000" required></label><button class="tr-btn">Decline request</button></form>
 @endif
</div>
@if(count($data['bank_transfers']))<div class="tr-card"><h2>Bank Transfers</h2><p>Review receipts from the existing Wallet Top-ups module. Approved top-ups credit the wallet; the customer must pay explicitly while the hold is valid.</p>
 @foreach($data['bank_transfers'] as $t)<p>{{ $t->reference }} · {{ number_format($t->amount_cents/100,2) }} {{ $t->currency }} · {{ $t->status }}</p>@endforeach</div>@endif
@if($status==='cancel_requested' && $canRefund)<div class="tr-card"><h2>Cancellation Review</h2><p>Refund is calculated from the policy frozen at acceptance, based on the request time. Approval releases resources and refunds the USD wallet once.</p>
 <form method="POST" action="{{ route('admin.transportation.bus.requests.cancellation',$row->id) }}">@csrf<button class="tr-btn primary" name="decision" value="approve">Approve cancellation</button> <button class="tr-btn" name="decision" value="reject">Reject cancellation</button></form></div>@endif
@if($canManage && $status==='confirmed')<div class="tr-card"><form method="POST" action="{{ route('admin.transportation.bus.requests.complete',$row->id) }}">@csrf<button class="tr-btn primary">Mark trip completed</button> <span class="tr-muted">Only after the booked journey has ended.</span></form></div>@endif
<div class="tr-card"><h2>Activity</h2>@foreach($events as $event)<p>{{ $event->created_at }} · {{ str($event->event)->replace('_',' ')->title() }}</p>@endforeach</div>
@endsection
