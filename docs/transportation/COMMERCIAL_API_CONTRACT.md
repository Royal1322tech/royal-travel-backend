# Royal Travel — Transportation commercial API (B2B)
Version: proposed implementation, 24 December 2026. Apply this patch to the supplied backend snapshot and validate on royal_test / staging before frontend rollout.

## Important semantics
- Separate services: `book_your_car` (fixed/flexible duration) and `chauffeur` (point-to-point).
- Chauffeur types exactly: `one_way`, `round_trip`, `multi_city`.
- Search is **candidate matching**, not confirmed availability. Display "Subject to confirmation". The estimate never constitutes a confirmed price or booking.
- A customer selects up to 10 alternative cars in a single compare enquiry. Admin can price each separately, suggest a replacement or mark it unavailable. Custom enquiries without a selected car are also allowed.
- Only acceptance of one unexpired final quotation creates a temporary vehicle+driver hold. Acceptance does not debit the wallet or create a confirmed core booking. This patch does not implement financial checkout, payment settlement, push/email notifications or multi-car simultaneous booking. Website polls request details to receive quotes.
- Amounts in API responses and acceptance requests are **integer minor units**. For EGP, SAR and USD divide by 100 for display. Admin UI accepts currency major units.
- All full timestamps must use ISO 8601 with seconds and explicit offset (e.g. `2027-01-17T09:00:00+02:00`). Store as UTC. Admin tables explicitly display UTC. Frontend formats for the pickup locality.
- No client-supplied distance/rate/estimate is trusted. Coordinates or Google Place IDs are required for automatic route estimation; address-only locations remain valid for manual quotations.

## Routes and permissions

Base `/api/v1/b2b/transportation`. Authentication: Sanctum Authorization bearer token with existing B2B company scope. Send `Accept: application/json`, write content-type JSON.

| Method | Relative endpoint | Existing B2B permission |
|---|---|---|
| GET | /options | bookings.view |
| GET | /rental-packages | bookings.view |
| GET | /vehicle-categories | bookings.view |
| POST | /search | bookings.create |
| POST | /route-estimate | bookings.create |
| POST | /requests | bookings.create |
| GET | /requests | bookings.view |
| GET | /requests/{request_uuid} | bookings.view |
| GET | /requests/{request_uuid}/quotations | bookings.view |
| POST | /quotations/{quote_uuid}/accept | bookings.create |
| POST | /quotations/{quote_uuid}/reject | bookings.create |

All endpoints gated by `TRANSPORTATION_COMMERCIAL_ENABLED` (default false); supplier onboarding remains independent. Responses wrap data in `{"data": ...}`. Requests and quotations scoped to company AND creating employee, matching existing group quotation ownership. API read/write throttles apply. Return 401 unauthenticated, 403 insufficient permission, 404 unknown/other user's resource, 409 stale selection/price/quote, 422 invalid input or lead-time violation, 503 module disabled. No vendor PII, private fleet documents, internal supplier cost, driver PII or commission exposed.

## GET /options
Returns services, allowed types, currencies, active packages and categories, coverage cities, max selected vehicles and stops, and authoritative booking policy.

Illustrative subset:
```json
{
  "data": {
    "services": ["book_your_car", "chauffeur"],
    "trip_types": ["one_way", "round_trip", "multi_city"],
    "currencies": ["USD", "SAR", "EGP"],
    "booking_policy": {
      "book_your_car": {"minimum_lead_minutes":1440,"earliest_pickup_at":"2027-01-16T09:00:00+00:00"},
      "chauffeur": {"minimum_lead_minutes":1440,"earliest_pickup_at":"2027-01-16T09:00:00+00:00"}
    },
    "rental_packages": [],
    "vehicle_categories": [],
    "coverage_cities": [],
    "max_selected_vehicles":10,
    "max_stops":10
  }
}
```

Disable dates/times earlier than the relevant earliest pickup on the frontend; refresh options if the session stays open. This is only feedback — authoritative check occurs on the server **before external map calls and before writing a new request**, on quote send, and again at quote acceptance. Admin can configure each service independently. Zero hours allows a future pickup without extra lead time; past dates never allowed. Exactly 24 hours satisfies a 24-hour policy (validation at the moment of processing).

```json
{
  "message":"Pickup is earlier than the minimum advance booking time.",
  "code":"BOOKING_TOO_SOON",
  "minimum_lead_minutes":1440,
  "earliest_pickup_at":"2027-01-16T09:00:00+00:00",
  "errors":{"pickup_at":["Pickup is earlier than the minimum advance booking time."]}
}
```

HTTP 422. Do not create/send a request, display checkout or charge anything. Let the customer change the pickup.

## Common search fields

| Field | Type / rules |
|---|---|
| service_type | enum above |
| country_code | 2-letter country, required |
| city | city string returned from coverage_cities, required |
| passengers | integer 1–100 |
| luggage | integer 0–100, optional/default 0 |
| vehicle_category_id | active category UUID, optional |
| currency | USD, EGP or SAR |
| page | 1–13, search only, optional |

