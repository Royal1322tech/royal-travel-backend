@extends('admin.layouts.app')
@section('title','Contact Enquiry')
@section('content')
@include('admin.contact-enquiries.style')
<div class="ce">
<a href="{{ route('admin.contact-enquiries.index') }}">Contact Enquiries</a>
<h1>{{ $enquiry->reference }}</h1>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(!$recipientConfigured)
<p class="ce-warning">CONTACT_ENQUIRIES_NOTIFY_TO is missing or invalid. This enquiry is stored and available for review.</p>
@endif
@if($enquiry->notification_state === 'review')
<p class="ce-warning">Notification delivery is uncertain. Verify non-delivery with the SMTP provider before an operator retries it.</p>
@endif
<section class="ce-panel"><h2>{{ $enquiry->subject }}</h2>
<dl>@foreach(['name'=>'Name','email'=>'Email','phone'=>'Phone','country'=>'Country','company'=>'Company supplied by visitor','status'=>'Status','created_at'=>'Received','updated_at'=>'Updated','notification_state'=>'Royal notification','notification_attempts'=>'Notification attempts'] as $field=>$label)
<dt><strong>{{ $label }}</strong></dt><dd class="ce-text">{{ $enquiry->$field ?? 'Not provided' }}</dd>@endforeach</dl>
<p>Assigned to {{ $staff->firstWhere('id',$enquiry->assigned_to)?->name ?? ($enquiry->assigned_to ? 'Previously assigned staff member' : 'Unassigned') }}</p>
<h2>Message</h2><p class="ce-text">{{ $enquiry->message }}</p></section>
@if($canManage)
<form class="ce-panel" method="post" action="{{ route('admin.contact-enquiries.update',$enquiry->id) }}">@csrf
<div class="ce-controls"><label>Status<select name="status">@foreach($statuses as $status)<option value="{{ $status }}" @selected(old('status',$enquiry->status)===$status)>{{ str_replace('_',' ',$status) }}</option>@endforeach</select></label>
<label>Assign to authorized staff<select name="assigned_to"><option value="">Unassigned</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected((string)old('assigned_to',$enquiry->assigned_to)===(string)$person->id)>{{ $person->name }}</option>@endforeach</select></label></div>
<label>Internal note<textarea name="note" maxlength="5000">{{ old('note') }}</textarea></label>
<p><small>Internal notes are for Royal staff. They are not emailed to the customer.</small></p><button>Save changes</button></form>
@endif
<section class="ce-panel"><h2>Internal notes</h2>
@forelse($notes as $note)<article><strong>{{ $note->actor_name }}</strong> · {{ $note->created_at }}<p class="ce-text">{{ $note->note }}</p></article>@empty<p>No internal notes.</p>@endforelse
</section>
<section class="ce-panel"><h2>Change history</h2>
@forelse($history as $event)<p>{{ $event->occurred_at }} · Actor {{ $event->actor_user_id }}</p><pre class="ce-text">{{ $event->metadata }}</pre>@empty<p>No Admin changes recorded.</p>@endforelse
</section></div>
@endsection
