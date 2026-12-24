<div class="tr-grid tc-rate-fields">
 @if($rate)
  <input type="hidden" name="scope_type" value="{{ $rate->scope_type }}">
  <input type="hidden" name="scope_id" value="{{ $rate->scope_id }}">
  <input type="hidden" name="currency" value="{{ $rate->currency }}">
 @else
  <label class="tr-field">Apply to<select name="scope_type" data-tc-scope required><option value="provider">Agency / Individual Owner</option><option value="vehicle">Specific vehicle</option></select></label>
  <label class="tr-field">Provider or vehicle<select name="scope_id" data-tc-target required><option value="">Choose...</option>
    @foreach($providers as $p)<option data-scope="provider" value="{{ $p->id }}">{{ $p->company_name }} · {{ $p->partner_type }}</option>@endforeach
    @foreach($vehicles as $v)<option data-scope="vehicle" value="{{ $v->id }}">{{ $v->brand }} {{ $v->model }} · {{ $v->company_name }} · {{ substr($v->id,-6) }}</option>@endforeach
  </select></label>
  <label class="tr-field">Currency<select name="currency">@foreach(['EGP','SAR','USD'] as $currency)<option>{{ $currency }}</option>@endforeach</select></label>
 @endif
 <label class="tr-field">Pricing method<select name="pricing_mode" data-tc-pricing><option value="per_km" @selected(($rate->pricing_mode??'per_km')==='per_km')>Estimated price per km</option><option value="manual" @selected(($rate->pricing_mode??null)==='manual')>Manual quote only</option></select></label>
 <label class="tr-field" data-tc-rate>Customer selling rate per km<input type="number" name="rate" min="0.01" max="9999.99" step="0.01" value="{{ isset($rate->rate_minor)?number_format($rate->rate_minor/100,2,'.',''):'' }}" placeholder="5.00"></label>
 <label class="tr-field" data-tc-rate>Minimum estimated price (optional)<input type="number" name="minimum" min="0" max="9999999.99" step="0.01" value="{{ isset($rate->minimum_minor)?number_format($rate->minimum_minor/100,2,'.',''):'' }}"></label>
 <label class="tr-field" data-tc-rate>Maximum trip distance (km, optional)<input type="number" name="max_distance_km" min="1" max="20000" value="{{ $rate->max_distance_km??'' }}" placeholder="500"><small>Above this distance, Request a Quote; no automatic fallback.</small></label>
 <label class="tr-check full"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($rate->is_active??true)> Active rate</label>
</div>
