@extends('admin.transportation.layout')
@section('title','Application Details')
@section('transportation-breadcrumb',$app->application_no)
@php
$permissionService=app(\App\Modules\Identity\Services\PermissionService::class);
$can=fn($p)=>$permissionService->adminCan(auth()->user(),'transportation.'.$p);
$partner=$app->partner; $state=$app->status->value; $canEdit=$editable&&$can('manage');
$reviewable=in_array($state,['under_review','inspection_scheduled','inspection_failed','pending_final_approval'],true);
$terminal=in_array($state,['approved','rejected','withdrawn'],true);
$step=match($state){'draft'=>0,'pending'=>1,'under_review','update_required'=>2,'inspection_scheduled','inspection_failed'=>3,'pending_final_approval'=>4,'approved'=>5,default=>0};
$tabs=['overview'=>'Overview','vehicles'=>'Vehicles ('.$app->vehicles->count().')','drivers'=>'Drivers ('.$app->drivers->count().')','assignments'=>'Driver assignments','documents'=>'Documents ('.$docs->filter(fn($d)=>$d->status->value!=='superseded')->count().')','inspection'=>'Inspection','activity'=>'Activity Log'];
if($can('bank.manage'))$tabs['bank']='Bank';
@endphp
@section('transportation-content')
<div class="tr-head"><div><h1>Application Details</h1><p>{{ $app->application_no }} · {{ str($app->application_type->value)->replace('_',' ')->title() }} · {{ ucfirst($app->source->value) }}</p></div><div class="tr-actions"><a class="tr-btn" href="{{ route('admin.transportation.applications.index') }}">Back to applications</a>
@if($canEdit)<form method="POST" action="{{ route('admin.transportation.applications.submit',$app->id) }}">@csrf<button class="tr-btn primary">Submit for review</button></form>@endif
@if($state==='pending'&&$can('review'))<form method="POST" action="{{ route('admin.transportation.applications.review',$app->id) }}">@csrf<button class="tr-btn primary">Start review</button></form>@endif
@if($reviewable&&$can('review'))<details><summary class="tr-btn">Request update</summary><form method="POST" action="{{ route('admin.transportation.applications.request-update',$app->id) }}">@csrf<label class="tr-field">Reason<textarea name="reason" maxlength="2000" required></textarea></label><button class="tr-btn gold" style="margin-top:8px">Request update</button></form></details>@endif
@if(in_array($state,['under_review','inspection_scheduled'],true)&&$can('review'))<form method="POST" action="{{ route('admin.transportation.applications.ready',$app->id) }}">@csrf<button class="tr-btn primary">Ready for final approval</button></form>@endif
@if($state==='pending_final_approval'&&$can('approve'))<form method="POST" action="{{ route('admin.transportation.applications.approve',$app->id) }}" data-confirm="Approve this application and activate the approved fleet records?">@csrf<button class="tr-btn primary">Approve application</button></form>@endif
@if(in_array($state,['under_review','update_required','inspection_scheduled','inspection_failed','pending_final_approval'],true)&&$can('approve'))<details><summary class="tr-btn danger">Reject</summary><form method="POST" action="{{ route('admin.transportation.applications.reject',$app->id) }}" data-confirm="Reject this application?">@csrf<label class="tr-field">Reason<textarea name="reason" maxlength="2000" required></textarea></label><button class="tr-btn danger" style="margin-top:8px">Reject application</button></form></details>@endif
</div></div>
<div class="tr-card tr-profile"><div class="tr-avatar">{{ mb_strtoupper(mb_substr($partner->company_name,0,1)) }}</div><div><h2>{{ $partner->company_name }}</h2><p class="tr-muted">{{ $partner->partner_type?->value==='company'?'Agency / Company':'Individual Owner' }} · {{ $partner->city }}, {{ $partner->country_code }}</p><p class="tr-muted">{{ $partner->phone }} · {{ $partner->email }}</p></div><div class="tr-spacer"></div>@include('admin.transportation.badge',['value'=>$app->status])</div>
<div class="tr-card"><div class="tr-card-title"><h2>Application progress</h2><span class="tr-muted">Current stage: {{ str($state)->replace('_',' ')->title() }}</span></div>
<div class="tr-progress">@foreach(['Submitted','Under review','Inspection','Final approval','Activation'] as $i=>$caption)<div class="tr-stage {{ $step>$i+1?'done':($step===$i+1?'current':'') }}"><i>{{ $step>$i+1?'✓':$i+1 }}</i>{{ $caption }}</div>@endforeach</div>
@if($app->decision_reason)<div class="tr-note">{{ $app->decision_reason }}</div>@endif
</div>
<nav class="tr-tabs" aria-label="Application sections">@foreach($tabs as $key=>$name)<a class="tr-tab {{ $tab===$key?'active':'' }}" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>$key]) }}" @if($tab===$key) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav>

