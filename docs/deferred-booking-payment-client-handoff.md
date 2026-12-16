# Pay now / Pay later: React and Flutter handoff

Status: implemented on `feat/deferred-booking-payment` (baseline main `4c0d2b0`). **Not merged, deployed or enabled.** Both source gates are off by default, so every quote currently returns only `pay_now`. Build against this contract with mocks until Royal announces Staging availability.

Base path `/api/v1/b2b`, existing Sanctum B2B token, `Accept: application/json`. All additions are backwards compatible: a client that ignores them keeps today's immediate-payment behaviour.

## The two modes

| | `pay_now` (default) | `pay_later` |
|---|---|---|
| Wallet | Held at submission/confirm, captured on confirmation, as today | Nothing is held or debited until the user presses Pay |
| Customer email | Confirmation with invoice and voucher | One confirmation with the payment deadline and no documents; invoice and voucher follow payment |
| Price | As today | Frozen at acceptance: `payment.amount_minor` + `payment.currency` |
| Not paid by the deadline | Not applicable | Payment closes and Royal starts cancelling automatically |

Show "Vouchered" only when `payment.status` is `paid` **and** `payment.documents.voucher_available` is `true`.

## 1. Quote: which modes are offered

`payment_options` is added to:

- `POST /hotels/rooms/prebook`, at the top level
- `POST /offline-quotes`, inside `data`

```json
"payment_options": [
  {"mode": "pay_now", "deadline_at": null},
  {"mode": "pay_later", "deadline_at": "2027-01-08T12:00:00Z"}
]
```

Show Pay later only when its object is present. `deadline_at` is the public Royal free-cancellation deadline (UTC). The list is indicative; the server checks again on submission and before confirming.

Pay later is offered only when all of these hold:

- the source gate is on (RateHawk and Offline are separate)
- free cancellation is verified: no charge applies at any time before the cutoff
- at least 3600 seconds remain before the Royal deadline

There is no exposure cap and no per-company restriction.

## 2. Submit the choice

Add the optional field to the existing bodies of `POST /bookings/draft` (RateHawk) and `POST /offline-bookings` (Offline):

```json
"payment_mode": "pay_later"
```

Values: `pay_now`, `pay_later`. Omitted means `pay_now`. Anything else returns 422. The existing `Idempotency-Key` still applies; reusing a key with a different mode returns 409.

RateHawk then continues with the existing `POST /bookings/{booking}/confirm` (`{"accept_price": true}`). Offline waits for Royal's confirmation, as today.

## 3. Payment object

Returned as `payment` in:

- `POST /bookings/draft`, `POST /bookings/{id}/confirm` and `GET /bookings/{id}/status` (top level)
- `GET /bookings`, `/bookings/my-bookings`, `/bookings/my-incomplete` (each item) and `GET /bookings/{id}` (inside `data`)
- `POST /offline-bookings` and `GET /offline-bookings/{id}` (inside `data`; the existing `payment_status` string stays and is `unpaid` for an unpaid Pay later booking)

```json
"payment": {
  "mode": "pay_later",
  "status": "unpaid",
  "amount_minor": 26500,
  "currency": "USD",
  "deadline_at": "2027-01-08T12:00:00Z",
  "paid_at": null,
  "can_pay": true,
  "under_review": false,
  "cancellation_state": null,
  "documents": {"invoice_available": false, "voucher_available": false}
}
```

| Field | Meaning |
|---|---|
| `status` | `unpaid`, `held` (Pay now only), `paid`, `expired` (deadline passed), `void` (closed before payment by a cancellation, rejection or failed booking; for Pay now, a released or never-taken payment), `unknown` (evidence incomplete: show "Contact Royal") |
| `can_pay` | The only condition for showing the Pay button. True only for the booking creator |
| `under_review` | Royal paused payment because the confirmed supplier terms differ. Show "Payment paused for Royal review" |
| `cancellation_state` | Unpaid Pay later bookings only: `under_verification` or `completed`. `null` otherwise, including paid bookings, which keep the existing cancellation fields |

`payment.status` becomes `expired` at the deadline itself, even before background processing runs. Booking `status` is separate and may still say `confirmed` while the cancellation is being verified.

## 4. Pay

`POST /bookings/{booking}/pay`, for both sources. Permission `bookings.create`, booking creator only, 5 requests per minute. Send `{}`; any amount or currency in the body is ignored.

```json
200 {"data": {"booking_id": "<uuid>", "payment": { "status": "paid", "can_pay": false, "...": "..." }}}
```

The wallet is debited once. Repeating the call returns the same result without another debit, so it is safe to retry after a timeout.

## Errors

Pay later errors return `{"code": "...", "message": "..."}`. Branch on `code`, not on the text.

| HTTP | `code` | When | Client action |
|---|---|---|---|
| 409 | `PAY_LATER_UNAVAILABLE` | Not eligible, gate off, or under one hour left, at submission or confirmation | Request a new quote and let the user choose. Never resubmit as Pay now automatically |
| 409 | `PAY_LATER_TERMS_CHANGED` | Price, deposit or cancellation terms changed before commitment | New quote |
| 409 | `PAYMENT_WINDOW_EXPIRED` | Deadline reached. At the exact deadline, expiry wins | Refresh; show the cancellation state |
| 409 | `BOOKING_NOT_PAYABLE` | Not confirmed yet, cancellation started, under review, or a Pay now booking | Refresh |
| 422 | `INSUFFICIENT_WALLET_BALANCE` | Available balance (wallet minus held funds) is too low. Nothing was debited | Offer a wallet top-up, then Pay again before the deadline |
| 404 | `DOCUMENT_NOT_AVAILABLE` | Invoice or voucher (JSON or download) requested before payment | Hide document actions |
| 404 | none | Another user's or company's booking | Not found |

