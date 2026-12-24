@extends('admin.transportation.commercial.layout')
@section('title',$row->request_no)
@section('commercial-breadcrumb',$row->request_no)
@section('commercial-content')
@php
  $j=$journey['journey']; $status=$row->status;
  if($status==='awaiting_payment' && !$row->booking_id && $row->hold_expires_at && \Carbon\CarbonImmutable::parse($row->hold_expires_at)->lte(now())) $status='hold_expired';
  $editable=$canManage && in_array($row->status,['pending_review','under_review','quotation_sent','rejected']);
@endphp
<div class="tr-head">
  <div><h1>{{ $row->request_no }}</h1><p>{{ $service==='chauffeur'?'Chauffeur Service':'Book Your Car' }} · {{ $row->currency }} · {{ $items->count() }} option(s)</p></div>
  <div class="tr-actions"><span class="tc-status {{ $status }}">{{ str($status)->replace('_',' ')->title() }}</span><a class="tr-btn" href="{{ route($prefix.'.index') }}">Back to index</a></div>
</div>
<div class="tr-grid">
 <section class="tr-card">
  <h2>Customer & request</h2>
  <div class="tr-grid">
   <div><span class="tr-muted">Passenger / contact</span><p><strong>{{ $row->contact_name }}</strong></p></div>
   <div><span class="tr-muted">Contact phone</span><p>{{ $row->contact_phone }}</p></div>
   <div><span class="tr-muted">Email</span><p>{{ $row->contact_email }}</p></div>
   <div><span class="tr-muted">Country / city</span><p>{{ $row->country_code }} · {{ $row->city }}</p></div>
   <div><span class="tr-muted">Passengers / luggage</span><p>{{ $row->passengers }} / {{ $row->luggage }}</p></div>
   <div><span class="tr-muted">Created</span><p>{{ \Carbon\CarbonImmutable::parse($row->created_at)->utc()->format('d M Y H:i') }} UTC</p></div>
  </div>
  @if($row->notes)<div class="tc-note">{{ $row->notes }}</div>@endif
 </section>
 <section class="tr-card">
  <h2>{{ $service==='chauffeur'?'Trip itinerary':'Rental period' }}</h2>
  @if($service==='chauffeur')
    @foreach($j['trips'] as $i=>$trip)
      <div class="tc-trip"><strong>{{ $row->trip_type==='round_trip'?($i===0?'Outbound journey':'Return journey'):'Trip '.($i+1) }}</strong>
        <p>{{ $trip['from']['address'] }} → {{ $trip['to']['address'] }}</p>
        <p class="tr-muted">Departure: {{ \Carbon\CarbonImmutable::parse($trip['departure_at'])->utc()->format('d M Y H:i') }} UTC</p>
        @if(!empty($trip['requested_arrival_at']))<p class="tr-muted">Requested arrival: {{ \Carbon\CarbonImmutable::parse($trip['requested_arrival_at'])->utc()->format('d M Y H:i') }} UTC</p>@endif
        @if(!empty($trip['flight_number']))<p>Flight {{ $trip['flight_number'] }}</p>@endif
        @if(isset($route['legs'][$i]))<p>{{ number_format($route['legs'][$i]['distance_meters']/1000,2) }} km · ~{{ ceil($route['legs'][$i]['duration_seconds']/60) }} min</p>@endif
      </div>
    @endforeach
    <p class="tr-muted">{{ $route?('Estimated driving distance: '.number_format($route['distance_meters']/1000,2).' km'):'Route estimate unavailable — confirm manually.' }}</p>
  @else
    <p><strong>{{ $j['package']['name_en'] }}</strong> · {{ intdiv($j['duration_minutes'],60) }}h {{ $j['duration_minutes']%60 }}m</p>
    <div class="tc-trip"><p><strong>Pick-up:</strong> {{ $j['pickup_location']['address'] }}</p><p>{{ \Carbon\CarbonImmutable::parse($row->pickup_at)->utc()->format('d M Y H:i') }} UTC</p></div>
    <div class="tc-trip"><p><strong>Drop-off:</strong> {{ $j['dropoff_location']['address'] }}</p><p>{{ \Carbon\CarbonImmutable::parse($row->dropoff_at)->utc()->format('d M Y H:i') }} UTC</p></div>
  @endif
 </section>
