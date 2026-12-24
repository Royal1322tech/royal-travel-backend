# Royal Travel — Bus Transportation API v1 (local QA implementation)
**Date:** 24 December 2026. Requires the 2026-12-22 transportation foundation and 2026-12-24 commercial workflow patch. Source-only implementation; PHP/PostgreSQL runtime tests must be performed on the local QA database before enabling payment.

## Authentication and flags
Prefix `/api/v1/b2b/transportation/bus`; existing B2B Sanctum bearer token, company context, Accept: application/json. Read: bookings.view; writes: bookings.create. All success responses wrap `{"data": ...}`. Scope: creating employee and company. No B2C checkout is introduced. Admin can configure with the customer feature disabled. `TRANSPORTATION_BUS_ENABLED=true` enables B2B endpoints. `TRANSPORTATION_BUS_WALLET_ENABLED=true` enables wallet QA checkout in non-production only; card is always unavailable until a real verified server-side gateway integration is supplied. Bank receipt reuses the current sandbox-only mock bank top-up gate. Never expose GOOGLE_MAPS_ROUTES_API_KEY. Use server timestamps ISO 8601 seconds + numeric timezone offset (e.g. 2027-01-17T09:00:00+02:00). Admin schedules in UTC.

## Actual endpoint map (15)
| Method | Relative endpoint | Purpose |
|---|---|---|
| GET | /options | Dynamic config, coverage, packages, limits, lead policy |
| POST | /charter/search | Candidate buses, estimated prices |
| POST | /seat/search | Scheduled departures and boarding/alighting pairs |
| POST | /charter/requests | Submit private charter enquiry |
| POST | /seat/requests | Submit seat enquiry, selected trip or manual |
| GET | /requests | Paginated owned enquiries; optional mode=charter or seat |
| GET | /requests/{request_uuid} | Journey, contact, quotes, hold, payment references |
| GET | /requests/{request_uuid}/quotations | Quote versions |
| POST | /quotations/{quote_uuid}/accept | Accept exact final amount and reserve resources |
| POST | /quotations/{quote_uuid}/reject | Reject selectable quote |
| GET | /requests/{request_uuid}/payment-options | USD wallet balance, accepted amount and supported methods |
| POST | /requests/{request_uuid}/pay | Atomic wallet payment and core transport booking |
| POST | /requests/{request_uuid}/bank-transfer | Create linked **wallet top-up**, not a hotel booking transfer |
| POST | /requests/{request_uuid}/cancel | Cancel unpaid enquiry or request paid cancellation |
| GET | /requests/{request_uuid}/voucher | Verified customer voucher data (JSON, not PDF/tax invoice) |

Read and write throttle respectively 60 and 10 per minute per middleware configuration. Handle 401/403/404/409/422/429/503. 503 `TRANSPORTATION_BUS_DISABLED` or `CARD_GATEWAY_NOT_CONFIGURED`/wallet disabled. Avoid mocks for live results.

## GET options
`data.modes`: charter, seat. `charter_types`: duration, one_way, round_trip, multi_city. `currencies`: USD, EGP, SAR. `packages` active bus-specific rows: id,name_en,name_ar,duration_type,duration_minutes,min_duration_minutes,max_duration_minutes. `coverage_cities`: country_code,city. `vehicle_categories`: bus/minibus category records. `booking_policy[charter|seat]`: minimum_lead_minutes and earliest_pickup_at. `max_buses` 10, `max_stops` 20 for scheduled routes, `max_seats` 100 for shared requests. Charter multi_city uses existing JourneyInput max_stops (10). Values are server-owned. Default charter lead 24 hours; seat lead 2 hours (admin editable). Reject invalid lead with HTTP 422, code BOOKING_TOO_SOON and authoritative earliest pickup. No enquiry created.

