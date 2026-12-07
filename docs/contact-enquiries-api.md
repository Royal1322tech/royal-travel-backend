# Contact Enquiries frontend contract

## Submit

POST /api/v1/contact-enquiries is public and accepts guests and signed-in users. Send Content-Type: application/json and Accept: application/json. A signed-in client may send its existing Bearer token; a valid token records submitted_by internally. The endpoint accepts no booking or company ownership association. company is visitor-supplied text.

Idempotency-Key is required as a header with 16–128 ASCII letters, digits, hyphens or underscores. Generate a random UUID per enquiry and retain it across retries.

```json
{
  "name": "Synthetic Visitor",
  "email": "visitor@example.test",
  "phone": "+201000000001",
  "country": "EG",
  "company": "Example Travel",
  "subject": "Partnership enquiry",
  "message": "Please contact us about a travel partnership."
}
```

| Field | Validation |
| --- | --- |
| name | Required string, 2–100 characters |
| email | Required valid email, maximum 254 characters |
| phone | Optional nullable string, 5–35 characters when present |
| country | Optional nullable two-letter Latin code, normalized uppercase |
| company | Optional nullable string, maximum 160 characters |
| subject | Required string, 3–160 characters |
| message | Required string, 10–2000 characters |

Laravel trims surrounding whitespace and converts empty strings to null. Optional omitted and null fields normalize identically. Email is normalized lowercase. The Idempotency-Key belongs in the header. A body idempotency_key is prohibited.

Successful durable storage returns HTTP 201.

```json
{
  "reference": "CE-33333333-3333-4333-8333-333333333333",
  "status": "received",
  "message": "Your enquiry has been stored for Royal review."
}
```

A replay with the same key and normalized fields returns HTTP 200 with the same reference and receipt body. It creates no additional record or notification. A different payload using that key returns 409. A new enquiry uses a new key even when its content is identical. Keys are retained with the record and do not expire automatically.

received acknowledges storage. Notification success, Admin response and customer email delivery are separate events. The endpoint does not expose a public record lookup or internal status endpoint.

## Errors and recovery

| HTTP status | Meaning and client behavior |
| --- | --- |
| 422 | Invalid fields or missing/invalid Idempotency-Key. Display errors by field. The header error is errors.idempotency_key. |
| 409 | Key already used with different normalized content. Retry the original payload, or use a new key for an intentionally new enquiry. |
| 429 | Five attempts per minute per client IP. Respect Retry-After, including on retries. |
| 503 | Storage could not be confirmed. Keep the form and key and retry the same payload. |
| Network error | Delivery result is uncertain. Retry with the same key and payload. |

Example 422 response follows. Message wording may vary by locale.

```json
{
  "message": "The email field must be a valid email address.",
  "errors": {
    "email": ["The email field must be a valid email address."]
  }
}
```

Example 409 response follows.

```json
{
  "message": "Idempotency key already used for a different enquiry."
}
```

Example 503 response follows.

```json
{
  "message": "Unable to store your enquiry. Retry with the same Idempotency-Key."
}
```

No automatic customer acknowledgement email or outbound customer reply is implemented. An internal note does not send an email.

## Admin

| Method/path | Permission and behavior |
| --- | --- |
| GET /admin/contact-enquiries | contact_enquiries.view; paginated list with search and status query filters |
| GET /admin/contact-enquiries/{uuid} | contact_enquiries.view; contact details, message, notes and audit history |
| POST /admin/contact-enquiries/{uuid} | contact_enquiries.view and contact_enquiries.manage; session authentication, Admin portal, CSRF and 20/minute action limit |

The sidebar entry is Contact Enquiries. Admin enquiry states are new, in_progress, resolved and closed. Authorized staff can reopen a record by choosing another supported state. The public receipt stays received.

Update fields are optional status, nullable assigned_to, and nullable note of at most 5000 characters. assigned_to must be an enabled Royal Admin with both contact_enquiries.view and contact_enquiries.manage. Null clears assignment. Notes are labelled internal throughout. Assignment and status changes, and note IDs, are recorded in existing rt_audit_events with actor and timestamp. Notes store their author separately. Customer message and note bodies are escaped in Blade.

Search matches reference, name, email or subject. Filters preserve pagination. Private no-store responses protect Admin pages. Public callers and company portal users cannot access enquiry records.

## Migration and permissions

Apply 2026_12_07_000003_create_contact_enquiries before application/worker rollout. It creates rt_contact_enquiries and rt_contact_enquiry_notes. No booking/company foreign key is invented for visitors. Existing bookings, tickets and companies are unchanged.

The migration registers contact_enquiries.view and contact_enquiries.manage and grants them to existing Royal super_admin roles. Grant appropriate staff roles through existing role management. Existing rt_audit_events stores change history. Rollback is guarded to preserve enquiries and notes.

## Internal notification configuration and retries

CONTACT_ENQUIRIES_NOTIFY_TO is the explicit internal recipient. It has no fallback to a frontend address or booking mailbox. Use the existing MAIL_* SMTP/from configuration. APP_URL must point to the Admin host to generate the protected link.

On storage, an internal notification is pending or configuration_missing. Missing or invalid configuration is prominently flagged in the Admin list and details. Enquiries remain available even while notification delivery is unavailable.

Internal notification states are pending, configuration_missing, sending, sent and review. Attempts and the most recent attempt timestamp are visible in Admin. Mail contains the reference and protected Admin link, without copying visitor contact details or message bodies.

The registered contact-enquiries:notify command runs every minute with withoutOverlapping(15), using the existing Laravel scheduler runner. Notification delivery runs synchronously inside this command, so no additional queue worker is required. Keep shared scheduler mutex/cache configuration operational. Due pending work is processed in batches of 50.

Missing configuration and failures before mail construction retry after five minutes. Once mail construction has started, an exception is conservatively treated as ambiguous and moves to review. A sending claim older than 15 minutes also moves to review. Regular runs do not resend review or sent records.

After confirming non-delivery with the SMTP provider, an authorized operator can explicitly retry a reviewed record.

```sh
php artisan contact-enquiries:notify --retry={enquiry_uuid} --verified-not-delivered
```

This retries the internal notice only. It does not create another enquiry or send a customer reply.

## Frontend handoff

Replace Contact Us local-preview submission with the public POST above. Map the existing agency field to company and phoneCountry to country. Submit a complete phone number if supplied. Keep a single random key and payload for retries, disable duplicate clicks while in flight, and preserve form values after errors. Show the returned reference only after 201/200. A later intentional enquiry receives a fresh key.

Set Accept: application/json, render returned data as text and honor field errors and Retry-After. The existing CORS configuration covers api/* and Idempotency-Key and exposes Retry-After for the configured frontend origin.

Local verification uses isolated PostgreSQL and captured mail. The recipient configuration, SMTP acceptance and scheduler execution on Staging require separate deployment verification.
