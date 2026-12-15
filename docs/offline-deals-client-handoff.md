# Offline Deals — React / Flutter contract

The existing Offline Deals endpoints are in Staging backend `2f833954fc689ffa8bf463feded067c1c28dfa8e`. The discovery and adult-only offers fixes below were tested locally against that revision and await deployment. PR57 remains shelved. Examples illustrate the contract. Authenticated Staging discovery and client E2E are unverified.

## Transport, scope and money

Base path: `/api/v1` (Staging base `https://staging-api.royalis.tech/api/v1`).
All endpoints below require `Authorization: Bearer <existing Sanctum B2B token>` and `Accept: application/json`. JSON POSTs additionally use `Content-Type: application/json`. The existing token must contain `b2b:access` and exactly one `company:<uuid>` ability; active membership/company approval and named permissions are checked. No client company ID is trusted.

Money named `*_minor` is integer **USD cents**. Offline selling prices are already marked up by the existing Royal B2B rule, then the company rule, once. Never apply client markup. Quotes are scoped to company **and user**; offline booking reads/actions/documents are scoped to their creator and company. Revoking offer visibility blocks new quotes/submissions; existing booked snapshots remain accessible to their rightful owner.

## Existing Offline Deals endpoints

| Method / path | Permission | Rate/minute | Result |
|---|---|---:|---|
| GET `/b2b/offline-properties/{property_uuid}/offers` | `hotels.view` | 30 | Available matching offer cards, `{data: []}` when stock/nightly costs/stay unavailable; missing required markup policy 503; hidden/unpublished property 404 |
| GET `/b2b/offline-photos/{photo_uuid}` | `hotels.view` | 30 | Private JPEG/PNG/WebP bytes; company audience enforced; missing file 404 |
| POST `/b2b/offline-quotes` | `bookings.create` | 20 | 200 `{data: quote}` |
| POST `/b2b/offline-bookings` | `bookings.create` | 10 | 201 `{data: booking_state}`; **Idempotency-Key required** |
| GET `/b2b/offline-bookings/{booking_uuid}` | `bookings.view` | 30 | 200 `{data: booking_state}` |

Offers query: `checkin`, `checkout` (`YYYY-MM-DD`), `residency` (2-character nationality), `guests` room array, e.g. URL-encoded `guests[0][adults]=2&guests[0][children][0]=8`. Use the same room and date bounds as quoting below. Omit the `children` query key for rooms with adults only. This now defaults to an empty list. Offers data is an array of the card shape below; it is not paginated. Read other offers here before selecting an offer. Photos require bearer authorization: Flutter downloads bytes; React uses an authenticated fetch/blob, not an unauthenticated `<img>` URL.

### Quote

```http
POST /api/v1/b2b/offline-quotes
```
```json
{
  "offer_id": "<offer-uuid>",
  "checkin": "2027-01-10",
  "checkout": "2027-01-12",
  "residency": "eg",
  "rooms": [{"adults": 2, "children": [8]}]
}
```

All fields required. Check-in today or later; checkout strictly later, maximum 60 nights. 1–9 rooms, 1–10 adults/room, 0–6 children/room, integer ages 0–17. An explicit empty `children: []` is valid. Actual room capacity/child maximum age can be lower and is enforced. Stay validity uses inclusive permitted check-in and last checkout dates; stock/cost must exist for every night `[checkin, checkout)`.

```json
{
  "data": {
    "quote_token": "<scoped-uuid>",
    "expires_at": "2027-01-01T10:15:00.000000Z",
    "checkin": "2027-01-10", "checkout": "2027-01-12",
    "rooms": [{"adults":2,"children":[8]}],
    "hotel_name":"Contracted Apartment", "room_name":"Suite", "board":"breakfast",
    "source":"offline", "property_id":"<property-uuid>", "offer_id":"<offer-uuid>",
    "total_minor":13200, "currency":"USD", "confirmation_mode":"manual",
    "free_cancellation_until":"2027-01-06T12:00:00.000000Z",
    "terms":"The explicitly entered public contract terms.", "policy_version":1
  }
}
```

Tokens expire after 15 minutes. `free_cancellation_until` may be null; it is **only the Royal deadline**, UTC. The public terms are nullable for old/incomplete data (Admin entry requires terms). No supplier/net cost, markup or private contract deadline is returned.