Bank top-up instructions with a Pay later `booking_id` return 409. Top up without a booking, then press Pay. An approved top-up does not pay the booking by itself.

## 5. Cancellation

Use the existing preview and cancellation endpoints. For an unpaid Pay later booking:

- the preview shows `paid_cents: 0` and `estimated_refund_cents: 0`
- Pay closes as soon as the cancellation starts and never reopens
- there is no refund; the refund status is `not_applicable`
- Offline `cancellation_status` can be `release_pending` while Royal verifies the hotel release
- cancellation request objects add `origin` (`request` or `payment_deadline`) and `under_verification` (boolean)

Paid bookings keep the existing cancellation and refund rules.

## Labels

| Condition, checked in this order | Label |
|---|---|
| `cancellation_state = under_verification` | Cancellation under verification |
| `cancellation_state = completed` | Cancelled, no payment taken |
| `under_review` | Payment paused for Royal review |
| `status = paid` and `voucher_available` | Vouchered |
| `status = paid` | Paid, documents being prepared |
| `status = unpaid` and booking `confirmed` | Confirmed, pay before {deadline in local time} |
| `status = unpaid` otherwise | Awaiting confirmation |

## Minimal integration

1. Read `payment_options`; show a mode choice when `pay_later` is present, with its deadline in local time.
2. Send `payment_mode` with the draft or Offline booking.
3. On booking details and lists, render `payment` using the labels above.
4. Show Pay when `can_pay`. Disable the button while the request runs; on timeout, call Pay again or refresh.
5. Show invoice and voucher actions only from `payment.documents`.
6. Refresh on focus and when the deadline passes. The server decides; a local countdown is display only.

## State transitions

| Event | Booking | Payment | Cancellation |
|---|---|---|---|
| Accepted | draft / pending | `unpaid` | none |
| Confirmed by supplier or Royal | confirmed | `unpaid` | none |
| Paid in time | confirmed | `paid` | none |
| RateHawk deadline passed | confirmed until the supplier proves cancellation | `expired` | `under_verification`, then `completed` |
| RateHawk outcome still unknown at the deadline | unchanged | `expired` | `under_verification`; a late confirmation is recorded, then cancelled |
| RateHawk deadline passed before submission to the supplier | failed | `expired` | `completed` |
| Offline deadline, Royal had not started | cancelled | `expired` | `completed` |
| Offline deadline, hotel contacted or confirmed | unchanged until release is verified | `expired` | `under_verification` |
| Customer cancels before paying | as above, per source | `void` | as above |

## Admin

- **Pay Later** page (`/admin/deferred-payments`, permission `account_review.view`): unpaid exposure, open cancellations, overdue processing, delivery problems, gate status, and a warning when the Operations mailbox is missing.
- Booking, Account Review and Offline booking pages show a Pay later panel: state, frozen amount, deadline, cancellation and hotel-release evidence, notices and their delivery state.
- **Reopen payment** (`bookings.manage`, note required, audited): only for a booking paused after a supplier terms difference. The deadline does not move.
- **Confirm Offline** (`offline_bookings.manage`) also requires ticking that the hotel honours the accepted free cancellation.
- **Hotel release** (`offline_bookings.manage`): record "not released yet" or "release verified" with evidence. Only a verified release cancels the booking. Stock returns only through the existing separate restock action.
- **Recheck** on a cancellation under review asks the supplier for its current state and sends nothing. Rejecting a cancellation is not available for unpaid bookings.

## Rollout prerequisites

1. Deploy the additive migration `2026_12_16_120000_create_booking_deferred_payments`. It has no destructive rollback, by design.
2. Resolve the duplicate `rt_b2b_device_tokens` migration already on main (`2026_12_13_220206` and `2026_12_13_220630`); a fresh database cannot migrate until then.
3. Set `ROYAL_BOOKING_EMAIL` to the Operations mailbox. Without it, alerts are stored as `configuration_missing` and Admin shows a warning; they are sent once it is set.
4. Keep the Laravel scheduler running. `bookings:process-deferred-payments` runs every minute and catches up after downtime. No new queue or worker.
5. Enable one source at a time: `DEFERRED_PAYMENT_OFFLINE_ENABLED=true`, later `DEFERRED_PAYMENT_RATEHAWK_ENABLED=true`.

To stop new Pay later bookings, turn the gate off and keep this code deployed: Pay, expiry, reconciliation and document guards continue for existing bookings. Do not roll back to an image without them while Pay later bookings are open.

**RateHawk blocker: keep its gate off.** Before Finish, the booking form proves the final deposit but returns no cancellation terms. The only evidence is the prebook for the same rate, at most 10 minutes old. RateHawk must confirm in writing that prebook terms are honoured at Finish, or Royal must accept that gap. After confirmation the system compares the order's terms and pauses payment if they are worse.

An email whose delivery outcome is uncertain waits in `review`. After checking with the mail provider that it was not delivered: `php artisan bookings:process-deferred-payments --retry=<event-uuid> --verified-not-delivered`.

## Not implemented or not verified

- React and Flutter screens, and a Pay button in the Blade company portal (it shows payment state and deadline only).
- Payment reminders before the deadline, and push notifications specific to the deadline.
- Automatic debit, partial payment, deadline extension, and paying by card or bank transfer directly.
- Real RateHawk behaviour: order terms, cancellation and late confirmation were tested with mocked responses only. The shape of cancellation tiers in real order data still needs a Sandbox check.
- A supplier booking error after submission has no automatic resolution, as today. It stays under verification with a daily Operations reminder.
- An Offline offer with an explicit contract free-cancellation cutoff and no penalty tiers counts as verified. Any charge listed before that cutoff blocks Pay later.
- Live email delivery, Staging and browser checks.