@if($tab==='overview')
<div class="tr-split"><div>
<div class="tr-card"><div class="tr-card-title"><h2>Partner information</h2>@if($canEdit&&$app->application_type->value==='onboarding')<a class="tr-btn" href="{{ route('admin.transportation.partner.edit',$app->id) }}">Edit details</a>@endif</div>
<div class="tr-key-grid">
@foreach(['Full name / Company'=>$partner->company_name,'Partner type'=>str($partner->partner_type?->value??'unknown')->title(),'Email'=>$partner->email,'Phone'=>$partner->phone,'WhatsApp'=>$partner->whatsapp,'Country'=>$partner->country_code,'Region'=>$partner->region,'City'=>$partner->city,'Address'=>$partner->address,'Coordinates'=>$partner->latitude!==null?$partner->latitude.', '.$partner->longitude:'—','Owner is driver'=>$partner->owner_is_driver?'Yes':'No','Account status'=>$partner->status] as $key=>$value)<div class="tr-key"><span>{{ $key }}</span><strong>{{ $value??'—' }}</strong></div>@endforeach
@if($partner->partner_type?->value==='company')
@foreach(['Legal name'=>$partner->legal_name,'Registration number'=>$partner->commercial_registration_number,'Authorized representative'=>$partner->representative_name,'Transportation licence'=>$partner->transportation_license_number] as $key=>$value)<div class="tr-key"><span>{{ $key }}</span><strong>{{ $value??'—' }}</strong></div>@endforeach
@endif
</div></div>
<div class="tr-card"><h2>Application summary</h2><div class="tr-grid three">@foreach(['vehicles'=>'Vehicles','drivers'=>'Drivers','assignments'=>'Driver assignments','documents'=>'Documents','inspection'=>'Inspections','activity'=>'Activity log'] as $key=>$label)<a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>$key]) }}">{{ $label }} →</a>@endforeach</div></div>
</div><div>
<div class="tr-card"><h2>Submission checklist</h2>@if($terminal)<p class="tr-muted">This application is {{ $state }}.</p>@elseif($issues)<div class="tr-note">Complete the following before submission.</div><ul class="tr-checklist">@foreach($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>@else<div class="tr-flash">All submission requirements are present. Final approval still requires verification and inspection.</div>@endif</div>
@if($can('review'))<div class="tr-card"><h2>Internal note</h2><form method="POST" action="{{ route('admin.transportation.applications.note',$app->id) }}">@csrf<label class="tr-field">Note<textarea name="note" maxlength="2000" required></textarea></label><button class="tr-btn" style="margin-top:9px">Add note</button></form></div>@endif
</div></div>

@elseif($tab==='vehicles')
<div class="tr-card"><div class="tr-card-title"><h2>Vehicles ({{ $app->vehicles->count() }})</h2>@if($canEdit&&$app->application_type->value!=='add_driver')<a class="tr-btn primary" href="{{ route('admin.transportation.vehicles.create',$app->id) }}">+ Add vehicle</a>@endif</div>
<div class="tr-asset-grid">@forelse($app->vehicles as $vehicle)<div class="tr-asset"><div class="tr-asset-header"><div><h3>{{ $vehicle->brand }} {{ $vehicle->model }}</h3><p class="tr-muted">{{ $vehicle->manufacturing_year }} · {{ $vehicle->vehicle_class }}</p></div>@include('admin.transportation.badge',['value'=>$vehicle->approval_status])</div>
<div class="tr-key-grid">@foreach(['Plate'=>$vehicle->plate_number,'Chassis / VIN'=>$vehicle->vin?'••••'.substr($vehicle->vin,-4):'—','Seats'=>$vehicle->seats,'Luggage'=>$vehicle->luggage_capacity,'Color'=>$vehicle->color,'Operation'=>$vehicle->operation_status?->value,'Registration expires'=>$vehicle->registration_expires_at?->format('d M Y'),'Insurance expires'=>$vehicle->insurance_expires_at?->format('d M Y'),'AC'=>$vehicle->air_conditioning?'Yes':'No'] as $key=>$value)<div class="tr-key"><span>{{ $key }}</span><strong>{{ $value??'—' }}</strong></div>@endforeach</div>
<div class="tr-actions" style="margin-top:12px">@if($canEdit)<a class="tr-btn" href="{{ route('admin.transportation.vehicles.edit',[$app->id,$vehicle->id]) }}">Edit vehicle</a>@endif<a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>'documents']) }}">Documents & photos</a></div>
</div>@empty<div class="tr-empty">No vehicles added to this application.</div>@endforelse</div></div>