### Submit booking (no supplier call)

```http
POST /api/v1/b2b/offline-bookings
Idempotency-Key: offline-checkout-<random-uuid>
```
```json
{
  "quote_token":"<scoped-uuid>",
  "accepted_total_minor":13200,
  "accepted_policy_version":1,
  "customer":{"first_name":"Synthetic","last_name":"Customer","email":"qa@example.test","phone":null},
  "contact_email":"qa@example.test", "contact_phone":"+20100000000",
  "special_requests":null,
  "guests":[
    {"first_name":"First","last_name":"Adult","guest_type":"adult","room_index":0,"is_lead":true},
    {"first_name":"Second","last_name":"Adult","guest_type":"adult","room_index":0,"is_lead":false},
    {"first_name":"Child","last_name":"Guest","guest_type":"child","room_index":0,"age":8,"is_lead":false}
  ]
}
```

Use either `customer_id` (existing company-owned UUID) **or** `customer`, never both. New customer requires first/last names ≤100 characters and at least email or phone; customer email ≤254, phone ≤35. Stored booking `contact_email` and `contact_phone` are required (email ≤254, phone 5–35). These contacts drive official emails. Optional/null `special_requests` ≤256; saved for Royal Operations, never represented as hotel confirmation. Guest names required ≤100, types `adult|child`, `room_index` 0–8, required boolean `is_lead`, exactly one lead overall; child age required 0–17. Guest count/ages/distribution must exactly match quoted rooms; max 144 guest records. Unknown guest keys are not persisted.

`Idempotency-Key`: 16–100 ASCII letters/digits/underscore/hyphen. Persist and reuse the **same key + body** on network retry. Replays return the original booking with 201, even after quote expiry. A key with different content or submitting an already-used quote with a different key returns 409. Nested object key order is canonicalized; guest/room array order remains meaningful. Do not generate a new key after an uncertain submission until its outcome is checked.

Submission transaction revalidates visibility, offer version, net and selling totals; expired/changed/unavailable quotes fail without an order, company wallet hold or new customer. Once submitted, snapshots are honored despite later catalog edits. Stock is not deducted or promised by submission. Funds are reserved, **not debited**, until Royal confirms. Room availability is rechecked at confirmation. If the agreed price cannot be honored, Royal rejects/releases; the customer creates a new quote.

### Booking state (complete fields)

```json
{"data":{
  "booking_id":"<booking-uuid>","booking_no":"HTL-<reference>","source":"offline",
  "status":"pending","confirmation_state":null,"confirmed_at":null,
  "fulfillment_status":"pending","payment_status":"held",
  "cancellation_status":null,"refund_status":null,
  "approved_refund_minor":null,"settled_refund_minor":null,
  "hotel_name":"Contracted Apartment","check_in":"2027-01-10","check_out":"2027-01-12",
  "rooms_count":1,"room_name":"Suite","board":"breakfast",
  "total_minor":13200,"currency":"USD","hotel_confirmation_reference":null,
  "special_requests":null,"free_cancellation_until":"2027-01-06T12:00:00.000000Z"
}}
```

Strings nullable where shown; integer amounts preserve null versus zero; confirmed_at is ISO UTC. Non-null special request:
`{"text":"Late arrival","delivery_status":"operations_follow_up","hotel_confirmed":false,"disclaimer":"Special requests are subject to availability and hotel confirmation."}`.

| Field | Implemented values / meaning |
|---|---|
| `status` | `pending`, `confirmed`, `failed` (Royal rejected), `cancelled` |
| `fulfillment_status` | `pending`, `under_confirmation`, `confirmed`, `rejected`, `cancelled` |
| `payment_status` | `held`, `captured`, `released`; a refunded capture remains `captured`, with refund tracked independently |
| `cancellation_status` | null, `pending_admin_approval`, `approved`, `rejected`, `completed` (immediate pre-confirmation cancellation) |
| `refund_status` | null, `pending_review`, `approved`, `completed`, `failed`, `not_applicable` |

No Admin response timeout. A blocked confirmation retains its hold and shows its actionable inventory error to Admin. No positive refund can exceed the verified capture. Approved/settled refund fields refer to the **agency wallet**, not a fabricated end-customer payment; keep these in authorized B2B financial UI, never customer documents.

## Discovery changes to existing endpoints