Each location: required `address` (max 500 chars); optional `city`, `place_id` or latitude + longitude pair. For pricing use a selected Google Place ID or coordinate pair; never send a fake ID. Coverage is first pickup city; final coverage, long-distance repositioning, waiting, tolls, parking, staffing and route feasibility are subject to admin review. One quote covers one vehicle/driver for the requested trip set.

### Book Your Car — no trip type
```json
{
  "service_type":"book_your_car",
  "country_code":"EG",
  "city":"Cairo",
  "rental_package_id":"<active-package-uuid>",
  "pickup_location":{"address":"Cairo hotel","place_id":"<real-place-id>"},
  "different_dropoff":true,
  "dropoff_location":{"address":"Cairo Airport","place_id":"<real-place-id>"},
  "pickup_at":"2027-01-17T09:00:00+02:00",
  "passengers":3,
  "luggage":2,
  "currency":"EGP"
}
```
Fixed packages use server-calculated end = pickup + `duration_minutes`. If client sends `dropoff_at`, it must equal this. Flexible/custom packages require `dropoff_at` within configured min/max minutes. When different_dropoff=false, dropoff defaults to pickup. No kilometre estimate for rental: request a final rental quote. Names, times and sort order are controlled by admin, no packages pre-seeded.

### Chauffeur: One Way
```json
{
  "service_type":"chauffeur",
  "trip_type":"one_way",
  "country_code":"EG",
  "city":"Cairo",
  "trips":[
    {
      "sequence":1,
      "from":{"address":"Cairo Airport","place_id":"<real-place-id>"},
      "to":{"address":"Cairo Hotel","place_id":"<real-place-id>"},
      "departure_at":"2027-01-17T09:00:00+02:00",
      "flight_number":"MS123"
    }
  ],
  "passengers":3,
  "luggage":2,
  "currency":"EGP"
}
```
Exactly one trip. Flight number optional; requested arrival optional. 

### Chauffeur: Round Trip
Exactly two independent trip objects: from/to each plus its own departure timestamp (optional arrival/flight number). They do not need to be reverse locations. Example replacement for `trips`:
```json
[
  {"sequence":1,"from":{"address":"Cairo airport","place_id":"<place-1>"},"to":{"address":"Hurghada hotel","place_id":"<place-2>"},"departure_at":"2027-01-17T09:00:00+02:00"},
  {"sequence":2,"from":{"address":"Another Hurghada hotel","place_id":"<place-3>"},"to":{"address":"Cairo city centre","place_id":"<place-4>"},"departure_at":"2027-01-21T14:00:00+02:00"}
]
```
Distance is outbound road km + return road km, not doubled automatically. Driver/vehicle hold covers each scheduled leg plus booking buffer at availability checks, not all days between them. If customer wants continuous disposal, use Book Your Car.

### Chauffeur: Multiple City
`trip_type: multi_city`, no trips array. At least 3, at most 10 ordered stops. Every non-final location requires its departure_at; optional arrival_at for an intermediate/final stop; final cannot include departure. Chronological schedule enforced.
```json
{
  "service_type":"chauffeur","trip_type":"multi_city","country_code":"EG","city":"Cairo",
  "stops":[
    {"address":"Cairo","place_id":"<place-1>","departure_at":"2027-01-17T08:00:00+02:00"},
    {"address":"Alexandria","place_id":"<place-2>","departure_at":"2027-01-17T15:00:00+02:00"},
    {"address":"Marsa Matrouh","place_id":"<place-3>","departure_at":"2027-01-18T10:00:00+02:00"},
    {"address":"Siwa","place_id":"<place-4>","arrival_at":"2027-01-18T15:00:00+02:00"}
  ],
  "passengers":3,"luggage":2,"currency":"EGP"
}
```
N locations produce N−1 road legs. Frontend add/remove/reorder must submit current ordered list. Actual travel and waiting schedules are reviewed by admin.

## Distance pricing policy
Configured per vehicle or per provider (agency or individual owner), per currency. The most-specific **active** matching currency rule wins. If the vehicle override is absent/inactive, provider rule is checked. If an active chosen rule is manual or journey distance exceeds its maximum, do not fall back to another rate. Missing currency/rate/map or manual rental = null price. Rate represents public estimated selling amount, not supplier cost. Optional minimum price is applied after half-up minor-unit rounding. Example: 120 km × EGP 5/km = EGP 600 estimate; rate floor EGP 200 does not change it. 600 km with max 500 km => Request a Quote. No bank or currency conversion implied.

`POST /route-estimate` accepts same journey fields and returns estimated aggregate meters and per-leg duration, or null. `POST /search` already computes this, so do not call both unnecessarily. Google Routes server key is optional; when disabled or any mapping call fails, search remains possible with no automatic prices. Estimates never use browser distances. GPS/Places data is user-provided; final itinerary is reviewed by admin.