</div>
@if($row->accepted_quote_id)
<div class="tr-card"><h2>Accepted quotation</h2><p>Vehicle and driver are held until {{ $row->hold_expires_at }}. {{ $row->booking_id?'Linked booking: '.$row->booking_id:'No payment or confirmed booking has been recorded.' }}</p></div>
@endif
<h2 class="tc-section-title">Requested vehicles & quotations</h2>
<div class="tc-option-grid">
@foreach($items as $item)
 @php $snapshot=$item->vehicle_snapshot?json_decode($item->vehicle_snapshot,true):null; $history=$quotes->get($item->id,collect()); $latest=$history->first(); @endphp
 <section class="tr-card tc-option">
  <div class="tc-row"><div><h3>{{ $snapshot?trim(($snapshot['brand']??'').' '.($snapshot['model']??'')):'Custom vehicle request' }}</h3><span class="tr-muted">{{ $snapshot['category_en']??'Recommend a suitable vehicle' }}</span></div><span class="tc-status {{ $item->status }}">{{ str($item->status)->title() }}</span></div>
  @if($item->estimate_minor!==null)<div class="tc-note">Displayed estimate: <strong>{{ number_format($item->estimate_minor/100,2) }} {{ $row->currency }}</strong> · not final</div>
  @else<div class="tc-note">Manual quotation required{{ $item->estimate_reason?' · '.str($item->estimate_reason)->replace('_',' '):'' }}.</div>@endif
  @if($editable)
  <form method="POST" action="{{ route($prefix.'.quote',[$row->id,$item->id]) }}" class="tc-quote-form">
   @csrf
   <div class="tr-grid">
    <label class="tr-field full">Offer vehicle (requested or alternative)
     <select name="vehicle_id" required data-tc-vehicle><option value="">Select approved matching vehicle</option>@foreach($vehicles as $v)<option value="{{ $v->id }}" data-provider="{{ $v->provider_id }}" @selected(($latest->vehicle_id??$item->vehicle_id)===$v->id)>{{ $v->brand }} {{ $v->model }} · {{ substr($v->id,-6) }}</option>@endforeach</select>
    </label>
    <label class="tr-field full">Assigned driver
     <select name="driver_id" required data-tc-driver><option value="">Select driver</option>@foreach($drivers as $d)<option value="{{ $d->id }}" data-provider="{{ $d->provider_id }}" @selected(($latest->driver_id??null)===$d->id)>{{ $d->full_name }}</option>@endforeach</select>
     <small>Availability and the existing fleet assignment are rechecked on the server.</small>
    </label>
    @if($service==='chauffeur')
      @foreach($j['trips'] as $i=>$trip)
       @php $previous=$latest?json_decode($latest->windows,true):[]; $default=isset($previous[$i]['end'])?\Carbon\CarbonImmutable::parse($previous[$i]['end'])->utc()->format('Y-m-d\TH:i'):(!empty($trip['requested_arrival_at'])?\Carbon\CarbonImmutable::parse($trip['requested_arrival_at'])->utc()->format('Y-m-d\TH:i'):(isset($route['legs'][$i])?\Carbon\CarbonImmutable::parse($trip['departure_at'])->utc()->addSeconds($route['legs'][$i]['duration_seconds'])->ceilMinute()->format('Y-m-d\TH:i'):'')); @endphp
       <label class="tr-field full">Trip {{ $i+1 }} expected end (UTC)<input type="datetime-local" name="ends_at[]" value="{{ $default }}" required></label>
      @endforeach
    @endif
    <label class="tr-field">Supplier cost ({{ $row->currency }})<input type="number" step="0.01" min="0" max="9999999.99" name="supplier_cost" value="{{ $latest?number_format($latest->supplier_cost_minor/100,2,'.',''):'' }}" required data-tc-money></label>
    <label class="tr-field">Royal commission<input type="number" step="0.01" min="0" max="9999999.99" name="royal_commission" value="{{ $latest?number_format($latest->royal_commission_minor/100,2,'.',''):'' }}" required data-tc-money></label>
    <label class="tr-field">Additional fees<input type="number" step="0.01" min="0" max="9999999.99" name="extra" value="{{ $latest?number_format($latest->extra_minor/100,2,'.',''):'0.00' }}" data-tc-money></label>
    <label class="tr-field">Valid for (hours)<input type="number" min="1" max="168" name="valid_hours" value="24" required></label>
    <label class="tr-field full">Customer-facing terms<textarea name="terms" maxlength="2000" placeholder="Inclusions, waiting time, luggage, tolls or cancellation conditions">{{ $latest->terms??'' }}</textarea></label>
   </div>
   <div class="tc-note tc-row"><span>Customer quotation total</span><strong data-tc-total>— {{ $row->currency }}</strong></div>
   <button type="submit" class="tr-btn primary">{{ $history->isEmpty()?'Send Quotation':'Send Revised Quotation' }}</button>
  </form>
  <form method="POST" action="{{ route($prefix.'.unavailable',[$row->id,$item->id]) }}" style="margin-top:8px">@csrf<button class="tr-btn danger">Mark option unavailable</button></form>
  @endif
  <h3 style="margin-top:18px">Quotation history</h3>
  @forelse($history as $q)
    @php $v=json_decode($q->vehicle_snapshot,true); $qstatus=$q->status==='sent'&&\Carbon\CarbonImmutable::parse($q->expires_at)->lte(now())?'expired':$q->status; @endphp
    <div class="tc-trip"><div class="tc-row"><strong>{{ $v['brand'] }} {{ $v['model'] }} · {{ number_format($q->total_minor/100,2) }} {{ $q->currency }}</strong><span class="tc-status {{ $qstatus }}">{{ str($qstatus)->replace('_',' ')->title() }}</span></div><p class="tr-muted">Expires {{ $q->expires_at }}</p>@if($q->terms)<p>{{ $q->terms }}</p>@endif</div>
  @empty <p class="tr-muted">No quotation has been sent.</p> @endforelse
 </section>
@endforeach
</div>
<section class="tr-card"><h2>Activity history</h2>
 @foreach($events as $event)<div class="tc-trip"><strong>{{ str($event->event)->replace('_',' ')->title() }}</strong><p class="tr-muted">{{ $event->name }} · {{ $event->created_at }}</p></div>@endforeach
</section>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.tc-quote-form').forEach(form=>{
 const vehicle=form.querySelector('[data-tc-vehicle]'),driver=form.querySelector('[data-tc-driver]');
 const syncDriver=()=>{const provider=vehicle.selectedOptions[0]?.dataset.provider;for(const option of driver.options){if(!option.value)continue;option.hidden=!provider||option.dataset.provider!==provider;option.disabled=option.hidden;}if(driver.selectedOptions[0]?.disabled)driver.value='';};
 const total=()=>{let sum=0;form.querySelectorAll('[data-tc-money]').forEach(i=>{sum+=Number(i.value)||0});form.querySelector('[data-tc-total]').textContent=sum.toFixed(2)+' '+@json($row->currency);};
 vehicle.addEventListener('change',syncDriver);form.addEventListener('input',total);syncDriver();total();
});
</script>
@endpush