Both GET endpoints use the existing B2B bearer token and `hotels.view`. Common query fields are `q` (trimmed, 2–100 characters), `language` (`en` default or `ar`), `limit`, and new optional `source=mixed|offline` (default `mixed`). Discovery requires a published property with at least one published offer visible to the active company. It does not check stay dates, stock, price or occupancy. Check availability through offers and quotes once the stay is selected. Responses are private and non-cacheable.

### Hotel name suggestions

`GET /api/v1/b2b/hotels/suggest?q=Carlton&language=en&limit=10` (60/minute, limit 1–10, default 10). `data` contains the existing supplier rows first in their existing order, followed by matching offline rows up to the combined limit. Use `source=offline` for a dedicated offline list, including when supplier suggestions already fill the limit. Both modes use local data. The `scope` field continues to describe supplier coverage.

```json
{
  "success": true,
  "code": "OK",
  "scope": "sandbox_known",
  "data": [{
    "source": "offline",
    "property_id": "98a72b1f-7f53-4332-a4ab-15e420448e51",
    "name": "* The Carlton Moscow",
    "address": null,
    "city": null,
    "country_code": null,
    "latitude": 55.7574662,
    "longitude": 37.6130731
  }]
}
```

`property_id` is a UUID string. `name` is a display string. `address`, `city` and `country_code` are strings or null. Coordinates are numbers or null and identify the property's point. Supplier rows keep their existing numeric `hid` and fields. Offline rows carry no `hid` or destination `id`.

### Destination suggestions and offline property matches

`GET /api/v1/b2b/destinations?q=Moscow&language=en&limit=10` (30/minute, limit 1–20, default 10). `data` retains existing supplier/legacy destinations (`id`, `type`, `name`, `country`, `country_code`, `parent`), with current Sandbox constraints. Matching offline properties appear in a separate `offline_properties` array, with its own limit and the same row shape as above. Matching uses the stored hotel name, city or address. Clients must display these as **properties**. Their coordinates are suitable for a property pin and do not define a city center or region.

```json
{
  "success": true,
  "code": "OK",
  "scope": "sandbox_known",
  "data": [],
  "offline_properties": [{
    "source": "offline",
    "property_id": "98a72b1f-7f53-4332-a4ab-15e420448e51",
    "name": "* The Carlton Moscow",
    "address": null,
    "city": null,
    "country_code": null,
    "latitude": 55.7574662,
    "longitude": 37.6130731
  }],
  "source_status": {"ratehawk": "available"}
}
```

Treat absent `offline_properties` as `[]`. Mixed mode adds `source_status.ratehawk: available|unavailable` when offline matches are present, including a 200 fallback when supplier autocomplete fails. With no authorized offline match, the existing supplier failure response remains 503 `DESTINATION_SEARCH_UNAVAILABLE`. Offline-only mode skips supplier autocomplete, returns `data: []`, always includes `offline_properties` (possibly empty), and reports `source_status.ratehawk: excluded`. The existing Staging `sandbox_known` scope uses local legacy city suggestions. `available` in that mode means the city lookup succeeded, even when it yielded zero matches. Errors include 401 unauthenticated, 403 forbidden, 422 invalid query, 429 throttled. Empty successful searches use empty lists.

### Selection routing for React and Flutter

- Parse hotel results as supplier or offline. Key offline rows by `property_id` (or `offline:<uuid>`) and preserve the existing supplier HID flow. In the destination picker display `offline_properties` as a separate group of direct property selections. Keep the existing city/region selection behavior.
- Selecting an offline row keeps the current check-in, checkout, nationality and per-room adults/child ages. If stay inputs are missing, collect them before querying offers. React can reuse `offlineOffersPath(propertyId, stayQuery(criteria))` and its existing offline offers page. Flutter can open its offers screen with the UUID and the same stay parameters.
- Both clients then call `GET /api/v1/b2b/offline-properties/{property_id}/offers?checkin=2027-01-10&checkout=2027-01-12&residency=eg&guests%5B0%5D%5Badults%5D=2`. For each child add `guests[roomIndex][children][childIndex]=age`. The response remains `{"data":[<offer cards>]}` or `{"data":[]}` when no offer fits. Quote uses the existing JSON route with `"rooms":[{"adults":2,"children":[]}]` for adults only. Route offline results exclusively through the offline offers and quote flow. Supplier rooms/select/prebook and numeric HID parsing apply to supplier rows.
- Deployed React `02bbc27` already has an offline offers page for result cards and map markers. Its hotel-name parser currently accepts numeric HIDs only, and the destination parser reads only `data`. The two discovery pickers still need the handling above. Flutter source and runtime were not verified.

