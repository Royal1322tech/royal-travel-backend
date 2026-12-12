# Project status

## Staging B2B realtime preparation — 2026-12-08

- Local branch `feat/staging-reverb-runtime` is based on `3e5d3fe67bc6a80891af9cd2c63b27cb5857caf6`, verified against fetched main and both active backend images. Live API health 200 and website-origin auth OPTIONS 204. No Reverb/worker process or configured Reverb credentials. Broadcaster defaults to null, Redis default and broadcasts ready/delayed/reserved counts all zero at inspection.
- Prepared two release-pinned services, a private-only TLS route, explicit after-commit broadcasts queue, model PSR-4 location correction, credential provisioning and rollback. Existing backend CI, scheduler and data paths are preserved. [Runbook and React/Flutter contract](docs/staging-b2b-realtime.md).
- PASS on isolated PostgreSQL, Redis and Traefik 3.6. Both processes healthy, signed browser and native subscriptions, 401/403 scope denials, rejected public channels/origins/publish paths, real REST-to-worker-to-socket delivery, rollback without enqueue, offline REST and favorites. A short outage retried successfully, final broadcasts=0, failed=0 and the single default marker remained. Extended outage exhausts the bounded hint retries. Both processes exited 0 on SIGTERM.
- Focused PHPUnit 9 tests / 68 assertions passed. Checked all four image pins against stale tags, private config backup/idempotency/selective restore, and rollback to the prior image pair with API 200 and default queue intact. Final offline test image `sha256:5f5a46af534dcb191df0a46f0ff33c9817b3d24434a14d58c64aae2e2b2ccddb`. Test containers and volumes removed.
- BLOCKED pending approval: DNS is NXDOMAIN, Staging credentials are unprovisioned, public WSS / authenticated Staging E2E and client builds remain outstanding. Staging and Production were unchanged.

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

## Branded confirmation documents — 2026-12-07

- Reused the invoice renderer, registration logo records and confirmation delivery outbox. Both invoice and voucher PDFs render before the single customer mail send, for immediate and reconciled confirmations. Sent deliveries stay sent. No historical requeue.
- Added company-owned raster branding with validation, size/pixel bounds, disabled remote PDF resources and text fallback. Added GD to the PHP Docker build for PNG/WebP. Local PHP lacks GD; JPEG rendering and PNG fallback are verified. PNG/WebP verification completed in the isolated rebuilt image below.
- Added authenticated creator/company-scoped voucher JSON and A4 PDF routes. Hotel name reuses invoice HID/catalog/cache resolution. Optional address/phone are cache-only. Room type, board and hotel confirmation number are not persisted by the existing workflow and remain null. See docs/b2b-booking-documents.md.
- PASS with isolated PostgreSQL, mocked supplier and captured mail: 42 focused tests / 595 assertions, followed by 30 tests / 381 assertions after tightening the branding contract and public voucher terms. Actual branded invoice and voucher text checked for private pricing and A4 dimensions. Visual inspection confirmed aspect ratio and readable layout; adjusted invoice spacing to keep the total with its items on a single page for the fixture.
- Local changes only. No live bookings, external mail or deployment.


### Pre-release checks — PNG/WebP branding, 2026-12-07

- PASS isolated build using docker/php/Dockerfile. Image royal-branding-acceptance:png-webp-local, ID sha256:484dc821170d279a9f36f556b4da5d118da8be8c29715a8f9fb8ae5e924b76c6. Build log /tmp/royal-branding-image-build.log. PHP 8.3.37, bundled GD 2.1.0 compatible, PNG Support=true, WebP Support=true, JPEG Support=true. No Staging container restarted.
- Added real lossless PNG and WebP fixtures with transparent backgrounds. Through registration document storage and mocked confirmed booking delivery, generated invoice and voucher attachments for each format. All four PDFs contain visible raster logos, preserve the 480:140 source ratio, composite transparent edges cleanly, and render readable content on one A4 page each. Visually inspected /tmp/branding-artifacts/visual-grid.png. Individual PDFs and page renders are alongside it. No renderer defect found.
- PASS focused branding/confirmation/attachment/privacy regression on isolated PostgreSQL with captured mail and mocked RateHawk: 32 tests / 427 assertions, zero skips. Instrumented fixture render verification: 3 formats / 69 assertions. Logs /tmp/branding-artifacts/regression.log and render.log; GD output /tmp/royal-branding-gd-run.log.
- PNG/WebP blocker closed. PHP image rebuild remains part of eventual deployment. Local changes preserved; no external mail, live record changes, commit or deployment.

## B2B booking special requests — 2026-12-07

