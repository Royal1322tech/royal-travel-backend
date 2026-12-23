@extends('admin.transportation.layout')
@php
$labels=['owners'=>'Individual Owners','agencies'=>'Agencies & Companies','vehicles'=>'Vehicles','drivers'=>'Drivers','documents'=>'Documents','inspections'=>'Inspections','assignments'=>'Driver Assignments'];
$title=$labels[$section]; $canManage=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.manage');
@endphp
@section('title',$title)
@section('transportation-breadcrumb',$title)
@section('transportation-content')
<div class="tr-head"><div><h1>{{ $title }}</h1><p>Manage and track transportation {{ strtolower($title) }}.</p></div>
@if($canManage && in_array($section,['owners','agencies','vehicles','drivers']))<a class="tr-btn primary" href="{{ route('admin.transportation.applications.create',['type'=>$section==='agencies'?'company':'individual']) }}">+ {{ in_array($section,['owners','agencies'])?'New partner':'New partner application' }}</a>@endif</div>
@if($canManage && in_array($section,['vehicles','drivers']))
<div class="tr-card"><h2>Add {{ $section==='vehicles'?'vehicle':'driver' }} to an existing partner</h2>
<form method="POST" class="tr-inline-form" action="{{ route('admin.transportation.applications.addition-directory') }}">@csrf<input type="hidden" name="type" value="{{ $section==='vehicles'?'add_vehicle':'add_driver' }}"><label class="tr-field">Active partner<select name="provider_id" required><option value="">Select an active partner</option>@foreach($activePartners as $partner)<option value="{{ $partner->id }}">{{ $partner->company_name }}</option>@endforeach</select></label><button type="submit" class="tr-btn primary">+ Create fleet addition</button></form>
@if($activePartners->isEmpty())<p class="tr-muted">No active partner yet. Create a new application, or open an existing draft from Partner Applications.</p>@endif
</div>
@endif
<div class="tr-card"><form method="GET" class="tr-filter"><label class="tr-field">Search<input name="search" value="{{ $search }}" placeholder="Search {{ strtolower($title) }}"></label><label class="tr-field">Status<select name="status"><option value="">All statuses</option>@foreach(match($section){'owners','agencies'=>['pending','active','suspended','inactive','rejected'],'vehicles','drivers'=>['pending','under_review','approved','update_required','rejected'],'documents'=>['pending','verified','rejected','expired','update_required'],'inspections'=>['pending','scheduled','passed','failed','cancelled'],default=>['pending','active','ended']} as $s)<option value="{{ $s }}" @selected($status===$s)>{{ str($s)->replace('_',' ')->title() }}</option>@endforeach</select></label><button class="tr-btn primary">Filter</button><a class="tr-btn" href="{{ route('admin.transportation.'.$section.'.index') }}">Reset</a></form>
<div class="tr-table-wrap"><table class="tr-table"><thead>
@if(in_array($section,['owners','agencies']))<tr><th>Name</th><th>Country / City</th><th>Vehicles</th><th>Drivers</th><th>Partner status</th><th>Actions</th></tr>
@elseif($section==='vehicles')<tr><th>Vehicle</th><th>Partner</th><th>Class / Seats</th><th>Approval</th><th>Operation</th><th>Actions</th></tr>
@elseif($section==='drivers')<tr><th>Driver</th><th>Partner</th><th>Licence expiry</th><th>Approval</th><th>Operation</th><th>Actions</th></tr>
@elseif($section==='documents')<tr><th>Document</th><th>Subject</th><th>Partner</th><th>Expires</th><th>Status</th><th>Action</th></tr>
@elseif($section==='inspections')<tr><th>Vehicle</th><th>Scheduled</th><th>Location</th><th>Status</th><th>Action</th></tr>
@else<tr><th>Vehicle</th><th>Driver</th><th>Partner</th><th>Status</th><th>Action</th></tr>@endif
</thead><tbody>
@forelse($rows as $row)
<tr>
@if(in_array($section,['owners','agencies']))
<td><strong>{{ $row->company_name }}</strong></td><td>{{ $row->country_code }} / {{ $row->city }}</td><td>{{ $row->vehicles_count }}</td><td>{{ $row->drivers_count }}</td><td>@include('admin.transportation.badge',['value'=>$row->status])</td><td>@if($latest=$row->applications->first())<a class="tr-btn" href="{{ route('admin.transportation.applications.show',$latest->id) }}">Application</a>@endif</td>
@elseif($section==='vehicles')
<td><strong>{{ $row->brand }} {{ $row->model }}</strong><br><span class="tr-muted">{{ $row->manufacturing_year }} · {{ $row->plate_number ?? '—' }}</span></td><td>{{ $row->partner?->company_name }}</td><td>{{ $row->vehicle_class }} / {{ $row->seats }}</td><td>@include('admin.transportation.badge',['value'=>$row->approval_status])</td><td>@include('admin.transportation.badge',['value'=>$row->operation_status])</td><td>@if($row->application_id)<a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$row->application_id,'tab'=>'vehicles']) }}">Open</a>@else<span class="tr-muted">Legacy</span>@endif</td>
@elseif($section==='drivers')
<td><strong>{{ $row->full_name }}</strong><br><span class="tr-muted">{{ $row->is_partner_owner?'Owner-driver':'Assigned driver' }}</span></td><td>{{ $row->partner?->company_name }}</td><td>{{ $row->license_expires_at?->format('d M Y') ?? '—' }}</td><td>@include('admin.transportation.badge',['value'=>$row->approval_status])</td><td>@include('admin.transportation.badge',['value'=>$row->operation_status])</td><td>@if($row->application_id)<a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$row->application_id,'tab'=>'drivers']) }}">Open</a>@endif</td>
@elseif($section==='documents')
<td>{{ str($row->document_type)->replace('_',' ')->title() }}</td><td>{{ str($row->subject_type->value)->replace('_',' ')->title() }}</td><td>{{ $row->partner?->company_name }}</td><td>{{ $row->expires_at?->format('d M Y') ?? '—' }}</td><td>@include('admin.transportation.badge',['value'=>$row->status])</td><td><a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$row->application_id,'tab'=>'documents']) }}">Review</a></td>
@elseif($section==='inspections')
<td>{{ $row->vehicle?->brand }} {{ $row->vehicle?->model }}</td><td>{{ $row->scheduled_at?->format('d M Y H:i') ?? '—' }}</td><td>{{ $row->location }}</td><td>@include('admin.transportation.badge',['value'=>$row->status])</td><td><a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$row->application_id,'tab'=>'inspection']) }}">Open</a></td>
@else
<td>{{ $row->vehicle?->brand }} {{ $row->vehicle?->model }}</td><td>{{ $row->driver?->full_name }}</td><td>{{ $row->partner?->company_name }}</td><td>@include('admin.transportation.badge',['value'=>$row->status])</td><td>@if($row->vehicle?->application_id ?? $row->driver?->application_id)<a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$row->vehicle?->application_id ?? $row->driver?->application_id,'tab'=>'assignments']) }}">Open</a>@endif</td>
@endif
</tr>
@empty<tr><td colspan="6" class="tr-empty">No matching records.</td></tr>@endforelse
</tbody></table></div><div class="tr-pagination">{{ $rows->links() }}</div></div>
@endsection
