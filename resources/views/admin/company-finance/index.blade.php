
@extends('admin.layouts.app')

@section('title', 'Company Finance')

@section('content')

<style>

/* ==========================================
   Royal Travel - Company Finance
   Responsive Design
========================================== */

.rc {
    --navy: #02143c;
    --gold: #b7731e;
    --muted: #64748b;
    --line: #e5e7eb;

    width: 100%;
    max-width: 1600px;
    min-width: 0;
    margin-inline: auto;
    color: var(--navy);
    font-size: 14px;
    container-name: company-finance;
    container-type: inline-size;
}

.rc * {
    box-sizing: border-box;
}

.rc h1 {
    font-size: 26px;
    font-weight: 750;
    line-height: 1.3;
    margin: 0;
}

.rc h2 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.rc p {
    color: var(--muted);
    margin: 5px 0;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.rc small {
    color: var(--muted);
    line-height: 1.5;
}

/* Page Header */

.rc-head,
.rc-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    min-width: 0;
}

.rc-head > div {
    min-width: 0;
}

.rc-kicker {
    font-size: 11px;
    font-weight: 700;
    color: var(--gold);
    letter-spacing: 1.2px;
    margin-bottom: 5px;
}

/* Cards */

.rc-card {
    width: 100%;
    min-width: 0;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 20px;
    margin-top: 18px;
}

/* Statistics Grid */

.rc-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 14px;
    margin-top: 20px;
}

.rc-stat-card {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
    min-width: 0;
    margin-top: 0;
    padding: 18px;
}

.rc-stat-label {
    font-size: 12px;
    font-weight: 600;
    color: var(--muted);
    overflow-wrap: anywhere;
}

.rc-stat-value {
    display: block;
    max-width: 100%;
    font-size: clamp(18px, 2vw, 24px);
    font-weight: 750;
    line-height: 1.4;
    color: var(--navy);
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.rc-stat-note {
    font-size: 11px;
}

/* Filters */

.rc-filter {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    gap: 16px;
    align-items: end;
}

.rc label {
    display: block;
    min-width: 0;
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
}

.rc input,
.rc select {
    display: block;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    min-height: 44px;
    border: 1px solid #dce1e7;
    border-radius: 9px;
    background: #fff;
    padding: 11px 12px;
    margin-top: 7px;
    color: var(--navy);
    font: inherit;
}

.rc input:focus,
.rc select:focus {
    border-color: var(--gold);
}

.rc :focus-visible {
    outline: 2px solid var(--gold);
    outline-offset: 3px;
}

.rc-filter-actions {
    justify-content: flex-end;
    margin-top: 18px;
}

/* Buttons */

.rc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 44px;
    max-width: 100%;
    padding: 10px 17px;
    border: 1px solid var(--gold);
    border-radius: 9px;
    color: #a56216;
    background: #fff;
    text-decoration: none;
    font: inherit;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: background .2s ease;
}

.rc-btn:hover {
    background: #f8f1e8;
}

.rc-btn svg {
    width: 18px;
    height: 18px;
    flex-shrink: 0;
}

.rc-primary {
    background: var(--gold);
    color: #fff;
}

.rc-primary:hover {
    background: #955b18;
    color: #fff;
}

/* Table */

.rc-table-card {
    padding: 20px;
}

.rc-scroll {
    width: 100%;
    max-width: 100%;
    min-width: 0;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    margin-top: 16px;
}

.rc-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
    text-align: start;
    font-size: 13px;
}

.rc-table th {
    background: #f1f3f5;
    color: #475569;
    font-size: 12px;
    font-weight: 650;
    white-space: nowrap;
}

.rc-table th,
.rc-table td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf0f3;
    text-align: start;
    vertical-align: middle;
}

.rc-table td {
    color: #344054;
    line-height: 1.5;
}

.rc-table tbody tr:last-child td {
    border-bottom: 0;
}

