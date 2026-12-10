@extends('admin.layouts.app')

@section('title', 'B2B Companies')

@section('content')

<style>
    .rc {
        color: #02143c;
        font-size: 14px;
    }

    .rc * {
        box-sizing: border-box;
    }

    .rc h1 {
        font-size: 25px;
        margin: 0;
    }

    .rc h2 {
        font-size: 16px;
        margin: 0;
    }

    .rc p {
        color: #64748b;
        margin: 5px 0;
    }

    .rc-head,
    .rc-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }

    .rc-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        padding: 20px;
        margin-top: 18px;
    }

    .rc-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 16px;
    }

    .rc-stat {
        display: flex;
        gap: 12px;
        align-items: center;
    }

    .rc-icon {
        display: grid;
        place-items: center;
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: #f5ede3;
        color: #b7731e;
    }

    .rc-icon svg,
    .rc-btn svg {
        width: 20px;
        height: 20px;
    }

    .rc-stat strong {
        display: block;
        font-size: 26px;
    }

    .rc small,
    .rc label {
        color: #64748b;
    }

    .rc label {
        display: block;
        font-weight: 600;
    }

    .rc input,
    .rc select {
        display: block;
        width: 100%;
        border: 1px solid #dce1e7;
        border-radius: 9px;
        background: #fff;
        padding: 11px;
        margin-top: 7px;
        color: #02143c;
    }

    .rc-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 10px 17px;
        border: 1px solid #b7731e;
        border-radius: 9px;
        color: #a56216;
        background: white;
        text-decoration: none;
        font-weight: 600;
        cursor: pointer;
    }

    .rc-primary {
        background: #b7731e;
        color: white;
    }

    .rc-scroll {
        overflow-x: auto;
    }

    .rc table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        white-space: nowrap;
        margin-top: 16px;
    }

    .rc th {
        background: #f1f3f5;
        color: #475569;
        font-size: 12px;
    }

    .rc th,
    .rc td {
        padding: 15px 12px;
        border-bottom: 1px solid #edf0f3;
    }

    .rc tr:hover td {
        background: #fafbfc;
    }

    .rc-badge {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 6px;
        background: #eef1f5;
        color: #475569;
        font-size: 12px;
        font-weight: 600;
    }

    .rc-approved {
        background: #e5f5ed;
        color: #167347;
    }

    .rc-pending {
        background: #fff0d5;
        color: #946000;
    }

    .rc-rejected,
    .rc-suspended {
        background: #fceaea;
        color: #a32d2d;
    }

    /* Account Type */

    .rc-personal {
        background: #e8efff;
        color: #3157a5;
    }

    .rc-business {
        background: #f5ede3;
        color: #a56216;
    }

    .rc-unspecified {
        background: #eef1f5;
        color: #64748b;
    }

    .rc-alert {
        padding: 12px;
        background: #e5f5ed;
        border-radius: 9px;
        margin-top: 12px;
    }

    .rc-error {
        background: #fceaea;
        color: #a32d2d;
    }

    .rc-tools {
        display: flex;
        gap: 6px;
    }

    .rc-tools .rc-btn {
        padding: 7px;
        border-color: #e0e5eb;
        color: #526074;
    }

    .rc-tools button:disabled {
        opacity: .4;
        cursor: not-allowed;
    }

    .rc-tools svg {
        width: 17px;
        height: 17px;
    }

    .rc-filter {
        display: grid;
        grid-template-columns: 2fr 1fr 1fr;
        gap: 16px;
    }

    @media (max-width: 650px) {
        .rc-filter {
            grid-template-columns: 1fr;
        }
    }

    /* Responsive layout based on available content width */
    .rc { width:100%; min-width:0; max-width:1600px; margin-inline:auto; container-type:inline-size; container-name:rc; }
    .rc .rc-card, .rc .rc-grid, .rc .rc-filter, .rc .rc-head > div, .rc .rc-stat > div { min-width:0; }
    .rc .rc-grid { grid-template-columns:repeat(4,minmax(0,1fr)); }
    .rc .rc-filter { grid-template-columns:minmax(0,2fr) repeat(2,minmax(0,1fr)); }
    .rc .rc-filter label, .rc .rc-filter input, .rc .rc-filter select { min-width:0; max-width:100%; }
    .rc .rc-filter input, .rc .rc-filter select { min-height:44px; font:inherit; }
    .rc .rc-icon { flex-shrink:0; }
    .rc .rc-stat strong { overflow-wrap:anywhere; }
    .rc .rc-btn { min-height:44px; max-width:100%; text-align:center; }
    .rc .rc-tools { flex-wrap:wrap; }
    .rc .rc-tools .rc-btn { min-width:44px; }
    .rc .rc-scroll, .rc .rc-pagination { width:100%; min-width:0; max-width:100%; overflow-x:auto; }
    .rc .rc-scroll table { min-width:900px; }
    .rc .rc-scroll td { white-space:normal; overflow-wrap:anywhere; }
    .rc .rc-alert { overflow-wrap:anywhere; }
    .rc :focus-visible { outline:2px solid #b7731e; outline-offset:2px; }
    .rc .rc-mobile-label { display:none; }
    @container rc (max-width:1050px) {
        .rc .rc-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
        .rc .rc-filter { grid-template-columns:repeat(2,minmax(0,1fr)); }
        .rc .rc-filter label:first-child { grid-column:1/-1; }
    }
    @container rc (max-width:640px) {
        .rc h1 { font-size:22px; }
        .rc .rc-grid, .rc .rc-filter { grid-template-columns:minmax(0,1fr); gap:12px; }
        .rc .rc-card { padding:14px; margin-top:14px; }
        .rc .rc-grid .rc-card { margin-top:0; }
        .rc .rc-grid { margin-top:14px; }
        .rc .rc-head, .rc .rc-actions { flex-direction:column; align-items:stretch; }
        .rc .rc-head > .rc-btn, .rc .rc-actions > .rc-btn { width:100%; }
        .rc .rc-filter input, .rc .rc-filter select { font-size:16px; }
        .rc .rc-scroll { overflow:visible; }
        .rc .rc-scroll table, .rc .rc-scroll tbody { display:block; width:100%; min-width:0; }
        .rc .rc-scroll thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; }
        .rc .rc-scroll tbody tr { display:block; border:1px solid #e5e7eb; border-radius:10px; padding:12px; margin-bottom:12px; }
        .rc .rc-scroll tbody td { display:grid; grid-template-columns:minmax(0, .85fr) minmax(0,1.15fr); gap:10px; padding:10px 0; text-align:start; }
        .rc .rc-scroll tbody td:first-child, .rc .rc-scroll tbody td[colspan] { display:block; }
        .rc .rc-scroll tbody td:last-child { border-bottom:0; }
        .rc .rc-scroll tbody tr:hover td { background:transparent; }
        .rc .rc-mobile-label { display:block; color:#64748b; font-size:12px; font-weight:600; }
        .rc .rc-cell-value { min-width:0; overflow-wrap:anywhere; }
        .rc .rc-tools { justify-content:flex-start; }
        .rc .rc-badge { max-width:100%; white-space:normal; overflow-wrap:anywhere; }
    }
    @container rc (max-width:360px) {
        .rc .rc-card { padding:12px; }
        .rc .rc-scroll tbody td { grid-template-columns:minmax(0,1fr); gap:4px; }
    }

</style>

<div class="rc">

    {{-- Page Header --}}

    <div class="rc-head">
        <div>
            <h1>B2B Companies</h1>
            <p>Manage agencies and corporate accounts.</p>
        </div>

        <a class="rc-btn rc-primary"
           href="{{ route('admin.companies.create') }}">
            + Add Company
        </a>
    </div>

    {{-- Statistics --}}

    <div class="rc-grid">

        @foreach([
            [
                'Search results',
                $companies->total(),
                'All matching records'
            ],
            [
                'Approved',
                $companies->getCollection()
                    ->where('status', 'approved')->count(),
                'On this page'
            ],
            [
                'Pending approvals',
                $pendingCount ?? 0,
                'Awaiting review'
            ],
            [
                'Suspended',
                $companies->getCollection()
                    ->where('status', 'suspended')->count(),
                'On this page'
            ]
        ] as $stat)

            <div class="rc-card rc-stat">

                <span class="rc-icon">
                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7">

                        <rect x="4" y="3"
                              width="16" height="18" rx="2"/>

                        <path d="M8 8h8M8 12h8M8 16h5"/>

                    </svg>
                </span>

                <div>
                    <small>{{ $stat[0] }}</small>

                    <strong>
                        {{ number_format($stat[1]) }}
                    </strong>

                    <small>{{ $stat[2] }}</small>
                </div>

            </div>

        @endforeach

    </div>

    {{-- Success Message --}}

    @if(session('success'))

        <div class="rc-alert" role="status">
            {{ session('success') }}
        </div>

    @endif

    {{-- Validation Errors --}}

    @if($errors->any())

        <div class="rc-alert rc-error" role="alert">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    {{-- Filters --}}

    <form class="rc-card"
          method="GET"
          action="{{ route('admin.companies.index') }}">

        <div class="rc-filter">

            {{-- Search --}}

            <label for="companySearch">

                Search companies

                <input
                    type="search"
                    id="companySearch"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Company name or registration number"
                >

            </label>

            {{-- Company Status --}}

            <label for="companyStatus">

                Company status

                <select id="companyStatus" name="status">

                    <option value="">All statuses</option>

                    @foreach([
                        'pending' => 'Pending Approval',
                        'approved' => 'Approved',
                        'suspended' => 'Suspended',
                        'rejected' => 'Rejected'
                    ] as $key => $label)

                        <option
                            value="{{ $key }}"
                            @selected($status === $key)
                        >
                            {{ $label }}
                        </option>

                    @endforeach

                </select>

            </label>

            {{-- Account Type Filter --}}

            <label for="accountType">

                Account Type

                <select
                    id="accountType"
                    name="is_personal_account"
                >

                    <option value="">
                        All Accounts
                    </option>

                    <option
                        value="1"
                        @selected(request('is_personal_account') === '1')
                    >
                        Personal Account
                    </option>

                    <option
                        value="0"
                        @selected(request('is_personal_account') === '0')
                    >
                        Non-Personal Account
                    </option>

                    <option
                        value="null"
                        @selected(request('is_personal_account') === 'null')
                    >
                        Not Specified
                    </option>

                </select>

            </label>

        </div>

        <div class="rc-actions"
             style="justify-content:flex-end;margin-top:18px">

            <a class="rc-btn"
               href="{{ route('admin.companies.index') }}">
                Reset
            </a>

            <button class="rc-btn rc-primary" type="submit">
                Apply Filter
            </button>

        </div>

    </form>

    {{-- Companies Table --}}

    <section class="rc-card">

        <div class="rc-head">

            <div>
                <h2>All Companies</h2>
                <p>{{ $companies->total() }} results</p>
            </div>

            <a class="rc-btn"
               href="{{ route('admin.companies.index', ['status' => 'pending']) }}">
                View Pending
            </a>

        </div>

        <div class="rc-scroll">

            <table role="table">

                <thead role="rowgroup">

                    <tr role="row">

                        @foreach([
                            'Company',
                            'Registration',
                            'Country',
                            'Business Type',
                            'Account Type',
                            'Status',
                            'Registered Date',
                            'Actions'
                        ] as $heading)

                            <th scope="col" role="columnheader">{{ $heading }}</th>

                        @endforeach

                    </tr>

                </thead>

                <tbody role="rowgroup">

                    @forelse($companies as $company)

                        <tr role="row">

                            {{-- Company Name --}}

                            <td role="cell">
                                <strong>
                                    {{ $company->display_name ?: $company->legal_name }}
                                </strong>

                                <br>

                                <small>
                                    {{ $company->city ?: '—' }}
                                </small>
                            </td>

                            {{-- Registration Number --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Registration</span><div class="rc-cell-value">
                                {{ $company->registration_no }}
                            </div></td>

                            {{-- Country --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Country</span><div class="rc-cell-value">
                                {{ $company->country_code }}
                            </div></td>

                            {{-- Business Type --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Business Type</span><div class="rc-cell-value">
                                {{ ucwords(str_replace('_', ' ', $company->business_type ?? '—')) }}
                            </div></td>

                            {{-- Account Type --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Account Type</span><div class="rc-cell-value">

                                @if(is_null($company->is_personal_account))

                                    <span class="rc-badge rc-unspecified">
                                        Not Specified
                                    </span>

                                @elseif($company->is_personal_account)

                                    <span class="rc-badge rc-personal">
                                        Personal
                                    </span>

                                @else

                                    <span class="rc-badge rc-business">
                                        Non-Personal
                                    </span>

                                @endif

                            </div></td>

                            {{-- Company Status --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Status</span><div class="rc-cell-value">

                                <span class="rc-badge rc-{{ $company->status }}">

                                    {{ $company->status === 'pending'
                                        ? 'Pending Approval'
                                        : ucfirst($company->status) }}

                                </span>

                            </div></td>

                            {{-- Registration Date --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Registered Date</span><div class="rc-cell-value">
                                {{ $company->created_at?->format('d M Y') ?? '—' }}
                            </div></td>

                            {{-- Actions --}}

                            <td role="cell"><span class="rc-mobile-label" aria-hidden="true">Actions</span><div class="rc-cell-value">

                                <div class="rc-tools">

                                    {{-- View Company --}}

                                    <a class="rc-btn"
                                       title="View company"
                                       aria-label="View company"
                                       href="{{ route('admin.companies.show', $company->id) }}">

                                        <svg viewBox="0 0 24 24"
                                             fill="none"
                                             stroke="currentColor"
                                             stroke-width="1.7">

                                            <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>

                                            <circle cx="12" cy="12" r="3"/>

                                        </svg>

                                    </a>

                                    {{-- Edit Company --}}

                                    <a class="rc-btn"
                                       title="Edit company"
                                       aria-label="Edit company"
                                       href="{{ route('admin.companies.edit', $company->id) }}">

                                        <svg viewBox="0 0 24 24"
                                             fill="none"
                                             stroke="currentColor"
                                             stroke-width="1.7">

                                            <path d="m14 5 5 5M4 20l5-1L21 7l-5-5L4 14Z"/>

                                        </svg>

                                    </a>

                                </div>

                            </div></td>

                        </tr>

                    @empty

                        <tr role="row">

                            <td role="cell" colspan="8"
                                style="text-align:center;padding:40px">

                                No companies found.

                                <a href="{{ route('admin.companies.index') }}">
                                    Clear filters
                                </a>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{-- Pagination --}}

        @if($companies->hasPages())

            <div class="rc-pagination" style="margin-top:18px">

                {{ $companies->withQueryString()->links() }}

            </div>

        @endif

    </section>

</div>

@endsection