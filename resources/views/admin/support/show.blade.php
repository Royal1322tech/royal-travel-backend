@extends('admin.layouts.app')
@section('title','Support Ticket')
@section('content')

<style>
.std-page {
    --navy: #02143c;
    --gold: #b7731e;
    --muted: #667085;
    --line: #e4e9f1;
    --surface: #f7f9fc;

    max-width: 1440px;
    margin: auto;
    color: var(--navy);
    font-size: 14px;
    line-height: 1.6;
}

.std-page * {
    box-sizing: border-box;
}

.std-page svg {
    width: 19px;
    height: 19px;
    flex-shrink: 0;
}

.std-page p {
    margin: 0;
}

/* Back link */

.std-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--muted);
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 20px;
}

.std-back:hover {
    color: var(--gold);
}

/* Page header */

.std-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 26px;
}

.std-kicker {
    color: var(--gold);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.4px;
    text-transform: uppercase;
}

.std-header h1 {
    font-size: 26px;
    font-weight: 750;
    line-height: 1.4;
    margin: 5px 0;
    overflow-wrap: anywhere;
}

.std-reference {
    color: var(--muted);
    font-size: 13px;
    overflow-wrap: anywhere;
}

/* Status badges */

.std-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 12px;
    border-radius: 7px;
    background: #edf1f6;
    color: #526074;
    font-size: 12px;
    font-weight: 650;
    text-transform: capitalize;
}

.std-status::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

.std-status[data-state="open"] {
    background: #e8efff;
    color: #315eab;
}

.std-status[data-state="pending"],
.std-status[data-state="in_progress"] {
    background: #fff3df;
    color: #946000;
}

.std-status[data-state="resolved"],
.std-status[data-state="completed"] {
    background: #e6f5ec;
    color: #16754a;
}

.std-status[data-state="closed"] {
    background: #edf0f4;
    color: #667085;
}

/* Main layout */

.std-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    gap: 22px;
    align-items: start;
}

.std-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    min-width: 0;
    overflow: hidden;
    box-shadow: 0 2px 6px #02143c05;
}

.std-card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 20px 24px;
    border-bottom: 1px solid var(--line);
}

.std-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    background: #f6eee4;
    color: var(--gold);
    border-radius: 10px;
    flex-shrink: 0;
}

.std-card-header h2 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.std-description {
    color: var(--muted);
    font-size: 12px;
    margin-top: 2px !important;
}

/* Conversation */

.std-conversation {
    padding: 26px;
    min-height: 220px;
    background: #fcfdff;
}

.std-message {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 24px;
}

.std-message:last-child {
    margin-bottom: 0;
}

.std-avatar {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #e8effa;
    color: #315eab;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 750;
    flex-shrink: 0;
}

.std-message-content {
    min-width: 0;
    max-width: 85%;
}

.std-message-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 7px;
}

.std-actor {
    font-size: 13px;
    font-weight: 700;
    text-transform: capitalize;
}

.std-time {
    font-size: 11px;
    color: var(--muted);
}

.std-bubble {
    background: #eef3fa;
    border: 1px solid #e5ebf5;
    border-radius: 2px 12px 12px 12px;
    padding: 14px 18px;
    color: #263c5b;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-size: 14px;
}

/* Admin messages */

.std-message[data-actor="admin"] {
    flex-direction: row-reverse;
}

.std-message[data-actor="admin"] .std-avatar {
    background: #f6eee4;
    color: var(--gold);
}

.std-message[data-actor="admin"] .std-message-meta {
    justify-content: flex-end;
}

.std-message[data-actor="admin"] .std-bubble {
    background: #faf4e9;
    border-color: #efe3cf;
    border-radius: 12px 2px 12px 12px;
    color: #65491f;
}

.std-pagination {
    padding: 12px 24px;
}

/* Ticket information */

.std-sidebar {
    display: grid;
    gap: 18px;
    min-width: 0;
}

.std-sidebar .std-card-header {
    padding: 18px 20px;
}

.std-info {
    padding: 6px 20px 20px;
}

.std-field {
    padding: 14px 0;
    border-bottom: 1px solid #edf0f4;
}

.std-field:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.std-label {
    display: block;
    color: var(--muted);
    font-size: 12px;
    font-weight: 500;
    margin-bottom: 5px;
}

