<section class="ar-panel"><h2>Cancellation &amp; settlement</h2>
<dl><dt>Policy verified</dt><dd>{{ filter_var($policy->verified ?? false,FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No / unavailable' }}</dd>
<dt>Royal deadline (UTC)</dt><dd>{{ $policy?->royal_deadline ? \Carbon\Carbon::parse($policy->royal_deadline)->utc()->toIso8601String() : 'Not recorded' }}</dd>
<dt>Supplier deadline (UTC)</dt><dd>{{ $policy?->supplier_deadline ? \Carbon\Carbon::parse($policy->supplier_deadline)->utc()->toIso8601String() : 'Not recorded' }}</dd></dl>
@if($policy && ($finance || app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(), 'bookings.cancel')))
<details><summary>Original supplier cancellation rules</summary><pre>{{ $policy->supplier_policy }}</pre></details>
@endif
@forelse($cancellations as $cr)
<h3>Request {{ $cr->id }}</h3><dl>
@foreach(['status'=>'Cancellation status','source'=>'Source','requested_by'=>'Actor ID','reason'=>'Reason','created_at'=>'Requested at','sent_at'=>'Dispatch recorded at','supplier_confirmed_at'=>'Supplier confirmed at','completed_at'=>'Cancellation completed at','refund_status'=>'Refund status'] as $key=>$label)<dt>{{ $label }}</dt><dd>{{ $cr->$key ?? 'Not recorded' }}</dd>@endforeach
</dl>
@if($finance)
<dl><dt>Captured amount recorded at request</dt><dd>{{ $cr->paid_cents === null ? 'Unknown / manual review' : number_format($cr->paid_cents/100,2).' USD' }}</dd>
<dt>Requested wallet refund</dt><dd>{{ $cr->refund_cents === null ? 'Unknown / manual review' : number_format($cr->refund_cents/100,2).' USD' }}</dd>
<dt>Recorded penalty (basis not specified)</dt><dd>{{ $cr->penalty_amount === null ? 'Not recorded' : $cr->penalty_amount.' '.$cr->currency }}</dd></dl>
@php $supplierResult=json_decode($cr->supplier_result ?? '{}',true); @endphp
<h4>Supplier reported amounts (not a verified cash settlement)</h4>
<dl>@foreach(['amount_payable','amount_refunded','amount_sell'] as $key)<dt>{{ str_replace('_',' ',$key) }}</dt><dd>{{ isset($supplierResult[$key]) ? (is_scalar($supplierResult[$key]) ? (string)$supplierResult[$key].' (currency not recorded)' : json_encode($supplierResult[$key],JSON_UNESCAPED_UNICODE)) : 'Not recorded' }}</dd>@endforeach</dl>
@endif
@include('admin.bookings.cancellation-actions')
@empty<p>No cancellation requests recorded.</p>@endforelse
@if($finance)
<h3>Original pricing and actual wallet movements</h3>
<dl><dt>Approved booking total</dt><dd>{{ $booking->approved_total === null ? 'Not recorded' : $booking->approved_total.' '.$booking->currency }}</dd>
<dt>First approved price snapshot — supplier cost</dt><dd>{{ $purchasePrice?->supplier_cost === null ? 'Not recorded' : $purchasePrice->supplier_cost.' '.$purchasePrice->currency }}</dd>
<dt>Latest snapshot — customer selling total</dt><dd>{{ $price?->customer_total === null ? 'Not recorded' : $price->customer_total.' '.$price->currency }}</dd></dl>
<div class="ar-scroll"><table><thead><tr><th>Ledger entry</th><th>Amount (USD)</th><th>Wallet after (USD)</th><th>Reference</th><th>Recorded at</th></tr></thead><tbody>
@forelse($walletEntries as $entry)<tr><td>{{ $entry->type }}</td><td>{{ number_format($entry->amount_cents/100,2) }}</td><td>{{ number_format($entry->wallet_after_cents/100,2) }}</td><td>{{ $entry->reference }}</td><td>{{ $entry->created_at }}</td></tr>@empty<tr><td colspan="5">No matching wallet ledger entries. No refund is inferred.</td></tr>@endforelse
</tbody></table></div>
@php
$captures=$walletEntries->where('type','wallet_booking_capture');
$credits=$walletEntries->where('type','wallet_booking_refund');
$latest=$cancellations->first();
$matched=$captures->count()===1 && $credits->count()===1 && $latest && $latest->supplier_confirmed_at && $latest->refund_status==='completed' && ($latest->settled_refund_cents ?? $latest->refund_cents)!==null && (int)$credits->first()->amount_cents===(int)($latest->settled_refund_cents ?? $latest->refund_cents) && (int)$captures->first()->amount_cents===(int)$latest->paid_cents && (int)$credits->first()->amount_cents<=(int)$captures->first()->amount_cents;
@endphp
<dl><dt>Wallet reconciliation</dt><dd>{{ $matched ? 'Recorded refund matches capture and request' : ($latest && $latest->refund_status==='not_required' && $credits->isEmpty() ? 'No wallet refund recorded; request marked not required' : 'Not verified / review required') }}</dd>
<dt>Actual wallet refund</dt><dd>{{ $credits->count()===1 ? number_format($credits->first()->amount_cents/100,2).' USD' : 'Not established' }}</dd>
<dt>Net wallet amount retained (before supplier settlement)</dt><dd>{{ $matched ? number_format(($captures->first()->amount_cents-$credits->first()->amount_cents)/100,2).' USD' : 'Not established' }}</dd>
<dt>Supplier cash settlement / final profit</dt><dd>Not verified by stored cancellation response. Review supplier statement and reconciliation cases.</dd></dl>
@endif
</section>
