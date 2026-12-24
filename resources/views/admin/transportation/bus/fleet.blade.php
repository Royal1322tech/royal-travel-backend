@extends('admin.transportation.commercial.layout')
@section('title','Bus Fleet')
@section('commercial-breadcrumb','Bus Fleet')
@section('commercial-content')
<div class="tr-head"><div><h1>Bus Fleet</h1><p>Enable booking modes for existing approved bus/minibus records. Vehicle and driver onboarding remain in Transportation.</p></div><a class="tr-btn" href="{{ route('admin.transportation.vehicles.index') }}">Vehicles</a></div>
@php $can=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.manage'); $amenities=['wifi'=>'Wi-Fi','air_conditioning'=>'Air conditioning','screens'=>'Screens','charging'=>'Charging','restroom'=>'Restroom','large_luggage'=>'Large luggage hold','wheelchair_access'=>'Wheelchair access']; @endphp
<div class="tc-option-grid">
@forelse($buses as $v)
 <div class="tr-card"><h2>{{ $v->brand }} {{ $v->model }}</h2><p>{{ $v->company_name }} · {{ $v->seats }} seats · {{ $v->status }} / {{ $v->approval_status }} / {{ $v->operation_status }}</p>
 @if($can)<form method="POST" action="{{ route('admin.transportation.bus.fleet.save',$v->id) }}">@csrf
 <input type="hidden" name="charter_enabled" value="0"><label><input type="checkbox" name="charter_enabled" value="1" @checked($v->charter_enabled)> Private charter</label>
 <input type="hidden" name="seat_enabled" value="0"><label><input type="checkbox" name="seat_enabled" value="1" @checked($v->seat_enabled)> Shared seats</label>
 <div class="tr-grid" style="margin:14px 0">@foreach($amenities as $key=>$label)<label><input type="checkbox" name="amenities[]" value="{{ $key }}" @checked(in_array($key,json_decode($v->amenities??'[]',true)??[]))> {{ $label }}</label>@endforeach</div>
 <button class="tr-btn primary">Save bus profile</button></form>
 @else<p>Charter: {{ $v->charter_enabled?'Yes':'No' }} · Seats: {{ $v->seat_enabled?'Yes':'No' }}</p>@endif
 </div>
@empty<div class="tr-card">No registered buses. Add a Bus or Minibus via Transportation &gt; Vehicles first.</div>@endforelse
</div>
@endsection
