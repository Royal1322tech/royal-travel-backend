@extends('admin.transportation.commercial.layout')
@section('title','Departure Details')
@section('commercial-breadcrumb','Departure Details')
@section('commercial-content')
@php $can=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.manage'); $rate=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.settings'); @endphp
<div class="tr-head"><div><h1>{{ $stops[0]['city'] }} → {{ $stops[count($stops)-1]['city'] }}</h1><p>{{ $dep->starts_at }} · {{ $dep->capacity }} seats · {{ $dep->status }}</p></div><a class="tr-btn" href="{{ route('admin.transportation.bus.departures') }}">Back to trips</a></div>
<div class="tr-card"><h2>Route and segment availability</h2><ol>@foreach($stops as $stop)<li>{{ $stop['city'] }} — {{ $stop['address'] }} · Arrival {{ $stop['arrival_at']??'—' }} · Departure {{ $stop['departure_at']??'—' }}</li>@endforeach</ol>
<div class="tc-kpis">@foreach($segments as $s)<div class="tc-kpi"><div><strong>{{ $s['available'] }} / {{ $dep->capacity }}</strong><span>{{ $s['from'] }} → {{ $s['to'] }} available</span></div></div>@endforeach</div></div>
<div class="tr-card"><h2>Seat fares</h2><p>Price per passenger for the exact boarding and alighting stop pair. A blank amount means manual quotation.</p>
@if($rate && $dep->status==='scheduled')<form method="POST" action="{{ route('admin.transportation.bus.departures.fare',$dep->id) }}">@csrf<div class="tr-grid">
<label class="tr-field">From<select name="from_seq" required>@foreach($stops as $stop)@if(!$loop->last)<option value="{{ $loop->iteration }}">{{ $loop->iteration }}. {{ $stop['city'] }}</option>@endif @endforeach</select></label>
<label class="tr-field">To<select name="to_seq" required>@foreach($stops as $stop)@if(!$loop->first)<option value="{{ $loop->iteration }}">{{ $loop->iteration }}. {{ $stop['city'] }}</option>@endif @endforeach</select></label>
<label class="tr-field">Currency<select name="currency"><option>EGP</option><option>SAR</option><option>USD</option></select></label>
<label class="tr-field">Price per seat<input type="number" step="0.01" min="0.01" name="amount" placeholder="Manual quotation"></label></div><button class="tr-btn primary">Save fare</button></form>@endif
<div class="tr-table-wrap"><table class="tr-table"><thead><tr><th>Board</th><th>Alight</th><th>Price</th></tr></thead><tbody>@forelse($fares as $f)<tr><td>{{ $f->from_seq }}</td><td>{{ $f->to_seq }}</td><td>{{ $f->amount_minor===null?'Manual':number_format($f->amount_minor/100,2).' '.$f->currency }}</td></tr>@empty<tr><td colspan="3">No automatic fares.</td></tr>@endforelse</tbody></table></div></div>
<div class="tr-card"><h2>Confirmed passenger manifest</h2><div class="tr-table-wrap"><table class="tr-table"><thead><tr><th>Request</th><th>Passenger</th><th>Phone</th><th>Board stop</th><th>Alight stop</th></tr></thead><tbody>
@forelse($manifest as $p)<tr><td>{{ $p->request_no }}</td><td>{{ $p->full_name }}</td><td>{{ $p->phone??'—' }}</td><td>{{ $p->from_seq }}</td><td>{{ $p->to_seq }}</td></tr>@empty<tr><td colspan="5">No confirmed passengers.</td></tr>@endforelse</tbody></table></div></div>
@if($can && $dep->status==='scheduled')<div class="tr-card"><h2>Cancel departure</h2><p>Only an unused future departure can be cancelled. Active holds and confirmed passengers must be resolved first.</p><form method="POST" action="{{ route('admin.transportation.bus.departures.cancel',$dep->id) }}">@csrf<button class="tr-btn">Cancel departure</button></form></div>@endif
@endsection