## Existing search, map and booking integrations

### Mixed hotel search

`POST /b2b/hotels/search`, existing `hotels.view` permission and request contract retained. Optional `source: "mixed"|"offline"` (omitted means mixed). Offline-only selection makes **zero RateHawk requests**. Example:

```json
{"source":"mixed","destination":"dubai","checkin":"2027-01-10","checkout":"2027-01-12","residency":"eg","guests":[{"adults":2,"children":[8]}],"page":1,"per_page":20,"currency":"USD"}
```

The existing success envelope, `data.hotels`, total/page/per_page remain. One offline property card (cheapest matching offer) participates in the same **hotel-level pagination**, before slicing; direct offers returns its alternatives. Existing supplier cards retain their schema. Offline card is a deliberately documented union member:

```json
{
 "id":"offline:<property-uuid>:<offer-uuid>","source":"offline",
 "property_key":"offline:<property-uuid>","property_id":"<property-uuid>","offer_id":"<offer-uuid>","hid":null,
 "name":"Contracted Apartment","address":"Dubai","stars":4,
 "latitude":25.2,"longitude":55.3,"board":"breakfast","kind":"apartment",
 "description":null,"room_name":"Suite","max_adults":2,"max_children":1,"max_child_age":12,
 "image":null,"photos":[],"price_minor":13200,"currency":"USD","booking_enabled":true,"confirmation_mode":"manual"
}
```

`image` is nullable protected photo URL; `photos` is an array of `{id:string UUID,url:string}` protected photo references. Description nullable. Offline money is explicitly USD even if the request asks for a supplier display currency; use each card's currency, not the envelope display currency. Offline is not package priced; `with_package` or an unsupported amenity filter excludes it. Existing stars/name/area/board filters and name/star sorting also apply. Offline favorites and ranking enhancements remain **out of scope**. Map inclusion is implemented below; existing supplier marker/favorites contracts remain unchanged.

Additive search metadata: `data.source_status.ratehawk = available|unavailable|excluded`, `offline = available|excluded|location_required|pricing_unavailable`; `partial_results` boolean. If RateHawk fails, available offline results are returned and labelled partial. Existing supplier-unavailable error remains when no source can provide results.

**Geographic limitation / client extension:** legacy destinations (`dubai`, etc.) resolve a center. A `region:<id>` token has no offline geographic mapping in current destination data. Supply existing `latitude`/`longitude` (and optional radius 1–10000 metres) for offline inclusion, otherwise `offline:location_required` and `partial_results:true` explicitly signal incomplete coverage. No guessed region association, extra supplier lookup or silently complete total. `source:offline` with unresolved location returns an empty, explicitly partial result.

### Map integration (CHANGED existing endpoint)

`POST /b2b/hotels/map` — existing Sanctum auth, company token scope, `hotels.view`, JSON, 20/minute. Existing `city`, `area`, `place` selection rules stay intact: selected latitude/longitude/radius takes precedence; otherwise curated area, otherwise legacy destination center. Existing city/area Sandbox restrictions remain. No new endpoint, migration, configuration, client geocoding service or background job is introduced here.

New optional `source: "mixed"|"offline"` (omitted means mixed) and the existing search `filters` object: `hotel_name`, `area`, `stars`, `board`, `package_type`, `amenities`, with the same validation/limits/enums documented by hotel search. No pagination or sort is added to the map. One cheapest **matching** offer per visible offline property, after the same stay/occupancy/children/date/availability/pricing/filter checks as search. Package-only or unsupported amenity constraints exclude offline properties. Supplier rate board/package filters must match the **same rate**; supplier name/address/stars use the local catalog. Amenity verification reads cached content only: absent data excludes unverifiable markers and explicitly sets `ratehawk:filter_data_unavailable`, `partial_results:true`; no hotel/info call is made.

```json
{
 "source":"mixed", "destination":"region:6053839",
 "latitude":25.2,"longitude":55.3,"radius":5000,
 "checkin":"2027-01-10","checkout":"2027-01-12",
 "residency":"eg","language":"en",
 "guests":[{"adults":2,"children":[8]}],
 "filters":{"stars":[4],"board":["breakfast"],"package_type":"without_package"}
}
```

