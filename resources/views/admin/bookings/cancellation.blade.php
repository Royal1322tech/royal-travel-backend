
@php
    $b=\Illuminate\Support\Facades\DB::table('rt_bookings')->where('id',$booking->id)->first();
    $cp=app(\App\Services\Bookings\BookingCancellationService::class)->preview($b);
    $policy=\Illuminate\Support\Facades\DB::table('rt_booking_cancellation_policies')->where('booking_id',$booking->id)->first();
    $price=\Illuminate\Support\Facades\DB::table('rt_booking_price_snapshots')->where('booking_id',$booking->id)->latest('version')->first();
    $requests=\Illuminate\Support\Facades\DB::table('rt_cancellation_requests')->where('booking_id',$booking->id)->latest('created_at')->get();
@endphp

<style>
    .bc-section {
        --bc-navy: #02143C;
        --bc-gold: #B7731E;
        --bc-muted: #667085;
        --bc-border: #e6e9ef;
        display: grid;
        gap: 20px;
        margin: 20px 0;
        color: var(--bc-navy);
        font-size: 14px;
        line-height: 1.6;
    }

    .bc-section * {
        box-sizing: border-box;
    }

    .bc-card {
        background: #fff;
        border: 1px solid var(--bc-border);
        border-radius: 14px;
        padding: 24px;
        min-width: 0;
        box-shadow: 0 2px 5px #02143c04;
    }

    .bc-header {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 22px;
    }

    .bc-icon {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        display: grid;
        place-items: center;
        background: #f6eee4;
        color: var(--bc-gold);
        flex-shrink: 0;
    }

    .bc-icon svg {
        width: 20px;
        height: 20px;
    }

    .bc-section h2 {
        margin: 0;
        font-size: 16px;
        font-weight: 700;
        color: var(--bc-navy);
    }

    .bc-subtitle {
        color: var(--bc-muted);
        font-size: 13px;
        margin: 2px 0 0;
    }

    .bc-message {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 14px 16px;
        border: 1px solid #e4eaf2;
        background: #f5f7fb;
        color: #344b70;
        border-radius: 9px;
        margin-bottom: 20px;
        font-size: 13px;
    }

    .bc-message svg {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
        margin-top: 2px;
    }

    .bc-deadlines {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .bc-deadline {
        background: #f8f9fb;
        border: 1px solid #edf0f4;
        border-radius: 10px;
        padding: 16px;
        min-width: 0;
    }

    .bc-label {
        display: block;
        color: var(--bc-muted);
        font-size: 12px;
        font-weight: 500;
        margin-bottom: 6px;
    }

    .bc-value {
        display: block;
        color: var(--bc-navy);
        font-size: 14px;
        font-weight: 650;
        overflow-wrap: anywhere;
    }

    .bc-details {
        border: 1px solid var(--bc-border);
        border-radius: 9px;
        margin-top: 16px;
        overflow: hidden;
    }

    .bc-details summary {
        cursor: pointer;
        padding: 13px 16px;
        font-size: 13px;
        font-weight: 600;
        background: #fafbfc;
        color: var(--bc-navy);
    }

    .bc-section pre {
        padding: 16px;
        margin: 0;
        background: #f8f9fb;
        color: #475467;
        font-size: 12px;
        line-height: 1.7;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        max-height: 320px;
        overflow: auto;
    }

    .bc-history {
        border: 1px solid var(--bc-border);
        border-radius: 10px;
        padding: 16px;
        margin-top: 14px;
    }

    .bc-history-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    .bc-history-actions {
        margin-top: 14px;
    }

    .bc-finance-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0 24px;
        margin: 0;
    }

    .bc-finance-item {
        padding: 16px 0;
        border-bottom: 1px solid #edf0f4;
        min-width: 0;
    }

    .bc-finance-item dt {
        font-size: 12px;
        color: var(--bc-muted);
        margin-bottom: 6px;
    }

    .bc-finance-item dd {
        margin: 0;
        font-size: 16px;
        font-weight: 650;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    .bc-finance-item--total {
        background: #f0f3f8;
        border: 1px solid #e5eaf2;
        border-radius: 10px;
        padding: 16px;
        margin-top: 8px;
    }

    .bc-finance-item--total dd {
        font-size: 21px;
        font-weight: 750;
    }

    .bc-refund-summary {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        padding: 16px;
        margin-top: 20px;
        background: #f8f9fb;
        border: 1px solid var(--bc-border);
        border-radius: 10px;
    }

    .bc-refund-summary strong {
        font-size: 14px;
        font-weight: 650;
        overflow-wrap: anywhere;
    }

    .bc-refund-record {
        margin-top: 14px;
        padding: 16px;
        border: 1px solid var(--bc-border);
        border-radius: 10px;
    }

    .bc-refund-record pre {
        margin-top: 12px;
        border-radius: 8px;
    }

    .bc-form {
        display: grid;
        gap: 16px;
        margin: 0;
    }

    .bc-form-label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 7px;
    }

    .bc-input {
        display: block;
        width: 100%;
        min-height: 44px;
        padding: 11px 14px;
        border: 1px solid #d8dee7;
        border-radius: 8px;
        background: #fff;
        color: var(--bc-navy);
        font: inherit;
        transition: border-color .15s, box-shadow .15s;
    }

    .bc-input:focus {
        outline: none;
        border-color: var(--bc-gold);
        box-shadow: 0 0 0 3px #b7731e15;
    }

    .bc-checkbox {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 13px 14px;
        border: 1px solid var(--bc-border);
        border-radius: 9px;
        background: #fafbfc;
        font-size: 13px;
        cursor: pointer;
    }

    .bc-checkbox input {
        margin-top: 4px;
        accent-color: var(--bc-gold);
        flex-shrink: 0;
    }

    .bc-checkbox--warning {
        background: #fff8eb;
        border-color: #f0dfba;
        color: #946000;
    }

    .bc-button {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        gap: 8px;
        padding: 11px 18px;
        border: 1px solid transparent;
        border-radius: 8px;
        font: inherit;
        font-weight: 600;
        font-size: 13px;
        cursor: pointer;
        transition: background .15s;
    }

    .bc-button--danger {
        background: #b42335;
        color: white;
    }

    .bc-button--danger:hover {
        background: #951c2c;
    }

    .bc-button--outline {
        background: white;
        color: var(--bc-gold);
        border-color: #d9b78e;
    }

    .bc-button--outline:hover {
        background: #f6eee4;
    }

    .bc-form-footer {
        display: flex;
        justify-content: flex-end;
        padding-top: 16px;
        border-top: 1px solid var(--bc-border);
    }

    .bc-refresh {
        margin-top: 20px;
        display: flex;
        justify-content: flex-end;
    }

    .bc-section button:focus-visible,
    .bc-section summary:focus-visible,
    .bc-section input:focus-visible {
        outline: 2px solid var(--bc-gold);
        outline-offset: 3px;
    }

    @media (max-width: 850px) {
        .bc-card {
            padding: 18px;
        }

        .bc-history-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 540px) {
        .bc-deadlines,
        .bc-finance-grid,
        .bc-history-grid {
            grid-template-columns: 1fr;
        }

        .bc-form-footer .bc-button,
        .bc-refresh .bc-button {
            width: 100%;
        }
    }