@elseif($tab==='drivers')
<div class="tr-card"><div class="tr-card-title"><h2>Drivers ({{ $app->drivers->count() }})</h2>@if($canEdit)<a class="tr-btn primary" href="{{ route('admin.transportation.drivers.create',$app->id) }}">+ Add driver</a>@endif</div>
<div class="tr-asset-grid">@forelse($app->drivers as $driver)<div class="tr-asset"><div class="tr-asset-header"><div><h3>{{ $driver->full_name }}</h3><p class="tr-muted">{{ $driver->is_partner_owner?'Owner-driver':'Assigned driver' }}</p></div>@include('admin.transportation.badge',['value'=>$driver->approval_status])</div>
<div class="tr-key-grid">@foreach(['Phone'=>$driver->phone,'Licence type'=>$driver->driving_license_type,'Licence expiry'=>$driver->license_expires_at?->format('d M Y'),'Experience'=>$driver->experience_years.' years','Languages'=>implode(', ',$driver->spoken_languages??[]),'Operation'=>$driver->operation_status?->value] as $key=>$value)<div class="tr-key"><span>{{ $key }}</span><strong>{{ $value??'—' }}</strong></div>@endforeach</div>
<div class="tr-actions" style="margin-top:12px">@if($canEdit)<a class="tr-btn" href="{{ route('admin.transportation.drivers.edit',[$app->id,$driver->id]) }}">Edit driver</a>@endif<a class="tr-btn" href="{{ route('admin.transportation.applications.show',['application'=>$app->id,'tab'=>'assignments']) }}">Link to vehicle</a></div>
</div>@empty<div class="tr-empty">No drivers added to this application.</div>@endforelse</div></div>

@elseif($tab==='assignments')
@if($canEdit)<div class="tr-card"><h2>Link a driver to a vehicle</h2><form method="POST" action="{{ route('admin.transportation.assignments.store',$app->id) }}" class="tr-inline-form">@csrf<label class="tr-field">Vehicle<select name="vehicle_id" required><option value="">Select vehicle</option>@foreach($fleetVehicles as $v)<option value="{{ $v->id }}">{{ $v->brand }} {{ $v->model }} · {{ $v->plate_number }}</option>@endforeach</select></label><label class="tr-field">Driver<select name="driver_id" required><option value="">Select driver</option>@foreach($fleetDrivers as $d)<option value="{{ $d->id }}">{{ $d->full_name }}</option>@endforeach</select></label><button class="tr-btn primary">Assign driver</button></form><p class="tr-muted" style="margin-top:8px">Only assets belonging to this partner are selectable. Assignments activate after approval, not on a real trip.</p></div>@endif
<div class="tr-card"><h2>Assigned drivers</h2><div class="tr-table-wrap"><table class="tr-table"><thead><tr><th>Vehicle</th><th>Driver</th><th>Status</th><th>Started</th></tr></thead><tbody>@forelse($assignments as $a)<tr><td>{{ $a->vehicle?->brand }} {{ $a->vehicle?->model }} · {{ $a->vehicle?->plate_number }}</td><td>{{ $a->driver?->full_name }}</td><td>@include('admin.transportation.badge',['value'=>$a->status])</td><td>{{ $a->starts_at?->format('d M Y H:i')??'—' }}</td></tr>@empty<tr><td colspan="4" class="tr-empty">No vehicle-driver links yet.</td></tr>@endforelse</tbody></table></div></div>

