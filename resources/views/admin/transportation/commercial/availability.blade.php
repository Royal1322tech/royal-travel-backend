@extends('admin.transportation.commercial.layout')
@section('title','Availability Calendar')
@section('commercial-breadcrumb','Availability Calendar')
@section('commercial-content')
<div class="tr-head"><div><h1>Availability Calendar</h1><p>Block maintenance and unavailable periods for fleet vehicles and drivers. Accepted quote holds appear automatically.</p></div></div>
<div class="tr-card">
 <h2>Add unavailable period</h2>
 <form method="POST" action="{{ route('admin.transportation.commercial.availability.block') }}">@csrf
  <div class="tr-grid">
   <label class="tr-field">Vehicle<select name="vehicle_id"><option value="">None</option>@foreach($vehicles as $v)<option value="{{ $v->id }}">{{ $v->brand }} {{ $v->model }} · {{ substr($v->id,-6) }}</option>@endforeach</select></label>
   <label class="tr-field">Driver<select name="driver_id"><option value="">None</option>@foreach($drivers as $d)<option value="{{ $d->id }}">{{ $d->full_name }}</option>@endforeach</select></label>
   <label class="tr-field">Start (UTC)<input name="starts_at" type="datetime-local" required></label>
   <label class="tr-field">End (UTC)<input name="ends_at" type="datetime-local" required></label>
   <label class="tr-field full">Reason<input name="reason" maxlength="500" required placeholder="Maintenance, annual leave, unavailable..."></label>
  </div>
  <div class="tr-form-footer"><button class="tr-btn primary">Add block</button></div>
 </form>
</div>
<div class="tr-card"><h2>Unavailable periods and holds</h2>
 <div class="tr-table-wrap"><table class="tr-table tc-table"><thead><tr><th>Resource</th><th>Kind</th><th>Start</th><th>End</th><th>Hold expires</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead><tbody>
 @forelse($blocks as $b)
 @php $expired=$b->released_at||($b->expires_at&&\Carbon\CarbonImmutable::parse($b->expires_at)->lte(now())); @endphp
 <tr><td>{{ trim(($b->brand??'').' '.($b->model??''))?:'—' }}<small>{{ $b->full_name??'—' }}</small></td><td>{{ str($b->kind)->title() }}</td><td>{{ $b->starts_at }}</td><td>{{ $b->ends_at }}</td><td>{{ $b->expires_at??'—' }}</td><td>{{ $b->reason??'Accepted quote' }}</td><td><span class="tc-status {{ $expired?'cancelled':'completed' }}">{{ $expired?'Released / expired':'Active' }}</span></td><td>@if($b->kind==='manual'&&!$b->released_at)<form method="POST" action="{{ route('admin.transportation.commercial.availability.release',$b->id) }}">@csrf<button class="tr-btn">Release</button></form>@endif</td></tr>
 @empty<tr><td colspan="8" class="tr-empty">No unavailable periods.</td></tr>@endforelse
 </tbody></table></div><div class="tr-pagination">{{ $blocks->links() }}</div>
</div>
@endsection
