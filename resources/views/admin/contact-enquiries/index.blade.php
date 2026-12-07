@extends('admin.layouts.app')
@section('title','Contact Enquiries')
@section('content')
@include('admin.contact-enquiries.style')
<div class="ce">
<h1>Contact Enquiries</h1>
@if(!$recipientConfigured)
<p class="ce-warning">Notification recipient is missing or invalid. Configure CONTACT_ENQUIRIES_NOTIFY_TO. Stored enquiries remain available here.</p>
@endif
<form class="ce-panel ce-controls" method="get">
<label>Search<input name="search" value="{{ $filters['search'] ?? '' }}" maxlength="160" placeholder="Reference, name, email or subject"></label>
<label>Status<select name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str_replace('_',' ',$status) }}</option>@endforeach</select></label>
<button>Filter</button>
</form>
<div class="ce-panel ce-table"><table><thead><tr><th>Reference</th><th>Name</th><th>Subject</th><th>Status</th><th>Royal notification</th><th>Received</th></tr></thead><tbody>
@forelse($enquiries as $item)
<tr><td><a href="{{ route('admin.contact-enquiries.show',$item->id) }}">{{ $item->reference }}</a></td><td>{{ $item->name }}</td><td>{{ $item->subject }}</td><td>{{ $item->status }}</td><td>{{ str_replace('_',' ',$item->notification_state) }}</td><td>{{ $item->created_at }}</td></tr>
@empty<tr><td colspan="6">No contact enquiries found.</td></tr>@endforelse
</tbody></table></div>
{{ $enquiries->links() }}
</div>
@endsection