## Private Charter search and submit
POST /charter/search payload:
```json
{
 "charter_type":"duration",
 "country_code":"EG","city":"tanta",
 "package_id":"<real bus package UUID>",
 "pickup_location":{"address":"Tanta hotel"},
 "dropoff_location":{"address":"Tanta hotel"},
 "pickup_at":"2027-01-17T09:00:00+02:00",
 "passengers":30,"luggage":15,"bus_count":1,"currency":"EGP"
}
```
Fixed duration: backend calculates end; optionally send end_at only if equal. Flexible/custom require end_at within bounds. Minimum whole-minute duration, max 30 days. No package is seeded. For point-to-point use charter_type one_way/round_trip/multi_city, same `trips` or `stops` schema as existing chauffeur service, and REQUIRED explicit `end_at` after last departure/arrival. Omit package_id. Example one-way:
```json
{
 "charter_type":"one_way","country_code":"EG","city":"tanta",
 "trips":[{"sequence":1,"from":{"address":"Tanta"},"to":{"address":"Cairo"},"departure_at":"2027-01-17T09:00:00+02:00"}],
 "end_at":"2027-01-17T13:00:00+02:00","passengers":30,"luggage":10,"bus_count":1,"currency":"EGP"
}
```
Round trip exactly two trips, multiple city ordered stops, no trips array for multi_city. The charter occupies the *whole requested period* even between legs (unlike point-to-point car service). Server estimates road distance from actual Google Place IDs or coordinates via existing Routes API. Address-only requests allowed for manual quotation.

Response data: vehicles[] with id, brand, model, year, seats, luggage_capacity, air_conditioning, category_code/en/ar, amenities[], availability=subject_to_confirmation, price{amount_minor|null,reason,currency,price_type=estimated,unit=bus}; total_matches, scan_limited, route_estimate|null, pickup_at,end_at,price_is_final=false,custom_request_allowed. Cap eligible candidate scan 250. For multiple buses, each candidate is one physical bus; no guaranteed group combination until admin assigns exactly bus_count distinct buses and distinct eligible drivers, with sufficient combined seats and luggage. Price per vehicle, not a full group total. Vehicle-level then provider-level applicable pricing, manual override, optional min/max km, per-package then hourly then daily for duration; per-km for point-to-point. Missing/failed pricing null, never zero.

POST /charter/requests: same payload plus common request fields below and optional vehicle_ids[] (preferred alternatives only; may be empty). No hold until quote accepted.

## Shared Seat search and submit
POST /seat/search:
```json
{
 "country_code":"EG","from_city":"Tanta","to_city":"Alexandria",
 "pickup_at":"2027-01-17T09:00:00+02:00",
 "latest_pickup_at":"2027-01-17T15:00:00+02:00",
 "passengers":1,"luggage":1,"currency":"EGP"
}
```
Optional exact from_address/to_address matching scheduled station; omit for any station in requested city. latest_pickup_at defaults to pickup +6h, max 24h search window. Search based on actual boarding time, not departure from first route stop. Only active scheduled bus and driver with valid documents, coverage and capacity. No geographic detour inference. If requested address does not match a station, use manual enquiry; admin may offer an alternative station with actual address/times, customer approves explicitly. Departure is not a physical bus inventory row duplicated per passenger.

Response `data.departures[]`:
```json
{
 "departure_id":"<UUID>",
 "vehicle":{"id":"<UUID>","brand":"Coach","model":"Example","seats":50,"luggage_capacity":50,"amenities":["wifi"]},
 "from_seq":2,"to_seq":4,
 "from":{"sequence":2,"city":"Tanta","address":"Actual station","arrival_at":"...","departure_at":"..."},
 "to":{"sequence":4,"city":"Alexandria","address":"Actual station","arrival_at":"...","departure_at":null},
 "available_seats":18,"capacity":50,
 "price":{"unit_minor":35000,"amount_minor":35000,"currency":"EGP","price_type":"estimated","reason":null},
 "availability":"subject_to_confirmation"
}
```
Availability = capacity minus maximum occupied seats on ANY traversed segment (and luggage checked across segments); expired holds excluded. No seat number map. Fare defined for exact boarding/alighting pair and currency; no automatic fare if missing. Request may be manual. Use departure ID and both sequence values for a selected departure.

