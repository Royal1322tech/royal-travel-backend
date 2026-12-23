@extends('admin.transportation.layout')
@section('title',$app?'Edit Partner':'New Partner Application')
@section('transportation-breadcrumb',$app?'Edit Partner':'New Application')
@php $chosen=old('partner_type',$type); @endphp
@section('transportation-content')
<div class="tr-head"><div><h1>{{ $app?'Edit partner':'New partner application' }}</h1><p>Register an individual owner or agency. Vehicles and drivers will be added to this application.</p></div><a class="tr-btn" href="{{ $app?route('admin.transportation.applications.show',$app->id):route('admin.transportation.applications.index') }}">Back to applications</a></div>
<form method="POST" action="{{ $app?route('admin.transportation.partner.update',$app->id):route('admin.transportation.applications.store') }}">@csrf @if($app)@method('PUT')@endif
<div class="tr-card"><h2>Partner type</h2>
@if($app)<input type="hidden" name="partner_type" value="{{ $type }}"><p class="tr-muted">{{ ucfirst($type) }} — fixed for this application</p>
@else<div class="tr-form-type"><label class="tr-type-option"><input type="radio" name="partner_type" value="individual" @checked($chosen==='individual')> Individual owner</label><label class="tr-type-option"><input type="radio" name="partner_type" value="company" @checked($chosen==='company')> Agency / company</label></div>@endif
<div class="tr-grid three">
@include('admin.transportation.field',['name'=>'company_name','label'=>'Owner / agency display name','value'=>$partner?->company_name,'required'=>true])
@include('admin.transportation.field',['name'=>'phone','label'=>'Contact phone','value'=>$partner?->phone,'required'=>true])
@include('admin.transportation.field',['name'=>'email','label'=>'Email','inputType'=>'email','value'=>$partner?->email,'required'=>true])
@include('admin.transportation.field',['name'=>'whatsapp','label'=>'WhatsApp','value'=>$partner?->whatsapp])
</div></div>
<div class="tr-card"><h2>Location & service coverage</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'country_code','label'=>'Country code (ISO 2)','value'=>$partner?->country_code??'EG','required'=>true,'placeholder'=>'EG, SA'])
@include('admin.transportation.field',['name'=>'region','label'=>'Region / governorate','value'=>$partner?->region,'required'=>true])
@include('admin.transportation.field',['name'=>'city','label'=>'City','value'=>$partner?->city,'required'=>true])
@include('admin.transportation.field',['name'=>'address','label'=>'Detailed address','inputType'=>'textarea','value'=>$partner?->address,'full'=>true,'required'=>true])
@include('admin.transportation.field',['name'=>'latitude','label'=>'Latitude','inputType'=>'number','step'=>'0.0000001','value'=>$partner?->latitude,'min'=>-90,'max'=>90])
@include('admin.transportation.field',['name'=>'longitude','label'=>'Longitude','inputType'=>'number','step'=>'0.0000001','value'=>$partner?->longitude,'min'=>-180,'max'=>180])
</div><p class="tr-muted" style="margin-top:10px">The selected city is saved as the initial service coverage area. Coordinates can be recorded if available.</p></div>
<div class="tr-card" data-partner-type="individual"><h2>Individual owner information</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'nationality_code','label'=>'Nationality code','value'=>$partner?->nationality_code??'EG'])
@include('admin.transportation.field',['name'=>'date_of_birth','label'=>'Date of birth','inputType'=>'date','value'=>$partner?->date_of_birth?->format('Y-m-d')])
@include('admin.transportation.field',['name'=>'identity_type','label'=>'Identity type','options'=>['national_id'=>'National ID','passport'=>'Passport'],'value'=>$partner?->identity_type])
@include('admin.transportation.field',['name'=>'identity_number','label'=>'National ID / Passport number','sensitive'=>true,'hint'=>$app?'Leave blank to keep the stored number.':'Stored encrypted.'])
<label class="tr-check"><input type="checkbox" name="owner_is_driver" value="1" @checked(old('owner_is_driver',$partner?->owner_is_driver??false))> Owner is also the driver</label>
</div></div>
<div class="tr-card" data-partner-type="company"><h2>Agency / company information</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'legal_name','label'=>'Legal company name','value'=>$partner?->legal_name])
@include('admin.transportation.field',['name'=>'trade_name','label'=>'Trade name','value'=>$partner?->trade_name])
@include('admin.transportation.field',['name'=>'commercial_registration_number','label'=>'Commercial registration number','value'=>$partner?->commercial_registration_number])
@include('admin.transportation.field',['name'=>'tax_registration_number','label'=>'Tax registration number','sensitive'=>true,'hint'=>$app?'Leave blank to keep the stored number.':'Stored encrypted.'])
@include('admin.transportation.field',['name'=>'transportation_license_number','label'=>'Transportation licence number','value'=>$partner?->transportation_license_number])
@include('admin.transportation.field',['name'=>'representative_name','label'=>'Authorized representative','value'=>$partner?->representative_name])
@include('admin.transportation.field',['name'=>'representative_identity_number','label'=>'Representative ID number','sensitive'=>true,'hint'=>$app?'Leave blank to keep the stored number.':'Stored encrypted.'])
</div></div>
<div class="tr-form-footer"><span class="tr-muted">Identity and vehicle evidence are uploaded in the Documents tab.</span><button class="tr-btn primary">{{ $app?'Save changes':'Create draft & add vehicles →' }}</button></div>
</form>
@endsection
@push('scripts')
<script>
(() => {const inputs=Array.from(document.querySelectorAll('[name="partner_type"]'));const blocks=document.querySelectorAll('[data-partner-type]');const sync=()=>{const selected=inputs.find(x=>x.type==='hidden'||x.checked)?.value;blocks.forEach(block=>{const hide=block.dataset.partnerType!==selected;block.hidden=hide;block.querySelectorAll('input,select,textarea').forEach(el=>el.disabled=hide)})};inputs.forEach(el=>el.addEventListener('change',sync));sync()})();
</script>
@endpush
