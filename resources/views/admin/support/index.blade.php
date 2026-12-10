
@extends('admin.layouts.app')
@section('title','Support Tickets')
@section('content')

<style>
    .st-page {
        --st-navy: #02143C;
        --st-gold: #B7731E;
        --st-muted: #667085;
        --st-border: #e5e9f0;

        max-width: 1600px;
        margin: auto;
        color: var(--st-navy);
        font-size: 13px;
        line-height: 1.6;
    }

    .st-page * {
        box-sizing: border-box;
    }

    .st-page a {
        text-decoration: none;
    }

    .st-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 24px;
    }

    .st-kicker {
        color: var(--st-gold);
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1.4px;
        text-transform: uppercase;
        margin-bottom: 5px;
    }

    .st-header h1 {
        font-size: 26px;
        font-weight: 750;
        margin: 0 0 5px;
        color: var(--st-navy);
    }

    .st-subtitle {
        color: var(--st-muted);
        font-size: 13px;
        margin: 0;
    }

    .st-count {
        display: flex;
        align-items: center;
        gap: 14px;
        background: #fff;
        border: 1px solid var(--st-border);
        border-radius: 12px;
        padding: 14px 20px;
        min-width: 180px;
    }

    .st-count-icon {
        width: 42px;
        height: 42px;
        display: grid;
        place-items: center;
        background: #f6eee4;
        color: var(--st-gold);
        border-radius: 10px;
    }

    .st-count-icon svg {
        width: 22px;
        height: 22px;
    }

    .st-count-label {
        color: var(--st-muted);
        font-size: 12px;
    }

    .st-count-value {
        display: block;
        font-size: 23px;
        line-height: 1.3;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    /* Filters */

    .st-filters {
        display: flex;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 12px;
        background: #fff;
        border: 1px solid var(--st-border);
        border-radius: 13px;
        padding: 20px;
        margin-bottom: 22px;
    }

    .st-filter-field {
        min-width: 230px;
    }

    .st-filter-field label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #475467;
        margin-bottom: 7px;
    }

    .st-filter-field select {
        width: 100%;
        height: 42px;
        padding: 0 12px;
        border: 1px solid #dce2ea;
        border-radius: 8px;
        background: #fff;
        color: var(--st-navy);
        font: inherit;
        cursor: pointer;
    }

    .st-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        height: 42px;
        padding: 0 20px;
        background: var(--st-navy);
        color: #fff;
        border: 1px solid var(--st-navy);
        border-radius: 8px;
        font: inherit;
        font-weight: 600;
        cursor: pointer;
        transition: background .18s ease;
    }

    .st-btn:hover {
        background: #19345e;
        color: #fff;
    }

    .st-btn svg {
        width: 16px;
        height: 16px;
    }

    .st-btn-reset {
        background: #fff;
        color: #667085;
        border-color: var(--st-border);
    }

    .st-btn-reset:hover {
        background: #f5f7fa;
        color: var(--st-navy);
    }

    /* Tickets panel */

    .st-panel {
        background: #fff;
        border: 1px solid var(--st-border);
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 2px 6px rgba(2,20,60,.025);
    }

    .st-panel-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 22px 24px;
        border-bottom: 1px solid var(--st-border);
    }

    .st-panel-header h2 {
        font-size: 16px;
        font-weight: 700;
        margin: 0 0 3px;
    }

    .st-panel-header p {
        margin: 0;
        font-size: 12px;
        color: var(--st-muted);
    }

    .st-table-wrap {
        overflow: auto;
        max-height: 650px;
        width: 100%;
        scrollbar-width: thin;
        scrollbar-color: #c6cfdb #f5f7fa;
    }

    .st-table {
        width: 100%;
        min-width: 950px;
        border-collapse: separate;
        border-spacing: 0;
        text-align: left;
        margin: 0;
        font-size: 13px;
    }

    .st-table th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #eaf0f8;
        color: #344b70;
        padding: 16px 20px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
        border-bottom: 1px solid #dce4ef;
        text-align: left;
    }

    .st-table td {
        padding: 18px 20px;
        border-bottom: 1px solid #edf0f4;
        vertical-align: middle;
        color: var(--st-navy);
    }

    .st-table tbody tr {
        --st-row-bg: #ffffff;
    }

    .st-table tbody tr:nth-child(even) {
        --st-row-bg: #f8fafd;
    }

    .st-table tbody tr:hover {
        --st-row-bg: #f0f4fa;
    }

    .st-table tbody td {
        background: var(--st-row-bg);
        transition: background .15s ease;
    }

    .st-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .st-table th:last-child {
        position: sticky;
        right: 0;
        z-index: 4;
        box-shadow: -1px 0 0 #e0e6ef;
    }

    .st-table td:last-child {
        position: sticky;
        right: 0;
        z-index: 1;
        box-shadow: -1px 0 0 #e8ecf2;
    }

    /* Ticket reference */

    .st-ticket-link {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        font-size: 12px;
        font-weight: 700;
        color: #294d7d;
        white-space: nowrap;
    }

    .st-ticket-link:hover {
        color: var(--st-gold);
    }

    .st-ticket-icon {
        width: 31px;
        height: 31px;
        border-radius: 8px;
        display: grid;
        place-items: center;
        background: #eaf0f8;
        color: #416596;
        flex-shrink: 0;
    }

    .st-ticket-icon svg {
        width: 16px;
        height: 16px;
    }

    .st-booking {
        color: #526074;
        font-size: 12px;
        white-space: nowrap;
    }

    /* Employee */

    .st-employee {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 160px;
    }

    .st-avatar {
        display: grid;
        place-items: center;
        width: 33px;
        height: 33px;
        border-radius: 50%;
        background: #f5ece0;
        color: #99601d;
        font-size: 12px;
        font-weight: 700;
        flex-shrink: 0;
    }

    .st-employee-name {
        font-weight: 500;
        overflow-wrap: anywhere;
    }

    .st-subject {
        min-width: 180px;
        max-width: 350px;
        overflow-wrap: anywhere;
        line-height: 1.6;
    }

    /* Status badges */

    .st-status {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border-radius: 7px;
        padding: 6px 11px;
        font-size: 11px;
        font-weight: 650;
        white-space: nowrap;
        text-transform: capitalize;
    }

    .st-status::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }

    .st-open {
        background: #e8f0ff;
        color: #315eab;
    }

    .st-pending {
        background: #fff3dc;
        color: #946000;
    }

    .st-progress {
        background: #eee9fb;
        color: #7051ae;
    }

    .st-success {
        background: #e5f5eb;
        color: #16754a;
    }

    .st-closed {
        background: #edf0f4;
        color: #526074;
    }

    .st-danger {
        background: #fce9e9;
        color: #b42335;
    }

    .st-neutral {
        background: #f0f2f5;
        color: #667085;
    }

    /* Actions */

    .st-view {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 8px 12px;
        border-radius: 7px;
        background: #f8f0e5;
        border: 1px solid #efdfca;
        color: #925916;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
        transition: background .18s ease;
    }

    .st-view:hover {
        background: #f0e1cb;
        color: #75430e;
    }

    .st-view svg {
        width: 15px;
        height: 15px;
    }

    /* Empty state */

    .st-empty {
        text-align: center;
        padding: 50px 20px !important;
    }

    .st-empty-icon {
        width: 58px;
        height: 58px;
        border-radius: 15px;
        background: #eef2f8;
        color: #8294ad;
        display: grid;
        place-items: center;
        margin: 0 auto 15px;
    }

    .st-empty-icon svg {
        width: 28px;
        height: 28px;
    }

    .st-empty h3 {
        font-size: 15px;
        font-weight: 650;
        margin: 0 0 5px;
    }

    .st-empty p {
        color: var(--st-muted);
        font-size: 13px;
        margin: 0;
    }

    /* Pagination */

    .st-pagination {
        padding: 18px 24px;
        border-top: 1px solid var(--st-border);
        background: #fff;
        overflow-x: auto;
    }

    .st-pagination svg {
        width: 18px;
        height: 18px;
    }

    .st-page a:focus-visible,
    .st-page button:focus-visible,
    .st-page select:focus-visible {
        outline: 2px solid var(--st-gold);
        outline-offset: 3px;
    }

    @media (max-width: 768px) {
        .st-header h1 {
            font-size: 22px;
        }

        .st-count {
            width: 100%;
        }

        .st-filters {
            padding: 16px;
        }

        .st-filter-field {
            width: 100%;
            min-width: 0;
        }

        .st-panel-header {
            padding: 18px;
        }

        .st-table td,
        .st-table th {
            padding: 14px;
        }

        .st-pagination {
            padding: 14px;
        }
    }

    /* Responsive to available dashboard content, not just viewport. */
    .st-page { container: support-tickets / inline-size; width:100%; min-width:0; overflow-wrap:anywhere; }
    .st-page .st-header > *, .st-page .st-panel, .st-page .st-filter-field { min-width:0; }
    .st-page .st-filter-field { flex:1 1 230px; max-width:420px; }
    .st-page .st-btn, .st-page .st-filter-field select, .st-page .st-view { min-height:44px; }
    .st-page .st-count-icon { flex-shrink:0; }
    .st-page .st-mobile-label { display:none; }
    .st-page .st-table-wrap { max-width:100%; }
    @container support-tickets (max-width:1000px) {
        .st-page .st-table-wrap { max-height:none; overflow-x:auto; }
        .st-page .st-table th, .st-page .st-table td:last-child { position:static; box-shadow:none; }
    }
    @container support-tickets (max-width:640px) {
        .st-page .st-header { align-items:stretch; flex-direction:column; gap:12px; margin-bottom:16px; }
        .st-page .st-header h1 { font-size:22px; }
        .st-page .st-count { width:100%; min-width:0; }
        .st-page .st-filters { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); padding:14px; gap:10px; }
        .st-page .st-filter-field { grid-column:1/-1; width:100%; max-width:none; }
        .st-page .st-btn { width:100%; padding:0 10px; }
        .st-page .st-panel-header, .st-page .st-pagination { padding:14px; }
        .st-page .st-table-wrap { overflow:visible; max-height:none; padding:12px; background:#f7f9fc; }
        .st-page .st-table { display:block; min-width:0; width:100%; }
        .st-page .st-table thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; }
        .st-page .st-table tbody { display:grid; gap:12px; }
        .st-page .st-table tbody tr { display:block; min-width:0; border:1px solid var(--st-border); border-radius:12px; background:white; padding:12px; }
        .st-page .st-table tbody td { display:grid; grid-template-columns:minmax(0, 38%) minmax(0,1fr); gap:10px; align-items:start; padding:10px 0; background:transparent; position:static; box-shadow:none; border-bottom:1px solid #edf0f4; min-width:0; }
        .st-page .st-table tbody td:first-child, .st-page .st-table tbody td:last-child { display:block; }
        .st-page .st-table tbody td:last-child { border-bottom:0; padding-bottom:0; }
        .st-page .st-table tbody td.st-empty { display:block; padding:24px 8px!important; }
        .st-page .st-mobile-label { display:block; font-size:12px; color:var(--st-muted); font-weight:600; }
        .st-page .st-ticket-link, .st-page .st-booking, .st-page .st-status { white-space:normal; overflow-wrap:anywhere; }
        .st-page .st-ticket-link { min-height:44px; }
        .st-page .st-employee, .st-page .st-subject { min-width:0; max-width:100%; }
        .st-page .st-status { justify-self:start; max-width:100%; }
        .st-page .st-status::before { flex-shrink:0; }
        .st-page .st-view { width:100%; }
    }
    @container support-tickets (max-width:360px) {
        .st-page .st-table tbody td { grid-template-columns:1fr; gap:4px; }
        .st-page .st-table-wrap { padding:8px; }
    }
    @media (prefers-reduced-motion:reduce) { .st-page * { transition:none; } }

