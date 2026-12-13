# Offline Deals — implemented local plan

Baseline: `origin/main` `240b41e` (PR59), branch `feat/offline-deals`, isolated worktree `/tmp/royal-offline-deals`. Original design baseline was older; intervening booking-contact configuration error handling retained. PR56 retained; PR57 bank funding remains shelved. No deployment, historical data changes or business provisioning.

## Approved decisions implemented

- USD contracted **net per room/night**. Sum nights × rooms, then use `HotelPricingService::quoteUsd` exactly once (Royal B2B, then company markup). Store supplier/net, agency purchase and selling components privately, final selling total for hold/capture/invoice/customer email. Package pricing excluded.
- 15-minute scoped quotes; full price/policy snapshots, accepted total/version and idempotent submission. Reject changed/expired quotes before financial mutation; honor submitted snapshots. No repricing/counteroffers. Unhonorable price -> Admin rejects/releases -> new quote.
- Pending/under-confirmation holds have **no automatic Admin response timeout**. No inventory deduction until confirmation. Pending hold is not a guaranteed room reservation.
- Confirmed cancellation always requires Royal review with verified hotel evidence. Reuse Royal policy evaluator, UTC normalization and inclusive Royal deadline (private contract cutoff minus 48 hours). Unknown penalties/allocation require explicit authorized settlement; no fabricated markup/customer refund rules. Explicit audited future-night restock only.

## Reused components / source routing

- Existing `rt_hotels`, orders/bookings/hotel details/guests/customers/price snapshots; additive nullable booking `source` (`offline` for new offline bookings, historical rows untouched).
- Existing pricing engine, `B2BWalletReservationService`, verified capture/refund ledger service, loyalty earn/reversal, notification service/after-commit Reverb hint, contact encryption, private local storage, official confirmation invoice + branded Invoice/Voucher PDF service and existing invoice retry infrastructure.
- RateHawk orchestration and cancellation have offline source guards. Existing supplier contracts stay intact. Shared read/cancellation/voucher paths dispatch offline before supplier access.

## Minimal additive schema

`2026_12_13_120000_create_offline_deals`:
- `rt_offline_properties` shares UUID with rt_hotels; kind, timezone, publication, description/contact.
- `rt_offline_photos` private generated paths/MIME; `rt_offline_rooms` property/occupancy/children maximum age.
- `rt_offline_offers` room/board, offer and stay dates, publication, all/selected company audience, policy and version.
- `rt_offline_prices` unique offer/night net cents; `rt_offline_inventory` unique room/night remaining (shared across offers).
- `rt_offline_quotes` UUID/company/user/offer/full snapshot/expiry.
- `rt_offline_bookings` booking/unique quote/idempotency fingerprint, independent fulfillment/payment/cancellation/refund, hotel reference, approval/settlement amounts, reviewer/reason, immutable snapshot, restock marker.
- `rt_offline_events` durable actor/time/action/notes/policy acceptance/evidence, notification state/retry/ambiguous-review history.
- New permission definitions only, no automatic staff grants. Down refuses destructive historical-finance removal.

## State and locking matrix

| Action | Booking / fulfillment | Finance | Inventory |
|---|---|---|---|
| Submit | pending / pending | atomic existing wallet hold | unchanged |
| Under confirmation | pending / under_confirmation | same hold | unchanged |
| Confirm + mandatory hotel reference | confirmed / confirmed | capture original hold once, loyalty + original invoice/delivery after commit | locked row per night, recheck and decrement atomically |
| Admin reject | failed / rejected | release once | unchanged |
| Customer cancels before confirmation | cancelled / cancelled | release once | unchanged |
| Confirmed customer cancellation request | stays confirmed; cancellation pending_admin_approval | refund pending_review | unchanged |
| Admin rejects cancellation | remains confirmed; cancellation rejected | not_applicable | unchanged |
| Admin verifies/approves cancellation + explicit wallet amount | cancelled; cancellation approved | zero -> completed/no credit; positive -> approved -> completed or failed, capped at verified capture | unchanged |
| Retry failed approved refund | booking unchanged | same unique booking wallet-refund reference; no second credit | unchanged |
| Authorized restock | unchanged | unchanged | all eligible booked room-nights once, reason/audit; past nights rejected atomically |