- Official RateHawk B2B Start booking process documentation verified: user.comment at booking/finish is hotel-directed, optional 1–256 characters. partner.comment is internal. Reused the existing adapter mapping. Supplier acceptance is recorded from successful Finish only; no hotel fulfillment is inferred.
- Drafts accept optional validated special_requests, persisted in existing rt_special_requests and included in draft idempotency. Nullable delivery_version excludes historical rows. Added guarded lifecycle, one linked existing Operations support ticket and one internal notification outbox for unsupported/unknown delivery. Booking Finish is never replayed to recover a comment.
- B2B booking details returns scoped special_requests; escaped Admin Booking Details, Account Review and Company Portal show text, status and EN/AR disclaimer. Details and limits are in docs/b2b-special-requests.md. The current supplier flow provides no explicit hotel acknowledgment evidence; hotel_confirmed remains false.
- PASS on isolated PostgreSQL with mocked RateHawk and captured mail in the GD-enabled PHP test image: 14 new focused tests / 107 assertions; 43 confirmation, invoice/PDF/attachment and Company Portal regression tests / 617 assertions. Covers empty/invalid/256-character text, idempotency, company access, all three rendered pages, documented payload, immediate/delayed confirmation, timeout recovery, unsupported comments, duplicate tickets/notices, ambiguous mail, historical exclusion and both attachments.
- Apply additive migration 2026_12_07_000002_add_special_request_delivery before new code. Keep scheduler running; new bookings:follow-up-special-requests executes every minute. Uses existing Royal inbox/SMTP; optional RATEHAWK_SPECIAL_REQUESTS_ENABLED defaults true. Ambiguous notifications require verified non-delivery before explicit retry.
- Existing invoice/voucher branding changes preserved. No live supplier booking or hotel delivery verification, external email, live record change or release.

### Special Requests finalization — 2026-12-07

- Reviewed only the relevant implementation and retained existing passing evidence: 14 Special Requests tests / 107 assertions and 43 confirmation, attachment/privacy and Company Portal regression tests / 617 assertions. No runtime changes or repeat test run required.
- Confirmed optional max-256 validation, user.comment mapping, immediate/delayed lifecycle, tenant scoping, escaped page output, idempotent Operations tickets/notices and absence of hotel-fulfillment claims.
- Verified additive migration success in the existing isolated migration log. Independently checked artisan list and schedule:list with networking disabled: bookings:follow-up-special-requests is registered and scheduled every minute. This verifies registration; live scheduler execution remains outside local verification.
- Finalized docs/b2b-special-requests.md with complete illustrative draft/details JSON, null/error behavior, exact permissions/path, all public and internal states, disclaimers, migration and scheduler requirements. Frontend/Flutter handoff is documented. Invoice/voucher branding work preserved.

## Contact Enquiries backend — 2026-12-07

- Added public POST /api/v1/contact-enquiries for guest and optionally authenticated visitors. Validated contact fields, independent IP limiter (5/minute), durable reference receipt, hashed unique idempotency keys and normalized request matching. Same-content later enquiries use fresh keys. No booking/company ownership is invented.
- Added private Admin Contact Enquiries list/search/status filters/details, assignment to enabled staff with view/manage grants, internal notes and status changes. Existing rt_audit_events records actor/timestamps/changes and note IDs. Message and note bodies are escaped; notes are explicitly internal. Public enquiry reads are unavailable.
- New additive migration 2026_12_07_000003_create_contact_enquiries creates rt_contact_enquiries and notes, registers contact_enquiries.view/manage and grants existing super_admin roles. Recipient uses explicit CONTACT_ENQUIRIES_NOTIFY_TO with existing Royal mail settings. Missing configuration is clearly flagged; storage success is independent of notification delivery.
- Registered contact-enquiries:notify every minute with overlap protection. Durable compare-and-set notification claims prevent duplicate sends. Safe pretransport failures retry after five minutes; ambiguous results/stale claims enter review and require verified non-delivery for explicit operator retry. Mail contains only the reference and protected Admin link.
- PASS isolated PostgreSQL/captured mail: Contact Enquiries plus Special Requests/auth-limit regression set 44 tests / 443 assertions; final focused Admin validation/notice checks 11 tests / 106 assertions. Confirmed route and scheduler registration in network-disabled container. Prior invoice/voucher tests and branding work reused and preserved.
- Contract/frontend mapping, errors, permissions, migration and scheduler requirements are in docs/contact-enquiries-api.md. Frontend still needs to replace its local preview with the POST, retain the key across retries and show the returned reference. Configure recipient and apply migration before eventual rollout. No external mail/live submission, commit or deployment.

## Combined Staging release preparation — 2026-12-07

