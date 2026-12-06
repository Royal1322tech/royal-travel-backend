@extends('admin.layouts.app')
@section('title','Account Review')
@section('content')
@include('admin.account-review.style')
<div class="ar"><h1>Account Review</h1><p>Hotel booking review · B2B / B2C</p>
<form class="ar-panel ar-filters" method="get">
<input name="search" placeholder="Royal ID, API ID, guest, hotel, company, supplier" value="{{ $filters['search'] ?? '' }}">
<input name="status" placeholder="Booking status" value="{{ $filters['status'] ?? '' }}">
<select name="channel"><option value="">All channels</option>@foreach(['b2b','b2c'] as $channel)<option @selected(($filters['channel']??'')===$channel)>{{ $channel }}</option>@endforeach</select>
<label>Cancellation <select name="cancellation_status"><option value="">All</option>@foreach(['none','requested','pending_admin','awaiting_acceptance','pending_supplier','cancelled','rejected','failed','manual_review'] as $state)<option value="{{ $state }}" @selected(($filters['cancellation_status']??'')===$state)>{{ $state }}</option>@endforeach</select></label>
@if($finance)<label>Refund <select name="refund_status"><option value="">All</option>@foreach(['pending','pending_review','full_approved','partial_approved','processing','completed','not_required','rejected','failed','manual_review'] as $state)<option value="{{ $state }}" @selected(($filters['refund_status']??'')===$state)>{{ $state }}</option>@endforeach</select></label>@endif
<label>Created from <input type="date" name="from" value="{{ $filters['from']??'' }}"></label><label>To <input type="date" name="to" value="{{ $filters['to']??'' }}"></label><button>Search</button><a href="{{ route('admin.account-review.index') }}">Reset</a></form>
<div class="ar-panel"><h2>{{ $bookings->total() }} matching bookings</h2><div class="ar-scroll"><table><thead><tr>@foreach(['Royal ID','Company / channel','Guest','Hotel / rooms','Stay','Supplier / API ID','Royal status','Supplier attempt','Cancellation','Refund status','Created','Action'] as $label)<th>{{ $label }}</th>@endforeach @if($finance)<th>Requested refund</th>@endif</tr></thead><tbody>
@forelse($bookings as $b)<tr><td>{{ $b->booking_no }}</td><td>{{ $b->company??'—' }} / {{ strtoupper($b->channel) }}</td><td>{{ $b->guest_name??'Not recorded' }}</td><td>{{ $b->hotel??'Not recorded' }} / {{ $b->rooms_count??'—' }}</td><td>{{ $b->check_in??'—' }} – {{ $b->check_out??'—' }}</td><td>{{ $b->supplier??'—' }} / {{ $b->supplier_reference??'—' }}</td><td>{{ $b->status }}</td><td>{{ $b->supplier_state??'Unknown' }}</td><td>{{ $b->cancellation_status??'No request' }}<br>{{ $b->cancellation_source??'' }}</td><td>{{ $b->refund_status??'—' }}</td><td>{{ $b->created_at }}</td><td><a href="{{ route('admin.account-review.show',$b->id) }}">Review</a></td>@if($finance)<td>{{ $b->refund_cents === null ? '—' : number_format($b->refund_cents/100,2).' USD' }}</td>@endif</tr>@empty<tr><td colspan="{{ $finance ? 13 : 12 }}">No bookings found.</td></tr>@endforelse
</tbody></table></div>{{ $bookings->links() }}</div></div>
@endsection