@elseif($tab==='documents')
@if($canEdit)<div class="tr-card"><h2>Upload evidence</h2><form method="POST" enctype="multipart/form-data" action="{{ route('admin.transportation.documents.store',$app->id) }}" id="tr-doc-form">@csrf
<div class="tr-grid three"><label class="tr-field">Subject<select name="subject_type" id="tr-doc-subject" required><option value="">Choose subject</option>@if($app->application_type->value==='onboarding')<option value="partner">Partner / owner</option>@endif
@if($app->vehicles->isNotEmpty())<option value="vehicle">Vehicle</option>@endif
@if($app->drivers->isNotEmpty())<option value="driver">Driver</option>@endif
@if($can('bank.manage')&&$bankAccounts->isNotEmpty())<option value="bank_account">Bank account</option>@endif</select></label><label class="tr-field" id="tr-doc-target-wrap">Record<select name="subject_id" id="tr-doc-target"><option value="">Select record</option>@foreach($app->vehicles as $v)<option data-subject="vehicle" value="{{ $v->id }}">{{ $v->brand }} {{ $v->model }} — {{ $v->plate_number }}</option>@endforeach @foreach($app->drivers as $d)<option data-subject="driver" value="{{ $d->id }}">{{ $d->full_name }}</option>@endforeach @foreach($bankAccounts as $b)<option data-subject="bank_account" value="{{ $b->id }}">{{ $b->bank_name }}</option>@endforeach</select></label>
<label class="tr-field">Document type<select name="document_type" id="tr-doc-kind" required><option value="">Select document type</option>@foreach($documentTypes as $subject=>$types)@foreach($types as $kind)<option data-subject="{{ $subject }}" value="{{ $kind }}">{{ str($kind)->replace('_',' ')->title() }}</option>@endforeach @endforeach</select></label>
<label class="tr-field">File (JPEG, PNG, WebP or PDF)<input type="file" name="document" accept="image/jpeg,image/png,image/webp,application/pdf" required><small>Max {{ config('transportation.max_document_kilobytes',10240)/1024 }} MB. Upload one document or photo per record.</small></label>
@include('admin.transportation.field',['name'=>'issued_at','label'=>'Issue date','inputType'=>'date'])
@include('admin.transportation.field',['name'=>'expires_at','label'=>'Expiry date','inputType'=>'date'])
</div><div class="tr-form-footer"><button class="tr-btn primary">Upload document</button></div></form></div>@endif
<div class="tr-card"><h2>Documents & photos</h2>
<div class="tr-asset-grid">@forelse($docs as $doc)
<div class="tr-asset"><div class="tr-asset-header"><div><h3>{{ str($doc->document_type)->replace('_',' ')->title() }}</h3><p class="tr-muted">{{ str($doc->subject_type->value)->replace('_',' ')->title() }} @if($doc->vehicle_id)· {{ $app->vehicles->firstWhere('id',$doc->vehicle_id)?->plate_number }}@elseif($doc->driver_id)· {{ $app->drivers->firstWhere('id',$doc->driver_id)?->full_name }}@endif</p></div>@include('admin.transportation.badge',['value'=>$doc->status])</div><p class="tr-muted">Uploaded {{ $doc->created_at?->format('d M Y H:i') }} · Expires {{ $doc->expires_at?->format('d M Y')??'—' }}</p>@if($doc->review_reason)<p class="tr-note">{{ $doc->review_reason }}</p>@endif
@if($can('documents.verify'))<div class="tr-actions" style="margin-top:10px"><a class="tr-btn" href="{{ route('admin.transportation.documents.download',[$app->id,$doc->id]) }}">Download evidence</a></div>@if($reviewable && in_array($doc->status->value,['pending','verified','rejected','update_required']))<form method="POST" action="{{ route('admin.transportation.documents.review',[$app->id,$doc->id]) }}" style="margin-top:10px">@csrf<div class="tr-grid"><label class="tr-field">Decision<select name="decision"><option value="verified">Verify</option><option value="rejected">Reject</option><option value="update_required">Request replacement</option></select></label><label class="tr-field">Reason (required for rejection/update)<input name="reason" maxlength="2000"></label></div><button class="tr-btn" style="margin-top:9px">Save review</button></form>@endif @endif
</div>@empty<div class="tr-empty">No documents uploaded.</div>@endforelse</div>
</div>