.rc-table tr:hover td {
    background: #fafbfc;
}

.rc-company-name {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--navy);
    overflow-wrap: anywhere;
}

.rc-company-status {
    display: block;
    margin-top: 4px;
    font-size: 11px;
}

.rc-company-info {
    min-width: 140px;
    max-width: 240px;
}

.rc-money {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

/* Credit Status */

.rc-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 6px;
    background: #eef1f5;
    color: #475569;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.rc-badge::before {
    content: '';
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: currentColor;
}

.rc-approved {
    background: #e5f5ed;
    color: #167347;
}

.rc-suspended {
    background: #fceaea;
    color: #a32d2d;
}

/* View Action */

.rc-view-btn {
    min-height: 40px;
    padding: 8px 12px;
    font-size: 12px;
    border-color: #dce1e7;
    color: var(--navy);
}

.rc-view-btn:hover {
    background: #edf2f9;
    border-color: #b9c5d6;
}

/* Mobile Labels */

.rc-mobile-label {
    display: none;
}

/* Empty State */

.rc-empty {
    padding: 35px 16px !important;
    text-align: center !important;
    color: var(--muted) !important;
}

/* Pagination */

.rc-pagination {
    width: 100%;
    max-width: 100%;
    min-width: 0;
    margin-top: 18px;
    padding: 4px 2px;
    overflow-x: auto;
}

/* ==========================================
   Responsive Statistics
========================================== */

