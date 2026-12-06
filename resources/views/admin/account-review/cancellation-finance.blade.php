
<style>
    .acf {
        --acf-navy: #02143C;
        --acf-gold: #B7731E;
        --acf-muted: #667085;
        --acf-border: #e5e9f0;
        display: grid;
        gap: 20px;
        margin: 20px 0;
        color: var(--acf-navy);
        font-size: 13px;
        line-height: 1.6;
    }

    .acf * {
        box-sizing: border-box;
    }

    .acf .acf-card {
        background: #fff;
        border: 1px solid var(--acf-border);
        border-radius: 14px;
        padding: 24px;
        min-width: 0;
        box-shadow: 0 2px 6px rgba(2,20,60,.025);
    }

    .acf .acf-header {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 22px;
    }

    .acf .acf-header-content {
        flex: 1;
        min-width: 0;
    }

    .acf .acf-icon {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        background: #f6eee4;
        color: var(--acf-gold);
        display: grid;
        place-items: center;
        flex-shrink: 0;
    }

    .acf .acf-icon-blue {
        background: #eaf0f9;
        color: #365b91;
    }

    .acf .acf-icon svg {
        width: 21px;
        height: 21px;
    }

    .acf .acf-header h2 {
        margin: 0;
        font-size: 16px;
        font-weight: 700;
        color: var(--acf-navy);
    }

    .acf .acf-subtitle {
        margin: 3px 0 0;
        color: var(--acf-muted);
        font-size: 12px;
        font-weight: 400;
    }

    .acf .acf-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 11px;
        border-radius: 7px;
        font-size: 11px;
        font-weight: 650;
    }

    .acf .acf-badge::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
        flex-shrink: 0;
    }

    .acf .acf-success {
        background: #e7f5ed;
        color: #16754a;
    }

    .acf .acf-warning {
        background: #fff3df;
        color: #946000;
    }

    .acf .acf-neutral {
        background: #edf1f6;
        color: #526074;
    }

    .acf .acf-grid {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 14px;
    }

    .acf .acf-grid-three {
        grid-template-columns: repeat(3,minmax(0,1fr));
    }

    .acf .acf-metric {
        background: #f8f9fc;
        border: 1px solid #edf0f5;
        border-radius: 10px;
        padding: 18px;
        min-width: 0;
    }

    .acf .acf-metric-gold {
        background: #faf6ef;
        border-color: #f0e5d6;
    }

    .acf .acf-metric-blue {
        background: #edf2fa;
        border-color: #e1e8f3;
    }

    .acf .acf-label {
        display: block;
        font-size: 12px;
        font-weight: 500;
        color: var(--acf-muted);
        margin-bottom: 8px;
    }

    .acf .acf-value {
        display: block;
        font-size: 14px;
        font-weight: 650;
        color: var(--acf-navy);
        overflow-wrap: anywhere;
        font-variant-numeric: tabular-nums;
    }

    .acf .acf-grid > * { min-width: 0; }
    .acf .acf-metric { padding: 14px 16px; }
    .acf .acf-amount {
        font-size: 17px;
        font-weight: 700;
    }

    .acf .acf-empty {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 15px 16px;
        border-radius: 9px;
        background: #f7f9fc;
        color: var(--acf-muted);
        font-size: 13px;
        margin-top: 16px;
    }

    .acf .acf-empty svg {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
    }

    .acf .acf-details {
        margin-top: 16px;
        border: 1px solid var(--acf-border);
        border-radius: 9px;
        overflow: hidden;
    }

    .acf .acf-details summary {
        padding: 13px 16px;
        cursor: pointer;
        background: #fafbfc;
        font-weight: 600;
        font-size: 13px;
        color: var(--acf-navy);
    }

    .acf pre {
        margin: 0;
        padding: 16px;
        font-size: 12px;
        line-height: 1.7;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        background: #f8f9fc;
        color: #475467;
        max-height: 320px;
        overflow: auto;
    }

    .acf .acf-request {
        margin-top: 18px;
        border: 1px solid var(--acf-border);
        border-radius: 11px;
        padding: 18px;
    }

    .acf .acf-request-title {
        font-size: 14px;
        font-weight: 700;
        margin: 0 0 16px;
        overflow-wrap: anywhere;
    }

    .acf .acf-fields {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 0 24px;
    }

    .acf .acf-field {
        padding: 12px 0;
        border-bottom: 1px solid #edf0f4;
        min-width: 0;
    }

    .acf .acf-field .acf-label {
        margin-bottom: 4px;
    }

    .acf .acf-field .acf-value {
        font-size: 13px;
    }

    .acf .acf-divider {
        height: 1px;
        background: var(--acf-border);
        margin: 20px 0;
    }

    .acf .acf-section-title {
        font-size: 13px;
        font-weight: 700;
        color: var(--acf-navy);
        margin: 0 0 14px;
    }

    .acf .acf-table-wrap {
        width: 100%;
        overflow-x: auto;
        border: 1px solid var(--acf-border);
        border-radius: 10px;
    }

    .acf .acf-table {
        width: 100%;
        min-width: 680px;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 13px;
        margin: 0;
    }

    .acf .acf-table th {
        background: #eaf0f8;
        color: #344b70;
        padding: 14px 16px;
        text-align: left;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .acf .acf-table td {
        padding: 15px 16px;
        border-bottom: 1px solid #edf0f4;
        vertical-align: middle;
    }

    .acf .acf-table tbody tr:nth-child(even) {
        background: #f8fafd;
    }

    .acf .acf-table tbody tr:hover {
        background: #f0f4fa;
    }

    .acf .acf-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .acf .acf-table-amount {
        font-weight: 650;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .acf .acf-entry-type {
        display: inline-block;
        padding: 5px 9px;
        border-radius: 6px;
        background: #edf2fa;
        color: #365b91;
        font-size: 11px;
        font-weight: 600;
    }

    .acf .acf-table-empty {
        text-align: center;
        padding: 30px 16px !important;
        color: var(--acf-muted);
    }

    .acf .acf-table-empty svg {
        width: 28px;
        height: 28px;
        display: block;
        margin: 0 auto 10px;
        color: #98a2b3;
    }

    .acf .acf-table-empty strong {
        display: block;
        color: #475467;
        font-size: 13px;
        margin-bottom: 4px;
    }

    .acf .acf-reconciliation {
        padding: 16px;
        border: 1px solid var(--acf-border);
        border-radius: 10px;
        background: #f8f9fc;
        margin-bottom: 16px;
    }

    .acf .acf-reconciliation-success {
        background: #edf8f1;
        border-color: #d5ebdc;
    }

    .acf .acf-reconciliation-warning {
        background: #fffbf2;
        border-color: #f1e4c9;
    }

    .acf .acf-notice {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 16px;
        margin-top: 18px;
        border: 1px solid #f0dfba;
        border-radius: 10px;
        background: #fffbf2;
        color: #946000;
    }

    .acf .acf-notice svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
        margin-top: 2px;
    }

    .acf .acf-notice strong {
        display: block;
        font-size: 13px;
        margin-bottom: 5px;
    }

    .acf .acf-notice p {
        margin: 0;
        font-size: 12px;
        line-height: 1.7;
    }

    .acf .acf-actions {
        margin-top: 16px;
    }

    .acf summary:focus-visible,
    .acf a:focus-visible,
    .acf button:focus-visible {
        outline: 2px solid var(--acf-gold);
        outline-offset: 3px;
    }

    @media (max-width: 900px) {
        .acf .acf-grid-three {
            grid-template-columns: repeat(2,minmax(0,1fr));
        }

        .acf .acf-card {
            padding: 18px;
        }
    }

    @media (max-width: 600px) {
        .acf .acf-grid,
        .acf .acf-grid-three,
        .acf .acf-fields {
            grid-template-columns: 1fr;
        }

        .acf .acf-header {
            flex-wrap: wrap;
        }

        .acf .acf-metric {
            padding: 14px;
        }

        .acf .acf-header h2 {
            font-size: 15px;
        }
    }
</style>

<div class="acf">

    {{-- Cancellation policy --}}
    <section class="acf-card">

        <div class="acf-header">

            <span class="acf-icon">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>
            </span>

            <div class="acf-header-content">
                <h2>Cancellation policy</h2>
                <p class="acf-subtitle">
                    Policy verification and cancellation deadlines
                </p>
            </div>

            <span class="acf-badge {{ filter_var($policy->verified ?? false,FILTER_VALIDATE_BOOLEAN) ? 'acf-success' : 'acf-warning' }}">
                {{ filter_var($policy->verified ?? false,FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No / unavailable' }}
            </span>

        </div>

        <div class="acf-grid">

            <div class="acf-metric">
                <span class="acf-label">Royal deadline (UTC)</span>
                <strong class="acf-value">
                    {{ $policy?->royal_deadline ? \Carbon\Carbon::parse($policy->royal_deadline)->utc()->toIso8601String() : 'Not recorded' }}
                </strong>
            </div>

            <div class="acf-metric">
                <span class="acf-label">Supplier deadline (UTC)</span>
                <strong class="acf-value">
                    {{ $policy?->supplier_deadline ? \Carbon\Carbon::parse($policy->supplier_deadline)->utc()->toIso8601String() : 'Not recorded' }}
                </strong>
            </div>

        </div>

        @if($policy && ($finance || app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(), 'bookings.cancel')))

            <details class="acf-details">
                <summary>Original supplier cancellation rules</summary>
                <pre>{{ $policy->supplier_policy }}</pre>
            </details>

        @endif

        {{-- Cancellation requests --}}
        @forelse($cancellations as $cr)

            <div class="acf-request">

                <h3 class="acf-request-title">
                    Cancellation request
                    <span style="color:#667085;font-weight:500">
                        #{{ $cr->id }}
                    </span>
                </h3>

                <div class="acf-fields">

                    @foreach(['status'=>'Cancellation status','source'=>'Source','requested_by'=>'Actor ID','reason'=>'Reason','created_at'=>'Requested at','sent_at'=>'Dispatch recorded at','supplier_confirmed_at'=>'Supplier confirmed at','completed_at'=>'Cancellation completed at','refund_status'=>'Refund status'] as $key=>$label)

                        <div class="acf-field">
                            <span class="acf-label">{{ $label }}</span>
                            <strong class="acf-value">
                                @if(in_array($key, ['status','refund_status'], true) && isset($cr->$key))
                                    <span class="acf-badge {{ in_array($cr->$key, ['completed','confirmed'], true) ? 'acf-success' : (in_array($cr->$key, ['pending_review','pending','processing'], true) ? 'acf-warning' : 'acf-neutral') }}">{{ ucfirst(str_replace('_',' ',$cr->$key)) }}</span>
                                @else
                                    {{ $cr->$key ?? 'Not recorded' }}
                                @endif
                            </strong>
                        </div>

                    @endforeach

                </div>

                @if($finance)

                    <div class="acf-divider"></div>

                    <h4 class="acf-section-title">
                        Recorded cancellation amounts
                    </h4>

                    <div class="acf-grid acf-grid-three">

                        <div class="acf-metric">
                            <span class="acf-label">
                                Captured amount recorded at request
                            </span>
                            <strong class="acf-value acf-amount">
                                {{ $cr->paid_cents === null ? 'Unknown / manual review' : number_format($cr->paid_cents/100,2).' USD' }}
                            </strong>
                        </div>

                        <div class="acf-metric acf-metric-blue">
                            <span class="acf-label">
                                Requested wallet refund
                            </span>
                            <strong class="acf-value acf-amount">
                                {{ $cr->refund_cents === null ? 'Unknown / manual review' : number_format($cr->refund_cents/100,2).' USD' }}
                            </strong>
                        </div>

                        <div class="acf-metric acf-metric-gold">
                            <span class="acf-label">
                                Recorded penalty (basis not specified)
                            </span>
                            <strong class="acf-value acf-amount">
                                {{ $cr->penalty_amount === null ? 'Not recorded' : number_format((float)$cr->penalty_amount,2).' '.$cr->currency }}
                            </strong>
                        </div>

                    </div>

                    @php
                        $rawSupplierResult = $cr->supplier_result ?? null;
                        $supplierResult = is_string($rawSupplierResult) ? json_decode($rawSupplierResult, true) : (array) $rawSupplierResult;
                        $supplierResult = is_array($supplierResult) ? $supplierResult : [];
                    @endphp

                    <div class="acf-divider"></div>

                    <h4 class="acf-section-title">
                        Supplier reported amounts
                    </h4>

                    <p class="acf-subtitle" style="margin-bottom:14px">
                        Not a verified cash settlement
                    </p>

                    <div class="acf-grid acf-grid-three">

                        @foreach(['amount_sell'=>'Supplier sell amount','amount_payable'=>'Supplier payable amount','amount_refunded'=>'Supplier reported refund'] as $key=>$label)

                            <div class="acf-metric">
                                <span class="acf-label">
                                    {{ $label }}
                                </span>
                                <strong class="acf-value">
                                    @php
                                        $reported = $supplierResult[$key] ?? null;
                                        $amount = is_array($reported) ? ($reported['amount'] ?? null) : $reported;
                                        $currency = is_array($reported) ? ($reported['currency_code'] ?? null) : null;
                                    @endphp
                                    {{ is_numeric($amount) ? number_format((float)$amount, 2).' '.($currency ?: '(currency not recorded)') : 'Not recorded' }}
                                </strong>
                            </div>

                        @endforeach

                    </div>
                    @if($rawSupplierResult !== null)
                        <details class="acf-details">
                            <summary>Original supplier response</summary>
                            <pre>{{ is_string($rawSupplierResult) ? $rawSupplierResult : json_encode($rawSupplierResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        </details>
                    @endif

                @endif

                <div class="acf-actions">
                    @include('admin.bookings.cancellation-actions')
                </div>

            </div>

        @empty

            <div class="acf-empty">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 11v5M12 7h.01"/>
                </svg>

                <span>No cancellation requests recorded.</span>
            </div>

        @endforelse

    </section>

    @if($finance)

        {{-- Original pricing --}}
        <section class="acf-card">

            <div class="acf-header">

                <span class="acf-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="5" width="18" height="15" rx="2"/>
                        <path d="M3 10h18M7 15h4M16 15h1"/>
                    </svg>
                </span>

                <div class="acf-header-content">
                    <h2>Original pricing</h2>
                    <p class="acf-subtitle">
                        Approved amounts and recorded selling prices
                    </p>
                </div>

            </div>

            <div class="acf-grid acf-grid-three">

                <div class="acf-metric">

                    <span class="acf-label">
                        Approved booking total
                    </span>

                    <strong class="acf-value acf-amount">
                        {{ $booking->approved_total === null ? 'Not recorded' : number_format((float)$booking->approved_total,2).' '.$booking->currency }}
                    </strong>

                </div>

                <div class="acf-metric acf-metric-gold">

                    <span class="acf-label">
                        First approved price snapshot — supplier cost
                    </span>

                    <strong class="acf-value acf-amount">
                        {{ $purchasePrice?->supplier_cost === null ? 'Not recorded' : number_format((float)$purchasePrice->supplier_cost,2).' '.$purchasePrice->currency }}
                    </strong>

                </div>

                <div class="acf-metric acf-metric-blue">

                    <span class="acf-label">
                        Latest snapshot — customer selling total
                    </span>

                    <strong class="acf-value acf-amount">
                        {{ $price?->customer_total === null ? 'Not recorded' : number_format((float)$price->customer_total,2).' '.$price->currency }}
                    </strong>

                </div>

            </div>

        </section>

        {{-- Wallet transactions --}}
        <section class="acf-card">

            <div class="acf-header">

                <span class="acf-icon acf-icon-blue">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 7h18m-5-5 5 5-5 5"/>
                        <path d="M21 17H3m5-5-5 5 5 5"/>
                    </svg>
                </span>

                <div class="acf-header-content">
                    <h2>Wallet transactions</h2>
                    <p class="acf-subtitle">
                        Actual recorded wallet movements
                    </p>
                </div>

            </div>

            <div class="acf-table-wrap">

                <table class="acf-table">

                    <thead>
                        <tr>
                            <th>Ledger entry</th>
                            <th>Amount (USD)</th>
                            <th>Wallet after (USD)</th>
                            <th>Reference</th>
                            <th>Recorded at</th>
                        </tr>
                    </thead>

                    <tbody>

                        @forelse($walletEntries as $entry)

                            <tr>

                                <td>
                                    <span class="acf-entry-type">
                                        {{ $entry->type }}
                                    </span>
                                </td>

                                <td class="acf-table-amount">
                                    {{ number_format($entry->amount_cents/100,2) }}
                                </td>

                                <td class="acf-table-amount">
                                    {{ number_format($entry->wallet_after_cents/100,2) }}
                                </td>

                                <td>{{ $entry->reference }}</td>

                                <td>{{ $entry->created_at }}</td>

                            </tr>

                        @empty

                            <tr>
                                <td colspan="5" class="acf-table-empty">

                                    <svg viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="1.5"
                                         stroke-linecap="round"
                                         stroke-linejoin="round">
                                        <rect x="4" y="3" width="16" height="18" rx="2"/>
                                        <path d="M8 7h8M8 11h8M8 15h4"/>
                                    </svg>

                                    <strong>
                                        No matching wallet ledger entries.
                                    </strong>

                                    <span>No refund is inferred.</span>

                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

        </section>

        {{-- Original reconciliation logic --}}
        @php
            $captures=$walletEntries->where('type','wallet_booking_capture');
            $credits=$walletEntries->where('type','wallet_booking_refund');
            $latest=$cancellations->first();
            $matched=$captures->count()===1 && $credits->count()===1 && $latest && $latest->supplier_confirmed_at && $latest->refund_status==='completed' && ($latest->settled_refund_cents ?? $latest->refund_cents)!==null && (int)$credits->first()->amount_cents===(int)($latest->settled_refund_cents ?? $latest->refund_cents) && (int)$captures->first()->amount_cents===(int)$latest->paid_cents && (int)$credits->first()->amount_cents<=(int)$captures->first()->amount_cents;
        @endphp

        {{-- Financial settlement --}}
        <section class="acf-card">

            <div class="acf-header">

                <span class="acf-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="3" width="16" height="18" rx="2"/>
                        <path d="M8 7h8M8 11h1m6 0h1M8 15h1m6 0h1M8 18h1m6 0h1"/>
                    </svg>
                </span>

                <div class="acf-header-content">
                    <h2>Financial settlement</h2>
                    <p class="acf-subtitle">
                        Refund records and wallet reconciliation
                    </p>
                </div>

            </div>

            <div class="acf-reconciliation {{ $matched ? 'acf-reconciliation-success' : ($latest && $latest->refund_status==='not_required' && $credits->isEmpty() ? '' : 'acf-reconciliation-warning') }}">

                <span class="acf-label">
                    Wallet reconciliation
                </span>

                <strong class="acf-value">
                    {{ $matched ? 'Recorded refund matches capture and request' : ($latest && $latest->refund_status==='not_required' && $credits->isEmpty() ? 'No wallet refund recorded; request marked not required' : 'Not verified / review required') }}
                </strong>

            </div>

            <div class="acf-grid">

                <div class="acf-metric acf-metric-blue">

                    <span class="acf-label">
                        Actual wallet refund
                    </span>

                    <strong class="acf-value acf-amount">
                        {{ $credits->count()===1 ? number_format($credits->first()->amount_cents/100,2).' USD' : 'Not established' }}
                    </strong>

                </div>

                <div class="acf-metric">

                    <span class="acf-label">
                        Net wallet amount retained
                    </span>

                    <strong class="acf-value acf-amount">
                        {{ $matched ? number_format(($captures->first()->amount_cents-$credits->first()->amount_cents)/100,2).' USD' : 'Not established' }}
                    </strong>

                    <p class="acf-subtitle">
                        Before supplier settlement
                    </p>

                </div>

            </div>

            <div class="acf-notice">

                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3 2 21h20L12 3Z"/>
                    <path d="M12 9v5m0 3v1"/>
                </svg>

                <div>

                    <strong>
                        Supplier cash settlement / final profit
                    </strong>

                    <p>
                        Not verified by stored cancellation response.
                        Review supplier statement and reconciliation cases.
                    </p>

                </div>

            </div>

        </section>

    @endif

</div>
