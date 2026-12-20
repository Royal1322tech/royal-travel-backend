
@extends('admin.layouts.app')
@section('title', 'Pay Later')
@section('content')

<style>
    .dp-page {
        --dp-navy: #10254b;
        --dp-blue: #2563eb;
        --dp-border: #e2e8f0;
        --dp-muted: #64748b;
        color: #17243b;
    }

    .dp-page * {
        box-sizing: border-box;
    }

    .dp-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
        flex-wrap: wrap;
        margin-bottom: 24px;
    }

    .dp-header h1 {
        font-size: 28px;
        font-weight: 750;
        color: var(--dp-navy);
        margin: 0 0 8px;
    }

    .dp-subtitle {
        color: var(--dp-muted);
        font-size: 14px;
        margin: 0;
    }

    .dp-gates {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .dp-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 11px;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 650;
        white-space: nowrap;
        text-transform: capitalize;
    }

    .dp-badge::before {
        content: '';
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
    }

    .dp-success {
        color: #15803d;
        background: #dcfce7;
    }

    .dp-warning {
        color: #b45309;
        background: #fef3c7;
    }

    .dp-danger {
        color: #be123c;
        background: #ffe4e6;
    }

    .dp-info {
        color: #1d4ed8;
        background: #dbeafe;
    }

    .dp-neutral {
        color: #475569;
        background: #f1f5f9;
    }

    .dp-alert {
        display: flex;
        gap: 13px;
        align-items: flex-start;
        padding: 16px 18px;
        margin-bottom: 16px;
        border: 1px solid #fecdd3;
        background: #fff1f2;
        color: #9f1239;
        border-radius: 12px;
        font-size: 13px;
        line-height: 1.7;
    }

    .dp-alert-icon {
        flex-shrink: 0;
        width: 25px;
        height: 25px;
        display: grid;
        place-items: center;
        background: #ffe4e6;
        border-radius: 50%;
        font-weight: 800;
    }

    .dp-cards {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 26px;
    }

    .dp-card {
        background: #fff;
        border: 1px solid var(--dp-border);
        border-radius: 16px;
        padding: 22px;
        box-shadow: 0 3px 12px rgba(15, 23, 42, .035);
        border-top: 4px solid var(--accent);
    }

    .dp-card-label {
        color: var(--dp-muted);
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 16px;
    }

    .dp-card-value {
        display: flex;
        align-items: baseline;
        flex-wrap: wrap;
        gap: 7px;
        color: var(--dp-navy);
        font-size: clamp(24px, 2.4vw, 34px);
        font-weight: 750;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
        margin-bottom: 12px;
        overflow-wrap: anywhere;
    }

    .dp-currency {
        font-size: 15px;
        font-weight: 650;
        color: var(--dp-muted);
    }

    .dp-card-note {
        font-size: 12px;
        color: var(--dp-muted);
    }

    .dp-panel {
        background: #fff;
        border: 1px solid var(--dp-border);
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 3px 12px rgba(15, 23, 42, .035);
    }

    .dp-panel-header {
        padding: 20px 22px;
        border-bottom: 1px solid var(--dp-border);
    }

    .dp-panel-header h2 {
        font-size: 19px;
        font-weight: 700;
        color: var(--dp-navy);
        margin: 0;
    }

    .dp-filter {
        display: flex;
        align-items: flex-end;
        gap: 14px;
        flex-wrap: wrap;
        padding: 20px 22px;
        background: #f8fafc;
        border-bottom: 1px solid var(--dp-border);
    }

    .dp-field {
        flex: 1 1 190px;
        max-width: 280px;
        min-width: 0;
    }

    .dp-field label {
        display: block;
        font-size: 13px;
        font-weight: 650;
        color: #334155;
        margin-bottom: 7px;
    }

    .dp-field select {
        width: 100%;
        height: 42px;
        padding: 8px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        background: #fff;
        color: #17243b;
        font-size: 13px;
    }

    .dp-btn {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        min-height: 42px;
        padding: 10px 20px;
        border: 1px solid transparent;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 650;
        text-decoration: none;
        cursor: pointer;
        transition: background .15s ease;
    }

    .dp-btn-primary {
        background: var(--dp-navy);
        color: #fff;
    }

    .dp-btn-primary:hover {
        background: #1e3a60;
        color: #fff;
    }

    .dp-btn-secondary {
        background: #fff;
        border-color: #cbd5e1;
        color: #334155;
    }

    .dp-btn-secondary:hover {
        background: #f1f5f9;
    }

    .dp-page :is(a, button, select):focus-visible {
        outline: 3px solid #93c5fd;
        outline-offset: 3px;
    }

    .dp-table-wrap {
        overflow-x: auto;
    }

    .dp-table {
        width: 100%;
        min-width: 1050px;
        border-collapse: collapse;
        text-align: left;
    }

    .dp-table thead {
        background: #f1f5f9;
    }

    .dp-table th {
        padding: 15px 18px;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .dp-table td {
        padding: 17px 18px;
        border-bottom: 1px solid #edf2f7;
        font-size: 13px;
        color: #334155;
        vertical-align: middle;
    }

    .dp-table tbody tr:hover {
        background: #f8faff;
    }

    .dp-booking-link {
        color: #1d4ed8;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
    }

    .dp-booking-link:hover {
        text-decoration: underline;
    }

    .dp-source {
        display: inline-flex;
        border-radius: 6px;
        padding: 5px 9px;
        background: #eef2ff;
        color: #4338ca;
        font-size: 12px;
        font-weight: 600;
    }

    .dp-amount {
        font-weight: 750;
        color: var(--dp-navy);
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    .dp-date {
        font-weight: 600;
        white-space: nowrap;
    }

    .dp-time {
        color: var(--dp-muted);
        font-size: 12px;
        margin-top: 4px;
        white-space: nowrap;
    }

    .dp-empty {
        text-align: center;
        padding: 64px 20px !important;
    }

    .dp-empty strong {
        display: block;
        color: var(--dp-navy);
        font-size: 16px;
        margin-bottom: 7px;
    }

    .dp-empty span {
        color: var(--dp-muted);
    }

    .dp-pagination {
        padding: 18px 22px;
    }

    @media (max-width: 1100px) {
        .dp-cards {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .dp-header h1 {
            font-size: 23px;
        }

        .dp-cards {
            grid-template-columns: 1fr;
            gap: 12px;
        }

        .dp-card {
            padding: 18px;
        }

        .dp-filter {
            padding: 16px;
            gap: 12px;
        }

        .dp-field {
            flex-basis: 100%;
            max-width: none;
        }

        .dp-btn {
            flex: 1;
        }

        .dp-panel-header,
        .dp-pagination {
            padding: 16px;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .dp-page * {
            transition: none !important;
        }
    }
</style>

<div class="dp-page">

    {{-- Page header --}}
    <div class="dp-header">
        <div>
            <h1>Pay Later Bookings</h1>
            <p class="dp-subtitle">
                Manage outstanding payments and cancellation deadlines.
            </p>
        </div>

        <div>
            <div class="dp-gates">
                @foreach($gates as $name => $on)
                    <span class="dp-badge {{ $on ? 'dp-success' : 'dp-neutral' }}">
                        {{ ucfirst(str_replace('_', ' ', $name)) }}
                        {{ $on ? 'Enabled' : 'Disabled' }}
                    </span>
                @endforeach
            </div>

            <p class="dp-subtitle" style="margin-top:8px;font-size:12px">
                Existing bookings are processed regardless of these settings.
            </p>
        </div>
    </div>

    {{-- Operational alerts --}}
    @unless($operationsConfigured)
        <div class="dp-alert" role="alert">
            <span class="dp-alert-icon" aria-hidden="true">!</span>
            <div>
                <strong>Operations recipient not configured</strong>
                <div>
                    Alerts are stored but not sent.
                    Configure ROYAL_BOOKING_EMAIL.
                </div>
            </div>
        </div>
    @endunless

    @if($summary['overdue'] > 0)
        <div class="dp-alert" role="alert">
            <span class="dp-alert-icon" aria-hidden="true">!</span>
            <div>
                <strong>
                    {{ $summary['overdue'] }} overdue booking(s)
                </strong>
                <div>
                    The deadline passed more than 5 minutes ago.
                    Verify that the scheduler is running.
                    Payment is already blocked.
                </div>
            </div>
        </div>
    @endif

    {{-- Financial summary --}}
    <div class="dp-cards">

        <div class="dp-card" style="--accent:#2563eb">
            <div class="dp-card-label">Outstanding Payments</div>

            <div class="dp-card-value">
                <span class="dp-currency">USD</span>
                {{ number_format($summary['payable']->minor / 100, 2) }}
            </div>

            <span class="dp-badge dp-info">
                {{ $summary['payable']->n }} booking(s)
            </span>

            <div class="dp-card-note" style="margin-top:10px">
                Confirmed and payable bookings
            </div>
        </div>

        <div class="dp-card" style="--accent:#f59e0b">
            <div class="dp-card-label">Cancellation Under Verification</div>

            <div class="dp-card-value">
                <span class="dp-currency">USD</span>
                {{ number_format($summary['unresolved']->minor / 100, 2) }}
            </div>

            <span class="dp-badge dp-warning">
                {{ $summary['unresolved']->n }} booking(s)
            </span>

            <div class="dp-card-note" style="margin-top:10px">
                Awaiting cancellation verification
            </div>
        </div>

        <div class="dp-card" style="--accent:#ef4444">
            <div class="dp-card-label">Deliveries Needing Attention</div>

            <div class="dp-card-value">
                {{ $summary['deliveries'] }}
            </div>

            <span class="dp-badge {{ $summary['deliveries'] > 0 ? 'dp-danger' : 'dp-success' }}">
                {{ $summary['deliveries'] > 0 ? 'Needs Attention' : 'All Clear' }}
            </span>

            <div class="dp-card-note" style="margin-top:10px">
                Review or missing recipient
            </div>
        </div>

    </div>

    {{-- Bookings panel --}}
    <section class="dp-panel">

        <div class="dp-panel-header">
            <h2>Booking Records</h2>
        </div>

        {{-- Filters --}}
        <form class="dp-filter" method="GET">

            <div class="dp-field">
                <label for="dp-view">Payment View</label>
                <select id="dp-view" name="view">
                    @foreach([
                        'open' => 'Open Bookings',
                        'attention' => 'Needs Attention',
                        'paid' => 'Paid',
                        'closed' => 'Closed Unpaid'
                    ] as $value => $label)
                        <option value="{{ $value }}"
                            @selected(($filters['view'] ?? 'open') === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="dp-field">
                <label for="dp-source">Booking Source</label>
                <select id="dp-source" name="source">
                    <option value="">All Sources</option>

                    @foreach([
                        'ratehawk' => 'RateHawk',
                        'offline' => 'Offline'
                    ] as $value => $label)
                        <option value="{{ $value }}"
                            @selected(($filters['source'] ?? '') === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="dp-btn dp-btn-primary">
                Apply Filters
            </button>

            <a href="{{ url()->current() }}"
               class="dp-btn dp-btn-secondary">
                Reset
            </a>
        </form>

        {{-- Booking table --}}
        <div class="dp-table-wrap"
             role="region"
             aria-label="Pay Later bookings"
             tabindex="0">

            <table class="dp-table">
                <thead>
                    <tr>
                        <th scope="col">Booking Reference</th>
                        <th scope="col">Company</th>
                        <th scope="col">Source</th>
                        <th scope="col">Booking Status</th>
                        <th scope="col">Payment Status</th>
                        <th scope="col">Amount</th>
                        <th scope="col">Deadline (UTC)</th>
                        <th scope="col">Cancellation / Review</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($rows as $row)

                        @php
                            $bookingTone = match($row->status) {
                                'confirmed', 'completed' => 'dp-success',
                                'pending', 'pending_supplier' => 'dp-warning',
                                'cancelled', 'failed' => 'dp-danger',
                                default => 'dp-neutral',
                            };

                            $paymentTone = match($row->state) {
                                'paid' => 'dp-success',
                                'unpaid' => 'dp-warning',
                                'failed', 'overdue' => 'dp-danger',
                                default => 'dp-neutral',
                            };

                            $deadline = \Carbon\Carbon::parse(
                                $row->deadline_at
                            )->utc();

                            $review = $row->state === 'unpaid'
                                ? ($row->review_reason ?? '—')
                                : ($row->release_state ?? '—');
                        @endphp

                        <tr>
                            <td>
                                <a class="dp-booking-link"
                                   href="{{ $row->source === 'offline'
                                        ? route('admin.offline-bookings.show', $row->booking_id)
                                        : route('admin.account-review.show', $row->booking_id) }}">
                                    {{ $row->booking_no }}
                                </a>
                            </td>

                            <td>
                                <strong>{{ $row->legal_name }}</strong>
                            </td>

                            <td>
                                <span class="dp-source">
                                    {{ $row->source === 'offline' ? 'Offline' : 'RateHawk' }}
                                </span>
                            </td>

                            <td>
                                <span class="dp-badge {{ $bookingTone }}">
                                    {{ str_replace('_', ' ', $row->status) }}
                                </span>
                            </td>

                            <td>
                                <span class="dp-badge {{ $paymentTone }}">
                                    {{ str_replace('_', ' ', $row->state) }}
                                </span>
                            </td>

                            <td>
                                <span class="dp-amount">
                                    {{ trim($row->currency) }}
                                    {{ number_format($row->amount_minor / 100, 2) }}
                                </span>
                            </td>

                            <td>
                                <div class="dp-date">
                                    {{ $deadline->format('d M Y') }}
                                </div>

                                <div class="dp-time">
                                    {{ $deadline->format('H:i') }} UTC
                                </div>
                            </td>

                            <td>
                                <span style="text-transform:capitalize">
                                    {{ str_replace('_', ' ', $review) }}
                                </span>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="8" class="dp-empty">
                                <strong>No bookings found</strong>
                                <span>
                                    No Pay Later bookings match the selected filters.
                                </span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="dp-pagination">
            {{ $rows->withQueryString()->links() }}
        </div>

    </section>

</div>

@endsection
