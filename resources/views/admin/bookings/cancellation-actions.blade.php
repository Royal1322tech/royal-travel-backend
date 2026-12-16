@php
    $permissions = app(\App\Modules\Identity\Services\PermissionService::class);
    $canCancel = $permissions->adminCan(auth()->user(), 'bookings.view') && $permissions->adminCan(auth()->user(), 'bookings.cancel');
    $canRefund = $permissions->adminCan(auth()->user(), 'account_review.view') && $permissions->adminCan(auth()->user(), 'account_review.finance');
    $unpaidDeferred = \App\Services\Bookings\Deferred\DeferredPayments::unpaid($booking->id);
@endphp
@if($canCancel && $cr->sent_at === null && in_array($cr->status, ['pending_admin','awaiting_acceptance'], true))
    <form method="POST" action="{{ route('admin.bookings.cancellation.decide', [$booking->id, $cr->id]) }}">
        @csrf
        <label>Decision reason <input name="reason" maxlength="1000"></label>
        @if($cr->status === 'pending_admin')<button name="action" value="approve">Approve cancellation</button>@endif
        @unless($unpaidDeferred)<button name="action" value="reject">Reject cancellation</button>@endunless
    </form>
@endif
@if($canCancel && ($cr->sent_at !== null || ($unpaidDeferred && $cr->status === 'manual_review')) && in_array($cr->status, ['pending_supplier','manual_review'], true))
    @if($cr->status === 'manual_review')
        <p>The supplier outcome is unconfirmed. Check the supplier portal or contact supplier support, then recheck here. This action only checks status.</p>
    @endif
    <form method="POST" action="{{ route('admin.bookings.cancellation.decide', [$booking->id, $cr->id]) }}">
        @csrf
        <button name="action" value="recheck">Recheck cancellation status</button>
    </form>
@endif
@if($canRefund && $cr->supplier_confirmed_at)
    @if($cr->refund_status === 'pending_review')
        <p>{{ $cr->supplier_refund_cents === null ? 'Verify the supplier refund before approving a wallet credit.' : 'Royal Finance approval is required before the company wallet is credited.' }}</p>
    @elseif($cr->refund_status === 'failed')
        <p>Review the wallet account and captured payment before retrying settlement.</p>
    @endif
    <p>Supplier cancellation charge {{ $cr->supplier_charge_cents === null ? 'Awaiting verification' : $cr->supplier_currency.' '.number_format($cr->supplier_charge_cents / 100, 2) }}</p>
    <p>Supplier refund {{ $cr->supplier_refund_cents === null ? 'Awaiting verification' : $cr->supplier_currency.' '.number_format($cr->supplier_refund_cents / 100, 2) }}</p>
    <p>Approved agency wallet refund {{ $cr->approved_refund_cents === null ? '—' : number_format($cr->approved_refund_cents / 100, 2).' '.trim($cr->currency) }}</p>
    <p>Settled agency wallet refund {{ $cr->settled_refund_cents === null ? '—' : number_format($cr->settled_refund_cents / 100, 2).' '.trim($cr->currency) }}</p>
    <form method="POST" action="{{ route('admin.bookings.cancellation.refund', [$booking->id, $cr->id]) }}">
        @csrf
        <label>Reason or refund note <input name="reason" maxlength="1000"></label>
        @if(in_array($cr->refund_status, ['pending', 'pending_review', 'manual_review'], true))
            <button name="action" value="verify">Verify supplier refund amounts</button>
        @endif
        @if($cr->refund_status === 'pending_review')
            @if($cr->supplier_refund_cents > 0 && $cr->paid_cents > 0)
                <label>Agency wallet amount (minor units) <input name="amount_cents" type="number" step="1" min="1" max="{{ $cr->paid_cents }}"></label>
                <button name="action" value="approve_full">Approve full refund</button>
                <button name="action" value="approve_partial">Approve partial refund</button>
                <button name="action" value="adjust">Approve adjusted amount</button>
            @endif
            <button name="action" value="reject">Reject refund</button>
        @elseif($cr->refund_status === 'failed')
            <button name="action" value="retry">Retry settlement</button>
        @endif
        <button name="action" value="note">Add refund note</button>
    </form>
@endif
@if($canCancel || $canRefund)
    <details>
        <summary>Cancellation and refund history</summary>
        @foreach(\Illuminate\Support\Facades\DB::table('rt_cancellation_events')->where('request_id',$cr->id)->orderBy('id')->get(['id','event','actor_id','reason','mail_state','created_at']) as $event)
            <p>{{ $event->created_at }} · {{ str_replace('_', ' ', $event->event) }} · {{ $event->actor_id ?? 'System' }} @if($event->reason) · {{ $event->reason }} @endif @if($event->mail_state) · Email {{ $event->mail_state }} (event {{ $event->id }}) @endif</p>
        @endforeach
    </details>
@endif