Map coordinates/radius must be provided together: latitude -90..90, longitude -180..180, **radius 500–10000 metres**. Existing map occupancy validation stays 1–9 rooms, 1–6 adults and up to 4 children (ages 0–17) per room; offline room capacities can be lower. Check-in today or later, checkout after check-in. Normal search's existing radius range is **1–10000 metres**, not the map minimum. For legacy city mode replace destination with `dubai` and omit all three point fields; for area mode use `area:"downtown-dubai"` (optionally its matching legacy city slug). Source-only offline mode makes zero supplier calls. Mixed mode makes at most its existing **one** serp/geo call, and no autocomplete/geocoding/hotel-info call.

Representative mixed response when the only matching located property is offline (offline-only mode instead reports `ratehawk:"excluded"`):

```json
{
 "success":true,"code":"HOTEL_AREA_MAP",
 "message":"Hotels available in the area. Prices are shown on the rooms page.",
 "area":null,
 "reference":{"type":"place","destination":"region:6053839","latitude":25.2,"longitude":55.3,"radius_km":5},
 "data":{
  "hotels":[{
   "id":"offline:<property-uuid>:<offer-uuid>","source":"offline",
   "property_key":"offline:<property-uuid>","property_id":"<property-uuid>","offer_id":"<offer-uuid>","hid":null,
   "name":"Contracted Apartment","address":"Dubai","stars":4,
   "latitude":25.2,"longitude":55.3,"image":null,"is_favorite":false
  }],
  "source_status":{"ratehawk":"available","offline":"available"},"partial_results":false,
  "total":1,"located":1,"without_location":0,"truncated":false
 }
}
```

All supplier markers keep exactly their existing fields: integer `hid`, string `name`, nullable stars/image/address, numeric latitude/longitude, boolean `is_favorite`. Offline markers have the additional source/IDs above; **neither marker type exposes prices**. Fetch offers/quote for price and booking. Existing global 200-marker cap, supplier ordering, `area`/`reference` envelopes and count meanings are preserved: `total` counts unique matching supplier properties plus unique offline properties, `located` counts all located matches before truncation, `without_location` counts matching supplier hotels lacking catalog coordinates, `truncated` flags cap overflow. With unavailable sources/filter data totals are explicitly partial, not claims about the full unavailable set.

`data.source_status` and `data.partial_results` are consistent with normal search, including source failure responses. Map `ratehawk` additionally supports `filter_data_unavailable` as above. Supplier outage/disabled entitlement can return 200 with available offline properties and `ratehawk:unavailable`, `partial_results:true`; when no accessible offline fallback exists, existing 503 `HOTEL_SEARCH_NOT_READY` / `HOTEL_SUPPLIER_UNAVAILABLE` remains. `offline:pricing_unavailable` marks missing required pricing and partial results, without exposing internal policy details. Valid offline-only searches with no matching stock return a complete empty 200 result.

**Property identity:** search cards, offers and map markers share `property_id` (raw UUID) and new additive `property_key:"offline:<property-uuid>"`. Use `property_key` to synchronize selection across views; `offer_id` identifies the room/board offer. Existing `id:"offline:<property-uuid>:<offer-uuid>"` is preserved, and search/map choose the same cheapest matching offer, with deterministic UUID tie-breaking. Different offers for the same property share `property_key` while their offer IDs differ. Route offline clicks to `/offline-properties/{property_id}/offers`; never coerce null HID/prefixed IDs into RateHawk requests or favorites.

**Authoritative geography limitation:** current `RateHawkDestinationService::resolve`/`city` contain legacy city centers only. Existing multicomplete mapping/cache has exactly id/type/name/country/country_code/parent, with no region center or region-to-legacy-city mapping. A hotel's own coordinate is not a region center. No center is guessed from hotel locations or names, and no extra supplier lookup is made. For `region:<id>` clients must supply an explicitly selected/authoritative reference latitude/longitude (and the radius rules above), e.g. a selected existing map/curated area/place point; do not infer a region center from its name.

