
@extends('admin.layouts.app')

@section('title', 'Admin Roles')

@section('content')

<style>
/* ==========================================
   Royal Travel - Roles & Permissions
   Responsive Design
========================================== */

.rr {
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

.rr * {
    box-sizing: border-box;
}

.rr h1 {
    font-size: 26px;
    font-weight: 750;
    line-height: 1.3;
    margin: 4px 0;
    overflow-wrap: anywhere;
}

.rr h2 {
    font-size: 17px;
    font-weight: 700;
    margin: 0;
}

.rr p {
    margin: 5px 0;
    color: var(--muted);
    line-height: 1.6;
    overflow-wrap: anywhere;
}

/* Page Header */

.rr-kicker {
    font-size: 11px;
    letter-spacing: 1.2px;
    color: var(--gold);
    font-weight: 700;
    line-height: 1.6;
}

.rr-head {
    min-width: 0;
    margin-bottom: 22px;
}

/* Cards */

.rr-card {
    width: 100%;
    min-width: 0;
    background: #ffffff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 18px;
}

/* Create Role Form */

.rr-create {
    display: grid;
    grid-template-columns:
        minmax(0, 1fr)
        minmax(0, 1.5fr)
        auto;
    gap: 14px;
    align-items: end;
    margin-top: 18px;
}

.rr-field {
    width: 100%;
    min-width: 0;
}

.rr-field label {
    display: block;
    font-size: 12px;
    font-weight: 650;
    margin-bottom: 7px;
}

.rr input:not([type=checkbox]) {
    display: block;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    min-height: 44px;
    border: 1px solid #d9e0e9;
    border-radius: 8px;
    padding: 11px 12px;
    background: #ffffff;
    color: var(--navy);
    font: inherit;
}

.rr input:not([type=checkbox]):focus {
    border-color: var(--gold);
}

.rr input:disabled {
    background: #f5f7fa;
    color: var(--muted);
    cursor: not-allowed;
}

/* Buttons */

.rr-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 44px;
    max-width: 100%;
    border: 0;
    border-radius: 8px;
    background: var(--navy);
    color: #ffffff;
    padding: 11px 18px;
    font: inherit;
    font-weight: 650;
    cursor: pointer;
    white-space: nowrap;
    transition: background-color .2s ease;
}

.rr-btn:hover {
    background: #17335d;
}

.rr-btn-gold {
    background: var(--gold);
}

.rr-btn-gold:hover {
    background: #955b18;
}

.rr :focus-visible {
    outline: 2px solid var(--gold);
    outline-offset: 3px;
}

/* Role Accordion */

.rr-role {
    padding: 0;
    overflow: hidden;
}

.rr-role > summary {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 19px 22px;
    cursor: pointer;
    list-style: none;
    min-width: 0;
}

.rr-role > summary::-webkit-details-marker {
    display: none;
}

.rr-role > summary:hover {
    background: #fafbfd;
}

.rr-role[open] > summary {
    border-bottom: 1px solid var(--line);
}

/* Role Icon */

.rr-icon {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    background: #f6ede2;
    color: var(--gold);
    border-radius: 10px;
    flex-shrink: 0;
}

.rr-icon svg {
    width: 21px;
    height: 21px;
}

/* Role Information */

.rr-role-title {
    flex: 1;
    min-width: 0;
    overflow-wrap: anywhere;
}

.rr-role-title strong {
    display: block;
    font-size: 15px;
    line-height: 1.5;
}

.rr-meta {
    font-size: 12px;
    color: var(--muted);
    margin-top: 4px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* Badges */

.rr-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 9px;
    border-radius: 6px;
    background: #e9f4ee;
    color: #19734b;
    font-size: 11px;
    font-weight: 650;
    line-height: 1.5;
    flex-shrink: 0;
}

.rr-protected {
    background: #fff1db;
    color: #946000;
}

/* Accordion Chevron */

