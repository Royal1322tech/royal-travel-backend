<style>
.ce {
    --ce-navy: #02143c;
    --ce-gold: #b7731e;
    --ce-muted: #667085;
    --ce-border: #e5e9f0;
    --ce-bg: #f7f8fa;

    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    color: var(--ce-navy);
    font-size: 14px;
    line-height: 1.6;
}

.ce * {
    box-sizing: border-box;
}

.ce h1,
.ce h2,
.ce h3,
.ce p {
    margin: 0;
}

.ce a {
    text-decoration: none;
}

/* Page header */

.ce-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 26px;
}

.ce-eyebrow {
    font-size: 11px;
    font-weight: 750;
    letter-spacing: 1.3px;
    text-transform: uppercase;
    color: var(--ce-gold);
    margin-bottom: 7px;
}

.ce-title {
    font-size: 27px;
    font-weight: 750;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.ce-subtitle {
    color: var(--ce-muted);
    font-size: 14px;
    margin-top: 6px !important;
}

.ce-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--ce-muted);
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 20px;
}

.ce-back:hover {
    color: var(--ce-navy);
}

/* Cards */

.ce-panel {
    background: #fff;
    border: 1px solid var(--ce-border);
    border-radius: 14px;
    padding: 22px;
    min-width: 0;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(2,20,60,.025);
}

.ce-panel-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.ce-icon {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    display: grid;
    place-items: center;
    background: #f7efe4;
    color: var(--ce-gold);
    border-radius: 10px;
}

.ce-icon svg {
    width: 21px;
    height: 21px;
}

.ce-panel-title {
    font-size: 16px;
    font-weight: 750;
    color: var(--ce-navy);
}

.ce-panel-subtitle {
    font-size: 13px;
    color: var(--ce-muted);
    margin-top: 3px !important;
}

/* Layout */

.ce-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 20px;
    align-items: stretch;
    margin-bottom: 20px;
}

.ce-grid > .ce-panel {
    margin-bottom: 0;
}

.ce-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px 24px;
    margin: 0;
}

.ce-field {
    min-width: 0;
}

.ce-field-full {
    grid-column: 1 / -1;
}

.ce-field dt {
    color: var(--ce-muted);
    font-size: 12px;
    font-weight: 500;
    margin-bottom: 6px;
}

.ce-field dd {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--ce-navy);
    overflow-wrap: anywhere;
}

.ce-contact-link {
    color: #315b92;
}

.ce-contact-link:hover {
    text-decoration: underline;
}

.ce-text {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    word-break: break-word;
}

/* Status badges */

.ce-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 650;
    line-height: 1.5;
    background: #eef1f5;
    color: #536174;
    white-space: nowrap;
}

.ce-badge::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
    flex-shrink: 0;
}

.ce-badge[data-state="new"],
.ce-badge[data-state="unread"],
.ce-badge[data-state="pending"],
.ce-badge[data-state="review"] {
    background: #fff2db;
    color: #946200;
}

.ce-badge[data-state="open"],
.ce-badge[data-state="in_progress"],
.ce-badge[data-state="in_review"],
.ce-badge[data-state="assigned"] {
    background: #eaf0ff;
    color: #3459a0;
}

.ce-badge[data-state="resolved"],
.ce-badge[data-state="sent"],
.ce-badge[data-state="delivered"],
.ce-badge[data-state="completed"] {
    background: #e5f4ec;
    color: #18734d;
}

.ce-badge[data-state="failed"],
.ce-badge[data-state="configuration_missing"],
.ce-badge[data-state="rejected"] {
    background: #fce9e9;
    color: #b42335;
}

.ce-badge[data-state="closed"] {
    background: #e9edf2;
    color: #475569;
}

/* Forms */

.ce-controls {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.ce-filter {
    display: grid;
    grid-template-columns:
        minmax(220px, 2fr)
        minmax(150px, 1fr)
        auto auto;
    align-items: end;
    gap: 12px;
}

.ce-label {
    display: block;
    min-width: 0;
    font-size: 13px;
    font-weight: 650;
    color: var(--ce-navy);
}

.ce input,
.ce select,
.ce textarea {
    display: block;
    width: 100%;
    min-width: 0;
    margin-top: 7px;
    border: 1px solid #dce1e8;
    border-radius: 9px;
    padding: 11px 13px;
    background: #fff;
    color: var(--ce-navy);
    font: inherit;
    font-weight: 400;
    outline: none;
    box-shadow: none;
}

.ce input,
.ce select {
    min-height: 44px;
}

.ce textarea {
    min-height: 115px;
    resize: vertical;
}

.ce input:focus,
.ce select:focus,
.ce textarea:focus {
    border-color: var(--ce-gold);
    box-shadow: 0 0 0 3px rgba(183,115,30,.09);
}

.ce input::placeholder,
.ce textarea::placeholder {
    color: #98a2b3;
}

.ce-form-note {
    margin-top: 18px;
}

.ce-helper {
    font-size: 12px;
    color: var(--ce-muted);
    margin-top: 8px !important;
}

.ce-form-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 10px;
    border-top: 1px solid var(--ce-border);
    padding-top: 18px;
    margin-top: 20px;
}

/* Buttons */

.ce-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 44px;
    padding: 10px 17px;
    border: 1px solid transparent;
    border-radius: 9px;
    background: var(--ce-navy);
    color: #fff;
    font: inherit;
    font-size: 13px;
    font-weight: 650;
    cursor: pointer;
    white-space: nowrap;
    transition: background .15s ease;
}