- Normal region search **without** a reference still performs its existing one serp/region request, but marks `offline:location_required`, `partial_results:true` (including 503 source failures).
- Region map **without** a reference preserves 422 `DESTINATION_NOT_MAPPABLE`; no supplier call. Its error now includes `data.source_status:{"ratehawk":"excluded","offline":"location_required"}`, `data.partial_results:true`, `hotels:[]`, `total:0`.
- With explicit point coordinates normal search retains its existing **region** supplier search and uses that point/radius for offline coverage; map uses its existing **geo** search/reference.type `place`. The offline footprint is the supplied circle, not an asserted complete region boundary. Without client coordinates an authoritative server region-center dataset remains a real integration dependency.

### Existing booking, cancellation and document routes

- `GET /b2b/bookings`: offline entries add `source:offline`; supplier entry fields unchanged. Offline entries restricted to their creator. Pending offline bookings are not resumable supplier drafts.
- `GET /b2b/bookings/{id}`: existing `{data:...}` summary plus offline state fields. Supplier response remains unchanged.
- `GET /b2b/bookings/{id}/status`: offline state object **without data wrapper**, preserving this route's convention.
- `POST /b2b/bookings/{id}/confirm`: offline returns **409**, `message:OFFLINE_ADMIN_CONFIRMATION_REQUIRED`; do not call it for offline. No RateHawk call.
- `GET /b2b/bookings/{id}/cancellation-policy` and `POST .../cancellation-preview`: existing `{data:...}` envelope; offline uses snapshotted contract + existing Royal policy evaluator, no supplier lookup. Fields: `verified` bool, `free_cancellation_until` nullable UTC string, `timezone:"UTC"`, `type:free_cancellation|partial_refund|non_refundable|conditional|unavailable`, `is_refundable` nullable bool, `message` string, `booking_status` string, `currency:"USD"`, `requires_admin_approval` bool, `can_request_cancellation` bool, nullable `terms`, `estimated_cancellation_charge_cents:null`, `estimated_refund_cents:null`, `preview_token` 64-character string. Amounts are deliberately unresolved until authorized review; internal net penalties are never serialized.
- `POST /b2b/bookings/{id}/cancel`: existing `bookings.cancel` permission plus existing 20/minute booking-cancellation throttle. Pending offline: `{"reason":"Changed plans"}` immediately cancels/releases hold. Confirmed: `{"reason":"Please cancel","accept_cancellation_terms":true,"preview_token":"<fresh 64-character token>"}`. Returns **202 `{data: booking_state}`**. Changed terms => 409 `OFFLINE_CANCELLATION_TERMS_CHANGED`; refresh and re-accept. Already pending review/cancelled retries are safe. Booking stays confirmed until Royal approves verified hotel cancellation. Customer rejection/unknown terms never silently create credits.
- `GET .../cancellation-status`: offline `{data: booking_state}`; intentionally source-specific (use documented fields above). Supplier contract unchanged. Shared Blade cancellation service translates states for existing portal rendering.
- `GET /b2b/bookings/{id}/invoice`, `/invoice/download`, `/voucher`, `/voucher/download`: existing authenticated creator/company-scoped routes, `bookings.view`, 20/minute. Confirmation creates original issued invoice and **one shared confirmation email with Invoice + Voucher PDFs** after commit. Voucher uses offline snapshot and mandatory hotel reference, never RateHawk. JSON envelope `{data:...}` unchanged; PDF download `application/pdf`, private/no-store, attachment disposition with existing invoice filename / `Voucher-{booking_no}.pdf`. Invoice remains readable after cancellation; voucher only confirmed/completed, otherwise 404. Original invoice total never changes; no agency wallet amounts, cost, markup, private deadline in customer documents. Existing company-logo resolver and A4 renderer reused. Flutter/React must **not send an additional confirmation email**.

## Errors

Standard Laravel JSON `{message:string, errors?:{field:string[]}}`, not raw database rows. Auth 401; missing ability/company/membership/permission 403; unavailable/hidden/wrong-owner UUID 404; validation/capacity/date/guest/wallet insufficiency 422; rate limit 429 with existing Retry-After/CORS behavior. No public private-path or supplier-payload fields.

