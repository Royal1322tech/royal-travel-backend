@extends('admin.layouts.app')
@section('title','Group Quotation Details')
@section('content')
@include('admin.group-quotations.style')
<style>
.gqd{--navy:#02143c;--gold:#b7731e;--muted:#667085;--line:#e5e9f0;max-width:1440px;margin:auto;color:var(--navy);font-size:14px;line-height:1.55;min-width:0}
.gqd *{box-sizing:border-box}.gqd .gqd-back{display:inline-flex;color:var(--gold);font-weight:650;text-decoration:none;margin-bottom:16px}.gqd .gqd-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}.gqd .gqd-kicker{font-size:11px;letter-spacing:1.2px;text-transform:uppercase;color:var(--gold);font-weight:700}.gqd .gqd-header h1{font-size:22px;line-height:1.4;margin:5px 0;overflow-wrap:anywhere;font-weight:750}.gqd .gqd-muted{color:var(--muted);font-size:13px}.gqd .gqd-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-bottom:18px}.gqd .gqd-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;margin:0 0 18px;min-width:0;box-shadow:0 2px 6px #02143c05}.gqd .gqd-grid>.gqd-card{margin:0}.gqd .gqd-title{display:flex;align-items:center;gap:11px;margin-bottom:16px}.gqd .gqd-title h2{font-size:16px;font-weight:700;margin:0}.gqd .gqd-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:10px;background:#f6eee4;color:var(--gold);flex-shrink:0}.gqd .gqd-icon svg{width:20px;height:20px}.gqd dl{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);margin:0;gap:0}.gqd dt,.gqd dd{margin:0;padding:11px 0;border-bottom:1px solid #edf0f4;overflow-wrap:anywhere}.gqd dt{color:var(--muted);padding-right:12px}.gqd dd{font-weight:550}.gqd dt:last-of-type,.gqd dd:last-of-type{border-bottom:0}.gqd .gqd-pill{display:inline-flex;align-items:center;gap:7px;padding:6px 12px;border-radius:7px;background:#edf1f6;color:#475569;font-size:12px;font-weight:650;white-space:nowrap}.gqd .gqd-pill:before{content:'';width:6px;height:6px;border-radius:50%;background:currentColor}.gqd .gqd-pill[data-state=new]{background:#fff3df;color:#946000}.gqd .gqd-pill[data-state=in_review]{background:#eaf0fa;color:#365b91}.gqd .gqd-pill[data-state=completed],.gqd .gqd-pill[data-state=approved]{background:#e7f5ed;color:#16754a}.gqd .gqd-pill[data-state=rejected],.gqd .gqd-pill[data-state=cancelled]{background:#fce9e9;color:#b42335}.gqd .gqd-message{white-space:pre-wrap;overflow-wrap:anywhere;background:#f8f9fc;border:1px solid #edf0f4;border-radius:9px;padding:16px;margin:0}.gqd .gqd-form{display:grid;gap:16px;margin:0}.gqd .gqd-field label{display:block;font-size:13px;font-weight:650;margin-bottom:7px}.gqd select,.gqd textarea{display:block;width:100%;max-width:100%;border:1px solid #d9e0ea;border-radius:9px;background:#fff;color:var(--navy);padding:11px 13px;font:inherit}.gqd select{max-width:420px}.gqd textarea{min-height:110px;resize:vertical}.gqd .gqd-btn{display:inline-flex;justify-content:center;align-items:center;justify-self:start;background:var(--navy);color:white;border:0;border-radius:9px;padding:11px 19px;font:inherit;font-weight:650;cursor:pointer}.gqd .gqd-btn:hover{background:#17325e}.gqd a:focus-visible,.gqd button:focus-visible,.gqd select:focus-visible,.gqd textarea:focus-visible{outline:2px solid var(--gold);outline-offset:3px}.gqd .gqd-event{position:relative;margin-left:7px;padding:0 0 22px 24px;border-left:1px solid #dce3ed;overflow-wrap:anywhere}.gqd .gqd-event:before{content:'';position:absolute;left:-5px;top:5px;width:9px;height:9px;border-radius:50%;background:var(--gold);box-shadow:0 0 0 4px #f6eee4}.gqd .gqd-event:last-child{padding-bottom:0;border-left-color:transparent}.gqd .gqd-event strong{font-size:14px}.gqd .gqd-event p{margin:5px 0 0}.gqd .gqd-alert{padding:12px 16px;border-radius:9px;margin-bottom:14px;background:#e7f5ed;color:#16754a}.gqd .gqd-error{background:#fce9e9;color:#b42335}.gqd .gqd-empty{color:var(--muted);margin:0}.gqd .gqd-note{white-space:pre-wrap;overflow-wrap:anywhere}.gqd .gqd-email{color:#365b91;text-decoration:none}.gqd .gqd-email:hover{text-decoration:underline}
@media(max-width:850px){.gqd .gqd-grid{grid-template-columns:1fr}}@media(max-width:520px){.gqd .gqd-card{padding:16px}.gqd .gqd-header h1{font-size:18px}.gqd dl{grid-template-columns:minmax(0,1fr) minmax(0,1.2fr)}.gqd .gqd-btn{width:100%}}
</style>
<div class="gqd">
    <a class="gqd-back" href="{{ route('admin.group-quotations.index') }}">← Back to requests</a>
    <header class="gqd-header">
        <div style="min-width:0">
            <div class="gqd-kicker">Group quotation details</div>
            <h1>{{ $row->request_no }}</h1>
            <div class="gqd-muted">Submitted: {{ $row->created_at }}</div>
        </div>
        <span class="gqd-pill" data-state="{{ $row->status }}">{{ ucfirst(str_replace('_',' ',$row->status)) }}</span>
    </header>
    @if(session('success'))<div class="gqd-alert" role="status">{{ session('success') }}</div>@endif
    @foreach($errors->all() as $error)<div class="gqd-alert gqd-error" role="alert">{{ $error }}</div>@endforeach
    <div class="gqd-grid">
        <section class="gqd-card">
            <div class="gqd-title"><span class="gqd-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18"/></svg></span><h2>Trip details</h2></div>
            <dl>
                @foreach(['Destination'=>'destination','Start date'=>'travel_start_date','End date'=>'travel_end_date','Passengers'=>'passengers','Rooms'=>'rooms_needed','Services'=>'requested_services'] as $label=>$field)
                    <dt>{{ $label }}</dt><dd>{{ $row->$field ?? 'Not recorded' }}</dd>
                @endforeach
            </dl>
        </section>
        <section class="gqd-card">
            <div class="gqd-title"><span class="gqd-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span><h2>Agency and contact</h2></div>
            <dl>
                @foreach(['Name'=>'name','Email'=>'email','Agency'=>'agency_company','Subject'=>'subject','Company ID'=>'company_id','User ID'=>'customer_user_id'] as $label=>$field)
                    <dt>{{ $label }}</dt><dd>{{ $row->$field ?? 'Not recorded' }}</dd>
                @endforeach
            </dl>
        </section>
    </div>
    <section class="gqd-card">
        <div class="gqd-title"><span class="gqd-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 4h16v13H9l-5 4V4Z M8 8h8M8 12h6"/></svg></span><h2>Message / requirements</h2></div>
        <p class="gqd-message" dir="auto">{{ $row->message ?? 'No requirements recorded.' }}</p>
    </section>
    @if($canManage)
        <section class="gqd-card">
            <div class="gqd-title"><span class="gqd-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m14 5 5 5M4 20l5-1L21 7l-5-5L4 14v6Z"/></svg></span><div><h2>Update request</h2><div class="gqd-muted">Manage request status and internal notes.</div></div></div>
            <form class="gqd-form" method="POST" action="{{ route('admin.group-quotations.update',$row->id) }}">
                @csrf
                @method('PATCH')
                <div class="gqd-field"><label for="gqd-status">Status</label><select id="gqd-status" name="status"><option value="{{ $row->status }}" @selected(old('status',$row->status)===$row->status)>Keep current status (add note)</option>@foreach($allowed as $s)<option value="{{ $s }}" @selected(old('status',$row->status)===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
                <div class="gqd-field"><label for="note">Internal note</label><textarea id="note" name="note" maxlength="2000" rows="4" placeholder="Enter an internal note...">{{ old('note') }}</textarea><div class="gqd-muted" style="margin-top:5px">Maximum 2,000 characters.</div></div>
                <button type="submit" class="gqd-btn">Save update</button>
            </form>
        </section>
    @endif
    <section class="gqd-card">
        <div class="gqd-title"><span class="gqd-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><h2>Activity history</h2></div>
        @forelse($events as $event)
            <div class="gqd-event">
                <strong>{{ $event->from_status === null ? 'Created' : ucfirst(str_replace('_',' ',$event->from_status)) }} → {{ ucfirst(str_replace('_',' ',$event->to_status ?? 'Not recorded')) }}</strong>
                <p class="gqd-muted">{{ $event->created_at }} · Actor: {{ $event->actor_user_id ?? 'Not recorded' }}</p>
                @if($event->note !== null && $event->note !== '')<p class="gqd-note" dir="auto">{{ $event->note }}</p>@endif
            </div>
        @empty
            <p class="gqd-empty">No activity recorded.</p>
        @endforelse
    </section>
</div>
@endsection
