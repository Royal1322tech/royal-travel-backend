@extends('admin.transportation.commercial.layout')
@php
  $title=$service==='chauffeur'?'Chauffeur Service':'Book Your Car';
  $labels=['all'=>'Total','pending_review'=>'Pending Review','quotation_sent'=>'Quotations Sent','rejected'=>'Rejected','awaiting_payment'=>'Awaiting Payment','hold_expired'=>'Hold Expired','upcoming'=>'Confirmed','in_progress'=>'In Progress','completed'=>'Completed','cancelled'=>'Cancelled'];
  $icons=['all'=>'▦','pending_review'=>'◷','quotation_sent'=>'✉','rejected'=>'×','awaiting_payment'=>'◷','hold_expired'=>'!','upcoming'=>'✓','in_progress'=>'↻','completed'=>'✓','cancelled'=>'×'];
  $filtersOnly=request()->except(['page','status','tab']);
@endphp
@section('title',$title)
@section('commercial-breadcrumb',$title)
@section('commercial-content')
<div class="tc-hero" style="--tc-banner:url('{{ asset('images/transportation-commercial/'.($service==='chauffeur'?'chauffeur':'rental').'.png') }}')">
  <div class="tc-hero-copy">
    <div class="tc-hero-icon" aria-hidden="true">
      <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="m5 11 2-6h10l2 6M3 16v-3a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM5 18v2m14-2v2M7 14h2m6 0h2"/></svg>
    </div>
    <div><h1>{{ $title }}</h1><p>{{ $service==='chauffeur'?'Manage point-to-point trips, multi-vehicle enquiries and quotations.':'Manage rental packages, vehicle enquiries and time-based reservations.' }}</p></div>
  </div>