Illustrative search response:
```json
{
  "data":{
    "vehicles":[
      {"id":"<uuid-1>","brand":"Toyota","model":"Corolla","year":2024,"seats":4,"luggage_capacity":2,"availability":"subject_to_confirmation","price":{"amount_minor":60000,"currency":"EGP","price_type":"estimated","reason":null}},
      {"id":"<uuid-2>","brand":"Mercedes-Benz","model":"E-Class","year":2024,"seats":4,"luggage_capacity":3,"availability":"subject_to_confirmation","price":{"amount_minor":null,"currency":"EGP","price_type":"estimated","reason":"manual_pricing"}}
    ],
    "route_estimate":{"distance_meters":120000,"legs":[{"sequence":1,"distance_meters":120000,"duration_seconds":7200}],"source":"google_routes","estimated":true},
    "total_matches":2,"page":1,"per_page":20,"scan_limited":false,
    "pickup_at":"2027-01-17T07:00:00+00:00","dropoff_at":null,
    "price_is_final":false,"custom_request_allowed":true,"availability_requires_confirmation":true
  }
}
```
UI: if amount_minor is not null show "Estimated price" / "السعر التقديري". If null show "Request a Quote" / "اطلب عرض سعر", never 0. Candidate search uses active/approved, registered vehicles/drivers, active fleet assignment, capacity, category, pickup-city coverage, applicable documents' expiry dates, existing transport assignments, blocks, accepted holds and configurable turnaround buffer. No guaranteed availability for an unknown route duration; final quote requires admin-confirmed windows. Scan capped at 250 candidates before pagination; disclose if scan_limited=true; refine search.

## Submit one enquiry for multiple alternative cars
POST /requests using the same journey fields (without page), plus:
```json
{
  "request_key":"<client-generated-unique-key>",
  "request_mode":"compare",
  "vehicle_ids":["<uuid-1>","<uuid-2>","<uuid-3>"],
  "custom_request":false,
  "contact_name":"Lead Passenger",
  "contact_phone":"+201000000000",
  "contact_email":"contact@example.test",
  "notes":"Optional requirements"
}
```
If no vehicles or the customer prefers a manual search, send `vehicle_ids:[]` and `custom_request:true`. Do not send both modes. Duplicate vehicle IDs rejected. Retry same body and request_key is idempotent (returns existing record; reusing key for changed body -> 409). Search and submit both revalidate selection; if unavailable, refresh or use custom request. A record with 3 selected cars creates an enquiry + 3 request items, not 3 bookings. No hold or debit at this point.

GET /requests lists this employee's enquiries; service_type optional. GET /requests/{id} includes items, their preliminary estimates, quote history, accepted_quote_id, booking_id and hold_expires_at. GET quotations returns per-car quote totals (internal components excluded). Poll details periodically while pending. Quote states: sent, superseded, withdrawn, rejected, not_selected, accepted, expired (derived when sent validity elapsed). Request states: pending_review, quotation_sent, rejected, awaiting_payment, hold_expired (derived), confirmed (only after trusted core booking integration).

## Accept / reject a final quotation
POST /quotations/{id}/accept:
```json
{"accepted_total_minor":60000,"currency":"EGP"}
```
Must match exact unexpired final quote. First accepted option wins under transaction lock; other selectable options become not_selected. Recheck lead time, capacity, resources, current fleet assignment, driver and vehicle registration/insurance expiry and overlaps. Hold duration capped by quote validity. Current return state is awaiting_payment; booking_id remains null. Do not call the existing RateHawk hotel checkout endpoints. An expired hold requires a new enquiry/requote, not a payment. POST reject rejects only a selectable quotation.

## Admin route map
- /admin/transportation/chauffeur-service
- /admin/transportation/book-your-car
- /admin/transportation/rental-packages
- /admin/transportation/commercial-settings
- /admin/transportation/availability-calendar

Separate screens with data-dependent status counts, tabs, date/type/category/vehicle/status/search filters, pagination. Enquiry detail supports explicit vehicle/driver selection, UTC per-leg end times, supplier cost + Royal commission + extra fees (final total), per-option quote revision, availability marking and activity events. Existing fleet management and supplier onboarding unchanged. 
`Bookings & Reservations` tab includes accepted enquiries; confirmed/complete/in-progress/cancelled status from linked core booking only. No fabricated confirmed records. The internal `CommercialWorkflow::linkConfirmedCoreBooking` is a future settlement handoff, not a public API, and checks core ownership/currency/approved_total/transport mode/assignments before releasing holds. Payment flow must first verify actual settlement and use the same resource locking discipline; do not enable real checkout until implemented/tested.

## Google Maps configuration
`GOOGLE_MAPS_ROUTES_API_KEY`: backend-only key with Routes API enabled and appropriate restrictions. Do not copy to frontend or commit. Calls are made to Compute Routes with only distance and duration field mask; per-leg calls are bounded and processed concurrently. Use Google billing/quota controls and monitor costs. No external call made by the lead-time rejection path.
Official reference: https://developers.google.com/maps/documentation/routes/compute_route_directions
