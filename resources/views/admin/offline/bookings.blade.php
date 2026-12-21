@extends('admin.layouts.app')
@section('title','Offline Bookings')
@section('content')
<h1>Offline Bookings</h1><p>Pending requests require Royal action; no automatic response timeout.</p>
@if(!filter_var(config('offline.operations_mailbox'), FILTER_VALIDATE_EMAIL))<p role="alert">Royal Operations recipient is not configured. Set ROYAL_BOOKING_EMAIL before enabling delivery. Requests remain available here.</p>@endif
<div style="overflow:auto"><table class="table"><thead><tr><th>Booking</th><th>Fulfillment</th><th>Payment</th><th>Cancellation</th><th>Refund</th><th>Submitted</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td><a href="{{ route('admin.offline-bookings.show',$row->booking_id) }}">{{ $row->booking_no }}</a></td><td>{{ $row->fulfillment }}</td><td>{{ $row->payment }}</td><td>{{ $row->cancellation??'—' }}</td><td>{{ $row->refund??'—' }}</td><td>{{ $row->created_at }}</td></tr>@empty<tr><td colspan="6">No offline bookings.</td></tr>@endforelse</tbody></table></div>{{ $rows->links() }}
@endsection
