@extends('admin.layouts.app')
@section('title','Group Quotation Details')
@section('content')
@include('admin.group-quotations.style')
<div class="gq"><a href="{{ route('admin.group-quotations.index') }}">← Back to requests</a><h1>{{ $row->request_no }}</h1><p>{{ ucfirst(str_replace('_',' ',$row->status)) }} · {{ $row->created_at }}</p>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<div class="gq-grid"><section class="gq-card"><h2>Trip</h2><dl>@foreach(['Destination'=>'destination','Start date'=>'travel_start_date','End date'=>'travel_end_date','Passengers'=>'passengers','Rooms'=>'rooms_needed','Services'=>'requested_services'] as $label=>$field)<dt>{{ $label }}</dt><dd>{{ $row->$field }}</dd>@endforeach</dl></section><section class="gq-card"><h2>Agency and contact</h2><dl>@foreach(['Name'=>'name','Email'=>'email','Agency'=>'agency_company','Subject'=>'subject','Company ID'=>'company_id','User ID'=>'customer_user_id'] as $label=>$field)<dt>{{ $label }}</dt><dd>{{ $row->$field }}</dd>@endforeach</dl></section></div>
<section class="gq-card"><h2>Message / requirements</h2><p style="white-space:pre-wrap">{{ $row->message }}</p></section>
@if($canManage)<section class="gq-card"><h2>Update request</h2><form method="POST" action="{{ route('admin.group-quotations.update',$row->id) }}">@csrf @method('PATCH')<label>Status <select name="status"><option value="{{ $row->status }}">Keep current status (add note)</option>@foreach($allowed as $s)<option value="{{ $s }}">{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></label><p><label for="note">Internal note</label></p><textarea id="note" name="note" maxlength="2000" rows="4" style="width:100%">{{ old('note') }}</textarea><p><button>Save update</button></p></form></section>@endif
<section class="gq-card"><h2>Activity history</h2>@foreach($events as $event)<div style="border-bottom:1px solid #ddd;padding:12px 0"><strong>{{ $event->from_status ?? 'Created' }} → {{ $event->to_status }}</strong><p>{{ $event->created_at }} · Actor: {{ $event->actor_user_id }}</p><p style="white-space:pre-wrap">{{ $event->note }}</p></div>@endforeach</section></div>
@endsection
