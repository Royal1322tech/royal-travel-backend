@extends('admin.transportation.layout')
@section('title','Transportation')
@section('transportation-breadcrumb','Dashboard')
@php $canManage=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.manage'); @endphp
@section('transportation-content')
<div class="tr-head"><div><h1>Transportation</h1><p>Manage owners, agencies, vehicles and driver onboarding.</p></div><div class="tr-actions">@if($canManage)<a class="tr-btn primary" href="{{ route('admin.transportation.applications.create') }}">+ New partner application</a>@endif</div></div>
<div class="tr-cards">@foreach($stats as $label=>$count)<div class="tr-stat"><span>{{ $label }}</span><strong>{{ number_format($count) }}</strong></div>@endforeach</div>
<div class="tr-card"><div class="tr-card-title"><h2>Recent applications</h2><a class="tr-btn" href="{{ route('admin.transportation.applications.index') }}">View all applications</a></div>
<div class="tr-table-wrap"><table class="tr-table"><thead><tr><th>Application</th><th>Partner</th><th>Type</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody>
@forelse($recent as $row)<tr><td><a href="{{ route('admin.transportation.applications.show',$row->id) }}">{{ $row->application_no }}</a></td><td>{{ $row->partner->company_name }}</td><td>{{ str($row->partner->partner_type?->value ?? 'unknown')->title() }}</td><td>@include('admin.transportation.badge',['value'=>$row->status])</td><td>{{ $row->created_at?->format('d M Y') }}</td><td><a class="tr-btn" href="{{ route('admin.transportation.applications.show',$row->id) }}">Open</a></td></tr>@empty<tr><td colspan="6" class="tr-empty">No applications yet. Create a partner to get started.</td></tr>@endforelse
</tbody></table></div></div>
<div class="tr-card"><div class="tr-card-title"><h2>Fleet management</h2></div><div class="tr-grid three">@foreach(['owners'=>'Individual Owners','agencies'=>'Agencies & Companies','vehicles'=>'Vehicles','drivers'=>'Drivers','documents'=>'Documents','inspections'=>'Inspections'] as $name=>$label)<a class="tr-btn" href="{{ route('admin.transportation.'.$name.'.index') }}">{{ $label }} →</a>@endforeach</div></div>
@endsection