.ce-btn:hover {
    background: #17305a;
    color: #fff;
}

.ce-btn-light {
    background: #f2f4f7;
    color: var(--ce-navy);
    border-color: #e8ebef;
}

.ce-btn-light:hover {
    background: #e8edf3;
    color: var(--ce-navy);
}

.ce-btn-sm {
    min-height: 34px;
    padding: 6px 11px;
    font-size: 12px;
}

.ce-btn svg {
    width: 16px;
    height: 16px;
}

/* Table */

.ce-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.ce-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}

.ce-table th {
    background: #f2f4f7;
    color: #526176;
    font-size: 12px;
    font-weight: 700;
    text-align: start;
    padding: 14px;
    white-space: nowrap;
}

.ce-table th:first-child {
    border-radius: 8px 0 0 8px;
}

.ce-table th:last-child {
    border-radius: 0 8px 8px 0;
}

.ce-table td {
    padding: 16px 14px;
    border-bottom: 1px solid #edf0f4;
    vertical-align: middle;
}

.ce-table tbody tr:hover {
    background: #f9fafc;
}

.ce-reference {
    font-weight: 700;
    color: var(--ce-navy);
    overflow-wrap: anywhere;
    display: block;
    max-width: 210px;
}

.ce-customer {
    font-weight: 650;
    overflow-wrap: anywhere;
}

.ce-subject {
    max-width: 240px;
    overflow-wrap: anywhere;
}

.ce-date {
    white-space: nowrap;
    font-size: 13px;
}

.ce-time {
    display: block;
    color: var(--ce-muted);
    font-size: 11px;
    margin-top: 3px;
}

.ce-pagination {
    margin-top: 20px;
}

/* Messages */

.ce-message {
    padding: 18px;
    border: 1px solid var(--ce-border);
    border-radius: 10px;
    background: #f8fafc;
    line-height: 1.8;
    min-height: 80px;
}

.ce-subject-title {
    font-size: 17px;
    font-weight: 700;
    margin-bottom: 12px !important;
    overflow-wrap: anywhere;
}

/* Alerts */

.ce-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 15px 17px;
    border-radius: 10px;
    border: 1px solid transparent;
    margin-bottom: 18px;
    font-size: 13px;
    overflow-wrap: anywhere;
}

.ce-alert strong {
    display: block;
    margin-bottom: 3px;
}

.ce-alert-success {
    background: #edf8f1;
    border-color: #d4eadc;
    color: #166534;
}

.ce-alert-error {
    background: #fff1f2;
    border-color: #f5d5da;
    color: #b42335;
}

.ce-alert-warning {
    background: #fffbf2;
    border-color: #f0e3c8;
    color: #87621b;
}

/* Internal notes */

.ce-note {
    padding: 16px 0;
    border-bottom: 1px solid var(--ce-border);
}

.ce-note:first-child {
    padding-top: 0;
}

.ce-note:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.ce-note-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}

.ce-avatar {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #edf1f7;
    color: var(--ce-navy);
    font-weight: 750;
    font-size: 13px;
}

.ce-note-author {
    font-size: 13px;
    font-weight: 700;
}

.ce-note-date {
    font-size: 11px;
    color: var(--ce-muted);
}

.ce-note-body {
    background: #f8fafc;
    border-radius: 8px;
    padding: 13px 15px;
}

/* Activity timeline */

.ce-timeline {
    position: relative;
    margin-inline-start: 7px;
    padding-inline-start: 24px;
    border-inline-start: 2px solid #e5e9f0;
}

.ce-event {
    position: relative;
    padding-bottom: 22px;
}

.ce-event:last-child {
    padding-bottom: 0;
}

.ce-event::before {
    content: '';
    position: absolute;
    inset-inline-start: -31px;
    top: 6px;
    width: 12px;
    height: 12px;
    border: 3px solid #fff;
    border-radius: 50%;
    background: var(--ce-gold);
    box-shadow: 0 0 0 1px #e4d3ba;
}

.ce-event-title {
    font-size: 13px;
    font-weight: 700;
}

.ce-event-meta {
    font-size: 12px;
    color: var(--ce-muted);
    margin-top: 3px !important;
}

.ce-event details {
    margin-top: 10px;
}

.ce-event summary {
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    color: #536174;
}

.ce-event pre {
    background: #f5f7fa;
    border: 1px solid var(--ce-border);
    border-radius: 8px;
    padding: 12px;
    margin: 10px 0 0;
    font-size: 12px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    max-width: 100%;
    overflow-x: auto;
}

/* Empty states */

.ce-empty {
    padding: 30px 16px !important;
    text-align: center;
    color: var(--ce-muted);
    font-size: 13px;
}

.ce-muted {
    color: var(--ce-muted);
}

/* Responsive */

@media (max-width: 1100px) {
    .ce-grid {
        grid-template-columns: 1fr;
    }

    .ce-filter {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    .ce-title {
        font-size: 22px;
    }

    .ce-panel {
        padding: 16px;
    }

    .ce-details,
    .ce-controls,
    .ce-filter {
        grid-template-columns: 1fr;
    }

    .ce-form-footer .ce-btn {
        width: 100%;
    }

    .ce-header {
        align-items: flex-start;
    }
}
</style>