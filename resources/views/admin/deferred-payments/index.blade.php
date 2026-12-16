@extends('admin.layouts.app')
@section('title','Pay Later')
@section('content')
<h1>Pay Later bookings</h1>
<p>New acceptance: @foreach($gates as $name => $on){{ $name }} {{ $on ? 'enabled' : 'disabled' }}{{ $loop->last ? '.' : ' · ' }}@endforeach Existing bookings are processed regardless of these settings.</p>
@unless($operationsConfigured)<p role="alert" style="color:#b42335"><strong>The Royal Operations recipient is not configured.</strong> Alerts are stored but not sent. Set ROYAL_BOOKING_EMAIL.</p>@endunless
@if($summary['overdue'] > 0)<p role="alert" style="color:#b42335"><strong>{{ $summary['overdue'] }} booking(s) passed their deadline more than 5 minutes ago and are not processed.</strong> Check that the scheduler is running. Payment is already blocked for them.</p>@endif
<style>.dp-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin:16px 0}.dp-cards div{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px}.dp-cards strong{display:block;font-size:20px}.dp-filter{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0}</style>
<div class="dp-cards">
<div>Unpaid exposure (confirmed, payable)<strong>USD {{ number_format($summary['payable']->minor / 100, 2) }}</strong>{{ $summary['payable']->n }} booking(s)</div>
<div>Cancellation under verification<strong>USD {{ number_format($summary['unresolved']->minor / 100, 2) }}</strong>{{ $summary['unresolved']->n }} booking(s)</div>
<div>Deliveries needing attention<strong>{{ $summary['deliveries'] }}</strong>Review or missing recipient</div>
</div>
<form class="dp-filter" method="GET"><label>View <select name="view">@foreach(['open'=>'Open','attention'=>'Needs attention','paid'=>'Paid','closed'=>'Closed unpaid'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['view'] ?? 'open')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>Source <select name="source"><option value="">All</option>@foreach(['ratehawk'=>'RateHawk','offline'=>'Offline'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['source'] ?? '')===$value)>{{ $label }}</option>@endforeach</select></label><button>Filter</button></form>
<div style="overflow:auto"><table class="table"><thead><tr><th>Booking</th><th>Company</th><th>Source</th><th>Booking status</th><th>Payment</th><th>Amount</th><th>Deadline (UTC)</th><th>Cancellation / review</th></tr></thead><tbody>
@forelse($rows as $row)<tr>
<td><a href="{{ $row->source==='offline' ? route('admin.offline-bookings.show',$row->booking_id) : route('admin.account-review.show',$row->booking_id) }}">{{ $row->booking_no }}</a></td>
<td>{{ $row->legal_name }}</td><td>{{ $row->source==='offline'?'Offline':'RateHawk' }}</td><td>{{ str_replace('_',' ',$row->status) }}</td><td>{{ $row->state }}</td>
<td>{{ trim($row->currency) }} {{ number_format($row->amount_minor/100,2) }}</td><td>{{ \Carbon\Carbon::parse($row->deadline_at)->utc()->format('Y-m-d H:i') }}</td>
<td>{{ str_replace('_',' ',$row->state==='unpaid' ? ($row->review_reason ?? '—') : ($row->release_state ?? '—')) }}</td></tr>
@empty<tr><td colspan="8">No pay later bookings in this view.</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}
@endsection
