@extends('admin.layouts.app')
@section('title','Group Quotations')

@section('content')

<style>
.gq-page {
    --navy: #02143c;
    --gold: #b7731e;
    --muted: #667085;
    --line: #e4e9f1;

    max-width: 1480px;
    margin: auto;
    color: var(--navy);
    font-size: 14px;
    line-height: 1.5;
}

.gq-page * {
    box-sizing: border-box;
}

/* Page header */

.gq-header {
    margin-bottom: 24px;
}

.gq-kicker {
    color: var(--gold);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.3px;
    text-transform: uppercase;
}

.gq-heading {
    font-size: 27px;
    font-weight: 750;
    margin: 5px 0;
}

.gq-muted {
    color: var(--muted);
    font-size: 13px;
}

/* Statistics cards */

.gq-stats {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 16px;
    margin-bottom: 22px;
}

.gq-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
    box-shadow: 0 2px 6px #02143c05;
}

.gq-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.gq-stat-label {
    color: var(--muted);
    font-size: 13px;
    font-weight: 500;
}

.gq-stat-number {
    font-size: 28px;
    font-weight: 750;
    margin-top: 10px;
    font-variant-numeric: tabular-nums;
}

.gq-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.gq-icon svg {
    width: 20px;
    height: 20px;
}

.gq-blue {
    background: #eaf0fa;
    color: #315eab;
}

.gq-amber {
    background: #fff3df;
    color: #a76a06;
}

.gq-purple {
    background: #f0eafa;
    color: #6941a5;
}

.gq-green {
    background: #e7f5ed;
    color: #16754a;
}

/* Filters */

.gq-filters {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
    padding: 16px;
}

.gq-search {
    position: relative;
    flex: 2;
    min-width: 240px;
}

.gq-search svg {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    width: 18px;
    height: 18px;
    color: #98a2b3;
    pointer-events: none;
}

.gq-input,
.gq-select {
    width: 100%;
    min-height: 43px;
    border: 1px solid #dce2eb;
    border-radius: 8px;
    padding: 11px 13px;
    background: #fff;
    color: var(--navy);
    font: inherit;
    outline: none;
}

.gq-search .gq-input {
    padding-left: 40px;
}

.gq-filter-select {
    flex: 1;
    min-width: 170px;
}

.gq-input:focus,
.gq-select:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px #b7731e12;
}

/* Buttons */

.gq-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 43px;
    padding: 10px 17px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: var(--navy);
    color: #fff;
    font: inherit;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: background .18s;
}

.gq-btn:hover {
    background: #19345f;
    color: #fff;
}

.gq-btn-light {
    background: #f1f4f9;
    color: #344b70;
    border-color: #e5eaf2;
}

.gq-btn-light:hover {
    background: #e5edf8;
    color: var(--navy);
}

.gq-btn svg {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}

/* Table container */

.gq-table-card {
    padding: 0;
    overflow: hidden;
}

.gq-table-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 20px 22px;
}

.gq-table-header h2 {
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 4px;
}

.gq-table-scroll {
    overflow-x: auto;
    scrollbar-width: thin;
}

/* Table */

.gq-table {
    width: 100%;
    min-width: 1080px;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}

.gq-table th,
.gq-table td {
    text-align: left;
    vertical-align: middle;
    padding: 16px 12px;
    border-bottom: 1px solid #edf0f4;
}

.gq-table th {
    background: #eaf0f8;
    color: #344b70;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.gq-table tbody tr:nth-child(even) {
    background: #f8fafc;
}

.gq-table tbody tr:hover {
    background: #eef4fb;
}

.gq-table th:nth-child(1) { width: 12%; }
.gq-table th:nth-child(2) { width: 16%; }
.gq-table th:nth-child(3) { width: 11%; }
.gq-table th:nth-child(4) { width: 13%; }
.gq-table th:nth-child(5) { width: 11%; }
.gq-table th:nth-child(6) { width: 12%; }
.gq-table th:nth-child(7) { width: 9%; }
.gq-table th:nth-child(8) { width: 9%; }
.gq-table th:nth-child(9) { width: 7%; }