</div>
<div class="tc-row">
 <nav class="tc-mode" aria-label="Record type">
  <a class="{{ $tab==='enquiries'?'active':'' }}" href="{{ route($prefix.'.index',['tab'=>'enquiries']) }}">Booking Enquiries</a>
  <a class="{{ $tab==='bookings'?'active':'' }}" href="{{ route($prefix.'.index',['tab'=>'bookings']) }}">Bookings & Reservations</a>
 </nav>
 @if($service==='book_your_car' && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.commercial.settings'))<a class="tr-btn gold" href="{{ route('admin.transportation.commercial.packages') }}">Manage Rental Packages</a>@endif
</div>
<div class="tc-kpis">
 @foreach(['all',...$states] as $state)
 @php $class=in_array($state,['completed','upcoming'])?'done':(in_array($state,['rejected','cancelled','hold_expired'])?'bad':(in_array($state,['quotation_sent','in_progress'])?'info':'')); @endphp
 <a href="{{ route($prefix.'.index',['tab'=>$tab,'status'=>$state==='all'?null:$state]+$filtersOnly) }}" class="tc-kpi {{ $class }} {{ ($state==='all'?$status==='':$status===$state)?'active':'' }}">
   <span class="tc-kpi-icon" aria-hidden="true">{{ $icons[$state] }}</span><div><strong>{{ number_format($counts[$state]) }}</strong><span>{{ $state==='all'?($tab==='bookings'?'Total reservations':'Total enquiries'):$labels[$state] }}</span></div>
 </a>
 @endforeach
</div>
<nav class="tc-tabs" aria-label="Status filter">
 @foreach(['all',...$states] as $state)
 <a class="{{ ($state==='all'?$status==='':$status===$state)?'active':'' }}" href="{{ route($prefix.'.index',['tab'=>$tab,'status'=>$state==='all'?null:$state]+$filtersOnly) }}">{{ $state==='all'?'All records':$labels[$state] }} ({{ $counts[$state] }})</a>
 @endforeach
</nav>
<div class="tr-card">
 <form method="GET" class="tc-filters" action="{{ route($prefix.'.index') }}">
  <input type="hidden" name="tab" value="{{ $tab }}">
  <label class="tr-field">Pickup from (UTC)<input type="date" name="date_from" value="{{ $filters['date_from']??'' }}"></label>
  <label class="tr-field">Pickup to (UTC)<input type="date" name="date_to" value="{{ $filters['date_to']??'' }}"></label>
  <label class="tr-field">{{ $service==='chauffeur'?'Trip type':'Rental package' }}<select name="kind"><option value="">All types</option>
   @if($service==='chauffeur')@foreach(['one_way'=>'One Way','round_trip'=>'Round Trip','multi_city'=>'Multiple City'] as $key=>$value)<option value="{{ $key }}" @selected(($filters['kind']??'')===$key)>{{ $value }}</option>@endforeach
   @else @foreach($packages as $package)<option value="{{ $package->id }}" @selected(($filters['kind']??'')===$package->id)>{{ $package->name_en }}</option>@endforeach @endif
  </select></label>
  <label class="tr-field">Vehicle category<select name="category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->code }}" @selected(($filters['category']??'')===$category->code)>{{ $category->name_en }}</option>@endforeach</select></label>
  <label class="tr-field">Vehicle<select name="vehicle"><option value="">All vehicles</option>@foreach($vehicles as $v)<option value="{{ $v->id }}" @selected(($filters['vehicle']??'')===$v->id)>{{ $v->brand }} {{ $v->model }} · {{ substr($v->id,-6) }}</option>@endforeach</select></label>
  <label class="tr-field">Status<select name="status"><option value="">All statuses</option>@foreach($states as $state)<option value="{{ $state }}" @selected($status===$state)>{{ $labels[$state] }}</option>@endforeach</select></label>
  <label class="tr-field tc-wide">Search<input name="q" value="{{ $filters['q']??'' }}" placeholder="Reference, passenger, phone{{ $service==='chauffeur'?', route or flight':'' }}"></label>
  <div class="tc-actions"><button class="tr-btn primary">Filter</button><a class="tr-btn" href="{{ route($prefix.'.index',['tab'=>$tab]) }}">Reset</a></div>
 </form>
 <div class="tr-table-wrap"><table class="tr-table tc-table">
  <thead><tr><th>#</th><th>Reference</th><th>Customer</th><th>{{ $service==='chauffeur'?'Trip Type':'Rental Type' }}</th>
  @if($service==='chauffeur')<th>Flight No.</th><th>Route</th>@else<th>Pick-up / Drop-off</th>@endif
  <th>{{ $service==='chauffeur'?'Trip Date & Time':'Rental Period' }} (UTC)</th>
  @if($service==='book_your_car')<th>Duration</th>@endif
  <th>Vehicle / Options</th><th>Driver</th><th>Total Price</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  @forelse($rows as $row)
    @php
       $journey=json_decode($row->journey,true); $quote=$quotes->get($row->accepted_quote_id);
       $vehicle=$quote?json_decode($quote->vehicle_snapshot,true):null;
       $displayStatus=match($row->booking_status){'confirmed'=>'upcoming','in_progress'=>'in_progress','completed'=>'completed','cancelled','canceled'=>'cancelled',default=>($row->status==='awaiting_payment' && !$row->booking_id && $row->hold_expires_at && \Carbon\CarbonImmutable::parse($row->hold_expires_at)->lte(now())?'hold_expired':$row->status)};
       $first=$journey['trips'][0]??null; $last=$journey['trips'][count($journey['trips']??[])-1]??null;
    @endphp
    <tr>
      <td>{{ $rows->firstItem()+$loop->index }}</td><td><strong>{{ $row->booking_no??$row->request_no }}</strong><small>{{ \Carbon\CarbonImmutable::parse($row->created_at)->utc()->format('d M Y') }}</small></td>
      <td><strong>{{ $row->contact_name }}</strong><small>{{ $row->contact_phone }}</small></td>
      @if($service==='chauffeur')
        <td><span class="tc-pill {{ $row->trip_type }}">{{ ['one_way'=>'One Way','round_trip'=>'Round Trip','multi_city'=>'Multiple City'][$row->trip_type]??$row->trip_type }}</span></td>
        <td>{{ collect($journey['trips'])->pluck('flight_number')->filter()->implode(', ')?:'—' }}</td>
        <td>{{ $first['from']['address']??'—' }}<small>{{ $first['to']['address']??'—' }} @if(count($journey['trips'])>1) · {{ count($journey['trips']) }} legs @endif</small></td>
      @else
        <td><span class="tc-pill {{ $journey['package']['duration_type']??'fixed' }}">{{ $journey['package']['name_en']??'Rental' }}</span></td>
        <td>{{ $journey['pickup_location']['address']??'—' }}<small>{{ $journey['dropoff_location']['address']??'—' }}</small></td>
      @endif
      <td>{{ \Carbon\CarbonImmutable::parse($row->pickup_at)->utc()->format('d M Y H:i') }}@if($service==='book_your_car'&&$row->dropoff_at)<small>To {{ \Carbon\CarbonImmutable::parse($row->dropoff_at)->utc()->format('d M Y H:i') }}</small>@endif</td>
      @if($service==='book_your_car')<td>{{ intdiv($journey['duration_minutes']??0,60) }}h {{ ($journey['duration_minutes']??0)%60 }}m</td>@endif
      <td>@if($vehicle)<strong>{{ $vehicle['brand'] }} {{ $vehicle['model'] }}</strong>@else<span class="tc-pill">{{ $row->option_count }} option(s)</span>@endif</td>
      <td>{{ $quote->driver_name??'—' }}</td>
      <td>@if($quote)<span class="tc-amount">{{ number_format($quote->total_minor/100,2) }} {{ $quote->currency }}</span>@else<span class="tr-muted">Price on request</span>@endif</td>
      <td><span class="tc-status {{ $displayStatus }}">{{ $labels[$displayStatus]??str($displayStatus)->replace('_',' ')->title() }}</span></td>
      <td><a class="tr-btn" href="{{ route($prefix.'.show',$row->id) }}">View</a></td>
    </tr>
  @empty
    <tr><td colspan="{{ $service==='chauffeur'?12:12 }}" class="tr-empty">No matching {{ $tab==='enquiries'?'enquiries':'reservations' }}. New records will appear here automatically.</td></tr>
  @endforelse
  </tbody>
 </table></div>
 <div class="tc-table-footer"><p>Showing {{ $rows->firstItem()??0 }}–{{ $rows->lastItem()??0 }} of {{ $rows->total() }} records</p><div class="tr-pagination">{{ $rows->links() }}</div></div>
</div>
@endsection
