@extends('admin.layouts.app')
@section('title','Offline Deals')
@section('content')
@php
    $buttonBase = 'offline-action inline-flex items-center justify-center rounded-xl px-6 py-3 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-[#B7731E] focus:ring-offset-2';
    $primaryButton = $buttonBase . ' bg-[#02143C] text-white hover:bg-[#092657]';
    $secondaryButton = $buttonBase . ' border border-[#02143C] text-[#02143C] hover:bg-[#02143C] hover:text-white';
    $canManage = app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(), 'offline_deals.manage');
    $value = fn ($form, $field, $default = null) => old('_form') === $form ? old($field, $default) : $default;
    $invalid = fn ($form, $field) => old('_form') === $form && $errors->has($field);
    $context = $selectedProperty ? ['property' => $selectedProperty->id] : [];
    $offerPolicy = $value('offer', 'policy', json_decode($selectedOffer->policy ?? '{}', true));
    $offerPolicy = is_array($offerPolicy) ? $offerPolicy : [];
    $companyIds = $value('offer', 'company_ids', json_decode($selectedOffer->company_ids ?? '[]', true));
    $companyIds = is_array($companyIds) ? $companyIds : array_filter(explode(',', $companyIds ?? ''));
@endphp
<style>
.offline-catalog h1{font-size:1.6rem;font-weight:700}.offline-catalog h2{font-size:1.15rem;font-weight:700;margin-bottom:12px}.offline-catalog h3{font-weight:600;margin:16px 0 8px}
.offline-card{background:white;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin-block:16px;min-width:0}
.offline-header,.offline-links{display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between}
.offline-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px;align-items:start}
.offline-grid form{min-width:0}.offline-catalog label{display:block;margin:12px 0}.offline-catalog input,.offline-catalog textarea,.offline-catalog select{display:block;max-width:100%;width:100%;border:1px solid #94a3b8;border-radius:6px;padding:10px;min-height:44px;background:white}
.offline-catalog input:focus,.offline-catalog select:focus,.offline-catalog textarea:focus{outline:2px solid #b7731e;outline-offset:2px}.offline-catalog textarea{min-height:110px}
.offline-catalog .offline-action{min-height:44px;max-width:100%;margin-block:8px}.offline-catalog a.offline-link{color:#092657;text-decoration:underline;display:inline-block;padding:10px 4px;min-height:44px}
.offline-catalog table{width:100%;text-align:start;border-collapse:collapse}.offline-catalog th,.offline-catalog td{padding:10px;border-bottom:1px solid #e2e8f0;text-align:start}.offline-table{overflow:auto}#calendar-form{grid-column:1/-1}
.offline-notice{padding:16px;border:1px solid #166534;border-radius:8px;background:#f0fdf4;color:#166534;margin:16px 0}.offline-errors{padding:16px;border:1px solid #b91c1c;border-radius:8px;background:#fef2f2;color:#991b1b;margin:16px 0}.offline-error{color:#b91c1c;font-size:.875rem}.offline-catalog [aria-invalid=true]{border-color:#b91c1c}
.offline-help{color:#475569;font-size:.875rem;margin:8px 0}.offline-photos{display:flex;flex-wrap:wrap;gap:12px}.offline-photos img{width:160px;height:120px;object-fit:contain}
@media(max-width:600px){.offline-catalog table thead{display:none}.offline-catalog table,.offline-catalog tbody,.offline-catalog tr,.offline-catalog td{display:block;width:100%}.offline-catalog tr{border-bottom:1px solid #cbd5e1;padding:8px 0}.offline-catalog td{border:0;overflow-wrap:anywhere;padding:6px 0}.offline-catalog td::before{content:attr(data-label);font-weight:600;display:inline-block;margin-inline-end:12px}}
@media(max-width:480px){.offline-catalog .offline-action{width:100%}.offline-card{padding:14px}.offline-header{align-items:stretch}}
</style>
<div class="offline-catalog">
<div class="offline-header"><div><h1>Offline Deals</h1><p>Manage contracted hotels and apartments, room types, offers and nightly stock.</p></div>
@if($canManage)<a class="{{ $primaryButton }}" href="{{ route('admin.offline.index') }}#property-form">Add Hotel / Apartment</a>@endif</div>
@if(session('success'))<div class="offline-notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="offline-errors" role="alert" tabindex="-1"><strong>Not saved. Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><p>Your entered values are retained. Please reselect a photo if its upload failed.</p></div>@endif
<section class="offline-card" aria-label="Hotels and apartments">
<h2>Hotels / Apartments</h2><p class="offline-help">Unpublished properties remain available here for editing. Only published, eligible offers appear to B2B customers.</p>
@if($properties->isEmpty())<p>No properties saved yet. Use Add Hotel / Apartment to start.</p>@else
<div class="offline-table"><table><thead><tr><th>Name</th><th>Kind</th><th>Publication</th><th>Action</th></tr></thead><tbody>
@foreach($properties as $p)<tr><td data-label="Name">{{ $p->name_en }}</td><td data-label="Kind">{{ ucfirst($p->kind) }}</td><td data-label="Publication">{{ $p->published ? 'Published' : 'Unpublished' }}</td><td data-label="Action"><a class="offline-link" href="{{ route('admin.offline.index',['property'=>$p->id]) }}">{{ $canManage ? 'Edit / Manage' : 'View' }} {{ $p->name_en }}</a></td></tr>@endforeach
</tbody></table></div>@endif
</section>
@if($selectedProperty)<section class="offline-card"><h2>Managing: {{ $selectedProperty->name }}</h2><nav class="offline-links" aria-label="Property setup"><a class="offline-link" href="#property-form">1. Hotel details</a><a class="offline-link" href="#room-form">2. Room types</a><a class="offline-link" href="#offer-form">3. Offers</a><a class="offline-link" href="#calendar-form">4. Nightly costs / stock</a><a class="offline-link" href="#photo-form">5. Photos</a></nav></section>@endif
<div class="offline-grid">
@if($canManage)
<form class="offline-card" id="property-form" method="POST" action="{{ route('admin.offline.property') }}">@csrf
<input type="hidden" name="_form" value="property"><input type="hidden" name="id" value="{{ $value('property','id',$selectedProperty->id??null) }}">
<h2>{{ $selectedProperty ? 'Edit Hotel / Apartment' : 'Add Hotel / Apartment' }}</h2>
<p class="offline-help">Fields marked * are required. Save the hotel first to unlock room, offer and photo setup.</p>
@include('admin.offline.field',['form'=>'property','field'=>'name','label'=>'Name','default'=>$selectedProperty->name??null,'required'=>true,'maxlength'=>255])
<label>Kind *<select name="kind">@foreach(['hotel'=>'Hotel','apartment'=>'Apartment'] as $k=>$label)<option value="{{ $k }}" @selected($value('property','kind',$selectedProperty->kind??'hotel')===$k)>{{ $label }}</option>@endforeach</select></label>
@include('admin.offline.field',['form'=>'property','field'=>'address','label'=>'Address','default'=>$selectedProperty->address??null,'required'=>true,'maxlength'=>1000])
@include('admin.offline.field',['form'=>'property','field'=>'latitude','label'=>'Latitude','default'=>$selectedProperty->latitude??null,'required'=>true,'type'=>'number','step'=>'any','min'=>-90,'max'=>90])
@include('admin.offline.field',['form'=>'property','field'=>'longitude','label'=>'Longitude','default'=>$selectedProperty->longitude??null,'required'=>true,'type'=>'number','step'=>'any','min'=>-180,'max'=>180])
@include('admin.offline.field',['form'=>'property','field'=>'timezone','label'=>'Timezone (IANA, e.g. Asia/Dubai)','default'=>$selectedProperty->timezone??null,'required'=>true,'list'=>'offline-timezones'])
<datalist id="offline-timezones">@foreach(\DateTimeZone::listIdentifiers() as $zone)<option value="{{ $zone }}"></option>@endforeach</datalist>
<label>Description<textarea name="description" maxlength="5000">{{ $value('property','description',$selectedProperty->description??null) }}</textarea></label>
@include('admin.offline.field',['form'=>'property','field'=>'phone','label'=>'Phone','default'=>$selectedProperty->phone??null,'maxlength'=>40])
@include('admin.offline.field',['form'=>'property','field'=>'stars','label'=>'Stars (0–5)','default'=>$selectedProperty->stars??0,'required'=>true,'type'=>'number','min'=>0,'max'=>5])
<label>Published<select name="published">@foreach([0=>'No — editable by Admin only',1=>'Yes'] as $v=>$label)<option value="{{ $v }}" @selected((int)$value('property','published',$selectedProperty->published??0)===$v)>{{ $label }}</option>@endforeach</select></label>
<button type="submit" class="{{ $primaryButton }}">Save Hotel / Apartment</button></form>
@endif
@if($selectedProperty)
<section class="offline-card" id="room-form"><h2>Room types — {{ $selectedProperty->name }}</h2>
@forelse($rooms as $r)<p><a class="offline-link" href="{{ route('admin.offline.index',$context+['room'=>$r->id]) }}#room-form">Edit {{ $r->name }}</a> · {{ $r->max_adults }} adults / {{ $r->max_children }} children</p>@empty<p>No room types yet.</p>@endforelse
@if($canManage)<a class="offline-link" href="{{ route('admin.offline.index',$context) }}#room-form">Add room type</a>
<form method="POST" action="{{ route('admin.offline.room') }}">@csrf<input type="hidden" name="_form" value="room"><input type="hidden" name="id" value="{{ $value('room','id',$selectedRoom->id??null) }}">
<h3>{{ $selectedRoom ? 'Edit '.$selectedRoom->name : 'New room type' }}</h3>
<label>Property<select name="property_id"><option value="{{ $selectedProperty->id }}" selected>{{ $selectedProperty->name }}</option></select></label>
@include('admin.offline.field',['form'=>'room','field'=>'name','label'=>'Room name','default'=>$selectedRoom->name??null,'required'=>true,'maxlength'=>255])
@include('admin.offline.field',['form'=>'room','field'=>'max_adults','label'=>'Maximum adults','default'=>$selectedRoom->max_adults??2,'required'=>true,'type'=>'number','min'=>1,'max'=>10])
@include('admin.offline.field',['form'=>'room','field'=>'max_children','label'=>'Maximum children','default'=>$selectedRoom->max_children??0,'required'=>true,'type'=>'number','min'=>0,'max'=>6])
@include('admin.offline.field',['form'=>'room','field'=>'max_child_age','label'=>'Maximum child age','default'=>$selectedRoom->max_child_age??17,'required'=>true,'type'=>'number','min'=>0,'max'=>17])
<button type="submit" class="{{ $primaryButton }}">Save room type</button></form>@endif
</section>
<section class="offline-card" id="offer-form"><h2>Offers</h2>
@forelse($offers as $f)<p><a class="offline-link" href="{{ route('admin.offline.index',$context+['offer'=>$f->id]) }}#offer-form">Edit {{ $f->room_name }} · {{ $f->board }}</a> · {{ $f->published?'Published':'Unpublished' }} · {{ $f->stay_from }} – {{ $f->stay_to }}</p>@empty<p>No offers saved.</p>@endforelse
@if($rooms->isEmpty())<p>Save a room type first to add an offer.</p>@elseif($canManage)
<a class="offline-link" href="{{ route('admin.offline.index',$context+array_filter(['room'=>$selectedRoom->id??null])) }}#offer-form">Add offer</a>
<form method="POST" action="{{ route('admin.offline.offer') }}">@csrf<input type="hidden" name="_form" value="offer"><input type="hidden" name="id" value="{{ $value('offer','id',$selectedOffer->id??null) }}"><h3>{{ $selectedOffer?'Edit offer':'New offer' }}</h3>
<label>Room *<select name="room_id" required>@foreach($rooms as $r)<option value="{{ $r->id }}" @selected($value('offer','room_id',$selectedOffer->room_id??$selectedRoom->id??null)===$r->id)>{{ $r->name }}</option>@endforeach</select></label>
<label>Board<select name="board">@foreach(['nomeal','breakfast','halfboard','fullboard','allinclusive'] as $board)<option value="{{ $board }}" @selected($value('offer','board',$selectedOffer->board??'nomeal')===$board)>{{ $board }}</option>@endforeach</select></label>
@foreach(['sell_from'=>'Bookable from','sell_to'=>'Bookable until','stay_from'=>'First check-in','stay_to'=>'Last checkout'] as $field=>$label)
@include('admin.offline.field',['form'=>'offer','field'=>$field,'label'=>$label,'default'=>$selectedOffer->$field??null,'required'=>true,'type'=>'date'])
@endforeach
<label>Published<select name="published">@foreach([0=>'No',1=>'Yes'] as $v=>$label)<option value="{{ $v }}" @selected((int)$value('offer','published',$selectedOffer->published??0)===$v)>{{ $label }}</option>@endforeach</select></label>
<label>Audience<select name="all_companies">@foreach([1=>'All companies',0=>'Selected companies'] as $v=>$label)<option value="{{ $v }}" @selected((int)$value('offer','all_companies',$selectedOffer->all_companies??1)===$v)>{{ $label }}</option>@endforeach</select></label>
<label>Selected companies (only for selected audience)<select name="company_ids[]" multiple size="4">@foreach($companies as $company)<option value="{{ $company->id }}" @selected(in_array($company->id,$companyIds,true))>{{ $company->legal_name }}</option>@endforeach</select></label>
<label>Private contract free-cancellation cutoff (include timezone offset)<input name="policy[contract_deadline]" placeholder="2027-01-06T12:00:00+04:00" value="{{ $offerPolicy['contract_deadline']??null }}"></label>
<label>Public cancellation terms *<textarea name="policy[public_terms]" required maxlength="3000">{{ $offerPolicy['public_terms']??null }}</textarea></label>
<p class="offline-help">Contract timestamps use {{ $selectedProperty->timezone }} unless an offset is supplied. Customers see only the Royal deadline. Net penalties do not automatically allocate markups.</p>
<fieldset><legend>Contract penalty tiers</legend><div id="offline-tiers"></div><button type="button" id="offline-add-tier" class="{{ $secondaryButton }}">Add penalty tier</button><input type="hidden" name="empty_tiers" value="1"></fieldset>
<script>
(()=>{let index=0;const rows=document.getElementById('offline-tiers');function add(tier={}){const row=document.createElement('div');const i=index++;for(const [field,label] of [['start_at','Start timestamp, blank = unbounded'],['end_at','End timestamp, blank = unbounded'],['penalty_cents','Contract penalty in USD cents']]){const wrapper=document.createElement('label');wrapper.textContent=label;const input=document.createElement('input');input.name='policy[tiers]['+i+']['+field+']';input.value=tier[field]??'';if(field==='penalty_cents'){input.type='number';input.min=0;input.max=100000000;input.required=true;}wrapper.append(input);row.append(wrapper);}const remove=document.createElement('button');remove.type='button';remove.className=@json($secondaryButton);remove.textContent='Remove tier';remove.onclick=()=>row.remove();row.append(remove);rows.append(row);}const existing=@json($offerPolicy['tiers']??[]);existing.forEach(add);document.getElementById('offline-add-tier').onclick=()=>add();})();
</script><button type="submit" class="{{ $primaryButton }}">Save offer</button></form>@endif
</section>
<section class="offline-card" id="calendar-form"><h2>Nightly costs / stock</h2><p class="offline-help">Contracted NET USD cents per room/night. Stock is shared by all offers for a room type. Pending bookings do not reserve rooms. Prices shown to B2B apply existing markups once.</p>
@if($offers->isEmpty())<p>Save an offer first to add nightly cost and stock.</p>@elseif($canManage)
<a class="offline-link" href="{{ route('admin.offline.index',$context+array_filter(['offer'=>$selectedOffer->id??null])) }}#calendar-form">Add another date</a>
<form method="GET" action="{{ route('admin.offline.index') }}#calendar-form">
<input type="hidden" name="property" value="{{ $selectedProperty->id }}">
<label>Load offer / date<select name="offer" required>@foreach($offers as $f)<option value="{{ $f->id }}" @selected(($selectedOffer->id??null)===$f->id)>{{ $f->room_name }} · {{ $f->board }}</option>@endforeach</select></label>
<label>Date to load<input type="date" name="date" required value="{{ request('date') }}"></label><button class="{{ $secondaryButton }}" type="submit">Load day</button>
<p class="offline-help">Load a date before editing existing stock or adding a price for another offer sharing that room.</p></form>
<form method="POST" action="{{ route('admin.offline.calendar') }}">@csrf<input type="hidden" name="_form" value="calendar">
<label>Offer *<select name="offer_id" required>@foreach($offers as $f)<option value="{{ $f->id }}" @selected($value('calendar','offer_id',$selectedOffer->id??null)===$f->id)>{{ $f->room_name }} · {{ $f->board }}</option>@endforeach</select></label>
@include('admin.offline.field',['form'=>'calendar','field'=>'date','label'=>'Stay date','default'=>$selectedDay->date??request('date'),'required'=>true,'type'=>'date'])
@include('admin.offline.field',['form'=>'calendar','field'=>'net_cents','label'=>'Net USD cents per room/night','default'=>$selectedDay->net_cents??null,'required'=>true,'type'=>'number','min'=>1,'max'=>100000000])
<input type="hidden" name="expected_remaining" value="{{ $value('calendar','expected_remaining',$selectedDay->remaining??null) }}">
<p class="offline-help">{{ $selectedDay ? 'Editing saved day. Current remaining: '.$selectedDay->remaining : 'New day. Use Edit day below when changing existing stock.' }}</p>
@include('admin.offline.field',['form'=>'calendar','field'=>'remaining','label'=>'New remaining rooms','default'=>$selectedDay->remaining??null,'required'=>true,'type'=>'number','min'=>0,'max'=>10000])
@include('admin.offline.field',['form'=>'calendar','field'=>'reason','label'=>'Reason','required'=>true,'maxlength'=>1000])
<button type="submit" class="{{ $primaryButton }}">Save day</button></form>@endif
<h3>Saved days (first 200)</h3><div class="offline-table"><table><thead><tr><th>Room / board</th><th>Date</th><th>Net cents</th><th>Remaining</th><th>Action</th></tr></thead><tbody>@foreach($calendar as $day)<tr><td data-label="Room / board">{{ $day->name }} / {{ $day->board }}</td><td data-label="Date">{{ $day->date }}</td><td data-label="Net cents">{{ $day->net_cents }}</td><td data-label="Remaining">{{ $day->remaining }}</td><td data-label="Action"><a class="offline-link" href="{{ route('admin.offline.index',$context+['offer'=>$day->offer_id,'date'=>$day->date]) }}#calendar-form">Edit day</a></td></tr>@endforeach</tbody></table></div>
</section>
<section class="offline-card" id="photo-form"><h2>Photos — {{ $selectedProperty->name }}</h2>
@if($canManage)<form method="POST" enctype="multipart/form-data" action="{{ route('admin.offline.upload') }}">@csrf<input type="hidden" name="_form" value="upload">
<label>Property<select name="property_id"><option value="{{ $selectedProperty->id }}">{{ $selectedProperty->name }}</option></select></label>
<label>Photo *<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label><p class="offline-help">JPEG, PNG or WebP; up to 5 MiB and 4000 × 4000 pixels. Private storage.</p><button type="submit" class="{{ $primaryButton }}">Upload</button></form>@endif
<div class="offline-photos">@forelse($photos as $photo)<a href="{{ route('admin.offline.photo',$photo->id) }}"><img src="{{ route('admin.offline.photo',$photo->id) }}" alt="{{ $selectedProperty->name }} photo"></a>@empty<p>No photos uploaded.</p>@endforelse</div>
</section>
@endif
</div></div>
@endsection