POST /seat/requests: same journey fields + common fields + `departure_id, from_seq, to_seq` for a selected route; omit all three for manual seat matching. Require passenger_details for each passenger. Admin still explicitly assigns a trip and sends quote, even when a scheduled fare is configured. API does not create a paid reservation on search or submit.

## Common request fields
```json
{
 "request_key":"<unique client UUID>",
 "contact_name":"QA contact",
 "contact_phone":"+201000000000",
 "contact_email":"contact@example.test",
 "notes":"Optional",
 "passenger_details":[{"full_name":"QA Passenger","phone":"+201000000000"}]
}
```
For charter, passenger_details optional; if supplied, count must equal passengers. Shared seat requires count equal passengers. Exact same body + request_key retry returns existing record; changed body -> 409. Submission returns 201 pending_review. No deposit. Do not send client-calculated financial fields. Admin can substitute a bus/driver or match a different station consistent with requested cities and time range.

## Quotes, acceptance, payment
GET /requests or /requests/{id}: id, request_no, mode, status, currency, journey, passengers, luggage, bus_count, accepted_quote_id, wallet_currency=USD, wallet_amount_minor, hold_expires_at, booking_id, refund_minor (USD), created_at. Detailed adds contact, passenger_details, quotations, cancellation_policy, bank_transfers, booking_no when paid. Laravel paginator nested under data for list. Quotes: id,status,currency,total_minor,allocation,terms,expires_at,cancellation_policy{free_cancel_minutes,late_refund_percent}. Charter allocation has vehicles[] public snapshots, pickup_at/end_at. Seat allocation has departure_id/from_seq/to_seq, exact stations, pickup_at/end_at, vehicle snapshot. Do not expose driver IDs, supplier costs or private documents. All monetary amounts integer minor units.

POST /quotations/{quote_uuid}/accept:
```json
{"accepted_total_minor":35000,"currency":"EGP"}
```
Acceptance locks real resources, creates temporary holds and freezes USD wallet amount using configured commercial FX, rounded half-up to USD cents. For USD unchanged. Quote terms and cancellation policy frozen from sent quote. An accepted quote returns awaiting_payment, actual hold_expires_at, wallet_amount_minor. Hold capped by quote expiry and minimum lead time; no charge yet. Another customer may get 409 if capacity changed. Expired holds do not count; new admin quotation needed. Only one current quote (new revisions supersede sent versions). POST reject requires no body.

GET payment-options: status, wallet_currency, wallet_amount_minor, wallet_available_minor, hold_expires_at, methods.wallet.available, methods.bank_transfer.available/mode, methods.card.available/reason. Always display the final offered local amount and actual locked wallet debit USD. Core transport booking + price snapshot use USD (same ledger model as hotels); bus request/quote retain original local amount and FX. Existing hotel checkout quote table enforces USD->display forward equality, so bus local-to-USD snapshot is stored in rt_bus_requests instead; use bus endpoints for authoritative local quote display.

POST /requests/{id}/pay:
```json
{"method":"wallet","accepted_wallet_minor":1000}
```
Only after acceptance and enabled QA flag, recheck actual resources and hold, available wallet balance (not credit), create core order + transport booking + approved USD price snapshot + charter assignments or reserved seat conversion and existing captured financial reservation/ledger in one transaction. Idempotent for confirmed same ID/amount. Insufficient funds or conflict rolls back; never use hotel confirmation endpoints. Card method always 503 CARD_GATEWAY_NOT_CONFIGURED in this source version; no card collection, mock success or browser paid flag. Need real provider API/webhook credentials/config and separate verified integration before enabling card or production wallet.

