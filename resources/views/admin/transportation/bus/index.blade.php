@extends('admin.transportation.commercial.layout')
@php
$title=$mode==='charter'?'Private Bus Bookings':'Individual Seat Bookings';
$labels=['pending_review'=>'Pending Review','quotation_sent'=>'Quotation Sent','awaiting_payment'=>'Awaiting Payment','hold_expired'=>'Hold Expired','confirmed'=>'Confirmed','completed'=>'Completed','cancel_requested'=>'Cancellation Requested','cancelled'=>'Cancelled','rejected'=>'Rejected'];
@endphp
@section('title',$title)
@section('commercial-breadcrumb',$title)
@section('commercial-content')
<div class="tc-hero" style="--tc-banner:linear-gradient(110deg,#e7eef8,#c9d9f0)">
 <div class="tc-hero-copy"><div class="tc-hero-icon" aria-hidden="true">▣</div><div><h1>{{ $title }}</h1><p>{{ $mode==='charter'?'Manage exclusive bus enquiries, allocations and reservations.':'Manage shared departures, seat enquiries and passenger reservations.' }}</p></div></div>
</div>
<nav class="tc-mode"><a class="{{ $mode==='charter'?'active':'' }}" href="{{ route('admin.transportation.bus.charter') }}">Private Bus</a><a class="{{ $mode==='seat'?'active':'' }}" href="{{ route('admin.transportation.bus.seat') }}">Shared Seats</a><a href="{{ route('admin.transportation.bus.departures') }}">Scheduled Trips</a></nav>
<div class="tc-kpis">
 <a class="tc-kpi {{ empty($d['status'])?'active':'' }}" href="{{ route('admin.transportation.bus.'.$mode) }}"><div><strong>{{ array_sum($counts) }}</strong><span>All Requests</span></div></a>
 @foreach($counts as $status=>$count)
 <a class="tc-kpi {{ ($d['status']??'')===$status?'active':'' }} {{ $status==='confirmed'?'done':(in_array($status,['cancelled','rejected','hold_expired'])?'bad':'info') }}" href="{{ route('admin.transportation.bus.'.$mode,['status'=>$status]) }}"><div><strong>{{ $count }}</strong><span>{{ $labels[$status] }}</span></div></a>
 @endforeach
</div>
<div class="tr-card">
 <form method="GET" class="tc-filters">
 <label class="tr-field">Status<select name="status"><option value="">All</option>@foreach($labels as $key=>$label)<option value="{{ $key }}" @selected(($d['status']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
 <label class="tr-field">Pickup from (UTC)<input type="date" name="date_from" value="{{ $d['date_from']??'' }}"></label>
 <label class="tr-field">Pickup to (UTC)<input type="date" name="date_to" value="{{ $d['date_to']??'' }}"></label>
 @if($mode==='charter')<label class="tr-field">Charter type<select name="charter_type"><option value="">All types</option>@foreach(['duration','one_way','round_trip','multi_city'] as $type)<option value="{{ $type }}" @selected(($d['charter_type']??'')===$type)>{{ str($type)->replace('_',' ')->title() }}</option>@endforeach</select></label>@endif
 <label class="tr-field tc-wide">Search<input name="q" maxlength="100" placeholder="Reference, passenger name or phone" value="{{ $d['q']??'' }}"></label>
 <div class="tc-actions"><button class="tr-btn primary">Filter</button><a class="tr-btn" href="{{ route('admin.transportation.bus.'.$mode) }}">Reset</a></div></form>
 <div class="tr-table-wrap"><table class="tr-table tc-table">
 <thead><tr><th>Request</th><th>Customer</th><th>Journey</th><th>Pickup (UTC)</th><th>Passengers</th><th>{{ $mode==='charter'?'Buses':'Seats' }}</th><th>Currency</th><th>Status</th><th>Action</th></tr></thead>
 <tbody>@forelse($rows as $row)
 @php $j=json_decode($row->journey,true); $status=app(\App\Modules\Transportation\Bus\BusWorkflow::class)->status($row); @endphp
 <tr><td><strong>{{ $row->request_no }}</strong><small>{{ $row->created_at }}</small></td><td>{{ $row->contact_name }}<small>{{ $row->contact_phone }}</small></td>
 <td>{{ $j['pickup_location']['address']??$j['from_city']??'—' }}<small>→ {{ $j['dropoff_location']['address']??$j['to_city']??'—' }}</small></td>
 <td>{{ \Carbon\CarbonImmutable::parse($row->pickup_at)->utc()->format('d M Y H:i') }}</td><td>{{ $row->passengers }}</td><td>{{ $mode==='charter'?$row->bus_count:$row->passengers }}</td><td>{{ $row->currency }}</td><td><span class="tc-status {{ $status==='confirmed'?'completed':$status }}">{{ $labels[$status]??$status }}</span></td><td><a class="tr-btn" href="{{ route('admin.transportation.bus.requests.show',$row->id) }}">View</a></td></tr>
 @empty<tr><td colspan="9" class="tr-empty">No matching bus requests.</td></tr>@endforelse</tbody></table></div>
 <div class="tc-table-footer"><p>{{ $rows->total() }} records</p>{{ $rows->links() }}</div>
</div>
@endsection
