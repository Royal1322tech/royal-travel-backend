# B2B bank-transfer wallet funding

## Local release scope

Based on main a589ff94bd543fa86e5d355d2d4038fb45fb8e9f. Implementation is local. No commit, push, deployment, live account provisioning or financial operation was performed.

The existing bank accounts, top-up requests, private receipt storage and B2BFinanceService ledger are reused. The disabled mock's API routes now serve the new manual-verification workflow. This is a contract change. Legacy records retain null workflow_version and are read-only in the new Admin flow. No historical credit, booking or notification is replayed.

New config B2B_BANK_TRANSFER_ENABLED defaults false. BANK_TOPUP_MOCK_ENABLED stays false and is independent. There is no new business queue worker. No new request dispatches ResumeHotelAfterTopup; the legacy job/service also exclude new-workflow rows.

## Business bank records

Provisioning inputs live in config/bank_transfer.php. Runtime instructions come from configurable database records, never hardcoded controllers/frontend.

| Field | Supplied value |
| --- | --- |
| Bank | Bank of Alexandria |
| Account name | royal vacation |
| USD account | 173006403002 |
| EGP account | 173006403001 |
| SWIFT | Alexecgxxxx |
| IBAN | Not supplied, null |

The supplied SWIFT has 11 characters and mixed case. It fails the application's uppercase BIC format rule [A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?. No automatic uppercase conversion or replacement occurs. Business confirmation of canonical SWIFT/routing is required. Format validation does not establish beneficiary ownership or bank correctness.

The command "php artisan bank-transfers:provision" previews validation without writes, returning1 for invalid SWIFT. Adding --apply explicitly inserts missing records inactive/unconfirmed, preserving supplied text and null IBAN. It serializes concurrent provisioning and matches provision_key or account-number/currency. Existing records/Admin edits are never overwritten. Only isolated tests used --apply.

Authorized Admins must confirm details before activating USD accounts. Nullable IBAN/SWIFT are supported. Invalid nonempty SWIFT cannot be saved through Admin. EGP records can be stored but cannot be activated for funding. No FX rate or EGP-to-USD conversion is implemented.

## Flow and safety

1. B2B selects Bank Transfer and requests active confirmed USD accounts.
2. Create instructions with a persisted unique request_key. For a booking-linked request, the server reads the caller's own draft hotel approved_total/currency and calculates exact cents; client amount/currency are prohibited.
3. Display immutable returned bank snapshot, reference, amount and disclaimer. Customer transfers externally and uploads one receipt.
4. Request becomes pending. Enabled Royal Admins with wallet_topups.view AND wallet_topups.manage receive a Laravel database in-app notification. Admin list shows pending count and filters.
5. Admin independently verifies arrival of funds. A receipt proves nothing. Approval requires confirmation and bank reference. Verified amount defaults to requested; adjustment requires wallet_topups.adjust and a reason.
6. Approval and exactly one wallet_topup ledger entry commit atomically. Requested amount remains unchanged. Rejection credits zero. Requester receives an outcome in the existing B2B inbox.
7. Customer explicitly confirms the booking using the existing confirmation API and fresh price/availability checks. No booking reservation, price lock or automatic confirmation is created by funding.

Funding validity is independent of prebook expiry. Expired hotel quotes do not block receipt submission or review. New requests have no automatic funding expiry.

Disclaimer returned by API:
> Bank transfer does not reserve a room or lock its price. A receipt is not proof of received funds. Confirm the booking separately after funding, subject to fresh price and availability checks.

Arabic client equivalent:
> التحويل البنكي لا يحجز الغرفة ولا يثبت سعرها. إيصال التحويل ليس إثباتًا لوصول الأموال. بعد تمويل المحفظة، أكّد الحجز بشكل منفصل مع إعادة التحقق من السعر والتوافر.

## Client API

Base host https://staging-api.royalis.tech. All paths below include /api/v1. These new contracts are not deployed yet.

Every route requires Authorization: Bearer <current B2B Sanctum token>, Accept: application/json, existing bookings.create permission and active company scope. Company/user are resolved server-side. Request reads/uploads/receipt reads require BOTH submitting user AND company ownership. Existing throttle20/minute and private,no-store responses apply.

