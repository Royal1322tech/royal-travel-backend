@extends('admin.layouts.app')

@section('title', 'Contact Enquiry Details')

@section('content')

@include('admin.contact-enquiries.style')

@php
    $assignedName = $staff
        ->firstWhere('id', $enquiry->assigned_to)?->name
        ?? (
            $enquiry->assigned_to
                ? 'Previously assigned staff member'
                : 'Unassigned'
        );

    $formatDate = static function ($value) {
        return $value
            ? \Carbon\Carbon::parse($value)
                ->utc()
                ->format('d M Y, h:i A') . ' UTC'
            : 'Not provided';
    };

    $formatStatus = static function ($value) {
        return ucwords(str_replace(
            '_',
            ' ',
            $value ?? 'unknown'
        ));
    };
@endphp

<div class="ce">

    {{-- Back --}}
    <a
        class="ce-back"
        href="{{ route('admin.contact-enquiries.index') }}"
    >
        <span aria-hidden="true">←</span>
        Back to contact enquiries
    </a>

    {{-- Page Header --}}
    <div class="ce-header">

        <div>

            <div class="ce-eyebrow">
                Customer Support / Enquiry Details
            </div>

            <h1 class="ce-title">
                {{ $enquiry->reference }}
            </h1>

            <p class="ce-subtitle">
                Received {{ $formatDate($enquiry->created_at) }}
            </p>

        </div>

        <span
            class="ce-badge"
            data-state="{{ $enquiry->status }}"
        >
            {{ $formatStatus($enquiry->status) }}
        </span>

    </div>

    {{-- Success Message --}}
    @if(session('success'))

        <div
            class="ce-alert ce-alert-success"
            role="status"
        >
            <div>
                <strong>Changes saved</strong>
                {{ session('success') }}
            </div>
        </div>

    @endif

    {{-- Validation Errors --}}
    @if($errors->any())

        <div
            class="ce-alert ce-alert-error"
            role="alert"
        >
            <div>

                <strong>
                    Please review the following errors
                </strong>

                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach

            </div>
        </div>

    @endif

    {{-- Notification Configuration Warning --}}
    @if(!$recipientConfigured)

        <div
            class="ce-alert ce-alert-warning"
            role="alert"
        >
            <div>

                <strong>
                    Notification configuration required
                </strong>

                <p>
                    CONTACT_ENQUIRIES_NOTIFY_TO is missing or invalid.
                    This enquiry is stored and available for review.
                </p>

            </div>
        </div>

    @endif

    {{-- Uncertain Notification Warning --}}
    @if($enquiry->notification_state === 'review')

        <div
            class="ce-alert ce-alert-warning"
            role="alert"
        >
            <div>

                <strong>
                    Notification delivery requires review
                </strong>

                <p>
                    Notification delivery is uncertain.
                    Verify non-delivery with the SMTP provider
                    before an operator retries it.
                </p>

            </div>
        </div>

    @endif

    {{-- Main Information --}}
    <div class="ce-grid">

        {{-- Customer Information --}}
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
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                    </svg>

                </span>

                <div>

                    <h2 class="ce-panel-title">
                        Customer Information
                    </h2>

                    <p class="ce-panel-subtitle">
                        Contact details supplied by the visitor.
                    </p>

                </div>

            </div>

            <dl class="ce-details">

                <div class="ce-field">

                    <dt>Full name</dt>

                    <dd>
                        {{ $enquiry->name ?? 'Not provided' }}
                    </dd>

                </div>

                <div class="ce-field">

                    <dt>Country</dt>

                    <dd>
                        {{ $enquiry->country ?? 'Not provided' }}
                    </dd>

                </div>

                <div class="ce-field ce-field-full">

                    <dt>Email address</dt>

                    <dd>

                        @if($enquiry->email)

                            <a
                                class="ce-contact-link"
                                href="mailto:{{ $enquiry->email }}"
                            >
                                {{ $enquiry->email }}
                            </a>

                        @else

                            Not provided

                        @endif

                    </dd>

                </div>

                <div class="ce-field">

                    <dt>Phone number</dt>

                    <dd>

                        @if($enquiry->phone)

                            <a
                                class="ce-contact-link"
                                href="tel:{{ preg_replace(
                                    '/[^0-9+]/',
                                    '',
                                    $enquiry->phone
                                ) }}"
                            >
                                {{ $enquiry->phone }}
                            </a>

                        @else

                            Not provided

                        @endif

                    </dd>

                </div>

                <div class="ce-field">

                    <dt>Company supplied by visitor</dt>

                    <dd>
                        {{ $enquiry->company ?? 'Not provided' }}
                    </dd>

                </div>

            </dl>

        </section>

        {{-- Enquiry Information --}}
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
                        <rect x="5" y="4" width="14" height="17" rx="2"/>
                        <path d="M9 9h6M9 13h6M9 17h4"/>
                    </svg>

                </span>

                <div>

                    <h2 class="ce-panel-title">
                        Enquiry Information
                    </h2>

                    <p class="ce-panel-subtitle">
                        Request status, ownership and timestamps.
                    </p>

                </div>

            </div>

            <dl class="ce-details">

                <div class="ce-field">

                    <dt>Current status</dt>

                    <dd>
                        <span
                            class="ce-badge"
                            data-state="{{ $enquiry->status }}"
                        >
                            {{ $formatStatus($enquiry->status) }}
                        </span>
                    </dd>

                </div>

                <div class="ce-field">

                    <dt>Assigned staff member</dt>

                    <dd>{{ $assignedName }}</dd>

                </div>

                <div class="ce-field">

                    <dt>Received at</dt>

                    <dd>
                        {{ $formatDate($enquiry->created_at) }}
                    </dd>

                </div>

                <div class="ce-field">

                    <dt>Last updated</dt>

                    <dd>
                        {{ $formatDate($enquiry->updated_at) }}
                    </dd>

                </div>

            </dl>

        </section>

    </div>

    {{-- Customer Message --}}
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
                    <path d="M21 11a9 9 0 0 1-9 9H3l2-5a9 9 0 1 1 16-4Z"/>
                    <path d="M8 10h8M8 14h5"/>
                </svg>

            </span>

            <div>

                <h2 class="ce-panel-title">
                    Customer Message
                </h2>

                <p class="ce-panel-subtitle">
                    Original message submitted by the visitor.
                </p>

            </div>

        </div>

        <h3 class="ce-subject-title">
            {{ $enquiry->subject ?? 'No subject' }}
        </h3>

        <div class="ce-message ce-text">{{ $enquiry->message ?? 'No message provided.' }}</div>

    </section>

    {{-- Notification Information --}}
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
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
                    <path d="M10 21h4"/>
                </svg>

            </span>

            <div>

                <h2 class="ce-panel-title">
                    Royal Notification
                </h2>

                <p class="ce-panel-subtitle">
                    Internal email notification delivery information.
                </p>

            </div>

        </div>

        <dl class="ce-details">

            <div class="ce-field">

                <dt>Notification status</dt>

                <dd>

                    <span
                        class="ce-badge"
                        data-state="{{ $enquiry->notification_state }}"
                    >
                        {{ $formatStatus(
                            $enquiry->notification_state
                        ) }}
                    </span>

                </dd>

            </div>

            <div class="ce-field">

                <dt>Notification attempts</dt>

                <dd>
                    {{ $enquiry->notification_attempts ?? 0 }}
                </dd>

            </div>

            <div class="ce-field">

                <dt>Recipient configuration</dt>

                <dd>

                    <span
                        class="ce-badge"
                        data-state="{{ $recipientConfigured
                            ? 'completed'
                            : 'configuration_missing' }}"
                    >
                        {{ $recipientConfigured
                            ? 'Configured'
                            : 'Configuration missing' }}
                    </span>

                </dd>

            </div>

        </dl>

    </section>

    {{-- Manage Enquiry --}}
    @if($canManage)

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
                        <path d="M4 7h16M4 17h16"/>
                        <circle cx="9" cy="7" r="3" fill="#f7efe4"/>
                        <circle cx="15" cy="17" r="3" fill="#f7efe4"/>
                    </svg>

                </span>

                <div>

                    <h2 class="ce-panel-title">
                        Manage Enquiry
                    </h2>

                    <p class="ce-panel-subtitle">
                        Update the request status and assign authorized staff.
                    </p>

                </div>

            </div>

            <form
                method="POST"
                action="{{ route(
                    'admin.contact-enquiries.update',
                    $enquiry->id
                ) }}"
            >

                @csrf

                <div class="ce-controls">

                    {{-- Status --}}
                    <label class="ce-label">

                        Status

                        <select name="status">

                            @foreach($statuses as $status)

                                <option
                                    value="{{ $status }}"
                                    @selected(
                                        old(
                                            'status',
                                            $enquiry->status
                                        ) === $status
                                    )
                                >
                                    {{ $formatStatus($status) }}
                                </option>

                            @endforeach

                        </select>

                    </label>

                    {{-- Assigned Staff --}}
                    <label class="ce-label">

                        Assign to authorized staff

                        <select name="assigned_to">

                            <option value="">
                                Unassigned
                            </option>

                            @foreach($staff as $person)

                                <option
                                    value="{{ $person->id }}"
                                    @selected(
                                        (string) old(
                                            'assigned_to',
                                            $enquiry->assigned_to
                                        ) === (string) $person->id
                                    )
                                >
                                    {{ $person->name }}
                                </option>

                            @endforeach

                        </select>

                    </label>

                </div>

                {{-- Internal Note --}}
                <div class="ce-form-note">

                    <label class="ce-label" for="ce-note">
                        Internal note
                    </label>

                    <textarea
                        id="ce-note"
                        name="note"
                        maxlength="5000"
                        rows="4"
                        placeholder="Add an internal note about this enquiry..."
                    >{{ old('note') }}</textarea>

                    <p class="ce-helper">
                        Internal notes are for Royal staff only.
                        They are not emailed to the customer.
                    </p>

                </div>

                {{-- Form Footer --}}
                <div class="ce-form-footer">

                    <button
                        type="submit"
                        class="ce-btn"
                    >
                        Save changes
                    </button>

                </div>

            </form>

        </section>

    @endif

    {{-- Internal Notes --}}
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
                    <rect x="5" y="3" width="14" height="18" rx="2"/>
                    <path d="M9 8h6M9 12h6M9 16h4"/>
                </svg>

            </span>

            <div>

                <h2 class="ce-panel-title">
                    Internal Notes
                </h2>

                <p class="ce-panel-subtitle">
                    Private communication between Royal staff.
                </p>

            </div>

        </div>

        <div>

            @forelse($notes as $note)

                <article class="ce-note">

                    <div class="ce-note-header">

                        <span class="ce-avatar">
                            {{ \Illuminate\Support\Str::upper(
                                \Illuminate\Support\Str::substr(
                                    $note->actor_name ?? 'R',
                                    0,
                                    1
                                )
                            ) }}
                        </span>

                        <div>

                            <div class="ce-note-author">
                                {{ $note->actor_name ?? 'Royal Staff' }}
                            </div>

                            <div class="ce-note-date">
                                {{ $formatDate($note->created_at) }}
                            </div>

                        </div>

                    </div>

                    <div class="ce-note-body ce-text">{{ $note->note }}</div>

                </article>

            @empty

                <div class="ce-empty">

                    <p>No internal notes yet.</p>

                    <p class="ce-helper">
                        Staff notes will appear here.
                    </p>

                </div>

            @endforelse

        </div>

    </section>

    {{-- Change History --}}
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
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7v5l3 2"/>
                </svg>

            </span>

            <div>

                <h2 class="ce-panel-title">
                    Change History
                </h2>

                <p class="ce-panel-subtitle">
                    Audit trail of administrative changes.
                </p>

            </div>

        </div>

        @if(count($history))

            <div class="ce-timeline">

                @foreach($history as $event)

                    <article class="ce-event">

                        <div class="ce-event-title">
                            Enquiry activity recorded
                        </div>

                        <p class="ce-event-meta">

                            {{ $formatDate($event->occurred_at) }}

                            · Actor ID:
                            {{ $event->actor_user_id ?? 'Unknown' }}

                        </p>

                        @if(!empty($event->metadata))

                            @php
                                $metadata = $event->metadata;

                                if (is_string($metadata)) {
                                    $decoded = json_decode(
                                        $metadata,
                                        true
                                    );

                                    if (
                                        json_last_error() === JSON_ERROR_NONE
                                    ) {
                                        $metadata = $decoded;
                                    }
                                }

                                $metadataText = is_string($metadata)
                                    ? $metadata
                                    : json_encode(
                                        $metadata,
                                        JSON_PRETTY_PRINT
                                        | JSON_UNESCAPED_UNICODE
                                        | JSON_UNESCAPED_SLASHES
                                    );
                            @endphp

                            <details>

                                <summary>
                                    View change details
                                </summary>

                                <pre class="ce-text">{{ $metadataText }}</pre>

                            </details>

                        @endif

                    </article>

                @endforeach

            </div>

        @else

            <div class="ce-empty">
                No Admin changes recorded.
            </div>

        @endif

    </section>

</div>

@endsection