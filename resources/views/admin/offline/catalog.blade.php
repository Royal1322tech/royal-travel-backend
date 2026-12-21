@extends('admin.layouts.app')
@section('title','Offline Deals')
@section('content')
@php
    $buttonBase = 'offline-action';
    $primaryButton = $buttonBase . ' offline-action-primary';
    $secondaryButton = $buttonBase . ' offline-action-secondary';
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
    .offline-catalog {
        --od-navy: #10254b;
        --od-navy-deep: #0c1e3b;
        --od-blue: #2563eb;
        --od-gold: #b7731e;
        --od-text: #1e293b;
        --od-muted: #64748b;
        --od-border: #e2e8f0;
        font-family: inherit;
        color: var(--od-text);
        min-width: 0;
        max-width: 100%;
    }
    .offline-catalog *, .offline-catalog *::before, .offline-catalog *::after { box-sizing: border-box; }
    .offline-catalog h1, .offline-catalog h2, .offline-catalog h3, .offline-catalog p { margin: 0; }
    .offline-catalog h1 { font-size: clamp(24px,3vw,30px); font-weight: 750; color: var(--od-navy); line-height: 1.2; }
    .offline-catalog h2 { font-size: 19px; font-weight: 700; color: var(--od-navy); line-height: 1.35; overflow-wrap: anywhere; }
    .offline-catalog h3 { font-size: 15px; font-weight: 700; color: var(--od-navy); margin-bottom: 12px; }
    .offline-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 24px; }
    .offline-header p { color: var(--od-muted); font-size: 14px; line-height: 1.6; margin-top: 7px; }
    .offline-card {
        background: #fff;
        border: 1px solid var(--od-border);
        border-radius: 16px;
        min-width: 0;
        padding: 22px;
        margin: 0 0 20px;
        box-shadow: 0 3px 12px rgba(15,23,42,.035);
        scroll-margin-top: 24px;
    }
    .offline-section-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
    .offline-section-head p { margin-top: 5px; }
    .offline-count { padding: 6px 11px; background: #edf3fb; color: #244a80; border-radius: 7px; font-size: 12px; font-weight: 700; white-space: nowrap; }
    .offline-grid { display: grid; grid-template-columns: minmax(0,1fr); gap: 20px; }
    .offline-grid > .offline-card { margin: 0; }
    .offline-panel-grid.offline-panel-readonly { grid-template-columns: minmax(0,1fr); }
    .offline-grid form, .offline-panel-grid > * { min-width: 0; }
    .offline-panel-grid { display: grid; grid-template-columns: minmax(240px,.85fr) minmax(0,1.6fr); gap: 22px; align-items: start; }
    .offline-form-panel { padding: 20px; border: 1px solid var(--od-border); border-radius: 12px; background: #f8fafc; min-width: 0; }
    .offline-fields { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 0 16px; min-width: 0; }
    .offline-full { grid-column: 1 / -1; min-width: 0; }
    .offline-form-footer { display: flex; align-items: center; justify-content: flex-end; gap: 10px; margin-top: 16px; border-top: 1px solid var(--od-border); padding-top: 16px; flex-wrap: wrap; }
    .offline-catalog label { display: block; color: #334155; font-size: 13px; font-weight: 650; line-height: 1.5; margin: 0 0 15px; min-width: 0; overflow-wrap: anywhere; }
    .offline-catalog input:not([type=hidden]), .offline-catalog textarea, .offline-catalog select {
        display: block; width: 100%; max-width: 100%; min-width: 0;
        min-height: 44px; padding: 10px 12px; margin-top: 7px;
        border: 1px solid #cbd5e1; border-radius: 9px;
        background: white; color: #17243b; font: inherit; font-weight: 400;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .offline-catalog select[multiple] { min-height: 115px; padding: 6px; }
    .offline-catalog select[multiple] option { padding: 6px; border-radius: 4px; }
    .offline-catalog textarea { min-height: 112px; resize: vertical; }
    .offline-catalog input[type=file] { padding: 8px; font-size: 12px; }
    .offline-catalog input[type=file]::file-selector-button { padding: 8px 12px; border: 0; border-radius: 6px; color: var(--od-navy); background: #eef2f7; font: inherit; font-weight: 650; cursor: pointer; }
    .offline-catalog :is(input,select,textarea):focus { border-color: #5b85c5; outline: none; box-shadow: 0 0 0 3px rgba(37,99,235,.13); }
    .offline-catalog :is(a,button,input,select,textarea):focus-visible { outline: 2px solid #4b88db; outline-offset: 3px; }
    .offline-catalog [aria-invalid=true] { border-color: #dc2626; }
    .offline-catalog .offline-action {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        min-height: 44px; max-width: 100%; padding: 10px 18px; border: 1px solid transparent;
        border-radius: 9px; font: inherit; font-size: 13px; font-weight: 700;
        text-align: center; line-height: 1.35; text-decoration: none; cursor: pointer;
        transition: background .15s ease, border-color .15s ease; overflow-wrap: anywhere;
    }
    .offline-action-primary { background: var(--od-navy); color: #fff; }
    .offline-action-primary:hover { background: #1d3b67; color: #fff; }
    .offline-action-secondary { background: #fff; border-color: #cbd5e1 !important; color: var(--od-navy); }
    .offline-action-secondary:hover { background: #edf3fb; }
    .offline-catalog .offline-link { display: inline-flex; align-items: center; color: #1d4ed8; font-size: 13px; font-weight: 650; line-height: 1.4; min-height: 36px; text-decoration: none; overflow-wrap: anywhere; }
    .offline-catalog .offline-link:hover { text-decoration: underline; }
    .offline-help { color: var(--od-muted); font-size: 13px; line-height: 1.65; margin: 0 0 14px !important; overflow-wrap: anywhere; }
    .offline-table { overflow-x: auto; max-width: 100%; border: 1px solid var(--od-border); border-radius: 11px; }
    .offline-catalog table { width: 100%; border-collapse: collapse; text-align: start; min-width: 540px; }
    .offline-catalog th { background: #f1f5f9; padding: 13px 14px; color: #475569; font-size: 12px; font-weight: 700; white-space: nowrap; text-align: start; }
    .offline-catalog td { padding: 13px 14px; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #334155; vertical-align: middle; text-align: start; }
    .offline-catalog tr:last-child td { border-bottom: 0; }
    .offline-catalog tbody tr:hover { background: #f8faff; }
    .offline-catalog tr.offline-selected { background: #eff6ff; }
    .offline-property-name { color: var(--od-navy); font-weight: 700; }
    .offline-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; font-size: 11px; font-weight: 700; border-radius: 7px; white-space: nowrap; }
    .offline-badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .offline-badge-published { color: #166534; background: #dcfce7; }
    .offline-badge-unpublished { color: #92400e; background: #fef3c7; }
    .offline-badge-info { color: #1e40af; background: #dbeafe; }
    .offline-kind { font-size: 12px; font-weight: 650; padding: 5px 9px; border-radius: 6px; background: #f1f5f9; color: #475569; white-space: nowrap; }
    .offline-stock { font-variant-numeric: tabular-nums; font-weight: 700; }
    .offline-manage { padding: 21px 23px; border: 0; background: linear-gradient(120deg,#10254b,#19365e); color: #fff; }
    .offline-manage h2 { color: #fff; margin-bottom: 7px; }
    .offline-manage .offline-help { color: #dbeafe; margin-bottom: 15px !important; }
    .offline-links { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .offline-manage .offline-links .offline-link { min-height: 40px; border: 1px solid rgba(255,255,255,.25); background: rgba(255,255,255,.08); color: #fff; border-radius: 8px; padding: 8px 12px; text-decoration: none; }
    .offline-manage .offline-links .offline-link:hover { background: rgba(255,255,255,.18); }
    .offline-list { display: flex; flex-direction: column; gap: 9px; }
    .offline-list-item { min-width: 0; display: flex; flex-direction: column; align-items: flex-start; padding: 13px 14px; border: 1px solid var(--od-border); background: #fff; border-radius: 10px; gap: 6px; }
    .offline-list-item.offline-selected { border-color: #8ab3ea; background: #eff6ff; }
    .offline-list-item .offline-link { min-height: 26px; font-size: 14px; }
    .offline-list-meta { font-size: 12px; line-height: 1.5; color: var(--od-muted); overflow-wrap: anywhere; }
    .offline-list-action { margin-top: 12px; }
    .offline-empty { padding: 24px 14px; text-align: center; border: 1px dashed #cbd5e1; border-radius: 11px; background: #f8fafc; color: #475569; font-size: 13px; line-height: 1.65; }
    .offline-notice,.offline-errors { padding: 15px 17px; border-radius: 10px; margin: 0 0 20px; font-size: 13px; line-height: 1.6; }
    .offline-notice { border: 1px solid #bbf7d0; background: #f0fdf4; color: #166534; }
    .offline-errors { border: 1px solid #fecaca; background: #fef2f2; color: #991b1b; }
    .offline-errors ul { padding-inline-start: 22px; margin-block: 8px; }
    .offline-error { display: block; margin-top: 5px; color: #b91c1c; font-size: 12px; font-weight: 500; }
    .offline-catalog fieldset { min-width: 0; border: 1px solid var(--od-border); border-radius: 12px; background: #fff; padding: 14px; margin: 0 0 14px; }
    .offline-catalog legend { color: var(--od-navy); font-weight: 700; font-size: 13px; padding: 0 8px; }
    .offline-tier-row { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 0 12px; padding: 12px; border: 1px solid var(--od-border); border-radius: 9px; background: #f8fafc; margin-bottom: 10px; }
    .offline-tier-row > .offline-action { align-self: end; margin-bottom: 15px; }
    .offline-calendar-layout { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); align-items: start; gap: 16px; margin-bottom: 24px; }
    .offline-catalog .offline-saved-days { margin: 22px 0 12px; }
    .offline-photos { display: grid; grid-template-columns: repeat(auto-fill,minmax(min(140px,100%),1fr)); gap: 12px; align-content: start; }
    .offline-photos a { display: block; aspect-ratio: 4 / 3; border: 1px solid var(--od-border); border-radius: 12px; overflow: hidden; background: #f1f5f9; }
    .offline-photos a:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
    .offline-photos img { width: 100%; height: 100%; display: block; object-fit: contain; }
    @media (max-width: 1050px) {
        .offline-panel-grid { grid-template-columns: minmax(0,1fr); gap: 16px; }
        .offline-calendar-layout { grid-template-columns: minmax(0,1fr); }
    }
    @media (max-width: 760px) {
        .offline-card, .offline-manage { padding: 17px; border-radius: 13px; }
        .offline-form-panel { padding: 15px; }
        .offline-fields, .offline-tier-row { grid-template-columns: minmax(0,1fr); }
        .offline-form-footer { justify-content: stretch; }
        .offline-form-footer .offline-action, .offline-tier-row .offline-action { flex: 1 1 100%; width: 100%; }
        .offline-photos { grid-template-columns: repeat(auto-fill,minmax(min(124px,100%),1fr)); }
    }
    @media (max-width: 600px) {
        .offline-header { align-items: stretch; }
        .offline-header > .offline-action { width: 100%; }
        .offline-manage .offline-link { flex: 1 1 calc(50% - 8px); justify-content: center; text-align: center; }
        .offline-table { background: #f8fafc; padding: 8px; border-radius: 10px; }
        .offline-catalog table, .offline-catalog tbody, .offline-catalog tr, .offline-catalog td { display: block; width: 100%; min-width: 0; }
        .offline-catalog table thead { position: absolute; height: 1px; width: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        .offline-catalog tbody tr { border: 1px solid var(--od-border); background: white; border-radius: 9px; padding: 8px 12px; margin-bottom: 8px; }
        .offline-catalog tbody tr:last-child { margin-bottom: 0; }
        .offline-catalog td { display: grid; grid-template-columns: minmax(80px,.85fr) minmax(0,1.2fr); align-items: center; gap: 8px; border: 0; padding: 7px 0; overflow-wrap: anywhere; }
        .offline-catalog td::before { content: attr(data-label); font-weight: 650; color: #64748b; font-size: 11px; }
        .offline-catalog td .offline-badge,.offline-catalog td .offline-kind { justify-self: start; }
        .offline-catalog td.offline-empty { display: block; }
        .offline-catalog td.offline-empty::before { content: none; }
    }
    @media (prefers-reduced-motion: reduce) {
        .offline-catalog * { transition: none !important; }
    }
</style>
<div class="offline-catalog">
<div class="offline-header"><div><h1>Offline Deals</h1><p>Manage contracted hotels and apartments, room types, offers and nightly stock.</p></div>
@if($canManage)<a class="{{ $primaryButton }}" href="{{ route('admin.offline.index') }}#property-form">Add Hotel / Apartment</a>@endif</div>
@if(session('success'))<div class="offline-notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="offline-errors" role="alert" tabindex="-1"><strong>Not saved. Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><p>Your entered values are retained. Please reselect a photo if its upload failed.</p></div>@endif
<section class="offline-card" aria-label="Hotels and apartments">
<div class="offline-section-head">
    <div>
        <h2>Hotels &amp; Apartments</h2>
        <p class="offline-help">Only published, eligible offers appear to B2B customers.</p>
    </div>
    <span class="offline-count">{{ $properties->count() }} listed properties</span>
</div>
@if($properties->isEmpty())<div class="offline-empty">No properties saved yet.@if($canManage) Use Add Hotel / Apartment to start.@endif</div>@else
<div class="offline-table" role="region" aria-label="Property directory" tabindex="0"><table><thead><tr><th scope="col">Property name</th><th scope="col">Property type</th><th scope="col">Publication</th><th scope="col">Action</th></tr></thead><tbody>
@foreach($properties as $p)
<tr class="{{ ($selectedProperty->id ?? null) === $p->id ? 'offline-selected' : '' }}">
    <td data-label="Name"><span class="offline-property-name">{{ $p->name_en }}</span></td>
    <td data-label="Kind"><span class="offline-kind">{{ ucfirst($p->kind) }}</span></td>
    <td data-label="Publication"><span class="offline-badge {{ $p->published ? 'offline-badge-published' : 'offline-badge-unpublished' }}">{{ $p->published ? 'Published' : 'Unpublished' }}</span></td>
    <td data-label="Action"><a class="offline-link" href="{{ route('admin.offline.index',['property'=>$p->id]) }}" aria-label="{{ ($canManage ? 'Manage ' : 'View ') . $p->name_en }}">{{ $canManage ? 'Edit / Manage' : 'View' }} {{ $p->name_en }}</a></td>
</tr>
@endforeach
</tbody></table></div>@endif
</section>
@if($selectedProperty)
<section class="offline-card offline-manage">
    <h2>Managing: {{ $selectedProperty->name }}</h2>
    <p class="offline-help">Property management</p>
    <nav class="offline-links" aria-label="Property setup">
        @if($canManage)<a class="offline-link" href="#property-form">Property details</a>@endif
        <a class="offline-link" href="#room-form">Room types</a>
        <a class="offline-link" href="#offer-form">Offers</a>
        <a class="offline-link" href="#calendar-form">Rates &amp; inventory</a>
        <a class="offline-link" href="#photo-form">Photos</a>
    </nav>
</section>
@endif
<div class="offline-grid">
@if($canManage)
<form class="offline-card" id="property-form" method="POST" action="{{ route('admin.offline.property') }}">@csrf
<input type="hidden" name="_form" value="property"><input type="hidden" name="id" value="{{ $value('property','id',$selectedProperty->id??null) }}">
<div class="offline-section-head">
    <div>
        <h2>{{ $selectedProperty ? 'Property Details' : 'Add Hotel / Apartment' }}</h2>
        <p class="offline-help">Save a property before setting up its rooms, offers and photos. Required fields are marked *.</p>
    </div>
    @if($selectedProperty)<span class="offline-badge {{ $selectedProperty->published ? 'offline-badge-published' : 'offline-badge-unpublished' }}">{{ $selectedProperty->published ? 'Published' : 'Unpublished' }}</span>@endif
</div>
<div class="offline-fields">
@include('admin.offline.field',['form'=>'property','field'=>'name','label'=>'Name','default'=>$selectedProperty->name??null,'required'=>true,'maxlength'=>255])
<label>Kind *<select name="kind">@foreach(['hotel'=>'Hotel','apartment'=>'Apartment'] as $k=>$label)<option value="{{ $k }}" @selected($value('property','kind',$selectedProperty->kind??'hotel')===$k)>{{ $label }}</option>@endforeach</select></label>
@include('admin.offline.field',['form'=>'property','field'=>'address','label'=>'Address','default'=>$selectedProperty->address??null,'required'=>true,'maxlength'=>1000])
@include('admin.offline.field',['form'=>'property','field'=>'latitude','label'=>'Latitude','default'=>$selectedProperty->latitude??null,'required'=>true,'type'=>'number','step'=>'any','min'=>-90,'max'=>90])
@include('admin.offline.field',['form'=>'property','field'=>'longitude','label'=>'Longitude','default'=>$selectedProperty->longitude??null,'required'=>true,'type'=>'number','step'=>'any','min'=>-180,'max'=>180])
@include('admin.offline.field',['form'=>'property','field'=>'timezone','label'=>'Timezone (IANA, e.g. Asia/Dubai)','default'=>$selectedProperty->timezone??null,'required'=>true,'list'=>'offline-timezones'])
<datalist id="offline-timezones">@foreach(\DateTimeZone::listIdentifiers() as $zone)<option value="{{ $zone }}"></option>@endforeach</datalist>
<label class="offline-full">Description<textarea name="description" maxlength="5000">{{ $value('property','description',$selectedProperty->description??null) }}</textarea></label>
@include('admin.offline.field',['form'=>'property','field'=>'phone','label'=>'Phone','default'=>$selectedProperty->phone??null,'maxlength'=>40])
@include('admin.offline.field',['form'=>'property','field'=>'stars','label'=>'Stars (0–5)','default'=>$selectedProperty->stars??0,'required'=>true,'type'=>'number','min'=>0,'max'=>5])
<label>Published<select name="published">@foreach([0=>'No — editable by Admin only',1=>'Yes'] as $v=>$label)<option value="{{ $v }}" @selected((int)$value('property','published',$selectedProperty->published??0)===$v)>{{ $label }}</option>@endforeach</select></label>
</div>
<div class="offline-form-footer"><button type="submit" class="{{ $primaryButton }}">Save Hotel / Apartment</button></div>
</form>
@endif
@if($selectedProperty)
<section class="offline-card" id="room-form">
<div class="offline-section-head">
    <h2>Room Types</h2><span class="offline-count">{{ $rooms->count() }} rooms</span>
</div>
<div class="offline-panel-grid {{ $canManage ? '' : 'offline-panel-readonly' }}">
    <div>
        <div class="offline-list">
        @forelse($rooms as $r)
            <div class="offline-list-item {{ ($selectedRoom->id ?? null) === $r->id ? 'offline-selected' : '' }}">
                <a class="offline-link" href="{{ route('admin.offline.index',$context+['room'=>$r->id]) }}#room-form">{{ $r->name }}</a>
                <span class="offline-list-meta">{{ $r->max_adults }} adults / {{ $r->max_children }} children</span>
            </div>
        @empty
            <div class="offline-empty">No room types yet.</div>
        @endforelse
        </div>
        @if($canManage)<a class="{{ $secondaryButton }} offline-list-action" href="{{ route('admin.offline.index',$context) }}#room-form">+ Add room type</a>@endif
    </div>
@if($canManage)
<form class="offline-form-panel" method="POST" action="{{ route('admin.offline.room') }}">@csrf<input type="hidden" name="_form" value="room"><input type="hidden" name="id" value="{{ $value('room','id',$selectedRoom->id??null) }}">
<h3>{{ $selectedRoom ? 'Edit '.$selectedRoom->name : 'New room type' }}</h3>
<div class="offline-fields">
<label>Property<select name="property_id"><option value="{{ $selectedProperty->id }}" selected>{{ $selectedProperty->name }}</option></select></label>
@include('admin.offline.field',['form'=>'room','field'=>'name','label'=>'Room name','default'=>$selectedRoom->name??null,'required'=>true,'maxlength'=>255])
@include('admin.offline.field',['form'=>'room','field'=>'max_adults','label'=>'Maximum adults','default'=>$selectedRoom->max_adults??2,'required'=>true,'type'=>'number','min'=>1,'max'=>10])
@include('admin.offline.field',['form'=>'room','field'=>'max_children','label'=>'Maximum children','default'=>$selectedRoom->max_children??0,'required'=>true,'type'=>'number','min'=>0,'max'=>6])
@include('admin.offline.field',['form'=>'room','field'=>'max_child_age','label'=>'Maximum child age','default'=>$selectedRoom->max_child_age??17,'required'=>true,'type'=>'number','min'=>0,'max'=>17])
</div>
<div class="offline-form-footer"><button type="submit" class="{{ $primaryButton }}">Save room type</button></div>
</form>
@endif
</div>
</section>
<section class="offline-card" id="offer-form">
<div class="offline-section-head">
    <h2>Offers &amp; Contracts</h2><span class="offline-count">{{ $offers->count() }} offers</span>
</div>
<div class="offline-panel-grid {{ $canManage ? '' : 'offline-panel-readonly' }}">
    <div>
        <div class="offline-list">
        @forelse($offers as $f)
            <div class="offline-list-item {{ ($selectedOffer->id ?? null) === $f->id ? 'offline-selected' : '' }}">
                <a class="offline-link" href="{{ route('admin.offline.index',$context+['offer'=>$f->id]) }}#offer-form">{{ $f->room_name }} · {{ ucfirst($f->board) }}</a>
                <span class="offline-badge {{ $f->published ? 'offline-badge-published' : 'offline-badge-unpublished' }}">{{ $f->published ? 'Published' : 'Unpublished' }}</span>
                <span class="offline-list-meta">{{ $f->stay_from }} – {{ $f->stay_to }}</span>
            </div>
        @empty
            <div class="offline-empty">No offers saved.</div>
        @endforelse
        </div>
        @if(!$rooms->isEmpty() && $canManage)
            <a class="{{ $secondaryButton }} offline-list-action" href="{{ route('admin.offline.index',$context+array_filter(['room'=>$selectedRoom->id??null])) }}#offer-form">+ Add offer</a>
        @endif
    </div>
@if($rooms->isEmpty())
    <div class="offline-empty">Save a room type first to add an offer.</div>
@elseif($canManage)
<form class="offline-form-panel" method="POST" action="{{ route('admin.offline.offer') }}">@csrf<input type="hidden" name="_form" value="offer"><input type="hidden" name="id" value="{{ $value('offer','id',$selectedOffer->id??null) }}"><h3>{{ $selectedOffer?'Edit offer':'New offer' }}</h3>
<div class="offline-fields">
<label>Room *<select name="room_id" required>@foreach($rooms as $r)<option value="{{ $r->id }}" @selected($value('offer','room_id',$selectedOffer->room_id??$selectedRoom->id??null)===$r->id)>{{ $r->name }}</option>@endforeach</select></label>
<label>Board<select name="board">@foreach(['nomeal','breakfast','halfboard','fullboard','allinclusive'] as $board)<option value="{{ $board }}" @selected($value('offer','board',$selectedOffer->board??'nomeal')===$board)>{{ $board }}</option>@endforeach</select></label>
@foreach(['sell_from'=>'Bookable from','sell_to'=>'Bookable until','stay_from'=>'First check-in','stay_to'=>'Last checkout'] as $field=>$label)
@include('admin.offline.field',['form'=>'offer','field'=>$field,'label'=>$label,'default'=>$selectedOffer->$field??null,'required'=>true,'type'=>'date'])
@endforeach
<label>Published<select name="published">@foreach([0=>'No',1=>'Yes'] as $v=>$label)<option value="{{ $v }}" @selected((int)$value('offer','published',$selectedOffer->published??0)===$v)>{{ $label }}</option>@endforeach</select></label>
<label>Audience<select name="all_companies">@foreach([1=>'All companies',0=>'Selected companies'] as $v=>$label)<option value="{{ $v }}" @selected((int)$value('offer','all_companies',$selectedOffer->all_companies??1)===$v)>{{ $label }}</option>@endforeach</select></label>
<label class="offline-full">Selected companies (only for selected audience)<select name="company_ids[]" multiple size="4">@foreach($companies as $company)<option value="{{ $company->id }}" @selected(in_array($company->id,$companyIds,true))>{{ $company->legal_name }}</option>@endforeach</select></label>
<label class="offline-full">Private contract free-cancellation cutoff (include timezone offset)<input name="policy[contract_deadline]" placeholder="2027-01-06T12:00:00+04:00" value="{{ $offerPolicy['contract_deadline']??null }}"></label>
<label class="offline-full">Public cancellation terms *<textarea name="policy[public_terms]" required maxlength="3000">{{ $offerPolicy['public_terms']??null }}</textarea></label>
</div>
<p class="offline-help">Contract timestamps use {{ $selectedProperty->timezone }} unless an offset is supplied. Customers see only the Royal deadline. Net penalties do not automatically allocate markups.</p>
<fieldset><legend>Contract penalty tiers</legend><div id="offline-tiers"></div><button type="button" id="offline-add-tier" class="{{ $secondaryButton }}">Add penalty tier</button><input type="hidden" name="empty_tiers" value="1"></fieldset>
<script>
(()=>{let index=0;const rows=document.getElementById('offline-tiers');function add(tier={}){const row=document.createElement('div');row.className='offline-tier-row';const i=index++;for(const [field,label] of [['start_at','Start timestamp, blank = unbounded'],['end_at','End timestamp, blank = unbounded'],['penalty_cents','Contract penalty in USD cents']]){const wrapper=document.createElement('label');wrapper.textContent=label;const input=document.createElement('input');input.name='policy[tiers]['+i+']['+field+']';input.value=tier[field]??'';if(field==='penalty_cents'){input.type='number';input.min=0;input.max=100000000;input.required=true;}wrapper.append(input);row.append(wrapper);}const remove=document.createElement('button');remove.type='button';remove.className=@json($secondaryButton);remove.textContent='Remove tier';remove.onclick=()=>row.remove();row.append(remove);rows.append(row);}const existing=@json($offerPolicy['tiers']??[]);existing.forEach(add);document.getElementById('offline-add-tier').onclick=()=>add();})();
</script>
<div class="offline-form-footer"><button type="submit" class="{{ $primaryButton }}">Save offer</button></div>
</form>
@endif
</div>
</section>
<section class="offline-card" id="calendar-form">
<div class="offline-section-head"><div><h2>Nightly Rates &amp; Inventory</h2><p class="offline-help">Contracted NET USD cents per room/night. Stock is shared by all offers for a room type. Pending bookings do not reserve rooms. Prices shown to B2B apply existing markups once.</p></div></div>
@if($offers->isEmpty())
    <div class="offline-empty">Save an offer first to add nightly cost and stock.</div>
@elseif($canManage)
<div class="offline-calendar-layout">
<form class="offline-form-panel" method="GET" action="{{ route('admin.offline.index') }}#calendar-form">
<h3>Load existing day</h3>
<input type="hidden" name="property" value="{{ $selectedProperty->id }}">
<label>Load offer / date<select name="offer" required>@foreach($offers as $f)<option value="{{ $f->id }}" @selected(($selectedOffer->id??null)===$f->id)>{{ $f->room_name }} · {{ $f->board }}</option>@endforeach</select></label>
<label>Date to load<input type="date" name="date" required value="{{ request('date') }}"></label><button class="{{ $secondaryButton }}" type="submit">Load day</button>
<p class="offline-help" style="margin-top:12px!important">Load a date before editing existing stock or adding a price for another offer sharing that room.</p>
<a class="offline-link" href="{{ route('admin.offline.index',$context+array_filter(['offer'=>$selectedOffer->id??null])) }}#calendar-form">+ Add another date</a>
</form>
<form class="offline-form-panel" method="POST" action="{{ route('admin.offline.calendar') }}">@csrf<input type="hidden" name="_form" value="calendar">
<h3>{{ $selectedDay ? 'Edit nightly rate & stock' : 'Set nightly rate & stock' }}</h3>
<div class="offline-fields">
<label>Offer *<select name="offer_id" required>@foreach($offers as $f)<option value="{{ $f->id }}" @selected($value('calendar','offer_id',$selectedOffer->id??null)===$f->id)>{{ $f->room_name }} · {{ $f->board }}</option>@endforeach</select></label>
@include('admin.offline.field',['form'=>'calendar','field'=>'date','label'=>'Stay date','default'=>$selectedDay->date??request('date'),'required'=>true,'type'=>'date'])
@include('admin.offline.field',['form'=>'calendar','field'=>'net_cents','label'=>'Net USD cents per room/night','default'=>$selectedDay->net_cents??null,'required'=>true,'type'=>'number','min'=>1,'max'=>100000000])
<input type="hidden" name="expected_remaining" value="{{ $value('calendar','expected_remaining',$selectedDay->remaining??null) }}">
<p class="offline-help offline-full">{{ $selectedDay ? 'Editing saved day. Current remaining: '.$selectedDay->remaining : 'New day. Use Edit day below when changing existing stock.' }}</p>
@include('admin.offline.field',['form'=>'calendar','field'=>'remaining','label'=>'New remaining rooms','default'=>$selectedDay->remaining??null,'required'=>true,'type'=>'number','min'=>0,'max'=>10000])
@include('admin.offline.field',['form'=>'calendar','field'=>'reason','label'=>'Reason','required'=>true,'maxlength'=>1000])
</div>
<div class="offline-form-footer"><button type="submit" class="{{ $primaryButton }}">Save day</button></div>
</form>
</div>
@endif
<h3 class="offline-saved-days">Saved Days <span class="offline-count">First 200</span></h3>
<div class="offline-table" role="region" aria-label="Saved nightly rates and inventory" tabindex="0">
<table><thead><tr>
    <th scope="col">Room / board</th><th scope="col">Date</th>
    <th scope="col">Net USD cents</th><th scope="col">Remaining</th><th scope="col">Action</th>
</tr></thead><tbody>
@forelse($calendar as $day)
<tr>
    <td data-label="Room / board"><span class="offline-property-name">{{ $day->name }} / {{ $day->board }}</span></td>
    <td data-label="Date">{{ $day->date }}</td>
    <td data-label="Net cents"><span class="offline-stock">{{ $day->net_cents }}</span></td>
    <td data-label="Remaining"><span class="offline-badge {{ $day->remaining > 0 ? 'offline-badge-published' : 'offline-badge-unpublished' }}">{{ $day->remaining }} rooms</span></td>
    <td data-label="Action"><a class="offline-link" href="{{ route('admin.offline.index',$context+['offer'=>$day->offer_id,'date'=>$day->date]) }}#calendar-form">Edit day</a></td>
</tr>
@empty
<tr><td colspan="5" class="offline-empty" style="text-align:center">No saved nightly rates or stock.</td></tr>
@endforelse
</tbody></table>
</div>
</section>
<section class="offline-card" id="photo-form">
<div class="offline-section-head"><h2>Property Photos</h2><span class="offline-count">{{ $photos->count() }} photos</span></div>
<div class="offline-panel-grid {{ $canManage ? '' : 'offline-panel-readonly' }}">
@if($canManage)
<form class="offline-form-panel" method="POST" enctype="multipart/form-data" action="{{ route('admin.offline.upload') }}">
<h3>Upload photo</h3>@csrf<input type="hidden" name="_form" value="upload">
<label>Property<select name="property_id"><option value="{{ $selectedProperty->id }}">{{ $selectedProperty->name }}</option></select></label>
<label>Photo *<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label><p class="offline-help">JPEG, PNG or WebP; up to 5 MiB and 4000 × 4000 pixels. Private storage.</p><div class="offline-form-footer"><button type="submit" class="{{ $primaryButton }}">Upload photo</button></div>
</form>
@endif
<div class="offline-photos">
    @forelse($photos as $photo)
        <a href="{{ route('admin.offline.photo',$photo->id) }}" aria-label="View {{ $selectedProperty->name }} photo">
            <img src="{{ route('admin.offline.photo',$photo->id) }}" alt="{{ $selectedProperty->name }} photo" loading="lazy" decoding="async">
        </a>
    @empty
        <div class="offline-empty offline-full">No photos uploaded.</div>
    @endforelse
</div>
</div>
</section>
@endif
</div></div>
@endsection
