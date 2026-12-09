@extends('admin.layouts.app')

@section('title', 'Contact Enquiries')

@section('content')

@include('admin.contact-enquiries.style')

<div class="ce">

    {{-- Page Header --}}
    <div class="ce-header">

        <div>
            <div class="ce-eyebrow">
                Workspace / Customer Support
            </div>

            <h1 class="ce-title">
                Contact Enquiries
            </h1>

            <p class="ce-subtitle">
                Review and manage enquiries submitted through the website.
            </p>
        </div>

    </div>

    {{-- Notification Configuration Warning (same styled alert as the detail page) --}}
    @if(!$recipientConfigured)
        <div class="ce-alert ce-alert-warning" role="alert">
            <div>
                <strong>Notification configuration required</strong>
                <p>CONTACT_ENQUIRIES_NOTIFY_TO is missing or invalid. Stored enquiries remain available here.</p>
            </div>
        </div>
    @endif

    {{-- Filters --}}
    <form
        class="ce-panel ce-filter"
        method="GET"
        action="{{ route('admin.contact-enquiries.index') }}"
    >

        <label class="ce-label">
            Search enquiries

            <input
                type="search"
                name="search"
                value="{{ $filters['search'] ?? '' }}"
                maxlength="160"
                placeholder="Reference, name, email or subject"
            >
        </label>

        <label class="ce-label">
            Status

            <select name="status">

                <option value="">
                    All statuses
                </option>

                @foreach($statuses as $status)

                    <option
                        value="{{ $status }}"
                        @selected(
                            ($filters['status'] ?? '') === $status
                        )
                    >
                        {{ ucwords(str_replace('_', ' ', $status)) }}
                    </option>

                @endforeach

            </select>
        </label>

        <button type="submit" class="ce-btn">

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
            >
                <circle cx="11" cy="11" r="7"/>
                <path d="m16 16 4 4"/>
            </svg>

            Filter

        </button>

        <a
            class="ce-btn ce-btn-light"
            href="{{ route('admin.contact-enquiries.index') }}"
        >
            Reset
        </a>

    </form>

    {{-- Enquiries Table --}}
    <section class="ce-panel">

        <div class="ce-panel-header">

            <span class="ce-icon">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                    <path d="m3 7 9 6 9-6"/>
                </svg>

            </span>

            <div>
                <h2 class="ce-panel-title">
                    All Contact Enquiries
                </h2>

                <p class="ce-panel-subtitle">
                    {{ $enquiries->total() }} records found
                </p>
            </div>

        </div>

        <div class="ce-table-wrap">

            <table class="ce-table">

                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Customer</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Royal Notification</th>
                        <th>Received</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($enquiries as $item)

                        <tr>

                            {{-- Reference --}}
                            <td>
                                <a
                                    class="ce-reference"
                                    href="{{ route(
                                        'admin.contact-enquiries.show',
                                        $item->id
                                    ) }}"
                                >
                                    {{ $item->reference }}
                                </a>
                            </td>

                            {{-- Customer --}}
                            <td>
                                <div class="ce-customer">
                                    {{ $item->name }}
                                </div>
                            </td>

                            {{-- Subject --}}
                            <td>
                                <div class="ce-subject">
                                    {{ $item->subject }}
                                </div>
                            </td>

                            {{-- Enquiry Status --}}
                            <td>

                                <span
                                    class="ce-badge"
                                    data-state="{{ $item->status }}"
                                >
                                    {{ ucwords(str_replace(
                                        '_',
                                        ' ',
                                        $item->status
                                    )) }}
                                </span>

                            </td>

                            {{-- Notification Status --}}
                            <td>

                                <span
                                    class="ce-badge"
                                    data-state="{{ $item->notification_state }}"
                                >
                                    {{ ucwords(str_replace(
                                        '_',
                                        ' ',
                                        $item->notification_state ?? 'unknown'
                                    )) }}
                                </span>

                            </td>

                            {{-- Received Date --}}
                            <td>

                                @if($item->created_at)

                                    <div class="ce-date">
                                        {{ \Carbon\Carbon::parse(
                                            $item->created_at
                                        )->utc()->format('d M Y') }}
                                    </div>

                                    <span class="ce-time">
                                        {{ \Carbon\Carbon::parse(
                                            $item->created_at
                                        )->utc()->format('h:i A') }}
                                        UTC
                                    </span>

                                @else

                                    <span class="ce-muted">—</span>

                                @endif

                            </td>

                            {{-- Actions --}}
                            <td>

                                <a
                                    class="ce-btn ce-btn-light ce-btn-sm"
                                    href="{{ route(
                                        'admin.contact-enquiries.show',
                                        $item->id
                                    ) }}"
                                >

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.7"
                                        aria-hidden="true"
                                    >
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>

                                    Review

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="7" class="ce-empty">
                                No contact enquiries found.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="ce-pagination">
            {{ $enquiries->withQueryString()->links() }}
        </div>

    </section>

</div>

@endsection