## Bank transfer (existing sandbox flow)
1. GET /api/v1/b2b/wallet-topups/bank-accounts?currency=EGP.
2. POST /api/v1/b2b/transportation/bus/requests/{id}/bank-transfer:
```json
{"bank_account_id":1,"currency":"EGP","request_key":"<unique key>"}
```
Server calculates transfer amount from locked USD wallet debit using current FX (rounded up to cover required credit). Returns topup id, bank_snapshot, reference, amount_cents, currency, wallet_credit_cents, expires_at, status, request. No hotel booking_id; actual topup ID linked in rt_bus_bank_topups. Use backend returned amount only.
3. POST /api/v1/b2b/wallet-topups/{topup_id}/submit multipart receipt (JPG/PNG/WEBP up to 5MB) plus accept_price=1.
4. GET /api/v1/b2b/wallet-topups/{topup_id} to poll. Existing admin review in /admin/wallet-topups credits wallet once if approved. No automatic bus debit on approval. Customer explicitly pays via bus /pay when hold still valid; expired hold requires new quote, credited funds remain in wallet. Bank top-up sandbox feature must be enabled and RateHawk environment sandbox; do not treat mock approvals as a live bank settlement. Bank hold capped by quote expiry. No production bank/card enablement in patch.

## Cancellation and voucher
POST cancel without body. Unpaid request releases holds and cancels; paid confirmed before pickup creates cancel_requested and admin refund-permission approval required. Refund uses frozen policy and request time: 100% before free cutoff, configured % late, USD wallet only, same ledger refund reference and explicit admin actor; no external card refund. Admin cannot approve after booked pickup; manual review required. No automatic real refund. GET voucher returns booking_id/no, request_no, mode, accepted quote/allocation, passenger_details, contact_name, wallet USD paid amount and policy after verified capture and confirmed/completed core booking. Frontend can render a printable voucher. Tax invoice/PDF generation and supplier settlement are not provided.

Request statuses: pending_review, quotation_sent, awaiting_payment, hold_expired (derived), confirmed, completed, cancel_requested, cancelled, rejected. Quote statuses: sent, expired (derived), superseded, withdrawn, rejected, accepted. Scheduled departure status scheduled/cancelled; date filters and trip completion for individual paid requests. No seat numbering or automatic GPS routing of off-route addresses.

## Admin paths
- /admin/transportation/bus/charter
- /admin/transportation/bus/seat
- /admin/transportation/bus/fleet
- /admin/transportation/bus/routes
- /admin/transportation/bus/departures and /departures/{uuid} (fares, segment availability, manifest)
- /admin/transportation/bus/settings
- /admin/transportation/bus/requests/{uuid} (quote, reject, activity, complete, cancellation review)
- Existing Transportation Vehicles/Drivers onboarding and commercial Availability Calendar remain. Bus departure and charter holds use shared commercial blocks; charter converts to core assignments after wallet capture, shared seats never generate per-passenger physical assignments.
- Admin permissions: transportation.bus.view, manage, settings, refund; migration grants super_admin. Admin forms times in UTC. Routes are immutable templates after creation; make a new route/departure to change it. A departure with active holds/confirmed passengers cannot be cancelled until those are resolved.

## Limitations / required QA
Actual PHP, PostgreSQL and Laravel tests not executable in assistant environment. Run syntax/Blade/cache/route/migration and dedicated test database checks; inspect payment and refund results before any staging deployment. Current patch creates B2B bus API, not React screens. Card gateway, live bank verification, tax invoices, B2C, supplier payouts, full dispatch reassignment, physical numbered seat maps, email/push bus notifications remain out of scope. Generic My Bookings has core transport rows; use bus-specific screens for correct local quotes and voucher, not hotel endpoints. Shared trip route uses predefined stops; no live rerouting/route ETA claims or arbitrary stop insertion into booked departures. No server changes performed.