JSON requests use Content-Type: application/json. For multipart let the HTTP library generate the boundary. Never log bearer tokens.

### Bank list

GET /api/v1/b2b/wallet-topups/bank-accounts

No body, query or pagination. Returns only active, confirmed USD accounts with valid optional SWIFT:
~~~json
{
  "data": [
    {
      "id": 1,
      "bank_name": "Synthetic Bank",
      "account_name": "Synthetic Beneficiary",
      "account_number": "TEST-USD",
      "iban": null,
      "swift": "TESTEGCA",
      "currency": "USD"
    }
  ],
  "disclaimer": "Bank transfer does not reserve a room or lock its price. A receipt is not proof of received funds. Confirm the booking separately after funding, subject to fresh price and availability checks."
}
~~~
The example uses synthetic data. Until supplied Royal details are confirmed/activated, data may be empty. No inactive/EGP account, internal flags or raw rows are exposed.

### Create instructions

POST /api/v1/b2b/wallet-topups/instructions

Booking-linked:
~~~json
{
  "bank_account_id": 1,
  "booking_id": "00000000-0000-4000-8000-000000000001",
  "request_key": "flutter-transfer-unique-001"
}
~~~
Standalone funding:
~~~json
{
  "bank_account_id": 1,
  "booking_id": null,
  "amount_cents": 7000,
  "currency": "USD",
  "request_key": "flutter-funding-unique-002"
}
~~~

| Field | Validation |
| --- | --- |
| bank_account_id | Required integer >=1, active confirmed record |
| booking_id | Optional/null UUID, caller-owned draft B2B hotel |
| amount_cents | Prohibited with booking_id; otherwise required integer1–100000000 |
| currency | Prohibited with booking_id; otherwise required literal USD |
| request_key | Required16–100 ASCII letters/digits/underscore/hyphen |

Booking total must be positive, exactly representable in cents, <=100000000 cents and USD. Existing non-USD wallet accounts are rejected. No currency conversion occurs.

Success200 on both first create and matching replay, returning {"data": Request}. Persist the key before submit and reuse identical input on network retries. Changed inputs with the same company/user/key return409. New keys are separate requests; do not generate a fresh key for an uncertain previous create.

### Upload receipt

POST /api/v1/b2b/wallet-topups/{id}/submit

Multipart fields:
- accept_terms required accepted value; send1 to acknowledge the disclaimer.
- receipt required actual JPEG/PNG/WebP, <=5120KiB, decoded width/height1–4000 pixels each.

Success200 returns {"data": Request}, status pending. Storage failure leaves instructions retryable, cleans partial stored files and creates no submission notice. Replay with identical image bytes returns the existing state. A different receipt after submission returns409. Existing receipts are immutable. Rejected requests need a new request for a later transfer.

### Read request and receipt

GET /api/v1/b2b/wallet-topups/{id} →200 {"data": Request}.

GET /api/v1/b2b/wallet-topups/{id}/receipt →authorized inline image.
Optional download=1 →attachment. download accepts Laravel boolean values, use0/1.

Headers include detected Content-Type, Content-Disposition with Receipt-{reference}.{jpg|png|webp}, Cache-Control: private, no-store, X-Content-Type-Options: nosniff, Content-Security-Policy: default-src 'none'; sandbox. Use the same bearer token. No public image URL/storage path is exposed. Missing files return404. Legacy mock images lack validation metadata and require manual handling.

### Exact Request response

