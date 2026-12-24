@extends('admin.transportation.commercial.layout')
@section('title','Pricing & Booking Policy')
@section('commercial-breadcrumb','Pricing & Booking Policy')
@section('commercial-content')
<div class="tr-head"><div><h1>Pricing & Booking Policy</h1><p>Manage lead time, kilometre estimates and manual-quotation rules.</p></div></div>
<div class="tr-card">
 <h2>Minimum advance booking</h2>
 <form method="POST" action="{{ route('admin.transportation.commercial.settings.save') }}">@csrf
   <div class="tr-grid">
    <label class="tr-field">Book Your Car — hours before pick-up<input type="number" name="rental_lead_hours" min="0" max="720" required value="{{ $settings->rental_lead_minutes/60 }}"><small>Requests before the cutoff are rejected without creating an enquiry.</small></label>
    <label class="tr-field">Chauffeur Service — hours before first departure<input type="number" name="chauffeur_lead_hours" min="0" max="720" required value="{{ $settings->chauffeur_lead_minutes/60 }}"></label>
    <label class="tr-field">Vehicle turnaround buffer (minutes)<input type="number" name="buffer_minutes" min="0" max="240" required value="{{ $settings->buffer_minutes }}"></label>
    <label class="tr-field">Accepted quotation hold (minutes)<input type="number" name="hold_minutes" min="5" max="120" required value="{{ $settings->hold_minutes }}"></label>
   </div>
   <div class="tr-form-footer"><button class="tr-btn primary">Save booking policy</button></div>
 </form>
</div>
<div class="tr-card">
 <h2>Distance pricing</h2>
 <div class="tc-note">Vehicle override → provider (agency or individual owner) → manual quote. Rates are public estimated selling rates, not supplier cost. A manual override or exceeded distance limit never inherits another rate. Prices appear only if a route and a rate for the selected currency exist.</div>
 <details open><summary><strong>Add or update a rate</strong></summary>
  <form method="POST" action="{{ route('admin.transportation.commercial.rates.save') }}" style="margin-top:14px">@csrf
   @include('admin.transportation.commercial.rate-fields',['rate'=>null])
   <div class="tr-form-footer"><button class="tr-btn primary">Save rate</button></div>
  </form>
 </details>
</div>
<div class="tr-card"><h2>Configured rates</h2>
 <div class="tc-rate-list">
 @forelse($rates as $rate)
  <details class="tc-rate-row">
   <summary><strong>{{ $rate->scope_type==='vehicle'?trim(($rate->brand??'').' '.($rate->model??'')).' · '.substr($rate->scope_id,-6):$rate->company_name }}</strong>
    <span class="tc-pill">{{ $rate->scope_type==='vehicle'?'Vehicle':'Provider' }}</span>
    <span class="tc-amount">{{ $rate->pricing_mode==='per_km'?number_format($rate->rate_minor/100,2).' '.$rate->currency.'/km':'Manual quote' }}</span>
    <span class="tc-status {{ $rate->is_active?'completed':'cancelled' }}">{{ $rate->is_active?'Active':'Inactive' }}</span>
    @if($rate->max_distance_km) <span class="tr-muted">Up to {{ $rate->max_distance_km }} km</span>@endif
   </summary>
   <form method="POST" action="{{ route('admin.transportation.commercial.rates.save') }}" style="margin-top:15px">@csrf
     @include('admin.transportation.commercial.rate-fields',['rate'=>$rate])
     <div class="tr-form-footer"><button class="tr-btn primary">Save changes</button></div>
   </form>
  </details>
 @empty <p class="tr-muted">No rates yet. All chauffeur prices will use manual quotations.</p>@endforelse
 </div>
 <div class="tr-pagination">{{ $rates->links() }}</div>
</div>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.tc-rate-fields').forEach(group=>{
 const scope=group.querySelector('[data-tc-scope]'),target=group.querySelector('[data-tc-target]'),pricing=group.querySelector('[data-tc-pricing]');
 const syncScope=()=>{if(!scope||!target)return;for(const option of target.options){if(!option.value)continue;option.disabled=option.dataset.scope!==scope.value;option.hidden=option.disabled;}if(target.selectedOptions[0]?.disabled)target.value='';};
 const syncMode=()=>{group.querySelectorAll('[data-tc-rate]').forEach(label=>{const show=pricing.value==='per_km';label.style.display=show?'':'none';const input=label.querySelector('input');input.disabled=!show;if(input.name==='rate')input.required=show;});};
 scope?.addEventListener('change',syncScope);pricing.addEventListener('change',syncMode);syncScope();syncMode();
});
</script>
@endpush
