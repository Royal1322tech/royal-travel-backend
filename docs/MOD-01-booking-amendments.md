# MOD-01 internal booking amendment workflow

## Activation

Deploy the migration through the normal approved release process, set
`B2B_BOOKING_AMENDMENTS_ENABLED=true`, rebuild Laravel configuration cache and
restart long-running workers/scheduler. Default is false. The scheduler checks
quotation expiry every minute when enabled. No RateHawk or payment flag is needed.

## B2B API

Prefix `/api/v1/b2b`. Use the existing Sanctum B2B token with one company scope
and `bookings.view` permission, and send Accept: application/json.
Booking ownership means the order creator in the authenticated company.
Only confirmed RateHawk hotel bookings can initiate amendments.

| Method and path | Request | Success |
|---|---|---|
| GET /amendments | page (optional) | 200 paginated amendments (20) |
| GET /bookings/{booking}/amendments | page (optional) | 200 paginated amendments (20) |
| POST /bookings/{booking}/amendments | JSON requested_changes (nonempty string, max 5000), Idempotency-Key header (16–128 ASCII letters/digits/underscore/hyphen) | 201 amendment, 200 identical replay |
| GET /amendments/{amendment} | quotes_page, history_page (optional) | 200 detail |
| POST /amendments/{amendment}/actions | JSON action, version, message as below | 200 amendment |

All path IDs are UUIDs. An amendment contains id, booking_id, company_id,
created_by (integer), requested_changes, status, created_at, updated_at.
List responses use Laravel length-aware pagination (data, current_page,
first_page_url, from, last_page, last_page_url, links, next_page_url, path,
per_page, prev_page_url, to, total).

Detail returns amendment plus quotations (same pagination shape, 20 per page,
latest version first) and history (50 per page, newest first).
Quotation fields: amendment_id, version (positive integer), amount (decimal
string, six fractional digits), currency (three-letter code), description,
source (manual), expires_at, created_at. Timestamp fields are PostgreSQL
timestamp strings with UTC offset. History fields: id, actor_type (customer,
admin or system), action, from_status (null for creation), to_status,
message (nullable), quote_version (nullable integer), created_at.

Actions:
- accept or reject requires version (positive integer) of the latest quotation.
- cancel cancels a pending, under_review or awaiting_customer_approval request.
- message requires message (nonempty string, max 5000), while active.
- Optional message (max 5000) is recorded with other customer actions.
- Approval records consent only. It does not authorize payment or establish
  supplier confirmation. Approved requests remain active until future
  verified execution is available.

Errors use Laravel JSON message and, for validation failures, errors
(field names mapped to lists of messages).
- 401 missing/invalid authentication or non-personal access token.
- 403 invalid B2B/company scope, inactive membership or missing permission.
- 404 disabled feature, malformed UUID, missing or inaccessible resource.
- 409 booking not confirmed, idempotency conflict, active amendment already
  exists, invalid transition, expired or superseded quote.
- 422 malformed input or missing/invalid idempotency key.
- 429 throttled (30 requests/minute), respect Retry-After.
- 500 unexpected server error. For uncertain creation retry with the same key.
  For uncertain actions reload detail before deciding to retry.

## Admin workflow

Admin panel /admin/amendments (bookings.view) lists requests and links booking
details. POST /admin/amendments/{id} requires bookings.manage, admin session,
CSRF and is throttled 10/minute. action=review moves pending to under_review;
action=quote (under_review or awaiting_customer_approval) requires amount
(nonnegative, max 99999999999999, up to 6 decimals), currency (existing code),
description (max 5000), expires_at (future date, UTC).
action=reject requires message and closes a pending/review/awaiting request.
action=message requires message for active requests. No processing/completed
action exists. Success redirects back, validation redirects with field errors,
authorization/transition errors return 403/409. Admin/customer activity is
recorded in immutable history with actor ID, and the customer receives an
existing B2B notification of type booking_amendment with data amendment_id,
booking_id, status. Admin staff see incoming requests and messages in the panel.

## Integration prompts

### React

Implement the B2B amendment journey using the existing authenticated API
client, feature availability from deployment configuration, and the contracts
above. Add an amendment form and history to eligible confirmed RateHawk booking
details, persist the creation idempotency key through retries, list amendments,
show manual quote version, amount, description and expiry, require explicit
accept/reject confirmation, and refresh after 409 or notification. Render
approved as consent pending supplier execution. Include accessible error,
loading and empty states, message and cancel actions. Preserve existing
booking and payment integrations.

### Flutter

Implement the same journey using the mobile B2B authenticated API transport,
secure token/company scope, and typed amendment, quote, history and pagination
models. Use a persistent idempotency key during creation retries. Display
server UTC expiry in local time, refresh detail on resume and notification,
and handle 401/403/404/409/422/429. Explicitly confirm the displayed quote
version before consent. Show approved as awaiting supplier execution, support
messages and cancellation, and leave wallet and booking documents untouched.

## Dependencies

APIR-58224 supplier amendment documentation, verified execution and separate
payment authorization remain future work. Client decisions: supported
amendment categories/structured fields, quotation price semantics (fee vs
difference), approved-request withdrawal and operations notification channel.
This release uses free-text requested changes and manual nonnegative quotations
whose meaning is stated in the description.
