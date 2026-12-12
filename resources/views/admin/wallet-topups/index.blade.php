@extends('admin.layouts.app')
@section('title','Wallet Top-up Requests')
@section('content')
<h1 class="text-2xl font-bold">Wallet Top-up Requests</h1>
<p>Pending finance review: {{ $pending }}</p>
<p>A receipt is not proof of received funds. Verify funds independently before approval. Booking confirmation remains a separate customer action.</p>
@if(!config('bank_transfer.enabled'))<p role="status">Funding is disabled. Existing requests remain visible; financial decisions are unavailable.</p>@endif
@if(session('success'))<p>{{ session('success') }}</p>@endif
<form method="GET"><label>Search reference/company <input name="q" maxlength="120" value="{{ request('q') }}"></label>
<label>Status <select name="status"><option value="">All</option>@foreach(['instructions','pending','approved','rejected'] as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select></label><button>Filter</button></form>
<div style="overflow:auto;background:white;padding:20px;border-radius:14px">
<table style="width:100%;min-width:800px;text-align:left">
<thead><tr>@foreach(['Reference','Company','Submitter','Requested','Verified / credited','Booking','Status'] as $heading)<th style="padding:12px">{{ $heading }}</th>@endforeach</tr></thead>
<tbody>@forelse($rows as $row)
<tr style="border-top:1px solid #ddd"><td style="padding:12px"><a href="{{ route('admin.wallet-topups.show',$row->id) }}">{{ $row->reference }}</a></td>
<td>{{ $row->company_name }}</td><td>{{ $row->submitter_name }}</td>
<td>{{ $row->currency }} {{ number_format($row->amount_cents / 100,2) }}</td>
<td>{{ $row->verified_currency ?? '—' }} {{ $row->verified_amount_cents === null ? '—' : number_format($row->verified_amount_cents/100,2) }} / {{ $row->credited_amount_cents === null ? '—' : number_format($row->credited_amount_cents/100,2) }}</td>
<td>{{ $row->booking_no ?? '—' }}</td><td>{{ $row->status }} @if(!$row->workflow_version)(Legacy mock, read only)@endif</td></tr>
@empty<tr><td colspan="7">No requests.</td></tr>@endforelse</tbody></table>
{{ $rows->links() }}</div>
@endsection