Create/upload/status share this shape. This example represents a pending synthetic request:
~~~json
{
  "data": {
    "id": "00000000-0000-4000-8000-000000000002",
    "reference": "WAL-REF-EXAMPLE",
    "booking_id": null,
    "status": "pending",
    "requested_amount_cents": 7000,
    "currency": "USD",
    "verified_amount_cents": null,
    "verified_currency": null,
    "credited_amount_cents": null,
    "credited_currency": null,
    "bank": {
      "id": 1,
      "bank_name": "Synthetic Bank",
      "account_name": "Synthetic Beneficiary",
      "account_number": "TEST-USD",
      "iban": null,
      "swift": "TESTEGCA",
      "currency": "USD",
      "disclaimer": "Bank transfer does not reserve a room or lock its price. A receipt is not proof of received funds. Confirm the booking separately after funding, subject to fresh price and availability checks."
    },
    "has_receipt": true,
    "bank_reference": null,
    "decision_reason": null,
    "disclaimer": "Bank transfer does not reserve a room or lock its price. A receipt is not proof of received funds. Confirm the booking separately after funding, subject to fresh price and availability checks.",
    "created_at": "2026-12-12T12:00:00.000000Z",
    "submitted_at": "2026-12-12T12:10:00.000000Z",
    "reviewed_at": null
  }
}
~~~

Types:
- id/reference string; booking_id UUID string|null.
- status enum instructions|pending|approved|rejected.
- requested_amount_cents integer, currency USD.
- verified_amount_cents integer|null, verified_currency USD|null.
- credited_amount_cents integer|null, credited_currency USD|null.
- bank immutable object of safe bank fields above plus disclaimer. id integer; iban/swift nullable strings.
- has_receipt boolean; bank_reference/decision_reason nullable strings.
- created_at ISO-8601 UTC string; submitted_at/reviewed_at nullable ISO-8601 UTC strings.

| Status | Meaning |
| --- | --- |
| instructions | Stored instructions, no submitted receipt, no credit |
| pending | Receipt stored, funds await verification, no credit |
| approved | Verified amount credited atomically; positive credited amount and USD currency; reviewed_at set |
| rejected | Zero credited amount, credited_currency USD, reason/reviewed_at set, verified amount/currency remain null |

No booking status, wallet reservation or supplier operation changes during these transitions.

### Errors

| HTTP | Meaning |
| --- | --- |
| 401 | Missing/invalid bearer authentication |
| 403 | Feature disabled, missing permission or company access |
| 404 | Unknown/out-of-scope request, inactive/unconfirmed bank, missing receipt or invalid booking ownership/state |
| 409 | Idempotency mismatch, different receipt, conflicting decision or already-credited bank reference |
| 422 | Validation, unsupported currency, invalid SWIFT, invalid/inexact booking total or review validation |
| 429 | Rate limit, observe Retry-After |
| 503 | Receipt storage unavailable |

Laravel JSON errors:
~~~json
{"message":"Bank transfer funding is unavailable."}
~~~
~~~json
{"message":"The request key field is required.","errors":{"request_key":["The request key field is required."]}}
~~~
A proxy/PHP size limit can return413 before Laravel. Preserve key/receipt for recoverable retries; branch on status/field names rather than English messages. Existing PHP10M upload/40M POST limits exceed the5MiB receipt cap and must be preserved.

## Admin UI and permissions

All Admin routes use session authentication and Admin portal isolation, with CSRF on POST.

| Route | Permission / behavior |
| --- | --- |
| GET /admin/bank-accounts | bank_accounts.manage |
| POST /admin/bank-accounts/{id?} | bank_accounts.manage; audited metadata-only save |
| GET /admin/wallet-topups | wallet_topups.view; page25, q max120, optional status enum |
| GET /admin/wallet-topups/{id} | wallet_topups.view; details and history |
| GET /admin/wallet-topups/{id}/receipt?download=1 | wallet_topups.view |
| POST /admin/wallet-topups/{id}/review | wallet_topups.view + wallet_topups.manage; throttle10/minute |

Review fields:
- decision required approve|reject.
- funds_received required accepted only for approve.
- bank_reference required for approve, string max120.
- verified_amount_cents optional/null integer1–100000000, defaults requested.
- verified_currency optional/null USD, defaults request currency.
- reason required for rejection or any amount adjustment, max2000.
- changing amount additionally requires wallet_topups.adjust.

Repeated identical decisions return the existing outcome without another credit. Changed decisions return409. Trimmed uppercase bank-reference text + bank account ID defines a duplicate key across requests; the entered original bank reference is preserved. Request row locks, reference advisory locks, unique reference key and existing ledger-reference uniqueness protect concurrent execution.