.rr-chevron {
    width: 18px;
    height: 18px;
    flex-shrink: 0;
    color: var(--muted);
    transition: transform .15s ease;
}

.rr-role[open] > summary .rr-chevron {
    transform: rotate(180deg);
}

/* Role Body */

.rr-body {
    width: 100%;
    min-width: 0;
    padding: 22px;
}

/* Permission Groups */

.rr-groups {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-top: 18px;
    align-items: start;
}

.rr-group {
    min-width: 0;
    border: 1px solid var(--line);
    border-radius: 10px;
    overflow: hidden;
}

.rr-group h3 {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin: 0;
    padding: 12px 14px;
    background: #edf2f9;
    color: #344b70;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.rr-group h3 small {
    font-size: 11px;
    font-weight: 500;
    flex-shrink: 0;
}

/* Permission Options */

.rr-options {
    padding: 8px 12px;
}

.rr-option {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    min-width: 0;
    min-height: 36px;
    padding: 9px 3px;
    font-size: 13px;
    line-height: 1.5;
    cursor: pointer;
}

.rr-option span {
    min-width: 0;
    overflow-wrap: anywhere;
    word-break: break-word;
}

.rr-option input {
    appearance: auto;
    width: 16px;
    height: 16px;
    margin: 2px 0 0;
    flex-shrink: 0;
    accent-color: var(--gold);
    cursor: pointer;
}

.rr-option:has(input:disabled) {
    cursor: default;
    color: var(--muted);
}

.rr-option input:disabled {
    cursor: not-allowed;
}

/* Footer Actions */

.rr-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    border-top: 1px solid var(--line);
    padding-top: 17px;
    margin-top: 20px;
}

/* Notifications */

.rr-note {
    background: #fff7e9;
    color: #805719;
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.6;
    margin-top: 16px;
    overflow-wrap: anywhere;
}

