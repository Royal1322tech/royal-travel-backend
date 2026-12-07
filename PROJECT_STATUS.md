# Project status

## Booking confirmation invoice PDF

- The customer confirmation email attaches the official Dompdf invoice. The invoice API and email share the reader and A4 Blade template. Only customer-facing prices are included.
- The existing after-commit confirmation path covers immediate confirmation and scheduled RateHawk reconciliation. The existing delivery claim prevents duplicates.
- The Laravel scheduler retries pending pre-transport failures after five minutes. Ambiguous SMTP outcomes go to review. After the provider confirms non-delivery, an operator can run `php artisan bookings:deliver-pending-invoices --retry-reviewed=<booking-uuid> --verified-not-delivered`.
- Deployment requires a backend image rebuild using the updated Composer lockfile and the existing Laravel scheduler. No new migration or mail configuration. The change applies to new confirmations and pending deliveries.

- Release verification before merge: 25 focused tests, 326 assertions passed using sandbox supplier mocks and in-memory mail. Staging release approved.

- Staging verified after [PR #39](https://github.com/Royal1322tech/royal-travel-backend/pull/39) and [Staging Deploy](https://github.com/Royal1322tech/royal-travel-backend/actions/runs/47105707615). PHP and nginx run `5b6f3c8d43d9946c308c789eb0895463589e3234`. API health returned 200, Dompdf v3.1.6 is installed, and the active scheduler has both reconciliation and invoice retry entries.

- 2026-12-05 Staging incident, booking `HTL-6JTH3E8VNT52LQC4`: the booking contact, customer record, and invoice delivery snapshot all agree on a recipient different from the reported inbox. Laravel recorded the invoice email as `sent` at 13:57:03 UTC, one second after confirmation. No matching application mail error was found and inbox placement or bounce was not independently verified. Scheduler logs show the invoice retry command completing. The delivery row tracks current state, not per-attempt history. No code change or resend was needed for diagnosis. Recovery requires verifying the intended recipient and approval for a targeted correction to the recipient and delivery of the already-issued PDF.

## Reviewed B2B cancellations — 2026-12-06

- RateHawk tiers determine terms after the inclusive Royal cutoff. Supplier deadlines, penalties, and original rules stay internal. Changed terms require fresh acceptance. Supplier confirmation changes booking status; wallet settlement requires an explicitly approved amount.
- New cancellation events are audited along with mail outbox states. The existing sandbox reconciliation command handles confirmation, approved settlement, and mail. For ambiguous mail, verify non-delivery before using `royal:reconcile-cancellations --retry-mail=<event-id> --verified-not-delivered`.
- Company Portal, admin booking/account review, invoice adjustment and B2B API use the same cancellation/refund records. API contract is in `docs/b2b-cancellation-api.md`.
- Apply the additive migration before enabling the release. Preserve completed refunds. Old pending or manual cases can be verified by finance; no historical wallet credits are replayed. Markup allocation, non-USD wallet settlement, and end-customer payouts remain outside automatic calculations.

- Focused verification: 43 tests, 658 assertions passed against temporary PostgreSQL with mocked Sandbox provider and in-memory mail. Blade compiled successfully.

- Final acceptance review: reused 43 tests / 658 assertions. Added focused coverage for the separate RateHawk search/prebook penalty shape, all ten requested notification subjects across the existing scenarios, and the cached hotel-name fallback. The focused reruns passed (4 tests / 89 assertions and 1 test / 19 assertions). Refund adjustment and rejection reasons are also enforced in the service. Supplier rules and settled values remain separate.
- Remaining acceptance limits: markup allocation and currency conversion are unresolved. No live Staging, SMTP, or parallel-worker stress test was performed.

- Pre-release verification: the configured Staging SMTP transport accepted all ten synthetic TEST notices sent to the authorized test mailbox. Recipient, subject, and rendered customer fields were checked before sending. No live booking, cancellation, refund, or loyalty operation was created; inbox placement was not measured.
- Two-worker PostgreSQL contention test passed (1 test, 45 assertions). Observed both workers blocked on each contested row. Verified one provider cancellation, one refund credit, one notification, and one loyalty reversal equal to the original award after repeated reconciliation. No production code change was required.
- Release remains local. The additive migration passed on a new database. Retain the existing Laravel cron and `royal:reconcile-cancellations` schedule. Mail in review requires confirmed non-delivery before using `--retry-mail=<event-id> --verified-not-delivered`. The API contract is unchanged from the reviewed local specification.

- Staging verified after [PR #40](https://github.com/Royal1322tech/royal-travel-backend/pull/40) and [Staging Deploy](https://github.com/Royal1322tech/royal-travel-backend/actions/runs/47642504327). PHP and nginx run `8f839100f598530da2cb59904604fb206e99b04a`; API health returned 200. The reviewed cancellation migration ran in batch 15. Deployed routes and seeded admin grants were confirmed. The existing cron completed cancellation reconciliation (including notification retry polling) at 11:18:02 UTC after the new PHP container started. No additional booking or test mail was triggered.

## B2B password recovery

- Implemented locally. JSON forgot/reset routes use a separate Laravel broker with hashed, company-bound 30-minute tokens and atomic redemption. Verified owners and employees with active, approved memberships can recover. A successful reset revokes Sanctum tokens, rotates remember credentials, and invalidates prior web sessions.
- PASS on disposable PostgreSQL with mocked mail: 41 tests and 552 assertions, including two concurrent redemption requests blocked on the same row, only one successful reset, and existing Blade invitation, login, registration and OTP regressions. The additive migration and expired-token cleanup command ran successfully.
- Release requires migration `2026_12_06_000002_add_b2b_password_recovery`, a trusted HTTPS `B2B_PASSWORD_RESET_URL` in the server environment, existing Royal SMTP and Laravel scheduler, and a frontend reset page that reads and removes the link fragment. Live SMTP and deployment remain unverified. Portal-created employees without verified email remain ineligible.
- Staging reset URL configured as `https://staging.royalis.tech/reset-password`. The running web build serves the route, but its form still needs fragment parsing and API submission. Backend-only release uses the existing Staging Deploy workflow. Live mail verification remains deferred.
- Staging verified after [PR #41](https://github.com/Royal1322tech/royal-travel-backend/pull/41) and [Staging Deploy](https://github.com/Royal1322tech/royal-travel-backend/actions/runs/47647975227). PHP and Nginx run `07d2b0f918a01cfd975d422aefc80121059df30e`. Health returned 200, recovery migration ran in batch 16, and the midnight cleanup passed a targeted scheduler run. Synthetic nonexistent-account requests verified generic 202/422 responses and 429 with Retry-After at both account limits. No email was sent and no password was reset.

## Customer invoice financial privacy

- Local fix based on main through PR #41. Removed agency wallet refund status and settled cents from the invoice payload and shared PDF template. Customer cancellation charge and refund remain nullable and are shown only when explicitly supplied. Original invoice totals and authorized booking and finance views are preserved.
- PASS on isolated PostgreSQL with mocked supplier and mail: 36 tests, 569 assertions. Extracted text from eight generated PDFs, including the actual captured confirmation attachment and API download. Their text matched. Cancelled PDFs were identical across pending, approved and settled agency wallet refunds, and explicit zero and positive customer amounts rendered correctly.
- No migration, environment change or frontend deployment required. Backend release awaits approval.

## B2B cancellation recovery and financial visibility

- Based on main through PR #43. Read-only Staging checks confirmed two non-refundable requests awaiting Royal approval and two supplier-confirmed free cancellations with positive supplier amounts awaiting Finance approval. Cron was running. No exact USD 150/120 record was located.
- Added safe recovery for ambiguous supplier dispatches, durable supplier denial handling, independent approved-refund scheduling, clearer authorized finance views and customer status guidance. Customer notices now use issued selling totals and exclude agency-only amounts, including on retries of previously queued messages. PR #42 invoice privacy remains in place.
- PASS on isolated PostgreSQL with mocked Sandbox and mail: 16 focused tests / 429 assertions, plus two-worker execution and loyalty verification (1 test / 45 assertions). No migration, Staging data modification, or external test email. Approved for backend-only Staging release through the existing pipeline.

## Selling-price wallet and cancellation acceptance — 2026-12-07

- Reviewed the uncommitted backend diff against PR #44 (`5765531`). New drafts reserve/capture the issued selling total. Supplier deposit, agency purchase, markups and the agency-purchase loyalty basis remain distinct. The independent $50/$70 fixture rejects $69.99, holds/captures $70, earns two points and restores $70 on eligible free cancellation.
- Corrected automatic refunds to require new booking/request provenance, zero supplier charge, exact full supplier refund in currency and matching original capture/issued total. Historical requests, contradictory amounts and partial refunds require Finance review. Automatic ledger entries have a system actor (null), with requester and approval rule recorded separately. Finance must decide how to settle retained company markup and allocate it on partial refunds.
- Customer notices no longer infer a payout from a wallet credit. Each material revision can request acceptance. One final customer outcome, internal review notices and retries are independently audited. Preserved ambiguous historical mail states. See `docs/b2b-cancellation-api.md`. Existing API field names and routes are unchanged.
- Local evidence: 72 focused tests / 1,058 assertions, a separate PostgreSQL two-worker race / 49 assertions and two strengthened wallet/privacy checks / 57 assertions. Parsed emailed, downloaded confirmed and downloaded cancelled PDFs: all showed USD 70.00 with no private pricing. Captured mail and mocked RateHawk only.
- Original evidence reconciliation: 52 focused executions / 874 assertions before fixes. The race failed on a newly migrated DB until its loyalty-rule date was deterministic; the original settlement race also ran after settlement. Baseline lists 427 cases, with six original additions yielding 433. Reproduced the unrelated support-ticket assertion on unchanged main with equal timestamps and a sequential scan; the default single-test run passed. No full-suite rerun.
- Ready for Staging sandbox verification after the new additive migration `2026_12_07_000001_mark_selling_price_wallet_bookings` and coordinated worker/application rollout. No historical backfill. Keep the existing reconciliation schedule running. No external delivery or release performed.