Details show company, submitter, booking, bank snapshot, receipt links, requested/verified/credited amounts, bank reference, reviewer, reasons and event/notification history. Approval explicitly asks for independent funds verification; buttons disable during submission. All text is escaped. Logs exclude bank details/receipts. Existing bank management audit is retained.

## Notifications and React/Flutter changes

Finance receives a durable Laravel database in-app notice with request reference/protected link. No Admin financial payload is sent to B2B Reverb. Pending count and request details surface actionable work. Database notification inserts and outbox acknowledgement are transactional. Failure rolls back inbox writes; scheduler retries without financial replay. No authorized staff leaves a visible pending notification state. Grant intended staff both view/manage permissions before enabling; grant adjust only to authorized reviewers.

Requester outcome uses existing B2B inbox types bank_transfer.approved and bank_transfer.rejected, with data {request_id,reference,currency,credited_amount_cents} and bilingual text. Existing owner wallet-credit notifications from B2BFinanceService remain. Existing notification.changed signals trigger notification list/count refetch. No new realtime channel, customer email or external test message is added.

Client changes:
- Add Bank Transfer as a gated Payment Methods option using the typed bank list.
- Replace legacy mock raw-row parsing with the data envelope and Request type.
- Replace receipt accept_price with accept_terms.
- Display disclaimer before transfer/submission.
- Persist/reuse request_key and retain receipt after failed uploads.
- Preview receipts with authenticated requests.
- After approval refresh wallet balance; offer existing explicit booking confirmation with fresh checks. Never auto-call confirmation.
- Treat empty account list as unavailable; keep EGP funding disabled.

## Migration, scheduler and release requirements

Apply 2026_12_12_100000_add_bank_transfer_funding before dependent web/scheduler code. It makes IBAN/funding expiry nullable and adds version/hash/verified/credited fields, immutable events/outbox, unique bank-reference key and Laravel standard database notifications table. It inserts wallet_topups.adjust without auto-granting it. Existing rows/financial history are not rewritten. Down deliberately refuses destructive history rollback; retain schema when rolling application images back.

Private local storage must remain persistent/writable. B2B_BANK_TRANSFER_ENABLED defaults false; enabling requires approved deployment/configuration and confirmed active USD bank details. Keep BANK_TOPUP_MOCK_ENABLED=false. No worker should consume the old booking-resume queue.

Existing scheduler must run bank-transfers:notify every minute. This command handles only committed new-workflow outbox events, retries every5minutes and never performs financial operations. No SMTP recipient or business queue worker is required.

## Verification and gaps

Isolated PostgreSQL tests cover USD funding, expired quote/server amount, insufficient wallet, adjustment/rejection, receipt validation/storage failure/access, user/company isolation, duplicate submission/receipt/reference/decision, atomic credit rollback and notification retry. Existing confirmation/invoice/PDF regressions are included. Standalone two-process PostgreSQL contention tests real locks and committed after-commit notifications. Final measured results are in PROJECT_STATUS.md.

Live bank provisioning, activation, real payments, customer mutations and live E2E were not performed. Business confirmation of canonical SWIFT/routing and EGP conversion/settlement policy remain outstanding.

## Approved disabled-feature Staging release preparation

Release approval covers deployment with both B2B_BANK_TRANSFER_ENABLED and BANK_TOPUP_MOCK_ENABLED false. Preflight found both variables absent, retaining false defaults; no live configuration change or provisioning is required. Existing records and receipt-byte fingerprints were recorded privately for post-deployment comparison.

Rollback uses the existing pipeline's private Compose/environment/image snapshot and PostgreSQL backup. Restore the previously deployed PHP/Nginx/Reverb/worker images from the snapshot with the saved Compose and existing private-storage mount. Keep both funding flags false. Retain the additive migration and financial/event history. Never run migrate:rollback/down or restore an older database over subsequent transactions. No provisioning or activation command belongs in deployment. Post-deployment evidence will be appended after verification.
