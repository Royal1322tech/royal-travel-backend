@extends('admin.layouts.app')
@section('title','Offline Deals')
@section('content')
<h1>Offline Deals</h1>
<p>Contracted net USD per room/night. Pending bookings hold funds and do not reserve inventory.</p>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<style>.offline-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%, 280px),1fr));gap:16px}.offline-grid form{min-width:0;background:white;padding:20px;border-radius:12px}.offline-grid label{display:block;margin:10px 0}.offline-grid input,.offline-grid textarea,.offline-grid select{max-width:100%;width:100%;border:1px solid #ccc;padding:8px}.offline-grid textarea{min-height:110px}
.offline-grid .offline-action {
    min-height: 44px;
    max-width: 100%;
    margin-block-start: 12px;
}
@media (max-width: 480px) {
    .offline-grid .offline-action { width: 100%; }
}
</style>
@php
    $buttonBase = 'offline-action inline-flex items-center justify-center rounded-xl px-6 py-3 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-[#B7731E] focus:ring-offset-2';
    $primaryButton = $buttonBase . ' bg-[#02143C] text-white hover:bg-[#092657]';
    $secondaryButton = $buttonBase . ' border border-[#02143C] text-[#02143C] hover:bg-[#02143C] hover:text-white';
@endphp
<div class="offline-grid">
<form method="POST" action="{{ route('admin.offline.property') }}">@csrf<h2>Property create / update</h2>
@foreach(['id'=>'Existing property UUID (blank for new)','name'=>'Name','address'=>'Address','latitude'=>'Latitude','longitude'=>'Longitude','timezone'=>'Timezone, e.g. Asia/Dubai','description'=>'Description','phone'=>'Phone','stars'=>'Stars 0–5'] as $name=>$label)<label>{{ $label }}<input name="{{ $name }}" value="{{ old($name,$selectedProperty->$name??null) }}"></label>@endforeach
<label>Kind<select name="kind"><option>hotel</option><option>apartment</option></select></label>
<label>Published<select name="published"><option value="0">No</option><option value="1">Yes</option></select></label><button type="submit" class="{{ $primaryButton }}">Save Hotel / Apartment</button></form>
<form method="POST" action="{{ route('admin.offline.room') }}">@csrf<h2>Room type create / update</h2>
<label>Existing room UUID<input name="id" value="{{ $selectedRoom->id??null }}"></label><label>Property<select name="property_id">@foreach($properties as $p)<option value="{{ $p->id }}">{{ $p->name_en }} ({{ $p->id }})</option>@endforeach</select></label>
@foreach(['name'=>'Room name','max_adults'=>'Maximum adults','max_children'=>'Maximum children','max_child_age'=>'Maximum child age 0–17'] as $name=>$label)<label>{{ $label }}<input name="{{ $name }}" value="{{ old($name,$selectedRoom->$name??null) }}"></label>@endforeach<button type="submit" class="{{ $primaryButton }}">Save room type</button></form>
<form method="POST" action="{{ route('admin.offline.offer') }}">@csrf<h2>Offer create / update</h2>
<label>Existing offer UUID<input name="id" value="{{ $selectedOffer->id??null }}"></label><label>Room<select name="room_id">@foreach($rooms as $r)<option value="{{ $r->id }}">{{ $r->name }} ({{ $r->id }})</option>@endforeach</select></label>
<label>Board<select name="board">@foreach(['nomeal','breakfast','halfboard','fullboard','allinclusive'] as $board)<option>{{ $board }}</option>@endforeach</select></label>
@foreach(['sell_from','sell_to','stay_from','stay_to'] as $field)<label>{{ $field }}<input type="date" name="{{ $field }}" value="{{ $selectedOffer->$field??null }}"></label>@endforeach
<label>Published<select name="published"><option value="0">No</option><option value="1">Yes</option></select></label>
<label>Audience<select name="all_companies"><option value="1">All companies</option><option value="0">Selected companies</option></select></label>
<label>Selected company UUIDs, comma-separated<input name="company_ids" value="{{ implode(',',json_decode($selectedOffer->company_ids??'[]',true)) }}"></label>
@php($offerPolicy=json_decode($selectedOffer->policy??'{}',true))
<label>Private contract free-cancellation cutoff (include timezone offset)<input name="policy[contract_deadline]" placeholder="2027-01-06T12:00:00+04:00" value="{{ $offerPolicy['contract_deadline']??null }}"></label>
<label>Public cancellation terms (customers see this text)<textarea name="policy[public_terms]" required maxlength="3000">{{ $offerPolicy['public_terms']??null }}</textarea></label>
<p>Contract deadlines and tier timestamps are interpreted in the property's timezone unless an explicit offset is included. Only the Royal cutoff is exposed to customers. Tier charges are contract amounts, never automatically allocated across markups.</p>
<fieldset><legend>Contract penalty tiers</legend><div id="offline-tiers"></div><button type="button" id="offline-add-tier" class="{{ $secondaryButton }}">Add penalty tier</button><input type="hidden" name="empty_tiers" value="1"></fieldset>
<script>
(()=>{let index=0;const rows=document.getElementById('offline-tiers');function add(tier={}){const row=document.createElement('div');const i=index++;for(const [field,label] of [['start_at','Start timestamp, blank = unbounded'],['end_at','End timestamp, blank = unbounded'],['penalty_cents','Contract penalty in USD cents']]){const wrapper=document.createElement('label');wrapper.textContent=label;const input=document.createElement('input');input.name='policy[tiers]['+i+']['+field+']';input.value=tier[field]??'';if(field==='penalty_cents'){input.type='number';input.min=0;input.max=100000000;input.required=true;}wrapper.append(input);row.append(wrapper);}const remove=document.createElement('button');remove.type='button';remove.className=@json($secondaryButton);remove.textContent='Remove tier';remove.onclick=()=>row.remove();row.append(remove);rows.append(row);}const existing=@json($offerPolicy['tiers']??[]);existing.forEach(add);document.getElementById('offline-add-tier').onclick=()=>add();})();
</script>
<button type="submit" class="{{ $primaryButton }}">Save offer</button></form>
<form method="POST" action="{{ route('admin.offline.calendar') }}">@csrf<h2>Daily cost / inventory</h2>
<label>Offer<select name="offer_id">@foreach($offers as $f)<option value="{{ $f->id }}">{{ $f->id }} · {{ $f->board }}</option>@endforeach</select></label>
<label>Stay date<input type="date" name="date" required></label><label>Net USD cents per room/night<input type="number" min="1" name="net_cents" required></label>
<label>Current remaining (blank only for new date)<input type="number" min="0" name="expected_remaining"></label>
<label>New remaining<input type="number" min="0" name="remaining" required></label><label>Reason<input name="reason" required></label><button type="submit" class="{{ $primaryButton }}">Save day</button></form>
<form method="POST" enctype="multipart/form-data" action="{{ route('admin.offline.upload') }}">@csrf<h2>Property photo</h2><label>Property<select name="property_id">@foreach($properties as $p)<option value="{{ $p->id }}">{{ $p->name_en }}</option>@endforeach</select></label><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required><button type="submit" class="{{ $primaryButton }}">Upload</button></form>
</div>
<script>
const offlineDefaults=@json(['property'=>(array)$selectedProperty,'room'=>(array)$selectedRoom,'offer'=>(array)$selectedOffer]);
Object.entries(offlineDefaults).forEach(([kind,values])=>{const form=document.querySelector('form[action$="/'+kind+'"]');Object.entries(values).forEach(([key,value])=>{const control=form?.elements.namedItem(key);if(control && control.tagName==='SELECT')control.value=typeof value==='boolean'?(value?'1':'0'):value;});});
</script>
<h2>Properties and room types</h2>@foreach($properties as $p)<p><a href="?property={{ $p->id }}">Edit {{ $p->name_en }}</a> · {{ $p->id }}</p>@endforeach
@foreach($rooms as $r)<p><a href="?room={{ $r->id }}">Edit {{ $r->name }}</a> · {{ $r->id }}</p>@endforeach
<h2>Daily room inventory (first 200 days)</h2><div style="overflow:auto"><table><tr><th>Room</th><th>Date</th><th>Remaining</th></tr>@foreach($calendar as $day)<tr><td>{{ $day->name }}</td><td>{{ $day->date }}</td><td>{{ $day->remaining }}</td></tr>@endforeach</table></div>
<h2>Photos</h2>@foreach($photos as $photo)<img src="{{ route('admin.offline.photo',$photo->id) }}" style="width:140px;height:100px;object-fit:contain" alt="Property photo">@endforeach
<h2>Existing offers</h2><div style="overflow:auto"><table><tr><th>Offer</th><th>Room</th><th>Version</th><th>Audience</th><th>Validity</th></tr>@foreach($offers as $f)<tr><td><a href="?offer={{ $f->id }}">Edit {{ $f->id }}</a></td><td>{{ $f->room_id }}</td><td>{{ $f->version }}</td><td>{{ $f->all_companies ? 'All companies' : $f->company_ids }}</td><td>{{ $f->stay_from }} – {{ $f->stay_to }}</td></tr>@endforeach</table></div>
@endsection