</style>

<div class="st-page">

    {{-- Page header --}}
    <header class="st-header">

        <div>
            <div class="st-kicker">Customer support</div>

            <h1>Support Tickets</h1>

            <p class="st-subtitle">
                Review and manage booking-related support requests.
            </p>
        </div>

        <div class="st-count">

            <span class="st-count-icon">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8
                             8.5 8.5 0 0 1-7.6 4.7
                             8.38 8.38 0 0 1-3.8-.9L3 21
                             l1.9-5.7a8.38 8.38 0 0 1-.9-3.8
                             8.5 8.5 0 0 1 4.7-7.6
                             8.38 8.38 0 0 1 3.8-.9h.5
                             a8.48 8.48 0 0 1 8 8v.5Z"/>
                </svg>
            </span>

            <div>
                <span class="st-count-label">
                    Tickets on this page
                </span>

                <strong class="st-count-value">
                    {{ $tickets->count() }}
                </strong>
            </div>

        </div>

    </header>

    {{-- Filters --}}
    <form method="GET" class="st-filters">

        <div class="st-filter-field">

            <label for="st-status-filter">
                Ticket status
            </label>

            <select name="status" id="st-status-filter">

                <option value="">All statuses</option>

                @foreach($states as $state)

                    <option value="{{ $state }}"
                        @selected(request('status')===$state)>

                        {{ ucfirst(str_replace('_',' ',$state)) }}

                    </option>

                @endforeach

            </select>

        </div>

        <button type="submit" class="st-btn">

            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 5h16l-6 7v6l-4 2v-8L4 5Z"/>
            </svg>

            Filter

        </button>

        <a href="{{ url()->current() }}"
           class="st-btn st-btn-reset">

            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 12a9 9 0 1 1 9 9
                         M3 12V5m0 7h7"/>
            </svg>

            Reset

        </a>

    </form>

    {{-- Tickets table --}}
    <section class="st-panel">

        <div class="st-panel-header">

            <div>
                <h2>Support requests</h2>

                <p>
                    Booking inquiries and customer support tickets
                </p>
            </div>

        </div>

        <div class="st-table-wrap">

            <table class="st-table" role="table">

                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Ticket ID</th>
                        <th scope="col" role="columnheader">Booking reference</th>
                        <th scope="col" role="columnheader">Employee</th>
                        <th scope="col" role="columnheader">Subject</th>
                        <th scope="col" role="columnheader">Status</th>
                        <th scope="col" role="columnheader">Action</th>
                    </tr>
                </thead>

                <tbody role="rowgroup">

                    @forelse($tickets as $t)

                        @php
                            $stTone = match($t->status) {
                                'open' => 'open',
                                'pending',
                                'awaiting_reply',
                                'waiting_customer' => 'pending',
                                'in_progress',
                                'processing' => 'progress',
                                'resolved',
                                'completed' => 'success',
                                'closed' => 'closed',
                                'rejected',
                                'cancelled',
                                'failed' => 'danger',
                                default => 'neutral'
                            };
                        @endphp

                        <tr role="row">

                            <td role="cell">

                                <a class="st-ticket-link"
                                   href="{{ route('admin.support.show',$t->id) }}">

                                    <span class="st-ticket-icon">

                                        <svg viewBox="0 0 24 24"
                                             fill="none"
                                             stroke="currentColor"
                                             stroke-width="1.7"
                                             stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <rect x="4" y="3"
                                                  width="16" height="18"
                                                  rx="2"/>
                                            <path d="M8 7h8M8 11h8M8 15h5"/>
                                        </svg>

                                    </span>

                                    {{ $t->ticket_no }}

                                </a>

                            </td>

                            <td role="cell"><span class="st-mobile-label" aria-hidden="true">Booking reference</span>

                                <span class="st-booking">
                                    {{ $t->booking_no }}
                                </span>

                            </td>

                            <td role="cell"><span class="st-mobile-label" aria-hidden="true">Employee</span>

                                <div class="st-employee">

                                    <span class="st-avatar"
                                          aria-hidden="true">

                                        {{ mb_strtoupper(mb_substr(trim((string) $t->employee_name),0,1)) }}

                                    </span>

                                    <span class="st-employee-name">
                                        {{ $t->employee_name }}
                                    </span>

                                </div>

                            </td>

                            <td role="cell"><span class="st-mobile-label" aria-hidden="true">Subject</span>

                                <div class="st-subject" dir="auto">
                                    {{ $t->subject }}
                                </div>

                            </td>

                            <td role="cell"><span class="st-mobile-label" aria-hidden="true">Status</span>

                                <span class="st-status st-{{ $stTone }}">

                                    {{ str_replace('_',' ',$t->status) }}

                                </span>

                            </td>

                            <td role="cell">

                                <a class="st-view"
                                   href="{{ route('admin.support.show',$t->id) }}">

                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.7"
                                         stroke-linecap="round"
                                         stroke-linejoin="round">
                                        <path d="M2 12s3.5-7 10-7
                                                 10 7 10 7
                                                 -3.5 7-10 7
                                                 -10-7-10-7Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>

                                    View ticket

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr role="row">

                            <td role="cell" colspan="6" class="st-empty">

                                <div class="st-empty-icon">

                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.5"
                                         stroke-linecap="round"
                                         stroke-linejoin="round">
                                        <rect x="4" y="3"
                                              width="16" height="18"
                                              rx="2"/>
                                        <path d="M8 8h8M8 12h5"/>
                                    </svg>

                                </div>

                                <h3>No support tickets found</h3>

                                <p>
                                    No tickets match the current filter.
                                </p>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="st-pagination">
            {{ $tickets->links() }}
        </div>

    </section>

</div>

@endsection
