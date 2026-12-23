@extends('admin.transportation.layout')
@section('title',$driver?'Edit Driver':'Add Driver')
@section('transportation-breadcrumb',$driver?'Edit Driver':'Add Driver')
@section('transportation-content')
<div class="tr-head"><div><h1>{{ $driver?'Edit driver':'Add driver' }}</h1><p>{{ $app->partner->company_name }} · {{ $app->application_no }}</p></div><a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>'drivers']) }}">Back to drivers</a></div>
<form method="POST" action="{{ $driver?route('admin.transportation.drivers.update',[$app->id,$driver->id]):route('admin.transportation.drivers.store',$app->id) }}">@csrf @if($driver)@method('PUT')@endif
@if($app->partner->partner_type?->value==='individual' && $app->partner->owner_is_driver)
<div class="tr-card"><h2>Driver relationship</h2><label class="tr-check"><input id="tr-owner-driver" type="checkbox" name="is_partner_owner" value="1" @checked(old('is_partner_owner',$driver?->is_partner_owner??true))> This driver is the vehicle owner</label><p class="tr-muted" style="margin-top:8px">The owner's verified personal identity is reused; enter the specific driving licence and emergency contact below.</p></div>
@endif
<div class="tr-card" id="tr-driver-personal"><h2>Personal information</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'full_name','label'=>'Full name','value'=>$driver?->full_name])
@include('admin.transportation.field',['name'=>'phone','label'=>'Phone','value'=>$driver?->phone])
@include('admin.transportation.field',['name'=>'email','label'=>'Email','inputType'=>'email','value'=>$driver?->email])
@include('admin.transportation.field',['name'=>'nationality_code','label'=>'Nationality code','value'=>$driver?->nationality_code??$app->partner->country_code])
@include('admin.transportation.field',['name'=>'date_of_birth','label'=>'Date of birth','inputType'=>'date','value'=>$driver?->date_of_birth?->format('Y-m-d')])
@include('admin.transportation.field',['name'=>'gender','label'=>'Gender','options'=>['male'=>'Male','female'=>'Female','other'=>'Other','prefer_not_to_say'=>'Prefer not to say'],'value'=>$driver?->gender])
@include('admin.transportation.field',['name'=>'identity_type','label'=>'Identity type','options'=>['national_id'=>'National ID','passport'=>'Passport'],'value'=>$driver?->identity_type])
@include('admin.transportation.field',['name'=>'identity_number','label'=>'Identity number','sensitive'=>true,'hint'=>$driver?'Leave blank to keep stored value.':'Stored encrypted.'])
@include('admin.transportation.field',['name'=>'address','label'=>'Address','inputType'=>'textarea','full'=>true,'value'=>$driver?->address])
</div></div>
<div class="tr-card"><h2>Driving licence & experience</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'driving_license_number','label'=>'Driving licence number','sensitive'=>true,'required'=>!$driver,'hint'=>$driver?'Leave blank to keep stored value.':'Stored encrypted.'])
@include('admin.transportation.field',['name'=>'driving_license_type','label'=>'Licence type','value'=>$driver?->driving_license_type,'required'=>true])
@include('admin.transportation.field',['name'=>'license_country_code','label'=>'Licence country code','value'=>$driver?->license_country_code??$app->partner->country_code,'required'=>true])
@include('admin.transportation.field',['name'=>'license_issued_at','label'=>'Issue date','inputType'=>'date','value'=>$driver?->license_issued_at?->format('Y-m-d'),'required'=>true])
@include('admin.transportation.field',['name'=>'license_expires_at','label'=>'Expiry date','inputType'=>'date','value'=>$driver?->license_expires_at?->format('Y-m-d'),'required'=>true])
@include('admin.transportation.field',['name'=>'experience_years','label'=>'Driving experience (years)','inputType'=>'number','min'=>0,'max'=>80,'value'=>$driver?->experience_years,'required'=>true])
<div class="tr-field full">Spoken languages *<div class="tr-actions">@foreach(['ar'=>'Arabic','en'=>'English','fr'=>'French','de'=>'German','es'=>'Spanish','ru'=>'Russian','it'=>'Italian','other'=>'Other'] as $value=>$label)<label class="tr-check"><input type="checkbox" name="spoken_languages[]" value="{{ $value }}" @checked(in_array($value,old('spoken_languages',$driver?->spoken_languages??[])))>{{ $label }}</label>@endforeach</div></div>
@include('admin.transportation.field',['name'=>'emergency_contact_name','label'=>'Emergency contact name','sensitive'=>true,'required'=>true])
@include('admin.transportation.field',['name'=>'emergency_contact_phone','label'=>'Emergency contact phone','sensitive'=>true,'required'=>true])
</div></div>
<div class="tr-form-footer"><a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>'drivers']) }}">Cancel</a><button class="tr-btn primary">{{ $driver?'Save driver changes':'Add driver' }}</button></div>
</form>
@endsection
@push('scripts')
<script>
(()=>{const toggle=document.getElementById('tr-owner-driver'),personal=document.getElementById('tr-driver-personal');if(!toggle||!personal)return;const sync=()=>{personal.hidden=toggle.checked;personal.querySelectorAll('input,select,textarea').forEach(e=>e.disabled=toggle.checked)};toggle.addEventListener('change',sync);sync()})();
</script>
@endpush
