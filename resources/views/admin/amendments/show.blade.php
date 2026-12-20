@extends('admin.layouts.app')
@section('title', 'Booking Amendment')
@section('content')
<a href="{{ route('admin.amendments.index') }}">All amendments</a>
<h1>Booking Amendment</h1>
<p>Booking <a href="{{ route('admin.bookings.show', $amendment['booking_id']) }}">{{ $amendment['booking_id'] }}</a></p>
<p>Status: {{ $amendment['status'] }}</p>
<h2>Requested changes</h2>
<p style="white-space: pre-wrap">{{ $amendment['requested_changes'] }}</p>
<p>Manual quotations are proposed changes only. Customer approval records consent only. Supplier execution and payment require separate authorization.</p>
@if(app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(), 'bookings.manage'))
    @if(in_array($amendment['status'], ['pending','under_review','awaiting_customer_approval']))
        @if($amendment['status'] === 'pending')
            <form method="post" action="{{ route('admin.amendments.action', $amendment['id']) }}">
                @csrf
                <button name="action" value="review">Start review</button>
            </form>
        @else
            <form method="post" action="{{ route('admin.amendments.action', $amendment['id']) }}">
                @csrf
                <h2>Issue manual quotation</h2>
                <label>Amount <input name="amount" type="number" min="0" step="0.000001" required></label>
                <label>Currency <input name="currency" maxlength="3" required></label>
                <label>Description <textarea name="description" maxlength="5000" required></textarea></label>
                <label>Expires (UTC) <input name="expires_at" type="datetime-local" required></label>
                <button name="action" value="quote">Issue quotation</button>
            </form>
        @endif
        <form method="post" action="{{ route('admin.amendments.action', $amendment['id']) }}">
            @csrf
            <label>Rejection reason <textarea name="message" maxlength="5000" required></textarea></label>
            <button name="action" value="reject">Reject request</button>
        </form>
    @endif
    @if(in_array($amendment['status'], \App\Services\Bookings\BookingAmendments::ACTIVE))
        <form method="post" action="{{ route('admin.amendments.action', $amendment['id']) }}">
            @csrf
            <label>Message to customer <textarea name="message" maxlength="5000" required></textarea></label>
            <button name="action" value="message">Send message</button>
        </form>
    @endif
@endif
<h2>Manual quotations</h2>
@foreach($quotations as $quote)
    <p>Version {{ $quote->version }} — {{ $quote->amount }} {{ $quote->currency }} — expires {{ $quote->expires_at }}</p>
    <p style="white-space: pre-wrap">{{ $quote->description }}</p>
@endforeach
{{ $quotations->links() }}
<h2>History</h2>
@foreach($history as $event)
    <p>{{ $event->created_at }} — {{ $event->actor_type }} — {{ $event->action }} — {{ $event->to_status }} @if($event->quote_version) (quotation {{ $event->quote_version }}) @endif</p>
    <p style="white-space: pre-wrap">{{ $event->message }}</p>
@endforeach
{{ $history->links() }}
@endsection