@container company-finance (max-width: 1350px) {

    .rc-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@container company-finance (max-width: 850px) {

    .rc-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .rc-card {
        padding: 16px;
    }

    .rc-stat-value {
        font-size: 22px;
    }

    .rc h1 {
        font-size: 24px;
    }

    .rc-table th,
    .rc-table td {
        padding: 12px 10px;
    }
}

/* ==========================================
   Mobile - Table to Cards
========================================== */

@container company-finance (max-width: 640px) {

    .rc h1 {
        font-size: 23px;
    }

    .rc-kicker {
        font-size: 10px;
        letter-spacing: .8px;
    }

    .rc-card {
        padding: 14px;
        margin-top: 14px;
        border-radius: 12px;
    }

    .rc-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin-top: 16px;
    }

    .rc-stat-card {
        margin-top: 0;
        padding: 14px;
        gap: 5px;
    }

    .rc-stat-value {
        font-size: 20px;
    }

    .rc-stat-label {
        font-size: 11px;
    }

    .rc-stat-note {
        font-size: 10px;
    }

    /* Filters */

    .rc-filter {
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }

    .rc input,
    .rc select {
        font-size: 16px;
        min-height: 46px;
    }

    .rc-filter-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .rc-filter-actions .rc-btn {
        width: 100%;
        min-width: 0;
        min-height: 46px;
        padding-inline: 10px;
        white-space: normal;
    }

    /* Table Container */

    .rc-table-card {
        padding: 0;
        background: transparent;
        border: 0;
    }

    .rc-table-card > .rc-head {
        margin-bottom: 14px;
    }

    .rc-scroll {
        overflow: visible;
        margin-top: 0;
    }

    /* Table to Cards */

    .rc-table,
    .rc-table tbody {
        display: block;
        width: 100%;
        min-width: 0;
    }

    .rc-table thead {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .rc-table tbody tr {
        display: block;
        width: 100%;
        min-width: 0;
        margin-bottom: 14px;
        padding: 16px;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 12px;
    }

    .rc-table tbody td {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        width: 100%;
        min-width: 0;
        padding: 12px 0;
        border: 0;
        border-bottom: 1px solid #edf0f3;
        font-size: 13px;
    }

    .rc-table tbody tr:last-child td:not(:last-child) {
        border-bottom: 1px solid #edf0f3;
    }

    .rc-table tbody tr:hover td {
        background: transparent;
    }

    .rc-table tbody td:first-child {
        display: block;
        padding-top: 0;
        padding-bottom: 14px;
    }

    .rc-table tbody td:last-child {
        border-bottom: 0;
        padding-bottom: 0;
        padding-top: 14px;
    }

    .rc-company-info {
        width: 100%;
        min-width: 0;
        max-width: 100%;
    }

    .rc-company-name {
        font-size: 15px;
        line-height: 1.5;
    }

    .rc-company-status {
        font-size: 12px;
    }

    .rc-mobile-label {
        display: block;
        flex: 0 1 48%;
        min-width: 0;
        color: var(--muted);
        font-size: 12px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .rc-cell-value {
        flex: 1;
        min-width: 0;
        text-align: end;
        overflow-wrap: anywhere;
    }

    .rc-money {
        white-space: normal;
        font-size: 13px;
    }

    .rc-view-btn {
        width: 100%;
        min-height: 44px;
        font-size: 13px;
    }

    .rc-table tbody td.rc-empty {
        display: block;
        padding: 24px 12px !important;
        border: 0;
    }
}

/* ==========================================
   Small Mobile
========================================== */

@container company-finance (max-width: 380px) {

    .rc-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .rc-stat-card {
        padding: 14px;
    }

    .rc-stat-value {
        font-size: 22px;
    }

    .rc h1 {
        font-size: 21px;
    }

    .rc-table tbody tr {
        padding: 12px;
    }

    .rc-table tbody td {
        gap: 8px;
    }

    .rc-mobile-label {
        font-size: 11px;
    }

    .rc-money {
        font-size: 12px;
    }

    .rc-filter-actions {
        grid-template-columns: minmax(0, 1fr);
    }
}

/* Accessibility */

@media (prefers-reduced-motion: reduce) {

    .rc-btn {
        transition: none;
    }
}

</style>

<div class="rc">

    {{-- Page Header --}}

    <header class="rc-head">

        <div>

            <div class="rc-kicker">
                FINANCE / COMPANY ACCOUNTS
            </div>

            <h1>Company Finance</h1>

            <p>
                Manage company wallets and credit accounts · USD
            </p>

        </div>

    </header>

    {{-- Finance Statistics --}}

    <div class="rc-grid">

        @foreach([
            'Wallet balance' => 'wallet',
            'Reserved wallet' => 'reserved',
            'Available wallet' => 'wallet_available',
            'Credit limit' => 'credit_limit',
            'Credit used' => 'credit_used',
            'Available credit' => 'credit_available'
        ] as $label => $key)

            <section class="rc-card rc-stat-card">

                <span class="rc-stat-label">

                    {{ $label }}

                </span>

                <strong class="rc-stat-value">

                    ${{ number_format($stats->$key / 100, 2) }}

                </strong>

                <small class="rc-stat-note">

                    Filtered companies

                </small>

            </section>

        @endforeach

    </div>

    {{-- Filters --}}

    <section class="rc-card">

        <form
            method="GET"
            action="{{ route('admin.companies.finance.index') }}"
        >

            <div class="rc-filter">

                {{-- Search Company --}}

                <label for="rc-company-search">

                    Search company

                    <input
                        id="rc-company-search"
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Company name or registration number"
                    >

                </label>

                {{-- Credit Status --}}

                <label for="rc-credit-status">

                    Credit status

                    <select
                        id="rc-credit-status"
                        name="credit_status"
                    >

                        <option value="">
                            All statuses
                        </option>

                        <option
                            value="active"
                            @selected($creditStatus === 'active')
                        >
                            Active
                        </option>

                        <option
                            value="frozen"
                            @selected($creditStatus === 'frozen')
                        >
                            Frozen
                        </option>

                    </select>

                </label>

            </div>

            {{-- Filter Actions --}}

            <div class="rc-actions rc-filter-actions">

                <a
                    class="rc-btn"
                    href="{{ route('admin.companies.finance.index') }}"
                >
                    Reset
                </a>

                <button
                    class="rc-btn rc-primary"
                    type="submit"
                >
                    Apply Filter
                </button>

            </div>

        </form>

    </section>

    {{-- Company Accounts --}}

    <section class="rc-card rc-table-card">

        <div class="rc-head">

            <div>

                <h2>Company Accounts</h2>

                <p>
                    {{ number_format($companies->total()) }} results
                </p>

            </div>

            <small>Currency: USD</small>

        </div>

        <div
            class="rc-scroll"
            tabindex="0"
            role="region"
            aria-label="Company finance accounts"
        >

            <table class="rc-table" role="table">

                <thead role="rowgroup">

                    <tr role="row">

                        @foreach([
                            'Company',
                            'Wallet',
                            'Reserved',
                            'Available wallet',
                            'Credit limit',
                            'Credit used',
                            'Available credit',
                            'Credit status',
                            'Action'
                        ] as $heading)

                            <th scope="col" role="columnheader">

                                {{ $heading }}

                            </th>

                        @endforeach

                    </tr>

                </thead>

                <tbody role="rowgroup">

                    @forelse($companies as $company)

                        @php
                            $wallet = (int) $company->wallet_cents;

                            $reserved = (int) $company->wallet_reserved_cents;

                            $limit = (int) $company->credit_limit_cents;

                            $used = (int) $company->credit_used_cents;

                            $frozen = (bool) $company->credit_frozen;

                            $amounts = [
                                'Wallet' => $wallet,

                                'Reserved' => $reserved,

                                'Available wallet' => max(
                                    0,
                                    $wallet - $reserved
                                ),

                                'Credit limit' => $limit,

                                'Credit used' => $used,

                                'Available credit' => $frozen
                                    ? 0
                                    : max(0, $limit - $used),
                            ];
                        @endphp

                        <tr role="row">

                            {{-- Company Name --}}

                            <td role="cell">

                                <div class="rc-company-info">

                                    <strong class="rc-company-name">

                                        {{ $company->display_name ?: $company->legal_name }}

                                    </strong>

                                    <small class="rc-company-status">

                                        {{ ucfirst($company->status) }}

                                    </small>

                                </div>

                            </td>

                            {{-- Finance Amounts --}}

                            @foreach($amounts as $label => $amount)

                                <td role="cell">

                                    <span
                                        class="rc-mobile-label"
                                        aria-hidden="true"
                                    >

                                        {{ $label }}

                                    </span>

                                    <span class="rc-cell-value rc-money">

                                        ${{ number_format($amount / 100, 2) }}

                                    </span>

                                </td>

                            @endforeach

                            {{-- Credit Status --}}

                            <td role="cell">

                                <span
                                    class="rc-mobile-label"
                                    aria-hidden="true"
                                >

                                    Credit status

                                </span>

                                <div class="rc-cell-value">

                                    <span @class([
                                        'rc-badge',
                                        'rc-suspended' => $frozen,
                                        'rc-approved' => !$frozen,
                                    ])>

                                        {{ $frozen ? 'Frozen' : 'Active' }}

                                    </span>

                                </div>

                            </td>

                            {{-- View Company Finance --}}

                            <td role="cell">

                                <a
                                    class="rc-btn rc-view-btn"
                                    href="{{ route('admin.companies.finance.show', $company->id) }}"
                                    aria-label="View company finance"
                                >

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.7"
                                        aria-hidden="true"
                                    >

                                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/>

                                        <circle cx="12" cy="12" r="3"/>

                                    </svg>

                                    View

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr role="row">

                            <td
                                colspan="9"
                                class="rc-empty"
                                role="cell"
                            >

                                No companies found.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{-- Pagination --}}

        @if($companies->hasPages())

            <div class="rc-pagination">

                {{ $companies->withQueryString()->links() }}

            </div>

        @endif

    </section>

</div>

@endsection
