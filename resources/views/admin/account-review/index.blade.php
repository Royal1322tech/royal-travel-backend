@extends('admin.layouts.app')
@section('title','Account Review')
@section('content')
@include('admin.account-review.style')
<style>
.ar.ar-modern{--navy:#02143c;--muted:#667085;--line:#e6e9ef;color:var(--navy);max-width:1600px;margin:auto;font-size:13px}.ar-modern *{box-sizing:border-box}.ar-modern .arm-head{margin:0 0 22px}.ar-modern .arm-head h1{font-size:26px;margin:0 0 5px;font-weight:700}.ar-modern .arm-muted{color:var(--muted);font-size:12px;display:block;overflow-wrap:anywhere}.ar-modern .arm-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;margin-bottom:18px;min-width:0}.ar-modern .arm-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;align-items:end}.ar-modern .arm-search{grid-column:1/-1}.ar-modern label{display:grid;gap:6px;font-size:12px;font-weight:600}.ar-modern input,.ar-modern select{width:100%;min-width:0;height:40px;border:1px solid #dce1e8;border-radius:8px;background:white;padding:8px 10px;font:inherit;color:var(--navy)}.ar-modern .arm-buttons{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.ar-modern .arm-btn{display:inline-flex;align-items:center;justify-content:center;background:var(--navy);color:white;border:1px solid var(--navy);border-radius:8px;padding:9px 14px;font:inherit;font-weight:600;text-decoration:none;cursor:pointer}.ar-modern .arm-reset{color:var(--muted);background:white;border-color:var(--line)}.ar-modern .arm-table-card{padding:0;overflow:hidden}.ar-modern .arm-table-head{padding:18px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.ar-modern .arm-table-head h2{font-size:16px;margin:0}.ar-modern .arm-scroll{overflow:auto;max-height:70vh;overscroll-behavior:contain}.ar-modern .arm-table{width:100%;min-width:850px;border-collapse:separate;border-spacing:0;table-layout:auto}.ar-modern .arm-table th,.ar-modern .arm-table td{padding:13px 12px;text-align:left;vertical-align:middle;border-bottom:1px solid #edf0f4;white-space:normal;overflow-wrap:anywhere}.ar-modern .arm-table th{position:sticky;top:0;z-index:2;background:#f5f7fa;color:#526074;font-size:11px;font-weight:700}.ar-modern .arm-table td{background:white}.ar-modern .arm-main:hover td{background:#fafbfc}.ar-modern .arm-table .arm-action{position:sticky;right:0;z-index:1;min-width:125px;box-shadow:-5px 0 8px #02143c05}.ar-modern .arm-table th.arm-action{z-index:3}.ar-modern .arm-ref{font-weight:650;font-size:12px;display:block}.ar-modern .arm-status{display:inline-flex;align-items:center;gap:5px;border-radius:6px;padding:4px 8px;background:#edf0f5;color:#526074;font-size:11px;white-space:normal}.ar-modern .arm-status:before{content:'';width:6px;height:6px;background:currentColor;border-radius:50%;flex-shrink:0}.ar-modern .arm-status[data-status="confirmed"],.ar-modern .arm-status[data-status="completed"]{background:#e7f5ed;color:#16754a}.ar-modern .arm-status[data-status="pending"],.ar-modern .arm-status[data-status="pending_supplier"]{background:#fff3df;color:#946000}.ar-modern .arm-status[data-status="failed"],.ar-modern .arm-status[data-status="cancelled"]{background:#fce9e9;color:#b42335}.ar-modern .arm-review{font-weight:650;color:#946000;text-decoration:none;font-size:12px}.ar-modern .arm-toggle{border:1px solid var(--line);border-radius:6px;background:white;color:var(--navy);padding:5px 8px;cursor:pointer;font:inherit}.ar-modern .arm-toggle[aria-expanded="true"]{background:#edf0f5}.ar-modern .arm-extra[hidden]{display:none!important}.ar-modern .arm-extra td{background:#f8f9fb}.ar-modern .arm-detail-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin:0;padding:8px}.ar-modern .arm-detail-grid dt{font-size:11px;color:var(--muted);margin-bottom:4px}.ar-modern .arm-detail-grid dd{margin:0;font-weight:600;overflow-wrap:anywhere}.ar-modern .arm-pagination{padding:16px 20px}.ar-modern :focus-visible{outline:2px solid #b7731e;outline-offset:2px}@media(max-width:700px){.ar-modern .arm-card{padding:14px}.ar-modern .arm-table-card{padding:0}.ar-modern .arm-filters{grid-template-columns:repeat(2,minmax(0,1fr))}.ar-modern .arm-scroll{max-height:65vh}}

.ar-modern .arm-table th{background:#eaf0f8;color:#233b60;border-bottom:1px solid #d6e0ee}
.ar-modern .arm-main:nth-child(4n+3) td{background:#f7f9fc}
.ar-modern .arm-main:hover td{background:#edf3fc}
.ar-modern .arm-ref{color:#173a69}
.ar-modern .arm-status[data-status="draft"]{background:#e7efff;color:#2854a0}
.ar-modern .arm-status[data-status="archived"]{background:#eee9f6;color:#70518f}
.ar-modern .arm-review{display:inline-flex;padding:6px 10px;border-radius:7px;background:#f6eee4;color:#925916}
.ar-modern .arm-review:hover{background:#ead8bf}
.ar-modern .arm-extra td{background:#eef3fa}
.ar-modern .arm-toggle{background:#eef3fa;border-color:#d6e0ee;color:#233b60}

/* Responsive Account Review */
.ar.ar-modern{width:100%;min-width:0;container-type:inline-size}
.ar-modern .arm-card,.ar-modern .arm-scroll,.ar-modern .arm-filters label{min-width:0;max-width:100%}
.ar-modern .arm-filters{grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr))}
.ar-modern input,.ar-modern select{min-height:44px;height:auto;max-width:100%}
.ar-modern .arm-btn,.ar-modern .arm-review,.ar-modern .arm-toggle{min-height:44px;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box}
.ar-modern .arm-toggle{min-width:44px}
.ar-modern .arm-pagination{max-width:100%;overflow-x:auto}
.ar-modern .arm-detail-grid>div{min-width:0}
.ar-modern .arm-mobile-label{display:none}
@container (max-width:900px){
 .ar-modern .arm-filters{grid-template-columns:repeat(2,minmax(0,1fr))}
 .ar-modern .arm-scroll{max-height:none;overflow-x:auto}
 .ar-modern .arm-table th,.ar-modern .arm-table .arm-action{position:static;box-shadow:none}
}
@container (max-width:650px){
 .ar-modern .arm-head h1{font-size:22px}
 .ar-modern .arm-card{padding:14px}
 .ar-modern .arm-filters{grid-template-columns:minmax(0,1fr);gap:12px}
 .ar-modern .arm-filters input,.ar-modern .arm-filters select{font-size:16px}
 .ar-modern .arm-buttons{width:100%;flex-wrap:wrap}
 .ar-modern .arm-filters .arm-btn{flex:1 1 0;min-width:0}
 .ar-modern .arm-table-card{padding:0;background:transparent;border:0;overflow:visible}
 .ar-modern .arm-table-head{padding:0 0 14px}
 .ar-modern .arm-scroll{overflow:visible;max-height:none}
 .ar-modern .arm-table,.ar-modern .arm-table tbody{display:block;width:100%;min-width:0}
 .ar-modern .arm-table thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
 .ar-modern .arm-table tr{display:block;width:100%;min-width:0;border:1px solid var(--line);border-radius:12px;background:#fff;margin-bottom:12px;padding:12px}
 .ar-modern .arm-table .arm-main td{display:grid;grid-template-columns:minmax(0,38%) minmax(0,1fr);gap:10px;width:100%;min-width:0;padding:12px 0;background:transparent;text-align:start}
 .ar-modern .arm-mobile-label{display:block;font-size:11px;color:var(--muted);font-weight:650;overflow-wrap:anywhere}
 .ar-modern .arm-cell-value{min-width:0;overflow-wrap:anywhere}
 .ar-modern .arm-table .arm-main td:last-child{display:block;border-bottom:0;padding-bottom:0}
 .ar-modern .arm-main .arm-review{flex:1}
 .ar-modern .arm-table .arm-extra{margin-top:-6px;background:#eef3fa}
 .ar-modern .arm-table .arm-extra td,.ar-modern .arm-table .arm-empty td{display:block;width:100%;padding:0;border:0;background:transparent}
 .ar-modern .arm-detail-grid{grid-template-columns:minmax(0,1fr);gap:12px;padding:4px}
 .ar-modern .arm-pagination{padding:12px 0}
}
@media(max-width:375px){.ar-modern .arm-card{padding:12px}.ar-modern .arm-table-card{padding:0}.ar-modern .arm-table tr.arm-main{padding:10px}}

</style>
<div class="ar ar-modern">
    <header class="arm-head"><h1>Account Review</h1><span class="arm-muted">Hotel booking review · B2B / B2C</span></header>
    <form class="arm-card arm-filters" method="get">
        <label class="arm-search">Search bookings<input name="search" placeholder="Royal ID, API ID, guest, hotel, company, supplier" value="{{ $filters['search'] ?? '' }}"></label>
        <label>Booking status<input name="status" placeholder="Booking status" value="{{ $filters['status'] ?? '' }}"></label>
        <label>Channel<select name="channel"><option value="">All channels</option>@foreach(['b2b','b2c'] as $channel)<option @selected(($filters['channel']??'')===$channel)>{{ $channel }}</option>@endforeach</select></label>
        <label>Cancellation<select name="cancellation_status"><option value="">All</option>@foreach(['none','pending_admin_approval','approved','completed','requested','pending_admin','awaiting_acceptance','pending_supplier','cancelled','rejected','failed','manual_review'] as $state)<option value="{{ $state }}" @selected(($filters['cancellation_status']??'')===$state)>{{ $state }}</option>@endforeach</select></label>
        @if($finance)<label>Refund<select name="refund_status"><option value="">All</option>@foreach(['approved','not_applicable','pending','pending_review','full_approved','partial_approved','processing','completed','not_required','rejected','failed','manual_review'] as $state)<option value="{{ $state }}" @selected(($filters['refund_status']??'')===$state)>{{ $state }}</option>@endforeach</select></label>@endif
        <label>Created from<input type="date" name="from" value="{{ $filters['from']??'' }}"></label>
        <label>To<input type="date" name="to" value="{{ $filters['to']??'' }}"></label>
        <div class="arm-buttons"><button class="arm-btn">Search</button><a class="arm-btn arm-reset" href="{{ route('admin.account-review.index') }}">Reset</a></div>
    </form>
    <section class="arm-card arm-table-card">
        <div class="arm-table-head"><div><h2>Bookings</h2><span class="arm-muted">{{ $bookings->total() }} matching bookings</span></div><span class="arm-muted">Expand a row for additional details</span></div>
        <div class="arm-scroll" tabindex="0" aria-label="Bookings table">
            <table class="arm-table" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Royal ID</th><th role="columnheader" scope="col">Guest / Hotel</th><th role="columnheader" scope="col">Stay</th><th role="columnheader" scope="col">Royal status</th><th role="columnheader" scope="col">Cancellation / Refund</th><th role="columnheader" scope="col" class="arm-action">Action</th></tr></thead>
                <tbody role="rowgroup">
                @forelse($bookings as $b)
                    <tr role="row" class="arm-main">
                        <td role="cell"><span class="arm-mobile-label" aria-hidden="true">Royal ID</span><div class="arm-cell-value"><span class="arm-ref">{{ $b->booking_no }}</span></div></td>
                        <td role="cell"><span class="arm-mobile-label" aria-hidden="true">Guest / Hotel</span><div class="arm-cell-value"><span class="arm-ref">{{ $b->guest_name??'Not recorded' }}</span><span class="arm-muted">{{ $b->hotel??'Not recorded' }} / {{ $b->rooms_count??'—' }} rooms</span></div></td>
                        <td role="cell"><span class="arm-mobile-label" aria-hidden="true">Stay</span><div class="arm-cell-value"><span>{{ $b->check_in??'—' }}</span><span class="arm-muted">to {{ $b->check_out??'—' }}</span></div></td>
                        <td role="cell"><span class="arm-mobile-label" aria-hidden="true">Royal status</span><div class="arm-cell-value"><span class="arm-status" data-status="{{ $b->status }}">{{ $b->status }}</span></div></td>
                        <td role="cell"><span class="arm-mobile-label" aria-hidden="true">Cancellation / Refund</span><div class="arm-cell-value"><span>{{ $b->cancellation_status??'No request' }}</span><span class="arm-muted">Refund: {{ $b->refund_status??'—' }}</span></div></td>
                        <td role="cell" class="arm-action"><div class="arm-buttons"><a class="arm-review" href="{{ route('admin.account-review.show',$b->id) }}">Review</a><button type="button" class="arm-toggle" aria-expanded="false" aria-controls="arm-extra-{{ $b->id }}" aria-label="Toggle additional booking details">+</button></div></td>
                    </tr>
                    <tr role="row" class="arm-extra" id="arm-extra-{{ $b->id }}" hidden><td role="cell" colspan="6"><dl class="arm-detail-grid">
                        <div><dt>Company / channel</dt><dd>{{ $b->company??'—' }} / {{ strtoupper($b->channel) }}</dd></div>
                        <div><dt>Supplier / API ID</dt><dd>{{ $b->supplier??'—' }} / {{ $b->supplier_reference??'—' }}</dd></div>
                        <div><dt>Supplier attempt</dt><dd>{{ $b->supplier_state??'Unknown' }}</dd></div>
                        <div><dt>Cancellation source</dt><dd>{{ $b->cancellation_source??'' }}</dd></div>
                        <div><dt>Created</dt><dd>{{ $b->created_at }}</dd></div>
                        @if($finance)
                            @php($walletRefund = $b->settled_refund_cents ?? $b->approved_refund_cents ?? $b->refund_cents)
                            <div><dt>Agency wallet refund</dt><dd>{{ $walletRefund === null ? '—' : number_format($walletRefund / 100, 2).' '.trim($b->refund_currency) }}</dd></div>
                        @endif
                    </dl></td></tr>
                @empty
                    <tr role="row" class="arm-empty"><td role="cell" colspan="6">No bookings found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="arm-pagination">{{ $bookings->links() }}</div>
    </section>
</div>
<script>
(function(){
    document.querySelectorAll('.ar-modern .arm-toggle').forEach(function(button){
        button.addEventListener('click',function(){
            const row=document.getElementById(button.getAttribute('aria-controls'));
            if(!row)return;
            const expanded=button.getAttribute('aria-expanded')==='true';
            row.hidden=expanded;
            button.setAttribute('aria-expanded',String(!expanded));
            button.textContent=expanded?'+':'−';
        });
    });
})();
</script>
@endsection
