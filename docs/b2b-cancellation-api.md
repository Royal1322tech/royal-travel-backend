# Royal B2B hotel cancellation API

Base path is `/api/v1/b2b/bookings/{booking}`. Bearer authentication, booking ownership and `bookings.view` are required for all calls. POST `/cancel` also requires `bookings.cancel`. All successful replies use the `data` envelope. Amounts are integer minor units. Wallet settlement currently supports verified USD agency wallet captures in RateHawk Sandbox.

| Method and path | Success | Semantics |
| --- | --- | --- |
| GET `/cancellation-policy` | 200 | Evaluate current saved terms. |
| POST `/cancellation-preview` | 200 | Revalidate terms with the provider and return a fresh acceptance token. No body required. |
| POST `/cancel` | 202 | Submit the terms shown in the last preview. An existing request is returned on replay. The same call records renewed acceptance when the request is `awaiting_acceptance`. |
| GET `/cancellation-status` | 200 | Return the latest cancellation or `data: null`. |

Policy and preview fields:

- `verified` boolean, `booking_status` string, `currency` ISO code, `type` one of `free_cancellation`, `conditional`, `partial_refund`, `non_refundable`, `unavailable`.
- `free_cancellation_until` Royal UTC ISO timestamp or null, `timezone` is `UTC`, `is_refundable` boolean or null, `message` displayable terms.
- `paid_cents`, `estimated_cancellation_charge_cents`, `estimated_refund_cents` are integers or null. A null estimate is unresolved. The free-case estimate is the full agency wallet capture, subject to verified supplier eligibility and the booking’s wallet policy.
- `can_request_cancellation`, `requires_admin_approval` booleans. `preview_token` is an opaque 64-character acceptance token.

POST body:

```json
{
  "reason": "Plans changed",
  "preview_token": "<token from preview>",
  "accept_cancellation_terms": true,
  "accept_non_refundable": true
}
```

Include `accept_non_refundable` for `non_refundable` terms only. If a valid request changes to `awaiting_acceptance`, or submission returns 409 due to updated terms, re-preview, show the current terms and collect renewed acceptance. 422 indicates invalid inputs. 503 indicates terms could not be verified and can be previewed again. The existing permission and not-found errors still apply.

Submission/status fields:

- `id`, `status`, `type`, `currency`, `created_at`, `completed_at`, `free_cancellation_until`.
- `status` for new requests is `pending_admin`, `awaiting_acceptance`, `pending_supplier`, `manual_review`, `rejected`, or `cancelled`. The admin approval event is audited separately when the request advances to supplier submission. Historical status values may still be returned.
- `refund_status` is `pending`, `pending_review`, `not_required`, `full_approved`, `partial_approved`, `rejected`, `processing`, `completed`, `failed`, or a historical value. A rejected cancellation has a null refund status. `not_required` means the supplier confirmed a zero refund on non-refundable terms.
- For new selling-price bookings and requests, accepted free cancellation qualifies for automatic settlement when the supplier confirms cancellation, charges zero and returns the full verified supplier cost in the booking currency. The issued selling total, wallet capture and amount recorded at acceptance must match. The full wallet capture moves through `full_approved` and `processing` to `completed` after the credit. Historical bookings and requests, and unexpected amounts, keep Finance review. A failed settlement exposes `failed` and `next_action = royal_refund_recovery`.
- `estimated_charge_cents`, `estimated_refund_cents`, `approved_refund_cents`, `settled_refund_cents` are nullable integers. `refund_cents` retains the historical value for old requests and is the approved amount on the reviewed workflow. `refund_destination` is `agency_wallet`.

- `next_action` is nullable. `royal_cancellation_review` means Royal must approve a request or resolve an unconfirmed dispatch. `accept_updated_terms` requires a new preview and acceptance. `royal_refund_review` means the company wallet refund needs Royal Finance review. `royal_refund_recovery` means a failed wallet settlement needs Royal Finance intervention.
- Unconfirmed dispatches are polled automatically. After 15 minutes without a verified outcome, they move to `manual_review`. An authorized Royal admin can run a read-only supplier status check. Pending or ambiguous outcomes never cause automatic redispatch.

Wallet charge (**changed 2026-12-07**): for drafts created from this release, the agency wallet reserves and captures the final customer selling price, which is the draft's `customer_total` including Royal and company markups; the draft's `agency_purchase_price` remains informational for the agency. Drafts created before this release keep their original capture. A refund never exceeds the original capture. No request or response field was added or removed.

The booking contact receives one final cancellation outcome. A positive wallet refund queues this email after settlement. A verified non-refundable cancellation or declined cancellation request can be communicated directly. A material revision requiring fresh acceptance queues a separate actionable notice. Emails use the issued customer selling total. Agency wallet credits and Finance decisions establish no end-customer payout amount. Royal staff receive review notifications and daily reminders.

The invoice's original issued amount is unchanged. For cancelled invoices, `data.cancellation` has `status`, `customer_cancellation_charge` and `customer_refund_amount`. Customer amounts are null until explicitly recorded. The authorized cancellation status and finance views provide agency wallet settlement details.