@elseif($tab==='inspection')
@if($can('review')&&in_array($state,['under_review','inspection_scheduled','inspection_failed'],true)&&$app->vehicles->isNotEmpty())
<div class="tr-card"><h2>Schedule vehicle inspection</h2><form method="POST" action="{{ route('admin.transportation.inspections.schedule',$app->id) }}" class="tr-inline-form">@csrf<label class="tr-field">Vehicle<select name="vehicle_id" required><option value="">Select vehicle</option>@foreach($app->vehicles as $v)<option value="{{ $v->id }}">{{ $v->brand }} {{ $v->model }} · {{ $v->plate_number }}</option>@endforeach</select></label><label class="tr-field">Date and time<input type="datetime-local" name="scheduled_at" required></label><label class="tr-field">Inspection location<input name="location" maxlength="250" required></label><button class="tr-btn primary">Schedule inspection</button></form><p class="tr-muted">Times follow the application's configured timezone.</p></div>
@endif
<div class="tr-card"><h2>Inspection history</h2>@forelse($app->inspections as $inspection)<div class="tr-asset" style="margin-bottom:12px"><div class="tr-asset-header"><div><h3>{{ $inspection->vehicle?->brand }} {{ $inspection->vehicle?->model }} · {{ $inspection->vehicle?->plate_number }}</h3><p class="tr-muted">{{ $inspection->scheduled_at?->format('d M Y H:i T') }} · {{ $inspection->location }}</p></div>@include('admin.transportation.badge',['value'=>$inspection->status])</div>
@if($inspection->notes)<p class="tr-muted">{{ $inspection->notes }}</p>@endif
@if($inspection->status->value==='scheduled'&&$can('review')&&in_array($state,['inspection_scheduled','inspection_failed']))
<form method="POST" action="{{ route('admin.transportation.inspections.result',[$app->id,$inspection->id]) }}">@csrf<div class="tr-grid three">@foreach(['identity'=>'VIN & registration match','mechanical'=>'Mechanical condition','ac'=>'Air conditioning','cleanliness'=>'Cleanliness & interior','safety'=>'Safety & insurance'] as $key=>$label)<label class="tr-check"><input type="checkbox" name="checklist[]" value="{{ $key }}">{{ $label }}</label>@endforeach</div><div class="tr-grid" style="margin-top:12px"><label class="tr-field">Result<select name="status"><option value="passed">Passed</option><option value="failed">Failed</option></select></label><label class="tr-field">Inspection notes<textarea name="notes" maxlength="2000"></textarea></label></div><button class="tr-btn primary" style="margin-top:9px">Save result</button></form>
@endif</div>@empty<div class="tr-empty">No inspections scheduled.</div>@endforelse</div>

@elseif($tab==='activity')
<div class="tr-card"><div class="tr-card-title"><h2>Activity log</h2></div><div class="tr-table-wrap"><table class="tr-table"><thead><tr><th>Event</th><th>Time</th><th>Change</th><th>Notes</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ str($log->event)->replace('_',' ')->title() }}</td><td>{{ $log->created_at?->format('d M Y H:i T') }}</td><td>{{ $log->previous_status?str($log->previous_status)->replace('_',' ')->title().' → ':'' }}{{ $log->new_status?str($log->new_status)->replace('_',' ')->title():'' }}</td><td>{{ $log->reason??'—' }}</td></tr>@empty<tr><td colspan="4" class="tr-empty">No activity.</td></tr>@endforelse</tbody></table></div><div class="tr-pagination">{{ $logs->links() }}</div></div>