/* Reference */

.gq-reference {
    display: block;
    font-size: 12px;
    font-weight: 750;
    color: var(--navy);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.gq-reference:hover {
    color: var(--gold);
}

/* Agency and contact */

.gq-company {
    font-weight: 700;
    overflow-wrap: anywhere;
    margin-bottom: 4px;
}

.gq-contact {
    font-size: 12px;
    color: var(--muted);
    overflow-wrap: anywhere;
}

/* Destination */

.gq-destination {
    display: flex;
    align-items: flex-start;
    gap: 6px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.gq-destination svg {
    width: 15px;
    height: 15px;
    color: var(--gold);
    flex-shrink: 0;
    margin-top: 2px;
}

/* Dates */

.gq-date {
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.gq-date-separator {
    color: #98a2b3;
    font-size: 11px;
    margin: 2px 0;
}

.gq-time {
    color: var(--muted);
    font-size: 11px;
    margin-top: 3px;
}

/* Passengers and rooms */

.gq-count-item {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 4px 0;
    font-size: 12px;
    white-space: nowrap;
}

.gq-count-item svg {
    width: 15px;
    height: 15px;
    color: #667b9a;
    flex-shrink: 0;
}

.gq-count-item strong {
    font-weight: 700;
}

/* Services */

.gq-service {
    display: inline-block;
    max-width: 100%;
    padding: 5px 9px;
    border: 1px solid #e1e8f3;
    border-radius: 6px;
    background: #f0f4fa;
    color: #344b70;
    font-size: 11px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

/* Status badges */

.gq-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 9px;
    border-radius: 7px;
    background: #edf1f6;
    color: #526074;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

.gq-pill::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
    flex-shrink: 0;
}

.gq-pill[data-state="new"] {
    background: #fff3df;
    color: #946000;
}

.gq-pill[data-state="in_review"] {
    background: #e8efff;
    color: #315eab;
}

.gq-pill[data-state="pending"] {
    background: #fff3df;
    color: #946000;
}

.gq-pill[data-state="quoted"],
.gq-pill[data-state="replied"] {
    background: #f0eafa;
    color: #6941a5;
}

.gq-pill[data-state="approved"],
.gq-pill[data-state="completed"] {
    background: #e7f5ed;
    color: #16754a;
}

.gq-pill[data-state="rejected"],
.gq-pill[data-state="cancelled"] {
    background: #fce9e9;
    color: #b42335;
}

/* Review button */

.gq-review {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    padding: 8px 10px;
    border: 1px solid #dce5f1;
    border-radius: 7px;
    background: #f1f5fb;
    color: #344b70;
    font-size: 12px;
    font-weight: 650;
    text-decoration: none;
    white-space: nowrap;
    transition: background .18s;
}

.gq-review:hover {
    background: var(--navy);
    border-color: var(--navy);
    color: #fff;
}

.gq-review svg {
    width: 13px;
    height: 13px;
}

/* Empty state */

.gq-empty {
    padding: 48px 20px !important;
    text-align: center !important;
}

.gq-empty-icon {
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    margin: 0 auto 12px;
    border-radius: 12px;
    background: #eef2f8;
    color: #667b9a;
}

.gq-empty-icon svg {
    width: 24px;
    height: 24px;
}

.gq-empty-title {
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 5px;
}

.gq-pagination {
    padding: 18px 22px;
}

.gq-page a:focus-visible,
.gq-page button:focus-visible {
    outline: 2px solid var(--gold);
    outline-offset: 3px;
}

/* Responsive: based on available content width */
.gq-page {width:100%;min-width:0;container: quotations / inline-size;}
.gq-page .gq-table-scroll,.gq-page .gq-pagination {max-width:100%;min-width:0;overflow-x:auto;}
.gq-page .gq-stat-number {overflow-wrap:anywhere;}
.gq-page .gq-reference {white-space:normal;overflow-wrap:anywhere;}
.gq-page .gq-btn,.gq-page .gq-review {min-height:44px;}
.gq-page .gq-mobile-label {display:none;}
.gq-page .gq-cell-value {min-width:0;overflow-wrap:anywhere;}
@container quotations (max-width:1000px) {
 .gq-page .gq-stats {grid-template-columns:repeat(2,minmax(0,1fr));}
 .gq-page .gq-filters {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));}
 .gq-page .gq-search,.gq-page .gq-filter-select {min-width:0;}
}
@container quotations (max-width:640px) {
 .gq-page .gq-heading {font-size:23px;}
 .gq-page .gq-stats {gap:10px;}
 .gq-page .gq-card {padding:14px;}
 .gq-page .gq-stat-number {font-size:23px;}
 .gq-page .gq-stat-top {flex-wrap:wrap;}
 .gq-page .gq-search,.gq-page .gq-filter-select {grid-column:1/-1;}
 .gq-page .gq-input,.gq-page .gq-select {font-size:16px;min-width:0;min-height:46px;}
 .gq-page .gq-filters .gq-btn {width:100%;min-width:0;padding-inline:8px;}
 .gq-page .gq-table-card {padding:0;border:0;background:transparent;box-shadow:none;overflow:visible;}
 .gq-page .gq-table-header {padding:0 0 14px;}
 .gq-page .gq-table-scroll {overflow:visible;}
 .gq-page .gq-table,.gq-page .gq-table tbody {display:block;width:100%;min-width:0;}
 .gq-page .gq-table thead {position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;}
 .gq-page .gq-table tbody tr {display:block;background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px;margin-bottom:12px;}
 .gq-page .gq-table tbody td {display:grid;grid-template-columns:minmax(0,42%) minmax(0,1fr);gap:10px;width:100%;padding:10px 0;white-space:normal;overflow-wrap:anywhere;text-align:start;}
 .gq-page .gq-mobile-label {display:block;color:var(--muted);font-size:12px;font-weight:600;}
 .gq-page .gq-cell-value {text-align:end;}
 .gq-page .gq-destination,.gq-page .gq-count-item {justify-content:flex-end;white-space:normal;}
 .gq-page .gq-date,.gq-page .gq-pill {white-space:normal;}
 .gq-page .gq-table tbody td:first-child,.gq-page .gq-table tbody td:last-child,.gq-page .gq-table tbody td.gq-empty {display:block;}
 .gq-page .gq-table tbody td:last-child {border-bottom:0;}
 .gq-page .gq-review {width:100%;}
 .gq-page .gq-pagination {padding:12px 2px;}
}
@container quotations (max-width:360px) {
 .gq-page .gq-stats {grid-template-columns:minmax(0,1fr);}
 .gq-page .gq-table tbody tr {padding:10px;}
}
@media(prefers-reduced-motion:reduce) {.gq-page .gq-btn,.gq-page .gq-review {transition:none;}}
</style>

<div class="gq-page">

    {{-- Page header --}}

    <header class="gq-header">

        <div class="gq-kicker">
            Travel Operations
        </div>

        <h1 class="gq-heading">
            Group Quotations
        </h1>

        <div class="gq-muted">
            Review and manage group travel requests from the website.
        </div>

    </header>

    {{-- Statistics --}}

    <div class="gq-stats">

        {{-- Total requests --}}

        <div class="gq-card">

            <div class="gq-stat-top">

                <span class="gq-stat-label">
                    Total Requests
                </span>

                <span class="gq-icon gq-blue">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7">

                        <rect x="4" y="3"
                              width="16" height="18" rx="2"/>

                        <path d="M8 7h8M8 11h8M8 15h5"/>

                    </svg>

                </span>

            </div>

            <div class="gq-stat-number">
                {{ collect($counts)->sum() }}
            </div>

        </div>

        {{-- New requests --}}

        <div class="gq-card">

            <div class="gq-stat-top">

                <span class="gq-stat-label">
                    New Requests
                </span>

                <span class="gq-icon gq-amber">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7">

                        <circle cx="12" cy="12" r="9"/>

                        <path d="M12 8v8M8 12h8"/>

                    </svg>

                </span>

            </div>

            <div class="gq-stat-number">
                {{ $counts['new'] ?? 0 }}
            </div>

        </div>

        {{-- In review --}}

        <div class="gq-card">

            <div class="gq-stat-top">

                <span class="gq-stat-label">
                    In Review
                </span>

                <span class="gq-icon gq-purple">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7">

                        <circle cx="12" cy="12" r="9"/>

                        <path d="M12 7v5l3 2"/>

                    </svg>

                </span>

            </div>

            <div class="gq-stat-number">
                {{ $counts['in_review'] ?? 0 }}
            </div>

        </div>

        {{-- Completed --}}

        <div class="gq-card">

            <div class="gq-stat-top">

                <span class="gq-stat-label">
                    Completed
                </span>

                <span class="gq-icon gq-green">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7">

                        <circle cx="12" cy="12" r="9"/>

                        <path d="m8 12 3 3 5-6"/>

                    </svg>

                </span>

            </div>

            <div class="gq-stat-number">
                {{ $counts['completed'] ?? 0 }}
            </div>

        </div>

    </div>

    {{-- Search and filters --}}

    <form method="GET" class="gq-card gq-filters">

        <div class="gq-search">

            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.7">

                <circle cx="11" cy="11" r="7"/>

                <path d="m16 16 4 4"/>

            </svg>

            <input
                class="gq-input"
                name="q"
                value="{{ request('q') }}"
                aria-label="Search quotations"
                placeholder="Search request, company or destination">

        </div>

        <div class="gq-filter-select">

            <select name="status"
                    class="gq-select"
                    aria-label="Filter by status">

                <option value="">
                    All statuses
                </option>

                @foreach($statuses as $status)

                    <option value="{{ $status }}"
                        @selected(request('status') === $status)>

                        {{ ucfirst(str_replace('_',' ',$status)) }}

                    </option>

                @endforeach

            </select>

        </div>

        <button type="submit" class="gq-btn">

            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.7">

                <path d="M4 6h16M7 12h10m-7 6h4"/>

            </svg>

            Filter

        </button>

        <a class="gq-btn gq-btn-light"
           href="{{ route('admin.group-quotations.index') }}">

            Reset

        </a>

    </form>

    {{-- Quotations table --}}

    <section class="gq-card gq-table-card">

        <div class="gq-table-header">

            <div>

                <h2>Quotation Requests</h2>

                <div class="gq-muted">
                    {{ $rows->total() }} matching requests
                </div>

            </div>

        </div>

        <div class="gq-table-scroll">

            <table class="gq-table" role="table">

                <thead role="rowgroup">

                    <tr role="row">
                        <th scope="col" role="columnheader">Reference</th>
                        <th scope="col" role="columnheader">Agency / Contact</th>
                        <th scope="col" role="columnheader">Destination</th>
                        <th scope="col" role="columnheader">Travel dates</th>
                        <th scope="col" role="columnheader">Guests / Rooms</th>
                        <th scope="col" role="columnheader">Services</th>
                        <th scope="col" role="columnheader">Status</th>
                        <th scope="col" role="columnheader">Submitted</th>
                        <th scope="col" role="columnheader">Action</th>
                    </tr>

                </thead>

                <tbody role="rowgroup">

                @forelse($rows as $row)

                    <tr role="row">

                        {{-- Reference --}}

                        <td role="cell">

                            <a class="gq-reference"
                               title="{{ $row->request_no }}"
                               href="{{ route('admin.group-quotations.show',$row->id) }}">

                                {{ $row->request_no }}

                            </a>

                        </td>

                        {{-- Agency and contact --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Agency / Contact</span><div class="gq-cell-value">

                            <div class="gq-company">
                                {{ $row->agency_company ?? '—' }}
                            </div>

                            <div class="gq-contact">
                                {{ $row->name ?? '—' }}
                            </div>

                        </div></td>

                        {{-- Destination --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Destination</span><div class="gq-cell-value">

                            <div class="gq-destination">

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.7">

                                    <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/>

                                    <circle cx="12" cy="10" r="2.5"/>

                                </svg>

                                <span>
                                    {{ $row->destination ?? '—' }}
                                </span>

                            </div>

                        </div></td>

                        {{-- Travel dates --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Travel dates</span><div class="gq-cell-value">

                            <div class="gq-date">

                                {{ $row->travel_start_date
                                    ? \Carbon\Carbon::parse($row->travel_start_date)->format('d M Y')
                                    : '—' }}

                            </div>

                            <div class="gq-date-separator">
                                to
                            </div>

                            <div class="gq-date">

                                {{ $row->travel_end_date
                                    ? \Carbon\Carbon::parse($row->travel_end_date)->format('d M Y')
                                    : '—' }}

                            </div>

                        </div></td>

                        {{-- Passengers and rooms --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Guests / Rooms</span><div class="gq-cell-value">

                            <div class="gq-count-item">

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.7">

                                    <circle cx="9" cy="7" r="3"/>

                                    <path d="M3 21v-3a6 6 0 0 1 12 0v3M16 4a3 3 0 0 1 0 6m2 4a5 5 0 0 1 3 5v2"/>

                                </svg>

                                <strong>
                                    {{ $row->passengers ?? '—' }}
                                </strong>

                                Pax

                            </div>

                            <div class="gq-count-item">

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.7">

                                    <path d="M3 18V6m18 12v-7a2 2 0 0 0-2-2H3m0 6h18M3 18v2m18-2v2"/>

                                    <rect x="5" y="7"
                                          width="5" height="5" rx="1"/>

                                </svg>

                                <strong>
                                    {{ $row->rooms_needed ?? '—' }}
                                </strong>

                                Rooms

                            </div>

                        </div></td>

                        {{-- Requested services --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Services</span><div class="gq-cell-value">

                            <span class="gq-service">

                                {{ $row->requested_services ?? '—' }}

                            </span>

                        </div></td>

                        {{-- Status --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Status</span><div class="gq-cell-value">

                            <span class="gq-pill"
                                  data-state="{{ $row->status }}">

                                {{ ucfirst(str_replace('_',' ',$row->status)) }}

                            </span>

                        </div></td>

                        {{-- Submitted date --}}

                        <td role="cell"><span class="gq-mobile-label" aria-hidden="true">Submitted</span><div class="gq-cell-value">

                            <div class="gq-date"
                                 title="{{ $row->created_at }}">

                                {{ $row->created_at
                                    ? \Carbon\Carbon::parse($row->created_at)->format('d M Y')
                                    : '—' }}

                            </div>

                            @if($row->created_at)

                                <div class="gq-time">

                                    {{ \Carbon\Carbon::parse($row->created_at)->format('H:i T') }}

                                </div>

                            @endif

                        </div></td>

                        {{-- Review action --}}

                        <td role="cell">

                            <a class="gq-review"
                               href="{{ route('admin.group-quotations.show',$row->id) }}">

                                Review

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.8">

                                    <path d="m9 18 6-6-6-6"/>

                                </svg>

                            </a>

                        </td>

                    </tr>

                @empty

                    <tr role="row">

                        <td colspan="9" class="gq-empty" role="cell">

                            <div class="gq-empty-icon">

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.6">

                                    <rect x="4" y="3"
                                          width="16" height="18" rx="2"/>

                                    <path d="M8 8h8M8 12h8M8 16h4"/>

                                </svg>

                            </div>

                            <div class="gq-empty-title">
                                No quotation requests found
                            </div>

                            <div class="gq-muted">
                                Try changing your search or selected filters.
                            </div>

                        </td>

                    </tr>

                @endforelse

                </tbody>

            </table>

        </div>

        <div class="gq-pagination">

            {{ $rows->withQueryString()->links() }}

        </div>

    </section>

</div>

@endsection