.rr-alert {
    padding: 13px 16px;
    border-radius: 8px;
    background: #e6f5ec;
    color: #167347;
    margin-bottom: 16px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.rr-error {
    background: #fceaea;
    color: #a32d2d;
}

.rr-list-title {
    margin: 24px 0 12px;
}

.rr-empty {
    color: var(--muted);
    padding: 18px;
    text-align: center;
}

/* ==========================================
   Responsive - Large Desktop
   1440px and above
========================================== */

@media (min-width: 1440px) {

    .rr-groups {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .rr-card {
        padding: 24px;
    }

    .rr-role {
        padding: 0;
    }

    .rr-body {
        padding: 24px;
    }
}

/* ==========================================
   Responsive - Laptop / Tablet Landscape
   992px - 1199px
========================================== */

@media (max-width: 1199px) {

    .rr-create {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rr-create > .rr-btn {
        grid-column: 1 / -1;
        justify-self: start;
    }

    .rr-groups {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rr-card,
    .rr-body {
        padding: 18px;
    }

    .rr-role {
        padding: 0;
    }

    .rr-role > summary {
        padding: 18px;
    }
}

/* ==========================================
   Responsive - Tablet
   768px - 991px
========================================== */

@media (max-width: 991px) {

    .rr h1 {
        font-size: 24px;
    }

    .rr-create {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .rr-groups {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .rr-card,
    .rr-body {
        padding: 18px;
    }

    .rr-role {
        padding: 0;
    }
}

/* ==========================================
   Responsive - Small Tablet / Mobile
   Below 768px
========================================== */

@media (max-width: 767px) {

    .rr {
        font-size: 13px;
    }

    .rr h1 {
        font-size: 23px;
    }

    .rr h2 {
        font-size: 16px;
    }

    .rr-head {
        margin-bottom: 18px;
    }

    .rr-card {
        padding: 16px;
        border-radius: 12px;
        margin-bottom: 14px;
    }

    .rr-create {
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }

    .rr-create > .rr-btn {
        grid-column: auto;
        justify-self: stretch;
        width: 100%;
    }

    .rr-groups {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
    }

    .rr-role {
        padding: 0;
    }

    .rr-role > summary {
        display: grid;
        grid-template-columns: 36px minmax(0, 1fr) 18px;
        align-items: center;
        gap: 10px;
        padding: 14px;
    }

    .rr-icon {
        grid-column: 1;
        grid-row: 1;
        width: 36px;
        height: 36px;
    }

    .rr-role-title {
        grid-column: 2;
        grid-row: 1;
    }

    .rr-chevron {
        grid-column: 3;
        grid-row: 1;
    }

    .rr-role > summary .rr-badge {
        grid-column: 2 / -1;
        grid-row: 2;
        justify-self: start;
    }

    .rr-role-title strong {
        font-size: 14px;
    }

    .rr-meta {
        font-size: 11px;
    }

    .rr-body {
        padding: 16px;
    }

    .rr-group h3 {
        padding: 12px;
    }

    .rr-option {
        min-height: 44px;
        align-items: center;
        font-size: 13px;
    }

    .rr-option input {
        width: 18px;
        height: 18px;
        margin-top: 0;
    }

    .rr input:not([type=checkbox]) {
        font-size: 16px;
        min-height: 46px;
    }

    .rr-footer {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .rr-footer .rr-btn {
        width: 100%;
        min-height: 46px;
    }

    .rr-list-title {
        margin-top: 20px;
    }
}

/* ==========================================
   Responsive - Small Mobile
   320px - 375px
========================================== */

@media (max-width: 375px) {

    .rr h1 {
        font-size: 21px;
    }

    .rr-kicker {
        font-size: 10px;
        letter-spacing: .8px;
    }

    .rr-card,
    .rr-body {
        padding: 12px;
    }

    .rr-role {
        padding: 0;
    }

    .rr-role > summary {
        grid-template-columns: 32px minmax(0, 1fr) 16px;
        padding: 12px;
        gap: 8px;
    }

    .rr-icon {
        width: 32px;
        height: 32px;
    }

    .rr-icon svg {
        width: 18px;
        height: 18px;
    }

    .rr-chevron {
        width: 16px;
        height: 16px;
    }

    .rr-role-title strong {
        font-size: 13px;
    }

    .rr-badge {
        font-size: 10px;
    }

    .rr-options {
        padding: 6px 10px;
    }

    .rr-btn {
        padding-inline: 12px;
        white-space: normal;
    }
}

/* Accessibility */

@media (prefers-reduced-motion: reduce) {

    .rr-btn,
    .rr-chevron {
        transition: none;
    }
}

</style>

@php
    $permissionGroups = collect($permissions)
        ->groupBy(fn($permission) =>
            explode('.', $permission->code, 2)[0]
        );
@endphp

<div class="rr">

    {{-- Page Header --}}

    <header class="rr-head">

        <div class="rr-kicker">
            ADMINISTRATION / ACCESS CONTROL
        </div>

        <h1>Roles &amp; Permissions</h1>

        <p>
            Manage administrator roles and access to platform modules.
        </p>

    </header>

    {{-- Success Message --}}

    @if(session('success'))

        <div class="rr-alert" role="status">
            {{ session('success') }}
        </div>

    @endif

    {{-- Validation Errors --}}

    @if($errors->any())

        <div class="rr-alert rr-error" role="alert">
            {{ $errors->first() }}
        </div>

    @endif

    {{-- Create Admin Role --}}

    <section class="rr-card">

        <h2>Create Admin Role</h2>

        <p>
            Create a role, then configure its permissions below.
        </p>

        <form
            method="POST"
            action="{{ route('admin.roles.store') }}"
            class="rr-create"
        >

            @csrf

            <div class="rr-field">

                <label for="rr-code">
                    Role code
                </label>

                <input
                    id="rr-code"
                    name="code"
                    placeholder="e.g. booking_manager"
                    required
                >

            </div>

            <div class="rr-field">

                <label for="rr-description">
                    Description
                </label>

                <input
                    id="rr-description"
                    name="description"
                    placeholder="Describe the role"
                >

            </div>

            <button
                class="rr-btn"
                type="submit"
            >
                + Create role
            </button>

        </form>

    </section>

    {{-- Admin Roles Header --}}

    <div class="rr-list-title">

        <h2>Admin Roles</h2>

        <p>
            Expand a role to review its assigned permissions.
        </p>

    </div>

    {{-- Admin Roles List --}}

    @forelse($roles as $role)

        @php
            $protected = $role->code === 'super_admin';

            $roleAssigned = $assigned[$role->id] ?? collect();

            $assignedCount = collect($permissions)
                ->filter(fn($permission) =>
                    $roleAssigned->contains(
                        'permission_id',
                        $permission->id
                    )
                )
                ->count();
        @endphp

        <details
            class="rr-card rr-role"
            @if($errors->any() && !$protected) open @endif
        >

            {{-- Role Header --}}

            <summary>

                <span class="rr-icon">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        aria-hidden="true"
                    >

                        <path
                            d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6z"
                        />

                        <path d="m9 12 2 2 4-4"/>

                    </svg>

                </span>

                <div class="rr-role-title">

                    <strong>
                        {{ ucwords(str_replace('_', ' ', $role->code)) }}
                    </strong>

                    <div class="rr-meta">

                        {{ $role->code }}

                        ·

                        {{ $assignedCount }}
                        /
                        {{ collect($permissions)->count() }}

                        assigned

                    </div>

                </div>

                @if($protected)

                    <span class="rr-badge rr-protected">
                        Protected role
                    </span>

                @endif

                <svg
                    class="rr-chevron"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >

                    <path d="m6 9 6 6 6-6"/>

                </svg>

            </summary>

            {{-- Role Permissions Form --}}

            <form
                class="rr-body"
                method="POST"
                action="{{ route('admin.roles.update', $role->id) }}"
            >

                @csrf
                @method('PUT')

                {{-- Role Description --}}

                <div class="rr-field">

                    <label for="rr-desc-{{ $loop->index }}">
                        Role description
                    </label>

                    <input
                        id="rr-desc-{{ $loop->index }}"
                        name="description"
                        value="{{ $role->description }}"
                        @disabled($protected)
                    >

                </div>

                {{-- Permission Groups --}}

                <div class="rr-groups">

                    @foreach($permissionGroups as $module => $group)

                        <section class="rr-group">

                            <h3>

                                {{ ucwords(str_replace('_', ' ', $module)) }}

                                <small>
                                    {{ $group->count() }} permissions
                                </small>

                            </h3>

                            <div class="rr-options">

                                @foreach($group as $permission)

                                    <label class="rr-option">

                                        <input
                                            type="checkbox"
                                            name="permission_ids[]"
                                            value="{{ $permission->id }}"
                                            @checked(
                                                $roleAssigned->contains(
                                                    'permission_id',
                                                    $permission->id
                                                )
                                            )
                                            @disabled($protected)
                                        >

                                        <span>
                                            {{ $permission->code }}
                                        </span>

                                    </label>

                                @endforeach

                            </div>

                        </section>

                    @endforeach

                </div>

                {{-- Save Permissions --}}

                @if(!$protected)

                    <div class="rr-footer">

                        <button
                            type="submit"
                            class="rr-btn rr-btn-gold"
                        >
                            Save permissions
                        </button>

                    </div>

                @else

                    <div class="rr-note">

                        Protected role — changes require a reviewed procedure.

                    </div>

                @endif

            </form>

        </details>

    @empty

        <div class="rr-card rr-empty">
            No admin roles found.
        </div>

    @endforelse

</div>

@endsection