.std-value {
    display: block;
    font-size: 13px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.std-booking-reference {
    background: #eef3fa;
    color: #344b70;
    padding: 12px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.std-category {
    display: inline-block;
    background: #f1f4f9;
    color: #475569;
    border-radius: 6px;
    padding: 5px 10px;
    font-size: 12px;
    font-weight: 600;
    text-transform: capitalize;
}

/* Reply form */

.std-reply {
    padding: 24px;
    border-top: 1px solid var(--line);
    background: #fff;
}

.std-reply h3 {
    font-size: 15px;
    font-weight: 700;
    margin: 0 0 4px;
}

.std-reply-description {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 18px !important;
}

.std-form-label {
    display: block;
    font-size: 12px;
    font-weight: 650;
    color: #344054;
    margin-bottom: 7px;
}

.std-textarea,
.std-select {
    background: #fff;
    border: 1px solid #dce2eb;
    border-radius: 9px;
    color: var(--navy);
    font: inherit;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.std-textarea {
    display: block;
    width: 100%;
    min-height: 130px;
    padding: 14px;
    resize: vertical;
}

.std-textarea::placeholder {
    color: #98a2b3;
}

.std-select {
    width: 100%;
    min-height: 42px;
    padding: 10px 14px;
    cursor: pointer;
    text-transform: capitalize;
}

.std-textarea:focus,
.std-select:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px #b7731e12;
}

.std-form-footer {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
    margin-top: 18px;
}

.std-status-field {
    width: 210px;
    max-width: 100%;
}

.std-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 43px;
    padding: 11px 20px;
    background: var(--navy);
    color: #fff;
    border: 1px solid var(--navy);
    border-radius: 9px;
    font: inherit;
    font-weight: 650;
    cursor: pointer;
    transition: background .2s;
}

.std-btn:hover {
    background: #19345f;
}

.std-btn:focus-visible,
.std-back:focus-visible {
    outline: 2px solid var(--gold);
    outline-offset: 3px;
}

/* Alerts */

.std-error {
    padding: 14px 18px;
    background: #fef0f0;
    color: #b42335;
    border: 1px solid #f5d5d8;
    border-radius: 9px;
    margin: 0 24px 18px;
    font-size: 13px;
}

.std-closed {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 18px 24px;
    border-top: 1px solid var(--line);
    background: #f7f9fc;
    color: var(--muted);
    font-size: 13px;
}

/* Responsive */

@media (max-width: 1050px) {
    .std-layout {
        grid-template-columns: minmax(0, 1fr) 280px;
        gap: 16px;
    }
}

@media (max-width: 850px) {
    .std-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .std-sidebar {
        grid-row: 1;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .std-header h1 {
        font-size: 22px;
    }
}

@media (max-width: 550px) {
    .std-sidebar {
        grid-template-columns: minmax(0, 1fr);
    }

    .std-card-header,
    .std-conversation,
    .std-reply {
        padding: 16px;
    }

    .std-message-content {
        max-width: calc(100% - 48px);
    }

    .std-status-field,
    .std-btn {
        width: 100%;
    }

    .std-header h1 {
        font-size: 20px;
    }
}
</style>

<div class="std-page">

    {{-- Back navigation --}}

    <a href="{{ route('admin.support.index') }}"
       class="std-back">

        <svg viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="1.8"
             stroke-linecap="round"
             stroke-linejoin="round">
            <path d="m12 19-7-7 7-7M5 12h14"/>
        </svg>

        Back to tickets
    </a>

    {{-- Page header --}}

    <header class="std-header">

        <div>
            <div class="std-kicker">
                Customer support
            </div>

            <h1>{{ $ticket->subject }}</h1>

            <div class="std-reference">
                Ticket reference: {{ $ticket->ticket_no }}
            </div>
        </div>

        <span class="std-status"
              data-state="{{ $ticket->status }}">
            {{ str_replace('_', ' ', $ticket->status) }}
        </span>

    </header>

    <div class="std-layout">

        {{-- Conversation card --}}

        <section class="std-card">

            <div class="std-card-header">

                <span class="std-icon">
                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7"
                         stroke-linecap="round"
                         stroke-linejoin="round">
                        <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8
                                 8.5 8.5 0 0 1-7.6 4.7
                                 8.4 8.4 0 0 1-3.8-.9L3 21
                                 l1.9-5.7a8.4 8.4 0 0 1-.9-3.8
                                 8.5 8.5 0 0 1 4.7-7.6
                                 8.4 8.4 0 0 1 3.8-.9h.5
                                 a8.5 8.5 0 0 1 8 8z"/>
                    </svg>
                </span>

                <div>
                    <h2>Conversation</h2>
                    <p class="std-description">
                        Ticket communication history
                    </p>
                </div>

            </div>

            {{-- Messages --}}

            <div class="std-conversation">

                @foreach($messages as $m)

                    <div class="std-message"
                         data-actor="{{ $m->actor_type }}">

                        <div class="std-avatar">
                            {{ strtoupper(substr($m->actor_type, 0, 1)) }}
                        </div>

                        <div class="std-message-content">

                            <div class="std-message-meta">

                                <span class="std-actor">
                                    {{ $m->actor_type }}
                                </span>

                                <span class="std-time">
                                    {{ $m->created_at }}
                                </span>

                            </div>

                            <div class="std-bubble" dir="auto">{{ $m->body }}</div>

                        </div>

                    </div>

                @endforeach

            </div>

            <div class="std-pagination">
                {{ $messages->links() }}
            </div>

            {{-- Validation errors --}}

            @if($errors->any())

                <div class="std-error" role="alert">
                    {{ $errors->first() }}
                </div>

            @endif

            {{-- Reply and update form --}}

            @if($ticket->status !== 'closed')

                <div class="std-reply">

                    <h3>Reply to employee</h3>

                    <p class="std-reply-description">
                        Respond to the request and update its current status.
                    </p>

                    <form method="POST"
                          action="{{ route('admin.support.update',$ticket->id) }}">

                        @csrf

                        <label for="std-message"
                               class="std-form-label">
                            Your message
                        </label>

                        <textarea
                            id="std-message"
                            class="std-textarea"
                            name="message"
                            maxlength="5000"
                            placeholder="Write your reply here..."
                            dir="auto"></textarea>

                        <div class="std-form-footer">

                            <div class="std-status-field">

                                <label for="std-status"
                                       class="std-form-label">
                                    Ticket status
                                </label>

                                <select id="std-status"
                                        name="status"
                                        class="std-select">

                                    @foreach($states as $state)

                                        <option
                                            @selected($ticket->status===$state)>
                                            {{ $state }}
                                        </option>

                                    @endforeach

                                </select>

                            </div>

                            <button type="submit"
                                    class="std-btn">

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.7"
                                     stroke-linecap="round"
                                     stroke-linejoin="round">
                                    <path d="m22 2-7 20-4-9-9-4 20-7Z"/>
                                    <path d="M22 2 11 13"/>
                                </svg>

                                Update ticket

                            </button>

                        </div>

                    </form>

                </div>

            @else

                <div class="std-closed">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7">
                        <rect x="4" y="11" width="16" height="10" rx="2"/>
                        <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                    </svg>

                    This ticket is closed.

                </div>

            @endif

        </section>

        {{-- Information sidebar --}}

        <aside class="std-sidebar">

            {{-- Ticket details --}}

            <section class="std-card">

                <div class="std-card-header">

                    <span class="std-icon">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7">
                            <rect x="4" y="3"
                                  width="16" height="18" rx="2"/>
                            <path d="M8 7h8M8 11h8M8 15h4"/>
                        </svg>

                    </span>

                    <div>
                        <h2>Ticket information</h2>
                        <p class="std-description">
                            Request details
                        </p>
                    </div>

                </div>

                <div class="std-info">
                    @if($ticket->attachment)
                        @php($attachment = json_decode($ticket->attachment, true, flags: JSON_THROW_ON_ERROR))
                        <div class="std-field">
                            <span class="std-label">Ticket attachment</span>
                            <span class="std-value">{{ $attachment['filename'] }}</span>
                            @if($attachment['mime_type'] !== 'application/pdf')
                                <a class="std-btn" href="{{ route('admin.support.attachment', $ticket->id) }}" target="_blank" rel="noopener">View image</a>
                            @endif
                            <a class="std-btn" href="{{ route('admin.support.attachment', ['ticket' => $ticket->id, 'download' => 1]) }}">Download {{ $attachment['mime_type'] === 'application/pdf' ? 'PDF' : 'attachment' }}</a>
                        </div>
                    @endif


                    <div class="std-field">
                        <span class="std-label">Ticket ID</span>
                        <span class="std-value">
                            {{ $ticket->ticket_no }}
                        </span>
                    </div>

                    <div class="std-field">
                        <span class="std-label">Subject</span>
                        <span class="std-value" dir="auto">
                            {{ $ticket->subject }}
                        </span>
                    </div>

                    <div class="std-field">
                        <span class="std-label">Category</span>
                        <span class="std-category">
                            {{ str_replace('_', ' ', $ticket->category) }}
                        </span>
                    </div>

                    <div class="std-field">
                        <span class="std-label">Current status</span>
                        <span class="std-status"
                              data-state="{{ $ticket->status }}">
                            {{ str_replace('_', ' ', $ticket->status) }}
                        </span>
                    </div>

                    <div class="std-field">
                        <span class="std-label">
                            Booking reference
                        </span>

                        <div class="std-booking-reference">
                            {{ $ticket->booking_no }}
                        </div>
                    </div>

                </div>

            </section>

            {{-- Employee details --}}

            <section class="std-card">

                <div class="std-card-header">

                    <span class="std-icon">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7"
                             stroke-linecap="round">
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                        </svg>

                    </span>

                    <div>
                        <h2>Employee details</h2>
                        <p class="std-description">
                            Requested by
                        </p>
                    </div>

                </div>

                <div class="std-info">

                    <div class="std-field">
                        <span class="std-label">
                            Employee name
                        </span>
                        <span class="std-value">
                            {{ $ticket->employee_name }}
                        </span>
                    </div>

                    <div class="std-field">
                        <span class="std-label">
                            Email address
                        </span>
                        <span class="std-value">
                            {{ $ticket->employee_email }}
                        </span>
                    </div>

                </div>

            </section>

        </aside>

    </div>

</div>

@endsection