</style>

<div class="bc-section">

    {{-- Cancellation policy --}}
    <section class="bc-card">

        <div class="bc-header">
            <span class="bc-icon">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>
            </span>

            <div>
                <h2>Cancellation policy</h2>
                <p class="bc-subtitle">
                    Booking conditions and cancellation deadlines
                </p>
            </div>
        </div>

        <div class="bc-message">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.7"
                 stroke-linecap="round">
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 11v5M12 7h.01"/>
            </svg>

            <span>{{ $cp['message'] }}</span>
        </div>

        <div class="bc-deadlines">

            <div class="bc-deadline">
                <span class="bc-label">Royal deadline (UTC)</span>
                <strong class="bc-value">
                    {{ $cp['free_cancellation_until'] ?? 'Unavailable' }}
                </strong>
            </div>

            @if($policy && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel'))

                <div class="bc-deadline">
                    <span class="bc-label">Supplier deadline (UTC)</span>
                    <strong class="bc-value">
                        {{ $policy->supplier_deadline ?? 'Unavailable' }}
                    </strong>
                </div>

            @endif

        </div>

        @if($policy && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel'))

            <details class="bc-details">
                <summary>Original supplier cancellation rules</summary>
                <pre>{{ $policy->supplier_policy }}</pre>
            </details>

        @endif

        @if(!$cp['verified'] && $booking->status==='confirmed' && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel'))

            <form method="POST"
                  action="{{ url('admin/bookings/'.$booking->id.'/cancellation-policy/refresh') }}"
                  class="bc-refresh">
                @csrf

                <button class="bc-button bc-button--outline">
                    Refresh supplier policy
                </button>
            </form>

        @endif

    </section>

    {{-- Cancellation history --}}
    @foreach($requests as $cr)

        <section class="bc-card">

            <div class="bc-header">
                <span class="bc-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                </span>

                <div>
                    <h2>Cancellation request</h2>
                    <p class="bc-subtitle">
                        Request information and processing status
                    </p>
                </div>
            </div>

            <div class="bc-history">

                <div class="bc-history-grid">

                    <div>
                        <span class="bc-label">Status</span>
                        <strong class="bc-value">
                            {{ $cr->status }}
                        </strong>
                    </div>

                    <div>
                        <span class="bc-label">Source</span>
                        <strong class="bc-value">
                            {{ $cr->source ?? 'Unknown' }}
                        </strong>
                    </div>

                    <div>
                        <span class="bc-label">Created at</span>
                        <strong class="bc-value">
                            {{ $cr->created_at }}
                        </strong>
                    </div>

                    <div>
                        <span class="bc-label">Refund status</span>
                        <strong class="bc-value">
                            {{ $cr->refund_status ?? 'Not recorded' }}
                        </strong>
                    </div>

                </div>

                <div class="bc-history-actions">
                    @include('admin.bookings.cancellation-actions')
                </div>

            </div>

        </section>

    @endforeach

    {{-- Financial breakdown --}}
    @if(app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'account_review.finance'))

        <section class="bc-card">

            <div class="bc-header">
                <span class="bc-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="5" width="18" height="15" rx="2"/>
                        <path d="M3 10h18M7 15h4M16 15h1"/>
                    </svg>
                </span>

                <div>
                    <h2>Financial breakdown</h2>
                    <p class="bc-subtitle">
                        Supplier costs, selling prices and commissions
                    </p>
                </div>
            </div>

            <dl class="bc-finance-grid">

                @foreach(['supplier_cost'=>'Original supplier cost','admin_markup'=>'Royal markup','company_markup'=>'Company markup','customer_total'=>'Customer selling price'] as $field => $label)

                    <div class="bc-finance-item {{ $field === 'customer_total' ? 'bc-finance-item--total' : '' }}">
                        <dt>{{ $label }}</dt>
                        <dd>{{ $price?->$field ?? 'Not recorded' }}</dd>
                    </div>

                @endforeach

                <div class="bc-finance-item">
                    <dt>Wallet charge (approved total)</dt>
                    <dd>{{ $b->approved_total ?? 'Not recorded' }}</dd>
                </div>

            </dl>

            <div class="bc-refund-summary">
                <div>
                    <span class="bc-label">Estimated agency refund</span>
                    <span class="bc-subtitle">USD cents</span>
                </div>

                <strong>
                    {{ $cp['estimated_refund_cents'] ?? 'Manual review' }}
                </strong>
            </div>

            @foreach($requests as $cr)

                <div class="bc-refund-record">

                    <div class="bc-history-grid">

                        <div>
                            <span class="bc-label">Refund status</span>
                            <strong class="bc-value">
                                {{ $cr->refund_status ?? 'Not processed' }}
                            </strong>
                        </div>

                        <div>
                            <span class="bc-label">Refund amount (cents)</span>
                            <strong class="bc-value">
                                {{ $cr->refund_cents ?? 'Unknown' }}
                            </strong>
                        </div>

                    </div>

                    <pre>{{ $cr->supplier_result }}</pre>

                </div>

            @endforeach

        </section>

    @endif

    {{-- Cancellation actions --}}
    @if($booking->status==='confirmed' && $cp['verified'] && $requests->isEmpty() && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.cancel') && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'bookings.view'))

        <section class="bc-card">

            <div class="bc-header">
                <span class="bc-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="m9 9 6 6m0-6-6 6"/>
                    </svg>
                </span>

                <div>
                    <h2>Cancel booking</h2>
                    <p class="bc-subtitle">
                        Review and accept the cancellation conditions
                    </p>
                </div>
            </div>

            <form method="POST"
                  action="{{ route('admin.bookings.cancel',$booking->id) }}"
                  class="bc-form">

                @csrf

                <input type="hidden"
                       name="preview_token"
                       value="{{ $cp['preview_token'] }}">

                <div>
                    <label for="bc-reason" class="bc-form-label">
                        Cancellation reason
                    </label>

                    <input id="bc-reason"
                           name="reason"
                           required
                           maxlength="1000"
                           class="bc-input"
                           placeholder="Enter the reason for cancellation">
                </div>

                <label class="bc-checkbox">
                    <input type="checkbox"
                           name="accept_cancellation_terms"
                           value="1"
                           required>

                    <span>Accept cancellation terms</span>
                </label>

                @if($cp['type'] === 'non_refundable')

                    <label class="bc-checkbox bc-checkbox--warning">
                        <input type="checkbox"
                               name="accept_non_refundable"
                               value="1"
                               required>

                        <span>Accept non-refundable cancellation</span>
                    </label>

                @endif

                <div class="bc-form-footer">
                    <button type="submit"
                            class="bc-button bc-button--danger">
                        Cancel booking
                    </button>
                </div>

            </form>

        </section>

    @endif

</div>
