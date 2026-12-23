@extends('admin.transportation.layout')
@section('title',$vehicle?'Edit Vehicle':'Add Vehicle')
@section('transportation-breadcrumb',$vehicle?'Edit Vehicle':'Add Vehicle')
@section('transportation-content')
<div class="tr-head"><div><h1>{{ $vehicle?'Edit vehicle':'Add vehicle' }}</h1><p>{{ $app->partner->company_name }} · {{ $app->application_no }}</p></div><a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>'vehicles']) }}">Back to vehicles</a></div>
<form method="POST" action="{{ $vehicle?route('admin.transportation.vehicles.update',[$app->id,$vehicle->id]):route('admin.transportation.vehicles.store',$app->id) }}">@csrf @if($vehicle)@method('PUT')@endif
<div class="tr-card"><h2>Vehicle specifications</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'vehicle_class','label'=>'Vehicle category','options'=>$categories->pluck('name_en','code')->toArray(),'value'=>$vehicle?->vehicle_class,'required'=>true])
@include('admin.transportation.field',['name'=>'brand','label'=>'Brand','value'=>$vehicle?->brand,'required'=>true,'placeholder'=>'Toyota'])
@include('admin.transportation.field',['name'=>'model','label'=>'Model','value'=>$vehicle?->model,'required'=>true,'placeholder'=>'Corolla'])
@include('admin.transportation.field',['name'=>'manufacturing_year','label'=>'Manufacturing year','inputType'=>'number','min'=>config('transportation.minimum_vehicle_year',2020),'max'=>now()->year+1,'value'=>$vehicle?->manufacturing_year,'required'=>true])
@include('admin.transportation.field',['name'=>'color','label'=>'Color','value'=>$vehicle?->color,'required'=>true])
@include('admin.transportation.field',['name'=>'fuel_type','label'=>'Fuel type','options'=>['petrol'=>'Petrol','diesel'=>'Diesel','hybrid'=>'Hybrid','electric'=>'Electric','cng'=>'CNG','other'=>'Other'],'value'=>$vehicle?->fuel_type,'required'=>true])
@include('admin.transportation.field',['name'=>'transmission_type','label'=>'Transmission','options'=>['automatic'=>'Automatic','manual'=>'Manual'],'value'=>$vehicle?->transmission_type,'required'=>true])
@include('admin.transportation.field',['name'=>'seats','label'=>'Passenger seats','inputType'=>'number','min'=>1,'max'=>100,'value'=>$vehicle?->seats,'required'=>true])
@include('admin.transportation.field',['name'=>'luggage_capacity','label'=>'Luggage capacity','inputType'=>'number','min'=>0,'max'=>100,'value'=>$vehicle?->luggage_capacity,'required'=>true])
@include('admin.transportation.field',['name'=>'mileage_km','label'=>'Mileage (km)','inputType'=>'number','min'=>0,'value'=>$vehicle?->mileage_km])
<label class="tr-check"><input type="checkbox" name="air_conditioning" value="1" @checked(old('air_conditioning',$vehicle?->air_conditioning??false)) required> Working air conditioning *</label>
<div class="tr-field">Optional accessibility features @foreach(['wheelchair_access'=>'Wheelchair access','child_seat'=>'Child seat'] as $value=>$label)<label class="tr-check"><input type="checkbox" name="accessibility_features[]" value="{{ $value }}" @checked(in_array($value,old('accessibility_features',$vehicle?->accessibility_features??[])))>{{ $label }}</label>@endforeach</div>
</div></div>
<div class="tr-card"><h2>Identification & documents</h2><div class="tr-grid three">
@include('admin.transportation.field',['name'=>'vin','label'=>'Chassis / VIN number','value'=>$vehicle?->vin,'required'=>true,'hint'=>'Enter the exact chassis number; upload the VIN photo after saving.'])
@include('admin.transportation.field',['name'=>'plate_country_code','label'=>'Plate country code','value'=>$vehicle?->plate_country_code??$app->partner->country_code,'required'=>true])
@include('admin.transportation.field',['name'=>'plate_region','label'=>'Plate registration region','value'=>$vehicle?->plate_region??$app->partner->region,'required'=>true])
@include('admin.transportation.field',['name'=>'plate_number','label'=>'Plate number','value'=>$vehicle?->plate_number,'required'=>true])
@include('admin.transportation.field',['name'=>'engine_number','label'=>'Engine number','sensitive'=>true,'hint'=>$vehicle?'Leave blank to keep the stored value.':'Optional, stored encrypted.'])
@include('admin.transportation.field',['name'=>'ownership_type','label'=>'Ownership','options'=>['owned'=>'Owned','leased'=>'Leased','authorized'=>'Authorized'],'value'=>$vehicle?->ownership_type,'required'=>true])
@include('admin.transportation.field',['name'=>'registration_expires_at','label'=>'Registration expiry','inputType'=>'date','value'=>$vehicle?->registration_expires_at?->format('Y-m-d'),'required'=>true])
@include('admin.transportation.field',['name'=>'insurance_expires_at','label'=>'Insurance expiry','inputType'=>'date','value'=>$vehicle?->insurance_expires_at?->format('Y-m-d'),'required'=>true])
@include('admin.transportation.field',['name'=>'last_maintenance_at','label'=>'Last maintenance','inputType'=>'date','value'=>$vehicle?->last_maintenance_at?->format('Y-m-d')])
</div></div>
<div class="tr-note">New vehicles remain pending and inactive. Required photos and registration evidence are uploaded separately before submission.</div>
<div class="tr-form-footer"><a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>'vehicles']) }}">Cancel</a><button class="tr-btn primary">{{ $vehicle?'Save vehicle changes':'Add vehicle' }}</button></div>
</form>
@endsection
