@php
    $special = app(
        \App\Services\Bookings\BookingSpecialRequests::class
    )->read($booking->id);
@endphp

@if($special)

<style>
    .rt-sr {
        --sr-navy: #02143c;
        --sr-gold: #b7731e;
        --sr-muted: #667085;
        --sr-border: #e4e9f0;

        background: #fff;
        border: 1px solid var(--sr-border);
        border-radius: 14px;
        padding: 22px;
        margin: 20px 0;
        color: var(--sr-navy);
        font-size: 14px;
        line-height: 1.6;
        box-shadow: 0 2px 8px rgba(2, 20, 60, .025);
        box-sizing: border-box;
    }

    .rt-sr * {
        box-sizing: border-box;
    }

    .rt-sr-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 22px;
    }

    .rt-sr-heading {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .rt-sr-icon {
        width: 42px;
        height: 42px;
        display: grid;
        place-items: center;
        background: #f7efe4;
        color: var(--sr-gold);
        border-radius: 10px;
        flex-shrink: 0;
    }

    .rt-sr-icon svg {
        width: 21px;
        height: 21px;
    }

    .rt-sr-heading h2 {
        font-size: 17px;
        font-weight: 750;
        line-height: 1.4;
        margin: 0 0 3px;
        color: var(--sr-navy);
    }

    .rt-sr-subtitle {
        color: var(--sr-muted);
        font-size: 13px;
        margin: 0;
    }

    .rt-sr-status {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 11px;
        border-radius: 7px;
        background: #eef2f7;
        color: #475569;
        font-size: 12px;
        font-weight: 650;
        text-transform: capitalize;
    }

    .rt-sr-status::before {
        content: '';
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
        flex-shrink: 0;
    }

    .rt-sr-status[data-status="supplier_accepted"] {
        background: #e6f5ed;
        color: #16734b;
    }

    .rt-sr-status[data-status="pending"],
    .rt-sr-status[data-status="pending_supplier"] {
        background: #fff3df;
        color: #946200;
    }

    .rt-sr-status[data-status="sent"],
    .rt-sr-status[data-status="submitted"] {
        background: #eaf0ff;
        color: #3156a0;
    }

    .rt-sr-status[data-status="failed"],
    .rt-sr-status[data-status="rejected"] {
        background: #fce9e9;
        color: #b42335;
    }

    .rt-sr-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .7px;
        color: var(--sr-muted);
        margin-bottom: 8px;
    }

    .rt-sr-message {
        background: #f8fafc;
        border: 1px solid var(--sr-border);
        border-radius: 9px;
        padding: 16px;
        margin-bottom: 18px;
    }

    .rt-sr-message p {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        font-size: 14px;
        font-weight: 500;
        margin: 0;
    }

    .rt-sr-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }

    .rt-sr-item {
        padding: 14px;
        border: 1px solid var(--sr-border);
        border-radius: 9px;
        min-width: 0;
    }

    .rt-sr-value {
        font-size: 14px;
        font-weight: 650;
        overflow-wrap: anywhere;
    }

    .rt-sr-pending {
        color: #946200;
    }

    .rt-sr-notice {
        display: flex;
        align-items: flex-start;
        gap: 11px;
        padding: 14px 16px;
        background: #fffbf2;
        border: 1px solid #f0e5ce;
        border-radius: 9px;
        color: #80601f;
    }

    .rt-sr-notice-icon {
        width: 19px;
        height: 19px;
        flex-shrink: 0;
        margin-top: 2px;
    }

    .rt-sr-notice-content {
        flex: 1;
        min-width: 0;
    }

    .rt-sr-notice strong {
        display: block;
        font-size: 13px;
        margin-bottom: 5px;
    }

    .rt-sr-notice p {
        font-size: 13px;
        line-height: 1.7;
        margin: 0;
        overflow-wrap: anywhere;
    }

    .rt-sr-notice .rt-sr-ar {
        margin-top: 9px;
        padding-top: 9px;
        border-top: 1px solid #eee3cc;
        text-align: right;
    }

    @media (max-width: 700px) {
        .rt-sr {
            padding: 16px;
        }

        .rt-sr-grid {
            grid-template-columns: 1fr;
        }

        .rt-sr-header {
            align-items: flex-start;
        }
    }
</style>

<section class="rt-sr">

    {{-- Section header --}}
    <header class="rt-sr-header">

        <div class="rt-sr-heading">

            <span class="rt-sr-icon">
                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l2-4a8.5 8.5 0 1 1 15-4.5Z"/>
                    <path d="M9 10h7M9 14h5"/>
                </svg>
            </span>

            <div>
                <h2>Special Requests</h2>

                <p class="rt-sr-subtitle">
                    Guest preferences and supplier delivery status.
                </p>
            </div>

        </div>

        <span
            class="rt-sr-status"
            data-status="{{ $special['delivery_status'] }}"
        >
            {{ ucwords(str_replace(
                '_',
                ' ',
                $special['delivery_status']
            )) }}
        </span>

    </header>

    {{-- Guest request --}}
    <div class="rt-sr-message">

        <span class="rt-sr-label">
            Guest Request
        </span>

        <p>{{ $special['text'] }}</p>

    </div>

    {{-- Request information --}}
    <div class="rt-sr-grid">

        <div class="rt-sr-item">

            <span class="rt-sr-label">
                Delivery Status
            </span>

            <div class="rt-sr-value">
                {{ ucwords(str_replace(
                    '_',
                    ' ',
                    $special['delivery_status']
                )) }}
            </div>

        </div>

        @if($special['supplier_accepted_at'])

            <div class="rt-sr-item">

                <span class="rt-sr-label">
                    Supplier Accepted At (UTC)
                </span>

                <div class="rt-sr-value">
                    {{ \Carbon\Carbon::parse(
                        $special['supplier_accepted_at']
                    )->utc()->format('d M Y, h:i A') }}
                </div>

            </div>

            <div class="rt-sr-item">

                <span class="rt-sr-label">
                    Hotel Confirmation
                </span>

                <div class="rt-sr-value rt-sr-pending">
                    Pending Confirmation
                </div>

            </div>

        @endif

        @if($special['follow_up'])

            <div class="rt-sr-item">

                <span class="rt-sr-label">
                    Royal Operations Follow-up
                </span>

                <div class="rt-sr-value">
                    {{ ucwords(str_replace(
                        '_',
                        ' ',
                        $special['follow_up']['status']
                    )) }}
                </div>

            </div>

        @endif

    </div>

    {{-- Important notice --}}
    <div class="rt-sr-notice">

        <svg
            class="rt-sr-notice-icon"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.7"
            stroke-linecap="round"
            aria-hidden="true"
        >
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v5M12 8h.01"/>
        </svg>

        <div class="rt-sr-notice-content">

            <strong>Important Information</strong>

            <p>{{ $special['disclaimer_en'] }}</p>

            <p class="rt-sr-ar" lang="ar" dir="rtl">
                {{ $special['disclaimer_ar'] }}
            </p>

        </div>

    </div>

</section>

@endif