Conflict messages (409): `OFFLINE_QUOTE_EXPIRED`, `OFFLINE_QUOTE_CHANGED`, `OFFLINE_INVENTORY_UNAVAILABLE` (Admin confirmation), `OFFLINE_ADMIN_CONFIRMATION_REQUIRED`, `OFFLINE_CANCELLATION_TERMS_CHANGED`; idempotency mismatch `Idempotency key conflict.`, already-used quote `Quote already submitted.`, concurrent calendar overwrite `Inventory changed; reload before editing.`. Other invalid transitions are descriptive 409 messages. Missing required Royal pricing configuration: 503 `OFFLINE_PRICING_UNAVAILABLE` for quote/submit/offers; mixed search preserves supplier previews and explicitly marks offline `pricing_unavailable`/partial. UI must preserve entered guests/contact and obtain a fresh quote for expired/changed prices; never automatically resubmit an accepted new price.

## Admin / deployment requirements

Laravel session auth, Admin portal, CSRF and existing role permission service. Pages:
- `/admin/offline-deals` (`offline_deals.view`), catalog property/room/offer/calendar/photo POSTs (`offline_deals.manage`). Net integer cents **per room/night**, stock shared by room type across board offers; optimistic expected_remaining protects edits. Photo actual JPEG/PNG/WebP, ≤5MiB and 4000×4000, private local disk.
- `/admin/offline-bookings` and `/{booking}` (`bookings.view`), also linked from Booking Details and Account Review. Includes immutable stay/price/policy, statuses, internal notes/history, notification delivery state/missing recipient warning.
- `/{booking}/decide`: `offline_bookings.manage`; actions `under_confirmation|confirm|reject|note`, required confirm hotel_reference ≤120; reject/note reason ≤1000. No automatic supplier action.
- `/{booking}/cancellation`: `offline_refunds.manage`; `cancel_approve|cancel_reject|refund_retry`. Approval requires refund_minor ≥0 and ≤verified capture, reason ≤1000 and verified hotel/contract evidence ≤2000; rejection/retry require reason. Ambiguous markup/penalty allocation is explicitly decided, not computed by invented rules. Partial/full/zero supported. Settlement failure remains visible; authorized retry reuses original credit reference.
- `/{booking}/restock`: `offline_inventory.restock`, reason required. Only cancelled previously-captured bookings, only future/current nights in property timezone, exactly once; never automatic.

Migration: `2026_12_13_120000_create_offline_deals` (additive source column + catalog/quote/booking/outbox tables + permissions). No role grants or historical booking changes. Grant only intended staff these permissions using existing role management. Roll back application with compatible schema retained; migration down intentionally refuses destructive financial-history removal.

Existing scheduler must run new `offline-deals:deliver` every minute (registered, withoutOverlapping). It retries durable outbox and approved/unsettled wallet refunds; does not expire pending holds. `offline-deals:deliver --retry=<event_uuid> --verified-not-delivered` releases an ambiguous notification only after non-delivery is independently verified. Ambiguous SMTP/claim outcomes require review, never blind retry. Existing invoice mail retry command remains responsible for its own attachments/email.

Royal Operations uses existing **explicit** `ROYAL_BOOKING_EMAIL`; no guessed recipient or MAIL_FROM fallback. Missing recipient leaves accessible requests + `configuration_missing` outbox state. Initial B2B inbox updates are deduplicated and after commit; Operations receives protected Admin link only. Customer cancellation outcome after settled refund; zero/rejected/pre-confirmation cancellation handled separately. No customer refund amount is invented from the wallet credit. No old bookings/confirmations/requests are replayed.

Private `local` storage must retain existing persistent mount; existing PDF/GD dependencies are reused. Existing Redis/broadcasts-only worker and business queues are unchanged. No new worker queue.

## Integration sequence / verification boundary

1. Branch on `source:offline`, never coerce its prefixed ID into a RateHawk HID.
2. Load offers, create scoped quote, show manual-confirmation/hold/terms, submit once with stable key.
3. Poll existing status or refetch upon existing notification.changed signal. Show independent states, not supplier retry prompts.
4. Allow immediate pending cancellation; confirmed cancellation preview/acceptance -> Royal review. Wallet refunds are not end-customer payouts.
5. Reuse existing authenticated document download and company branding behavior.

Automated isolated PostgreSQL/captured-mail and genuine multi-process lock tests are documented in PROJECT_STATUS.md. Generated real PDF text/A4/financial privacy were checked. No live Staging booking, email, supplier call, configuration or financial mutation. Production assets/browser mobile visual QA and deployed client E2E remain unverified; deployment and React/Flutter changes need separate authorization/work.
