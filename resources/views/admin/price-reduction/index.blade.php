@extends('admin.layouts.app')
@section('title','Reduce Price Requests')

@section('styles')
<style>
.rp-wrap {
    --navy: #02143c;
    --gold: #b7731e;
    --muted: #667085;
    --line: #e4e9f1;
    --surface: #f7f9fc;
    max-width: 1480px;
    margin: auto;
    color: var(--navy);
    font-size: 14px;
    line-height: 1.55;
}

.rp-wrap *,
.rp-drawer * {
    box-sizing: border-box;
}

.rp-heading {
    font-size: 27px;
    font-weight: 750;
    margin: 4px 0;
}

.rp-kicker {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.3px;
    text-transform: uppercase;
    color: var(--gold);
}

.rp-muted {
    color: var(--muted);
    font-size: 13px;
}

.rp-wrap svg {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
}

/* Statistics */

.rp-stats {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 16px;
    margin: 24px 0;
}

.rp-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
    box-shadow: 0 2px 6px #02143c05;
}

.rp-stat {
    position: relative;
    overflow: hidden;
}

.rp-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.rp-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: grid;
    place-items: center;
}

.rp-blue {
    background: #eaf0fa;
    color: #315eab;
}

.rp-amber {
    background: #fff3df;
    color: #a76a06;
}

.rp-green {
    background: #e7f5ed;
    color: #168348;
}

.rp-red {
    background: #fce9e9;
    color: #b42335;
}

.rp-number {
    font-size: 28px;
    font-weight: 750;
    margin-top: 8px;
    font-variant-numeric: tabular-nums;
}

/* Filters */

.rp-filters {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
    padding: 16px;
}

.rp-search {
    position: relative;
    flex: 2;
    min-width: 220px;
}

.rp-search svg {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #98a2b3;
}

.rp-input,
.rp-select,
.rp-note {
    border: 1px solid #dce2eb;
    border-radius: 8px;
    padding: 11px 13px;
    width: 100%;
    background: #fff;
    color: var(--navy);
    font: inherit;
    outline: none;
}

.rp-search .rp-input {
    padding-left: 42px;
}

.rp-input:focus,
.rp-select:focus,
.rp-note:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px #b7731e12;
}

.rp-filter-select {
    flex: 1;
    min-width: 170px;
}

.rp-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    border: 1px solid transparent;
    background: var(--navy);
    color: #fff;
    border-radius: 8px;
    padding: 10px 17px;
    font: inherit;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: background .18s;
}

.rp-btn:hover {
    background: #19345f;
}

.rp-btn-light {
    background: #f1f4f9;
    color: #344b70;
    border-color: #e5eaf2;
}

.rp-btn-light:hover {
    background: #e5edf8;
}

/* Table */

.rp-table-card {
    padding: 0;
    overflow: hidden;
}

.rp-table-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 20px 22px;
    gap: 12px;
}

.rp-table-header h2 {
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 3px;
}

.rp-table-wrap {
    overflow-x: auto;
    scrollbar-width: thin;
}

.rp-table {
    width: 100%;
    min-width: 850px;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
    font-size: 13px;
}

.rp-table th,
.rp-table td {
    text-align: left;
    padding: 16px;
    border-bottom: 1px solid #edf0f4;
    vertical-align: middle;
}

.rp-table th {
    background: #eef2f8;
    color: #475569;
    font-weight: 650;
    font-size: 12px;
    white-space: nowrap;
}

.rp-table tbody tr:nth-child(even) {
    background: #fafbfd;
}

.rp-table tbody tr:hover {
    background: #f0f5fc;
}

.rp-table th:nth-child(1) { width: 18%; }
.rp-table th:nth-child(2) { width: 17%; }
.rp-table th:nth-child(3) { width: 24%; }
.rp-table th:nth-child(4) { width: 16%; }
.rp-table th:nth-child(5) { width: 14%; }
.rp-table th:nth-child(6) { width: 11%; }