- Release worktree /home/deploy/royal-cancel-fix, branch release/b2b-documents-requests-contact-staging. Fast-forwarded to latest origin/main 8ab7530 (PR #45); already merged cancellation fixes excluded. No merge conflict or runtime integration change.
- Combined scope is branded invoice/voucher confirmation attachments and download APIs, GD PNG/WebP support, Special Requests and Contact Enquiries. Added GD to GitHub Actions PHP test extensions so PNG/WebP regression cases execute in CI.
- Migration ordering checked: Staging already has 2026_12_07_000001; only 000002 Special Requests and 000003 Contact Enquiries are new. Existing staging-deploy.sh performs a PostgreSQL custom-format backup and new-image migrations before replacing the running application.
- Existing cron execution verified for booking reconciliation, cancellation reconciliation and invoice retries. CONTACT_ENQUIRIES_NOTIFY_TO and ROYAL_BOOKING_EMAIL are absent; only SMTP/from settings exist. No recipient is inferred from a sender address. Contact notification configuration remains a release follow-up.
- Existing isolated tests reused (GD visual PDFs, 57 Special Requests/document/portal checks and Contact/Auth focused regressions). Live QA will avoid bookings, external mail and historical replays.

- 2026-12-09 Voucher fix (branch fix/voucher-cancellation-room-board, uncommitted): one customer cancellation line (Royal deadline date only while in the future; non-refundable/charges/verify wording) shared by the confirmation email and voucher PDF, evaluated with the supplier cost; room type and board stored at draft time (migration 2026_12_09_000001, additive nullable rt_hotel_booking_details columns). Details in docs/b2b-booking-documents.md. Hotel confirmation number lookup remains a follow-up.
- 2026-12-09 Company Portal employees: accepted current behaviour (8834774): the owner sets the password and the employee can sign in immediately. Employee email ownership is unverified; an invitation (set-password link that verifies the email) is a separate follow-up required before production.
- 2026-12-09 Cancellation email (branch fix/cancellation-email-type): the customer "Booking cancelled" email now states the cancellation type (free of charge / non-refundable / charges applied / contact Royal when unverified) and shows "Free cancellation until 6 Dec 2026" for free cancellation only instead of the raw ISO "(UTC)" deadline. No refund amount; refund, wallet, ledger, invoice and sending logic unchanged.
- 2026-12-09 Booking hotel name (branch fix/booking-hotel-name): nullable rt_hotel_booking_details.hotel_name captured at draft time (B2B and Admin) from the local hotel list or cached hotel content, with no supplier call; the cancellation email, invoice and voucher use it first and fall back to the existing lookup for older bookings. No backfill. Hotels never loaded before booking still have no name.
- 2026-12-09 RateHawk notification email (branch fix/ratehawk-notification-email): RateHawk user.email is now only RATEHAWK_NOTIFICATION_EMAIL (Royal-owned mailbox) in both B2B and Admin flows; booking stops with 503 when it is unset (no fallback). RATEHAWK_NOTIFICATION_EMAIL MUST be set in the staging env BEFORE deploy, otherwise every booking confirmation returns 503. The hotel/RateHawk can no longer email the guest directly; Royal must forward anything they send. Royal's own emails still go to the stored contact email.

## CI repair and Staging release — 2026-12-12
- Based on main 85487ea; Staging baseline 3288a52. Reproduced 2 failures on unchanged main. Restored Company Portal Markup link and made sidebar route/permission assertions whitespace-independent. Focused 15 tests/254 assertions pass. Preserve merged Admin presentation changes.
- Pending bank-transfer mock migrations are additive; feature stays disabled (flag absent). No default/business queue consumer or financial operation is enabled.
- Handoff: docs/latest-backend-integration-handoff.md. Full CI/build and deployment evidence pending.

## Admin bank-account separation — 2026-12-12
- Root cause: both metadata-only bank management routes called the Sandbox wallet-topup gate. Replaced only those closures with BankAccountController under unchanged bank_accounts.manage/Admin authentication, validation and USD behavior. Existing rt_admin_audit_logs now records actor, target and changed field names transactionally, excluding bank identifiers.
- BANK_TOPUP_MOCK_ENABLED stays false. Submission/review routes keep their gates; instructions/review service entry points also enforce the gate. Bank page explains disabled financial operations and navigation marks Wallet Top-up Requests unavailable. No API contract or migration change.
- PASS on isolated PostgreSQL with synthetic data: 9 tests /115 assertions, including authorized/unauthorized/wrong-portal access, validation/escaping, audit history, disabled B2B submit/admin approval/direct-service calls, unchanged finance account/ledger/booking records and no dispatched jobs. Staging release approved; no live bank data edits or financial operations. Local files include BankAccountController and BankAccountManagementTest plus bank routes/service/views; earlier uncommitted handoff work preserved.

## PR57 shelved; PR56 and PR55 retained — 2026-12-12

- Verified #56 merged as a589ff94bd543fa86e5d355d2d4038fb45fb8e9f and #57 merged as a86fd8fd6d8d1aaefc648c5358ef6b4b98d4f51f. Staging still ran #56 across PHP/Nginx/Reverb/worker because #57 deployment failed before rollout. No prior revert was present on main.
- Preserved the complete #57 merge on remote archive/b2b-bank-transfer-funding-pr57 at a86fd8fd6d8d1aaefc648c5358ef6b4b98d4f51f before applying a mainline-parent revert of #57 only. No reset, force push or history rewrite.
- Before this status note, the entire resulting tree matched #56 exactly. Therefore #56 bank metadata management, permissions/audit, independent mock gate and focused tests, together with all #55 Markup/sidebar fixes and earlier features, are retained.
- #57 migration was never applied (zero matching migrations rows; funding event table absent). No down migration, record/receipt edit, financial operation or notification replay is needed. Funding stays unavailable and the existing mock defaults false.
- Corrective release will use the existing Staging workflow. Full CI and final deployment evidence pending. The failed #57 run will not be retried.
- Focused retention verification PASS on isolated PostgreSQL: 20 tests /305 assertions for Admin bank management, permission/sidebar contracts and Company Portal navigation.
