@extends('admin.transportation.commercial.layout')
@section('title','Scheduled Trips')
@section('commercial-breadcrumb','Scheduled Trips')
@section('commercial-content')
<div class="tr-head"><div><h1>Scheduled Trips</h1><p>Reserve a bus and driver for a route, configure seat fares, and view passenger manifests.</p></div><a class="tr-btn" href="{{ route('admin.transportation.bus.routes') }}">Routes & Stops</a></div>
@php $can=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.manage'); @endphp
@if($can)
<div class="tr-card"><h2>Schedule a New Departure</h2>
<form method="GET"><label class="tr-field">Route<select name="route_id" required><option value="">Choose</option>@foreach($routes as $r)<option value="{{ $r->id }}" @selected($selected && $selected->id===$r->id)>{{ $r->name }} · {{ $r->country_code }}</option>@endforeach</select></label><button class="tr-btn">Load stops</button></form>
@if($selected)
<form method="POST" action="{{ route('admin.transportation.bus.departures.store') }}" style="margin-top:16px">@csrf<input type="hidden" name="route_id" value="{{ $selected->id }}">
<div class="tr-grid"><label class="tr-field">Bus<select name="vehicle_id" required><option value="">Choose</option>@foreach($buses as $b)@if($b->seat_enabled)<option value="{{ $b->id }}">{{ $b->brand }} {{ $b->model }} · {{ $b->seats }} seats</option>@endif @endforeach</select></label>
<label class="tr-field">Driver<select name="driver_id" required><option value="">Choose</option>@foreach($drivers as $d)<option value="{{ $d->id }}">{{ $d->full_name }} · {{ substr($d->id,-6) }}</option>@endforeach</select></label>
<label class="tr-field">Sellable capacity<input name="capacity" type="number" min="1" max="100" required></label></div>
<p class="tc-note">All timestamps in this admin form are UTC. Availability, driver assignment, expiry dates and overlaps are checked before scheduling.</p>
@foreach(json_decode($selected->stops,true) as $stop)
<div class="tc-trip"><strong>{{ $loop->iteration }}. {{ $stop['city'] }} — {{ $stop['address'] }}</strong><div class="tr-grid">
@if(!$loop->first)<label class="tr-field">Arrival (UTC)<input type="datetime-local" name="schedule[{{ $loop->index }}][arrival_at]" required></label>@endif
@if(!$loop->last)<label class="tr-field">Departure (UTC)<input type="datetime-local" name="schedule[{{ $loop->index }}][departure_at]" required></label>@endif
</div></div>@endforeach
<button class="tr-btn primary">Schedule departure</button></form>
@endif</div>@endif
<div class="tr-card"><div class="tr-table-wrap"><table class="tr-table tc-table"><thead><tr><th>Route</th><th>Bus</th><th>Start (UTC)</th><th>End (UTC)</th><th>Capacity</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($departures as $dep)<tr><td>{{ $dep->route_name }}</td><td>{{ $dep->brand }} {{ $dep->model }}</td><td>{{ $dep->starts_at }}</td><td>{{ $dep->ends_at }}</td><td>{{ $dep->capacity }}</td><td><span class="tc-status {{ $dep->status }}">{{ $dep->status }}</span></td><td><a class="tr-btn" href="{{ route('admin.transportation.bus.departures.show',$dep->id) }}">Fares & manifest</a></td></tr>
@empty<tr><td colspan="7" class="tr-empty">No scheduled trips.</td></tr>@endforelse</tbody></table></div>{{ $departures->links() }}</div>
@endsection
