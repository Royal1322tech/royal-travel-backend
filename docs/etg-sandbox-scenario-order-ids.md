# ETG Sandbox scenario order IDs

For ETG-09, an internal certification operator can select a scenario on the existing B2B hotel confirmation endpoint. Each fresh booking gets a server-generated supplier UUID with the selected suffix. The booking ID used by clients stays the same.

## Operator setup

Set `RATEHAWK_CERTIFICATION_SCENARIOS=true` (default `false`) and `RATEHAWK_CERTIFICATION_OPERATOR_IDS` to a comma-separated allowlist of internal operators’ numeric Royal user IDs (default empty). Each operator needs an authenticated company-scoped B2B token, approved membership, and `bookings.create` permission. Refresh Laravel's configuration cache if used.

The regular confirmation prerequisites apply, including `RATEHAWK_ENV=sandbox`, `RATEHAWK_ALLOW_SANDBOX_FINISH=true`, the canonical `https://api-sandbox.ratehawk.com` endpoint, Sandbox credentials (`RATEHAWK_KEY_ID`, `RATEHAWK_API_KEY`), and the configured Royal `RATEHAWK_NOTIFICATION_EMAIL`. Use a draft created from a verified Sandbox offer.

## Select a scenario

Follow search, room selection, prebook and idempotent draft creation as usual. On the first `POST /api/v1/b2b/bookings/{booking}/confirm`, send one of these JSON bodies with the existing bearer token.

| Scenario | Confirmation body |
|---|---|
| Unknown followed by success | `{"accept_price":true,"certification_scenario":"unknown_success"}` |
| Unknown followed by sold out | `{"accept_price":true,"certification_scenario":"unknown_soldout"}` |
| Unknown followed by booking time limit | `{"accept_price":true,"certification_scenario":"unknown_book_limit"}` |

Omit `certification_scenario` for ordinary bookings. A retry may omit the field and will reuse the persisted supplier ID. Selecting a different scenario after attempt creation returns HTTP 409. Use a fresh draft for each different case. Invalid values or explicit supplier IDs return 422 on an authorized request. Disabled or unauthorized scenario selection returns 403.

Disable the scenario flag after use. This stops new selections. Reconciliation and applicable cancellation can still use existing references in verified Sandbox. React and Flutter use their current confirmation request without changes.

ETG-05 supplies identifiers only. Polling, timeout and retry behavior is tracked separately in PR #74 (ETG-03). Actual certification outcomes require ETG-09. [ETG certification cases](https://docs.emergingtravel.com/docs/certification/) · [ETG Sandbox](https://docs.emergingtravel.com/docs/fundamentals/sandbox/)