@elseif($tab==='bank')
<div class="tr-card"><h2>Settlement account</h2>
@php $bank=$bankAccounts->first(); @endphp
@if($bank)
<div class="tr-asset"><div class="tr-asset-header"><div><h3>{{ $bank->bank_name }}</h3><p class="tr-muted">{{ $bank->currency }} · {{ $bank->country_code }}</p></div>@include('admin.transportation.badge',['value'=>$bank->status])</div><div class="tr-key-grid"><div class="tr-key"><span>Account holder</span><strong>{{ $bank->account_holder_name }}</strong></div><div class="tr-key"><span>Account number</span><strong>{{ $bank->account_number?'••••'.substr($bank->account_number,-4):'—' }}</strong></div><div class="tr-key"><span>IBAN</span><strong>{{ $bank->iban?'••••'.substr($bank->iban,-4):'—' }}</strong></div></div>
@if(($reviewable||$state==='approved')&&$can('review')&&$can('bank.manage'))<form method="POST" action="{{ route('admin.transportation.bank.review',[$app->id,$bank->id]) }}" class="tr-inline-form" style="margin-top:12px">@csrf<label class="tr-field">Account decision<select name="decision"><option value="verified">Verify account</option><option value="rejected">Reject account</option></select></label><label class="tr-field">Reason<input name="reason" maxlength="2000"></label><button class="tr-btn">Save account review</button></form>@endif</div>
@endif
@if($canEdit&&$app->application_type->value==='onboarding')<form method="POST" action="{{ route('admin.transportation.bank.store',$app->id) }}" style="margin-top:12px">@csrf<div class="tr-grid three">
@include('admin.transportation.field',['name'=>'account_holder_name','label'=>'Account holder','value'=>$bank?->account_holder_name,'required'=>true])
@include('admin.transportation.field',['name'=>'bank_name','label'=>'Bank name','value'=>$bank?->bank_name,'required'=>true])
@include('admin.transportation.field',['name'=>'country_code','label'=>'Country code','value'=>$bank?->country_code??$partner->country_code,'required'=>true])
@include('admin.transportation.field',['name'=>'account_number','label'=>'Account number','sensitive'=>true])
@include('admin.transportation.field',['name'=>'iban','label'=>'IBAN','sensitive'=>true])
@include('admin.transportation.field',['name'=>'swift_code','label'=>'SWIFT','value'=>$bank?->swift_code])
@include('admin.transportation.field',['name'=>'currency','label'=>'Currency','options'=>['USD'=>'USD','EGP'=>'EGP','SAR'=>'SAR'],'value'=>$bank?->currency,'required'=>true])
</div><div class="tr-note">Settlement information is optional for fleet onboarding. To edit, enter the full current account number or IBAN. Evidence must be verified before verifying the account. No payouts are enabled.</div><button class="tr-btn primary">{{ $bank?'Update bank account':'Save bank account' }}</button></form>@elseif(!$bank)<p class="tr-muted">No settlement account.</p>@endif</div>
@endif
@endsection
@push('scripts')
<script>
(()=>{const subject=document.getElementById('tr-doc-subject'),target=document.getElementById('tr-doc-target'),kind=document.getElementById('tr-doc-kind'),wrap=document.getElementById('tr-doc-target-wrap');if(subject&&target&&kind){const sync=()=>{for(const opt of target.options){if(opt.value){const show=opt.dataset.subject===subject.value;opt.hidden=!show;opt.disabled=!show}}for(const opt of kind.options){if(opt.value){const show=opt.dataset.subject===subject.value;opt.hidden=!show;opt.disabled=!show}}target.value='';kind.value='';wrap.hidden=subject.value==='partner';target.required=!!subject.value&&subject.value!=='partner'};subject.addEventListener('change',sync);sync()}document.querySelectorAll('form[data-confirm]').forEach(f=>f.addEventListener('submit',e=>{if(!window.confirm(f.dataset.confirm))e.preventDefault()}))})();
</script>
@endpush
