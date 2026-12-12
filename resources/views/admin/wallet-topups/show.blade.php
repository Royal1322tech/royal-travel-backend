@extends('admin.layouts.app')
@section('title','Bank Transfer Details')
@section('content')
<h1 class="text-2xl font-bold">{{ $row->reference }}</h1>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<p>{{ \App\Services\Finance\BankTransferFunding::DISCLAIMER }}</p>
@if($notices->isNotEmpty())<p role="status">Finance notification: this transfer requires independent review.</p>@endif
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:20px;margin:20px 0">
<section style="background:white;border-radius:14px;padding:20px">
<h2>Request</h2><dl>
@foreach(['company_name'=>'Company','submitter_name'=>'Submitter','booking_no'=>'Booking','status'=>'Status','created_at'=>'Created','submitted_at'=>'Receipt submitted','reviewed_at'=>'Reviewed','reviewed_by'=>'Reviewer','bank_reference'=>'Bank reference','decision_reason'=>'Decision reason'] as $field=>$label)
<dt>{{ $label }}</dt><dd style="overflow-wrap:anywhere">{{ $row->$field ?? '—' }}</dd>
@endforeach</dl>
<p>Requested {{ $row->currency }} {{ number_format($row->amount_cents/100,2) }}</p>
<p>Verified {{ $row->verified_currency ?? '—' }} {{ $row->verified_amount_cents === null ? '—' : number_format($row->verified_amount_cents/100,2) }}</p>
<p>Credited {{ $row->verified_currency ?? '—' }} {{ $row->credited_amount_cents === null ? '—' : number_format($row->credited_amount_cents/100,2) }}</p>
</section>
<section style="background:white;border-radius:14px;padding:20px"><h2>Immutable transfer instructions</h2>
<dl>@foreach(json_decode($row->bank_snapshot,true) ?? [] as $field=>$value)<dt>{{ ucfirst(str_replace('_',' ',$field)) }}</dt><dd style="overflow-wrap:anywhere">{{ $value ?? '—' }}</dd>@endforeach</dl>
@if($row->receipt_path && $row->receipt_sha256)
<p><a target="_blank" rel="noopener noreferrer" href="{{ route('admin.wallet-topups.receipt',$row->id) }}">View receipt</a> ·
<a href="{{ route('admin.wallet-topups.receipt',[$row->id,'download'=>1]) }}">Download receipt</a></p>
@else<p>Receipt unavailable or legacy receipt requires manual review.</p>@endif
</section></div>
@if($row->workflow_version === \App\Services\Finance\BankTransferFunding::VERSION && $row->status === 'pending' && config('bank_transfer.enabled') && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'wallet_topups.manage'))
<form method="POST" action="{{ route('admin.wallet-topups.review',$row->id) }}" data-bank-decision style="background:white;padding:20px;border-radius:14px">
@csrf
<label>Verified amount in minor units (100 = USD 1)
<input type="number" min="1" max="100000000" name="verified_amount_cents" value="{{ old('verified_amount_cents',$row->amount_cents) }}" @readonly(!app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'wallet_topups.adjust'))></label>
<input type="hidden" name="verified_currency" value="USD">
<label>Bank reference <input name="bank_reference" maxlength="120" value="{{ old('bank_reference') }}"></label>
<label>Decision / adjustment reason <textarea name="reason" maxlength="2000">{{ old('reason') }}</textarea></label>
<label><input type="checkbox" name="funds_received" value="1"> I independently verified that funds arrived. A receipt alone is insufficient.</label>
<button name="decision" value="approve">Approve wallet funding</button>
<button name="decision" value="reject">Reject</button>
<p aria-live="polite" data-progress></p>
</form>
@else<p>Financial actions unavailable for this request. Legacy requests are read only.</p>@endif
<h2>Decision and notification history</h2>
@forelse($history as $event)<article style="border-top:1px solid #ddd;padding:12px">
<p>{{ $event->created_at }} · {{ $event->event }} · Actor {{ $event->actor_id }}</p>
@foreach(json_decode($event->details,true) ?? [] as $key=>$value)<p>{{ $key }}: {{ $value ?? '—' }}</p>@endforeach
<p>Notification {{ $event->notified_at ? 'delivered to in-app inbox' : 'pending retry' }}</p>
</article>@empty<p>No new-workflow history. Original legacy records are preserved.</p>@endforelse
<script>
document.querySelector('[data-bank-decision]')?.addEventListener('submit', function(event) {
    if (this.dataset.sending) { event.preventDefault(); return; }
    const input = document.createElement('input');
    input.type = 'hidden'; input.name = 'decision'; input.value = event.submitter.value;
    this.append(input); this.dataset.sending = '1';
    this.querySelectorAll('button').forEach(button => button.disabled = true);
    this.querySelector('[data-progress]').textContent = 'Saving decision…';
});
</script>
@endsection