.rp-id {
    font-weight: 700;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.rp-customer {
    font-weight: 600;
    overflow-wrap: anywhere;
}

.rp-hotel {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    font-weight: 650;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.rp-room {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    color: var(--muted);
    margin-top: 4px;
}

.rp-current-price {
    color: var(--muted);
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.rp-requested-price {
    color: #16754a;
    font-weight: 750;
    font-size: 14px;
    margin-top: 4px;
    font-variant-numeric: tabular-nums;
}

.rp-review-btn {
    padding: 8px 12px;
    min-height: 36px;
    font-size: 12px;
    white-space: nowrap;
}

.rp-review-btn svg {
    width: 15px;
    height: 15px;
}

/* Status */

.rp-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 7px;
    background: #edf1f6;
    color: #526074;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

.rp-pill::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
    flex-shrink: 0;
}

.rp-pill[data-state="new"] {
    background: #fff3df;
    color: #946000;
}

.rp-pill[data-state="in_review"] {
    background: #e8efff;
    color: #315eab;
}

.rp-pill[data-state="approved"] {
    background: #e7f5ed;
    color: #16754a;
}

.rp-pill[data-state="rejected"] {
    background: #fce9e9;
    color: #b42335;
}

.rp-pill[data-state="replied"] {
    background: #f0eafa;
    color: #6941a5;
}

.rp-pill[data-state="completed"] {
    background: #e1f4f0;
    color: #087b6b;
}

.rp-empty {
    padding: 42px !important;
    text-align: center !important;
    color: var(--muted);
}

.rp-pagination {
    padding: 18px 22px;
}

/* Drawer */

.rp-drawer {
    --navy: #02143c;
    --gold: #b7731e;
    --muted: #667085;
    --line: #e4e9f1;

    position: fixed;
    inset: 0 0 0 auto;
    width: min(490px, 100%);
    max-width: 100%;
    height: 100dvh;
    max-height: 100dvh;
    margin: 0;
    padding: 0;
    border: 0;
    background: #f7f9fc;
    color: var(--navy);
    font: inherit;
    font-size: 14px;
    box-shadow: -12px 0 45px #02143c20;
    overflow-y: auto;
}

.rp-drawer::backdrop {
    background: #02143c55;
}

.rp-drawer-header {
    position: sticky;
    top: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    background: #fff;
    padding: 22px;
    border-bottom: 1px solid var(--line);
}

.rp-drawer-header h2 {
    font-size: 18px;
    font-weight: 750;
    margin: 0;
}

.rp-close {
    width: 35px;
    height: 35px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: #f7f9fc;
    color: var(--muted);
    font-size: 22px;
    cursor: pointer;
    flex-shrink: 0;
}

.rp-drawer-body {
    padding: 20px;
}

.rp-detail-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 18px;
}

.rp-detail-heading h3 {
    font-size: 15px;
    font-weight: 700;
    margin: 0;
    overflow-wrap: anywhere;
}

.rp-detail-section {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 16px;
}

.rp-detail-section h4 {
    font-size: 14px;
    font-weight: 750;
    margin: 0 0 12px;
}

.rp-detail-section dl {
    margin: 0;
}

.rp-detail-field {
    display: grid;
    grid-template-columns: 105px minmax(0,1fr);
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #edf0f4;
    font-size: 13px;
}

.rp-detail-field:last-child {
    border-bottom: 0;
}

.rp-detail-field dt {
    color: var(--muted);
}

.rp-detail-field dd {
    margin: 0;
    font-weight: 550;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.rp-price-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 12px;
}

.rp-price-box {
    padding: 14px;
    border: 1px solid var(--line);
    background: #f7f9fc;
    border-radius: 9px;
    min-width: 0;
}

.rp-price-box.requested {
    background: #edf7f1;
    border-color: #d9ebdf;
}

.rp-price-label {
    color: var(--muted);
    font-size: 12px;
}

.rp-price-value {
    display: block;
    margin-top: 7px;
    font-size: 18px;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.rp-price-box.requested .rp-price-value {
    color: #16754a;
}

.rp-actions {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.rp-note {
    min-height: 110px;
    resize: vertical;
}

.rp-form-label {
    display: block;
    font-size: 12px;
    font-weight: 650;
    margin-bottom: 6px;
}

.rp-full-btn {
    width: 100%;
}

.rp-attachment {
    display: block;
    padding: 13px;
    background: #eef3fa;
    border: 1px solid #dce6f3;
    border-radius: 8px;
    color: #315eab;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}

.rp-success {
    margin-top: 16px;
    padding: 14px 18px;
    background: #e7f5ed;
    border: 1px solid #d4eadc;
    color: #16754a;
    border-radius: 9px;
}

.rp-wrap button:focus-visible,
.rp-wrap a:focus-visible,
.rp-drawer button:focus-visible,
.rp-drawer a:focus-visible {
    outline: 2px solid var(--gold);
    outline-offset: 3px;
}

/* Responsive */

@media(max-width: 1000px) {
    .rp-stats {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width: 600px) {
    .rp-heading {
        font-size: 22px;
    }

    .rp-stats {
        gap: 10px;
    }

    .rp-stat {
        padding: 14px;
    }

    .rp-number {
        font-size: 24px;
    }

    .rp-search,
    .rp-filter-select {
        flex-basis: 100%;
        min-width: 0;
    }

    .rp-drawer-body {
        padding: 14px;
    }

    .rp-table-header {
        padding: 16px;
    }
}

/* Responsive layout scoped to price reduction requests */
.rp-wrap { container: rp-content / inline-size; width:100%; min-width:0; overflow-wrap:anywhere; }
.rp-wrap .rp-card, .rp-wrap .rp-table-wrap, .rp-wrap .rp-filters > * { min-width:0; max-width:100%; }
.rp-wrap .rp-input, .rp-wrap .rp-select, .rp-wrap .rp-btn, .rp-drawer .rp-btn, .rp-drawer .rp-select { min-height:44px; }
.rp-wrap .rp-stat-icon { flex-shrink:0; }
.rp-wrap .rp-pagination { overflow-x:auto; }
.rp-wrap .rp-mobile-label { display:none; }
.rp-drawer { overscroll-behavior:contain; overflow-x:hidden; }
.rp-drawer .rp-close { width:44px; height:44px; }
.rp-drawer .rp-detail-section, .rp-drawer .rp-actions > *, .rp-drawer .rp-detail-heading > * { min-width:0; overflow-wrap:anywhere; }
.rp-drawer .rp-pill { white-space:normal; }
@container rp-content (max-width:1000px) {
 .rp-wrap .rp-stats { grid-template-columns:repeat(2,minmax(0,1fr)); }
 .rp-wrap .rp-filters { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,1fr) auto auto; }
 .rp-wrap .rp-search, .rp-wrap .rp-filter-select { min-width:0; }
}
@container rp-content (max-width:640px) {
 .rp-wrap .rp-heading { font-size:22px; }
 .rp-wrap .rp-stats { gap:10px; }
 .rp-wrap .rp-stat { padding:14px; }
 .rp-wrap .rp-number { font-size:24px; }
 .rp-wrap .rp-filters { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; padding:12px; }
 .rp-wrap .rp-search, .rp-wrap .rp-filter-select { grid-column:1/-1; }
 .rp-wrap .rp-input, .rp-wrap .rp-select { font-size:16px; }
 .rp-wrap .rp-table-header, .rp-wrap .rp-pagination { padding:14px; }
 .rp-wrap .rp-table-wrap { overflow:visible; padding:0 10px 10px; }
 .rp-wrap .rp-table, .rp-wrap .rp-table tbody { display:block; width:100%; min-width:0; }
 .rp-wrap .rp-table thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }
 .rp-wrap .rp-table tbody tr { display:block; margin-bottom:12px; border:1px solid var(--line); border-radius:10px; background:#fff; padding:10px 12px; }
 .rp-wrap .rp-table td { display:grid; grid-template-columns:minmax(0,105px) minmax(0,1fr); gap:8px; padding:10px 0; width:100%; white-space:normal; overflow-wrap:anywhere; }
 .rp-wrap .rp-mobile-label { display:block; color:var(--muted); font-size:12px; font-weight:600; }
 .rp-wrap .rp-cell-value { min-width:0; }
 .rp-wrap .rp-table td:last-child { border:0; grid-template-columns:minmax(0,1fr); }
 .rp-wrap .rp-table td:last-child .rp-mobile-label { display:none; }
 .rp-wrap .rp-review-btn { width:100%; }
 .rp-wrap .rp-hotel, .rp-wrap .rp-room { display:block; white-space:normal; overflow:visible; -webkit-line-clamp:unset; }
 .rp-wrap .rp-pill { white-space:normal; max-width:100%; }
 .rp-wrap .rp-table td.rp-empty { display:block; padding:24px 8px !important; }
}
@container rp-content (max-width:360px) {
 .rp-wrap .rp-stats { grid-template-columns:minmax(0,1fr); }
 .rp-wrap .rp-table td { grid-template-columns:minmax(0,1fr); gap:4px; }
}
@media(max-width:600px) {
 .rp-drawer { width:100%; max-width:100%; height:100dvh; }
 .rp-drawer .rp-drawer-header { padding:14px; }
 .rp-drawer .rp-drawer-body { padding:12px 12px calc(16px + env(safe-area-inset-bottom,0px)); }
 .rp-drawer .rp-detail-section { padding:14px; }
 .rp-drawer .rp-select, .rp-drawer .rp-note { font-size:16px; }
}
@media(max-width:380px) {
 .rp-drawer .rp-price-grid, .rp-drawer .rp-detail-field { grid-template-columns:minmax(0,1fr); gap:5px; }
}

</style>
@endsection

@section('content')

<div class="rp-wrap">

    {{-- Page header --}}

    <header>
        <div class="rp-kicker">Hotel operations</div>

        <h1 class="rp-heading">
            Reduce Price Requests
        </h1>

        <div class="rp-muted">
            Review and manage customer hotel price requests.
        </div>
    </header>

    @if(session('success'))
        <div class="rp-success" role="status">
            {{ session('success') }}
        </div>
    @endif

    {{-- Statistics --}}

    <div class="rp-stats">

        <div class="rp-card rp-stat">
            <div class="rp-stat-top">
                <span class="rp-muted">Total Requests</span>

                <span class="rp-stat-icon rp-blue">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7">
                        <rect x="4" y="3" width="16" height="18" rx="2"/>
                        <path d="M8 7h8M8 11h8M8 15h5"/>
                    </svg>
                </span>
            </div>

            <div class="rp-number">
                {{ collect($counts)->sum() }}
            </div>
        </div>

        <div class="rp-card rp-stat">
            <div class="rp-stat-top">
                <span class="rp-muted">Pending Review</span>

                <span class="rp-stat-icon rp-amber">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                </span>
            </div>

            <div class="rp-number">
                {{ ($counts['new']??0)+($counts['in_review']??0) }}
            </div>
        </div>

        <div class="rp-card rp-stat">
            <div class="rp-stat-top">
                <span class="rp-muted">Approved</span>

                <span class="rp-stat-icon rp-green">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="m8 12 3 3 5-6"/>
                    </svg>
                </span>
            </div>

            <div class="rp-number">
                {{ $counts['approved']??0 }}
            </div>
        </div>

        <div class="rp-card rp-stat">
            <div class="rp-stat-top">
                <span class="rp-muted">Rejected</span>

                <span class="rp-stat-icon rp-red">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="m9 9 6 6m0-6-6 6"/>
                    </svg>
                </span>
            </div>

            <div class="rp-number">
                {{ $counts['rejected']??0 }}
            </div>
        </div>

    </div>

    {{-- Filters --}}

    <form method="GET" class="rp-card rp-filters">

        <div class="rp-search">

            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.7">
                <circle cx="11" cy="11" r="7"/>
                <path d="m16 16 4 4"/>
            </svg>

            <input
                class="rp-input"
                name="q"
                value="{{ $search }}"
                aria-label="Search requests"
                placeholder="Search request ID, customer or hotel">

        </div>

        <div class="rp-filter-select">

            <select class="rp-select"
                    name="status"
                    aria-label="Filter by status">

                <option value="">All Requests</option>

                @foreach([
                    'new'=>'New',
                    'in_review'=>'In Review',
                    'approved'=>'Approved',
                    'rejected'=>'Rejected',
                    'replied'=>'Replied',
                    'completed'=>'Completed'
                ] as $key=>$label)

                    <option value="{{ $key }}"
                            @selected($selectedStatus===$key)>
                        {{ $label }}
                    </option>

                @endforeach

            </select>

        </div>

        <button type="submit" class="rp-btn">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.7">
                <path d="M4 6h16M7 12h10m-7 6h4"/>
            </svg>
            Filter
        </button>

        <a class="rp-btn rp-btn-light"
           href="{{ route('admin.price-reduction.index') }}">
            Reset
        </a>

    </form>

    {{-- Requests table --}}

    <section class="rp-card rp-table-card">

        <div class="rp-table-header">
            <div>
                <h2>Price requests</h2>
                <div class="rp-muted">
                    Manage customer price negotiations
                </div>
            </div>
        </div>

        <div class="rp-table-wrap">

            <table class="rp-table" role="table">

                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">Request ID</th>
                        <th role="columnheader" scope="col">Customer</th>
                        <th role="columnheader" scope="col">Hotel / Room</th>
                        <th role="columnheader" scope="col">Price comparison</th>
                        <th role="columnheader" scope="col">Status</th>
                        <th role="columnheader" scope="col">Action</th>
                    </tr>
                </thead>

                <tbody role="rowgroup">

                @forelse($requests as $item)

                    <tr role="row">

                        <td role="cell"><span class="rp-mobile-label" aria-hidden="true">Request ID</span><div class="rp-cell-value">
                            <span class="rp-id">
                                {{ $item->request_no }}
                            </span>
                        </div></td>

                        <td role="cell"><span class="rp-mobile-label" aria-hidden="true">Customer</span><div class="rp-cell-value">
                            <div class="rp-customer">
                                {{ $item->customer_name }}
                            </div>
                        </div></td>

                        <td role="cell"><span class="rp-mobile-label" aria-hidden="true">Hotel / Room</span><div class="rp-cell-value">

                            <div class="rp-hotel"
                                 title="{{ $item->hotel_name }}">
                                {{ $item->hotel_name }}
                            </div>

                            <div class="rp-room"
                                 title="{{ $item->room_name }}">
                                {{ $item->room_name }}
                            </div>

                        </div></td>

                        <td role="cell"><span class="rp-mobile-label" aria-hidden="true">Price comparison</span><div class="rp-cell-value">

                            <div class="rp-current-price">
                                Current:
                                {{ $item->displayed_price === null
                                    ? '—'
                                    : $item->currency.' '.number_format((float)$item->displayed_price,2) }}
                            </div>

                            <div class="rp-requested-price">
                                {{ $item->currency }}
                                {{ number_format((float)$item->requested_price,2) }}
                            </div>

                        </div></td>

                        <td role="cell"><span class="rp-mobile-label" aria-hidden="true">Status</span><div class="rp-cell-value">
                            <span class="rp-pill"
                                  data-state="{{ $item->status }}">

                                {{ ucwords(str_replace('_',' ',$item->status)) }}

                            </span>
                        </div></td>

                        <td role="cell"><span class="rp-mobile-label" aria-hidden="true">Action</span><div class="rp-cell-value">

                            <button
                                type="button"
                                class="rp-btn rp-btn-light rp-review-btn"
                                onclick="showPriceRequest({{ \Illuminate\Support\Js::from($item) }})">

                                Review

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.8">
                                    <path d="m9 18 6-6-6-6"/>
                                </svg>

                            </button>

                        </div></td>

                    </tr>

                @empty

                    <tr role="row">
                        <td role="cell" colspan="6" class="rp-empty">
                            No requests found.
                        </td>
                    </tr>

                @endforelse

                </tbody>

            </table>

        </div>

        <div class="rp-pagination">
            {{ $requests->links() }}
        </div>

    </section>

    {{-- Request details drawer --}}

    <dialog class="rp-drawer"
            id="rp-drawer"
            aria-labelledby="rp-drawer-title">

        <header class="rp-drawer-header">

            <div>
                <h2 id="rp-drawer-title">Request details</h2>

                <div class="rp-muted">
                    Review and manage price request
                </div>
            </div>

            <button type="button"
                    class="rp-close"
                    aria-label="Close request details"
                    onclick="closePriceRequest()">
                &times;
            </button>

        </header>

        <div class="rp-drawer-body" id="rp-detail"></div>

    </dialog>

</div>

@endsection

@push('scripts')
<script>

function closePriceRequest() {
    document.getElementById('rp-drawer').close();
}

function showPriceRequest(r) {

    const drawer = document.getElementById('rp-drawer');
    const root = document.getElementById('rp-detail');

    root.replaceChildren();

    /* Helpers for presentation */

    function create(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;
    }

    function section(title) {

        const card = create('section', 'rp-detail-section');

        card.append(create('h4', '', title));

        root.append(card);

        return card;
    }

    function fields(card, values) {

        const dl = document.createElement('dl');

        for (const [key, value] of Object.entries(values)) {

            const field = create('div', 'rp-detail-field');

            const dt = create('dt', '', key);

            const dd = create('dd', '', value ?? '—');

            dd.dir = 'auto';

            field.append(dt, dd);
            dl.append(field);
        }

        card.append(dl);
    }

    function formatPrice(value) {

        if (value === null || value === undefined) {
            return 'Not provided';
        }

        const amount = Number(value);

        if (!Number.isFinite(amount)) {
            return r.currency + ' ' + value;
        }

        return r.currency + ' ' + amount.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    /* Request reference and status */

    const heading = create('div', 'rp-detail-heading');

    heading.append(create('h3', '', r.request_no));

    const badge = create(
        'span',
        'rp-pill',
        r.status.replaceAll('_', ' ')
    );

    badge.dataset.state = r.status;

    heading.append(badge);
    root.append(heading);

    /* Price comparison */

    const pricing = section('Price comparison');

    const priceGrid = create('div', 'rp-price-grid');

    const current = create('div', 'rp-price-box');

    current.append(
        create('div', 'rp-price-label', 'Current price'),
        create('strong', 'rp-price-value', formatPrice(r.displayed_price))
    );

    const requested = create('div', 'rp-price-box requested');

    requested.append(
        create('div', 'rp-price-label', 'Requested price'),
        create('strong', 'rp-price-value', formatPrice(r.requested_price))
    );

    priceGrid.append(current, requested);
    pricing.append(priceGrid);

    /* Customer information */

    const customer = section('Customer information');

    fields(customer, {
        'Customer': r.customer_name,
        'Email': r.customer_email,
        'Requested at': r.created_at
    });

    /* Hotel and room information */

    const hotel = section('Hotel & stay details');

    fields(hotel, {
        'Hotel': r.hotel_name,
        'Room': r.room_name,
        'Check-in': r.checkin,
        'Check-out': r.checkout,
        'Guests': r.adults + ' adults, ' + r.children + ' children'
    });

    /* Notes */

    const notes = section('Request notes');

    fields(notes, {
        'Customer notes': r.notes,
        'Admin note': r.admin_note
    });

    /* Supporting document */

    if (r.attachment_path) {

        const attachment = section('Supporting document');

        const a = create(
            'a',
            'rp-attachment',
            'Download supporting document'
        );

        a.href = '/admin/price-reduction-requests/'
            + encodeURIComponent(r.id)
            + '/attachment';

        attachment.append(a);
    }

    /* Existing update workflow */

    const form = document.createElement('form');

    form.method = 'POST';

    form.action = '/admin/price-reduction-requests/'
        + encodeURIComponent(r.id);

    form.className = 'rp-actions';

    const csrf = document.createElement('input');

    csrf.type = 'hidden';
    csrf.name = '_token';
    csrf.value = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    form.append(csrf);

    const method = document.createElement('input');

    method.type = 'hidden';
    method.name = '_method';
    method.value = 'PATCH';

    form.append(method);

    const select = create('select', 'rp-select');

    select.name = 'status';
    select.id = 'rp-decision-status';

    /* Original allowed transitions — unchanged */

    const allowed = {
        new: ['in_review', 'approved', 'rejected'],
        in_review: ['approved', 'rejected', 'replied'],
        approved: ['replied', 'rejected'],
        replied: ['completed'],
        rejected: [],
        completed: []
    };

    for (const status of allowed[r.status] ?? []) {

        const option = document.createElement('option');

        option.value = status;

        option.textContent = status.replaceAll('_', ' ');

        select.append(option);
    }

    if (select.options.length) {

        const decision = section('Review decision');

        const statusField = document.createElement('div');

        const statusLabel = create(
            'label',
            'rp-form-label',
            'Update status'
        );

        statusLabel.htmlFor = 'rp-decision-status';

        statusField.append(statusLabel, select);

        form.append(statusField);

        const noteField = document.createElement('div');

        const noteLabel = create(
            'label',
            'rp-form-label',
            'Admin note'
        );

        noteLabel.htmlFor = 'rp-admin-note';

        const note = create('textarea', 'rp-note');

        note.id = 'rp-admin-note';
        note.name = 'admin_note';
        note.placeholder = 'Admin note (optional)';
        note.maxLength = 2000;

        noteField.append(noteLabel, note);

        form.append(noteField);

        const button = create(
            'button',
            'rp-btn rp-full-btn',
            'Save decision'
        );

        button.type = 'submit';

        form.append(button);

        decision.append(form);
    }

    /* Contact customer — original mailto workflow */

    const mail = create(
        'a',
        'rp-btn rp-btn-light rp-full-btn',
        'Contact customer'
    );

    mail.href = 'mailto:'
        + encodeURIComponent(r.customer_email)
        + '?subject='
        + encodeURIComponent(
            'Royal Travel price request ' + r.request_no
        );

    root.append(mail);

    if (!drawer.open) {
        drawer.showModal();
    }

    drawer.scrollTop = 0;
}

/* Close drawer when clicking outside */

document.getElementById('rp-drawer')
    .addEventListener('click', function(event) {

        if (event.target !== this) {
            return;
        }

        const rect = this.getBoundingClientRect();

        if (
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom
        ) {
            this.close();
        }
    });

</script>
@endpush