Lock order: booking/details -> existing company/finance -> ordered room-night rows. Quote/idempotency and catalog inventory-edit advisory locks complement actual PostgreSQL row locks. Immutable snapshot decouples catalog edits from submitted bookings. Held funds and stock updates roll back together on confirmation failure. Mail happens after commit and cannot repeat financial operations. Outbox claims are locked; ambiguous SMTP/expired sending claims require independently verified non-delivery before retry.

## Search and APIs

Mixed normal search collects supplier + available offline properties **before hotel-level filtering/pagination**, one cheapest matching offline offer per property. Offline IDs `offline:<property_uuid>:<offer_uuid>`, explicit source and null HID, separate offer/quote/submit routes. Company audiences checked on catalog, quotes, submission and photo access; original booking creator/company scope enforced on reads/actions/documents.

Existing region resolver has no coordinates for `region:<id>`; client supplies reference coordinates or receives explicit `location_required`/partial metadata. This is a documented contract extension, not a guessed mapping or silently complete count. Offline photos need authorized fetching. USD offline card prices are explicit; no client markup, implicit currency conversion, packages, offline favorites or new ranking logic. Offline map integration now reuses the same property-card selection/filters and source-safe property key, preserving supplier marker contracts and the map cap/counts. Region maps without a trusted point preserve 422 and include explicit location_required/partial metadata; no extra supplier calls.

Exact methods, schemas, statuses/errors and client sequence: [offline-deals-client-handoff.md](offline-deals-client-handoff.md).

## Admin / delivery

- Existing dashboard conventions/sidebar with Offline Deals catalog and Offline Bookings. Create/update property, room, offer/selected companies/policy, nightly net cost and optimistic inventory edits, validated private photos. Responsive cards/forms/tables.
- Booking Details, Account Review and Company Portal display offline states. Dedicated Admin decision/history/internal-note/financial-evidence/restock pages; permissions separate catalog, fulfillment, financial review and restock.
- Durable new-event outbox; Operations uses only explicitly configured `ROYAL_BOOKING_EMAIL`, missing configuration surfaced in Admin. B2B inbox notifications use existing deduplication and after-commit refresh signals. Customer confirmation reuses one existing mail with two company-branded PDFs. Voucher uses snapshot hotel/address/contact/room/board and required hotel reference. Financially private customer cancellation outcome after settlement; no wallet credits relabelled customer payout.
- `offline-deals:deliver` every minute, withoutOverlapping; existing invoice mail scheduler unchanged. No supplier queue, booking resume or auto timeout; no historical replay. Ambiguous email recovery requires verified non-delivery option, failed wallet settlement uses authorized Admin retry.

## Checkpoints / verification

1. Catalog, daily availability, occupancy/date/audience, one markup pipeline and source-isolated normal search.
2. Atomic hold/capture/release, immutable submitted price, Admin actions/permissions/audit and duplicate protections.
3. Policy/reacceptance, approved full/partial/zero refunds/failure recovery, explicit restock, after-commit notifications, shared invoice/voucher and client contract.

Focused feature and genuine multi-process PostgreSQL contention tests cover these checkpoints; existing supplier confirmation, cancellation/refunds, wallet reservation, Special Requests and PDF/search regressions reused/run. Exact final counts and limits in PROJECT_STATUS.md. Test database/container/Redis are isolated; mail transport captured. No live supplier/customer verification.

## Release phases / genuine decisions

Implementation is local. For a separately approved release: review diff, required CI, back up PostgreSQL, apply additive migration before new routes/scheduler, preserve private storage and existing image/GD/fonts/configuration, grant intended staff specific permissions and verify explicitly configured Operations recipient, then enable/operate catalog by business-authorized data entry. Existing scheduler continues; do not replay history or destroy schema on rollback.

No pricing blocker remains: nightly USD + snapshot honoring approved. Hotel cancellation/penalty basis must be explicitly entered from actual contracts; unresolved markup/refund allocation is reviewed with evidence, never assumed. Business must identify intended staff/recipient if not configured and confirm contracted inventory/policy before publication. Hotel remittance/payables automation, package pricing and repricing consent/counteroffers are not implemented. Frontend/Flutter work and deployed/mobile visual/live E2E QA are later phases.
