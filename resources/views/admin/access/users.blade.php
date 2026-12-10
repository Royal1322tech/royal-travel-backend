
@extends('admin.layouts.app')

@section('title', 'Admin Users')

@section('content')

<style>

/* ==========================================
   Royal Travel - Admin Users
   Responsive Design
========================================== */

.au {
    --navy: #02143c;
    --gold: #b7731e;
    --line: #e3e8ef;
    --muted: #667085;

    width: 100%;
    max-width: 1440px;
    min-width: 0;
    margin-inline: auto;
    color: var(--navy);
    font-size: 14px;
}

.au * {
    box-sizing: border-box;
}

/* Page Header */

.au-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}

.au-heading {
    flex: 1;
    min-width: 0;
}

.au-kicker {
    color: var(--gold);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.2px;
    line-height: 1.6;
}

.au h1 {
    font-size: 26px;
    font-weight: 750;
    line-height: 1.3;
    margin: 4px 0;
}

.au p {
    margin: 5px 0;
    color: var(--muted);
    line-height: 1.6;
}

/* Buttons */

.au-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 44px;
    padding: 11px 18px;
    border: 0;
    border-radius: 8px;
    background: var(--navy);
    color: #fff;
    font: inherit;
    font-weight: 650;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: background .2s ease;
}

.au-btn:hover {
    background: #17335d;
    color: #fff;
}

.au-btn svg {
    width: 18px;
    height: 18px;
    flex-shrink: 0;
}

.au :focus-visible {
    outline: 2px solid var(--gold);
    outline-offset: 3px;
}

/* Alerts */

.au-alert {
    background: #e6f5ec;
    color: #167347;
    border: 1px solid #cce8d7;
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 18px;
    overflow-wrap: anywhere;
}

/* Search Card */

.au-search-card {
    width: 100%;
    min-width: 0;
    padding: 18px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    margin-bottom: 20px;
}

.au-search-form {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.au-search-field {
    position: relative;
    flex: 1 1 240px;
    min-width: 0;
    max-width: 440px;
}

.au-search-field svg {
    position: absolute;
    inset-inline-start: 13px;
    top: 50%;
    transform: translateY(-50%);
    width: 18px;
    height: 18px;
    color: var(--muted);
    pointer-events: none;
}

.au-search-input {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 44px;
    border: 1px solid #d9e0e9;
    border-radius: 8px;
    padding: 11px 12px;
    padding-inline-start: 40px;
    background: #fff;
    color: var(--navy);
    font: inherit;
}

.au-search-input:focus {
    border-color: var(--gold);
}

.au-search-input::placeholder {
    color: #98a2b3;
}

/* Table Container */

.au-table-card {
    width: 100%;
    min-width: 0;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    overflow: hidden;
}

.au-table-scroll {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

/* Desktop Table */

.au-table {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
    text-align: start;
    font-size: 13px;
}

.au-table thead {
    background: #f5f7fb;
}

.au-table th {
    padding: 15px 18px;
    text-align: start;
    color: #526074;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    border-bottom: 1px solid var(--line);
}

.au-table td {
    padding: 16px 18px;
    border-bottom: 1px solid var(--line);
    vertical-align: middle;
    color: #344054;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.au-table tbody tr:last-child td {
    border-bottom: 0;
}

.au-table tbody tr:hover {
    background: #fafbfd;
}

/* User Information */

.au-user {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.au-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #edf2f9;
    color: var(--navy);
    font-size: 14px;
    font-weight: 700;
}

.au-user-name {
    min-width: 0;
    color: var(--navy);
    font-size: 14px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.au-email {
    color: var(--muted);
    overflow-wrap: anywhere;
}

/* Roles */

.au-roles {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
}

.au-role-badge {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
    padding: 5px 9px;
    border: 1px solid #dce4ef;
    border-radius: 6px;
    background: #edf2f9;
    color: #344b70;
    font-size: 11px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.au-no-role {
    color: var(--muted);
    font-size: 12px;
}

/* Status Badges */

.au-status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

.au-status-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
    flex-shrink: 0;
}

.au-status-enabled {
    background: #e6f5ec;
    color: #19734b;
}

.au-status-disabled {
    background: #fceaea;
    color: #a32d2d;
}

/* Edit Button */

.au-edit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 40px;
    padding: 8px 13px;
    border: 1px solid #d9e0e9;
    border-radius: 7px;
    background: #fff;
    color: var(--navy);
    font-size: 12px;
    font-weight: 650;
    text-decoration: none;
    white-space: nowrap;
    transition: background .2s ease;
}

.au-edit:hover {
    background: #edf2f9;
    border-color: #aab8cc;
    color: var(--navy);
}

.au-edit svg {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
}

/* Empty State */

.au-empty {
    padding: 40px 20px !important;
    text-align: center;
    color: var(--muted);
}

.au-empty-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    margin: 0 auto 12px;
    background: #edf2f9;
    border-radius: 12px;
    color: var(--muted);
}

.au-empty-icon svg {
    width: 24px;
    height: 24px;
}

/* Pagination */

.au-pagination {
    width: 100%;
    min-width: 0;
    max-width: 100%;
    margin-top: 20px;
    overflow-x: auto;
    padding: 4px 2px;
}

.au-pagination nav {
    max-width: 100%;
}

/* Mobile Labels */

.au-mobile-label {
    display: none;
}

/* ==========================================
   Large Desktop
========================================== */

@media (min-width: 1440px) {

    .au-table th,
    .au-table td {
        padding: 18px 22px;
    }

    .au-search-card {
        padding: 22px;
    }
}

/* ==========================================
   Laptop & Tablet Landscape
========================================== */

@media (max-width: 1199px) {

    .au-table th,
    .au-table td {
        padding: 14px 12px;
    }

    .au-search-card {
        padding: 16px;
    }

    .au-header {
        margin-bottom: 20px;
    }
}

/* ==========================================
   Tablet Portrait
========================================== */

@media (max-width: 991px) {

    .au h1 {
        font-size: 24px;
    }

    .au-table {
        min-width: 680px;
    }

    .au-user {
        gap: 8px;
    }

    .au-avatar {
        width: 34px;
        height: 34px;
    }
}

/* ==========================================
   Mobile - Table to Cards
========================================== */

@media (max-width: 767px) {

    .au {
        font-size: 13px;
    }

    .au-header {
        flex-direction: column;
        align-items: stretch;
        gap: 14px;
        margin-bottom: 18px;
    }

    .au h1 {
        font-size: 23px;
    }

    .au-header > .au-btn {
        width: 100%;
    }

    .au-search-card {
        padding: 14px;
        margin-bottom: 16px;
    }

    .au-search-form {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .au-search-field {
        flex: none;
        width: 100%;
        max-width: none;
    }

    .au-search-input {
        font-size: 16px;
        min-height: 46px;
    }

    .au-search-form .au-btn {
        width: 100%;
        min-height: 46px;
    }

    .au-table-card {
        background: transparent;
        border: 0;
        border-radius: 0;
        overflow: visible;
    }

    .au-table-scroll {
        overflow: visible;
    }

    .au-table,
    .au-table tbody {
        display: block;
        width: 100%;
        min-width: 0;
    }

    .au-table thead {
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

    .au-table tbody tr {
        display: block;
        width: 100%;
        min-width: 0;
        margin-bottom: 14px;
        padding: 14px;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 12px;
    }

    .au-table tbody tr:hover {
        background: #fff;
    }

    .au-table tbody td {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        width: 100%;
        min-width: 0;
        padding: 12px 0;
        border: 0;
        border-bottom: 1px solid #edf0f4;
    }

    .au-table tbody td:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }

    .au-table tbody tr:last-child td:not(:last-child) {
        border-bottom: 1px solid #edf0f4;
    }

    .au-table tbody td:first-child {
        padding-top: 0;
        padding-bottom: 14px;
    }

    .au-mobile-label {
        display: block;
        flex: 0 0 65px;
        color: var(--muted);
        font-size: 12px;
        font-weight: 600;
    }

    .au-cell-value {
        flex: 1;
        min-width: 0;
        text-align: end;
        overflow-wrap: anywhere;
    }

    .au-user {
        width: 100%;
        gap: 12px;
    }

    .au-avatar {
        width: 42px;
        height: 42px;
        font-size: 16px;
    }

    .au-user-name {
        font-size: 15px;
    }

    .au-roles {
        justify-content: flex-end;
    }

    .au-edit {
        width: 100%;
        min-height: 44px;
        font-size: 13px;
    }

    .au-table tbody td.au-empty {
        display: block;
        text-align: center;
        padding: 28px 12px !important;
        border: 0;
    }

    .au-pagination {
        margin-top: 16px;
    }
}

/* ==========================================
   Small Mobile - 320px to 375px
========================================== */

@media (max-width: 375px) {

    .au h1 {
        font-size: 21px;
    }

    .au-kicker {
        font-size: 10px;
        letter-spacing: .8px;
    }

    .au-search-card,
    .au-table tbody tr {
        padding: 12px;
    }

    .au-table tbody td {
        gap: 8px;
    }

    .au-mobile-label {
        flex-basis: 54px;
        font-size: 11px;
    }

    .au-cell-value {
        font-size: 12px;
    }

    .au-role-badge {
        font-size: 10px;
        padding: 4px 7px;
    }

    .au-btn {
        white-space: normal;
        padding-inline: 12px;
    }
}

/* Accessibility */

@media (prefers-reduced-motion: reduce) {

    .au-btn,
    .au-edit {
        transition: none;
    }
}

</style>

<div class="au">

    {{-- Page Header --}}

    <header class="au-header">

        <div class="au-heading">

            <div class="au-kicker">
                ADMINISTRATION / USERS MANAGEMENT
            </div>

            <h1>Admin Users</h1>

            <p>
                Manage administrator accounts, roles and access permissions.
            </p>

        </div>

        <a
            class="au-btn"
            href="{{ route('admin.users.create') }}"
        >

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <path d="M12 5v14M5 12h14"/>
            </svg>

            Create User

        </a>

    </header>

    {{-- Success Message --}}

    @if(session('success'))

        <div class="au-alert" role="status">

            {{ session('success') }}

        </div>

    @endif

    {{-- Search --}}

    <section class="au-search-card">

        <form method="GET" class="au-search-form">

            <div class="au-search-field">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    aria-hidden="true"
                >
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m20 20-4-4"/>
                </svg>

                <input
                    type="search"
                    name="q"
                    value="{{ request('q') }}"
                    placeholder="Search name or email"
                    aria-label="Search name or email"
                    class="au-search-input"
                >

            </div>

            <button type="submit" class="au-btn">
                Search
            </button>

        </form>

    </section>

    {{-- Users Table --}}

    <section class="au-table-card">

        <div class="au-table-scroll">

            <table class="au-table" role="table">

                <thead role="rowgroup">

                    <tr role="row">

                        <th scope="col" role="columnheader">
                            Name
                        </th>

                        <th scope="col" role="columnheader">
                            Email
                        </th>

                        <th scope="col" role="columnheader">
                            Roles
                        </th>

                        <th scope="col" role="columnheader">
                            Status
                        </th>

                        <th scope="col" role="columnheader">
                            Actions
                        </th>

                    </tr>

                </thead>

                <tbody role="rowgroup">

                    @forelse($users as $user)

                        @php
                            $userRoles = collect(
                                $assigned[$user->id] ?? []
                            )->pluck('code');

                            $enabled = $access[$user->id] ?? false;
                        @endphp

                        <tr role="row">

                            {{-- User Name --}}

                            <td role="cell">

                                <div class="au-user">

                                    <span
                                        class="au-avatar"
                                        aria-hidden="true"
                                    >
                                        {{ mb_strtoupper(mb_substr($user->name ?? 'A', 0, 1)) }}
                                    </span>

                                    <span class="au-user-name">

                                        {{ $user->name }}

                                    </span>

                                </div>

                            </td>

                            {{-- Email --}}

                            <td role="cell">

                                <span
                                    class="au-mobile-label"
                                    aria-hidden="true"
                                >
                                    Email
                                </span>

                                <div class="au-cell-value au-email">

                                    {{ $user->email }}

                                </div>

                            </td>

                            {{-- Roles --}}

                            <td role="cell">

                                <span
                                    class="au-mobile-label"
                                    aria-hidden="true"
                                >
                                    Roles
                                </span>

                                <div class="au-cell-value">

                                    <div class="au-roles">

                                        @forelse($userRoles as $roleCode)

                                            <span class="au-role-badge">

                                                {{ $roleCode }}

                                            </span>

                                        @empty

                                            <span class="au-no-role">
                                                No roles assigned
                                            </span>

                                        @endforelse

                                    </div>

                                </div>

                            </td>

                            {{-- Account Status --}}

                            <td role="cell">

                                <span
                                    class="au-mobile-label"
                                    aria-hidden="true"
                                >
                                    Status
                                </span>

                                <div class="au-cell-value">

                                    <span @class([
                                        'au-status',
                                        'au-status-enabled' => $enabled,
                                        'au-status-disabled' => !$enabled,
                                    ])>

                                        <span
                                            class="au-status-dot"
                                            aria-hidden="true"
                                        ></span>

                                        {{ $enabled ? 'Enabled' : 'Disabled' }}

                                    </span>

                                </div>

                            </td>

                            {{-- Edit Action --}}

                            <td role="cell">

                                <a
                                    class="au-edit"
                                    href="{{ route('admin.users.edit', $user) }}"
                                    aria-label="Edit {{ $user->name }}"
                                >

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path d="m14 5 5 5"/>
                                        <path d="m4 20 4-1 12-12a2.8 2.8 0 0 0-4-4L4 15z"/>
                                    </svg>

                                    Edit

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr role="row">

                            <td
                                colspan="5"
                                class="au-empty"
                                role="cell"
                            >

                                <div class="au-empty-icon">

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.6"
                                        stroke-linecap="round"
                                        aria-hidden="true"
                                    >
                                        <circle cx="12" cy="8" r="4"/>
                                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                                    </svg>

                                </div>

                                <strong>No users found</strong>

                                <p>
                                    No administrator accounts match your search.
                                </p>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </section>

    {{-- Pagination --}}

    <div class="au-pagination">

        {{ $users->links() }}

    </div>

</div>

@endsection
