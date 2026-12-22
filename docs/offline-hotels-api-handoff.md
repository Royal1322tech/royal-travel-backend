# Offline hotels API update

All paths are relative to `/api/v1`. Existing Sanctum B2B token, single company scope, active membership, and named permission rules remain. Errors use Laravel `{message, errors?}`. Auth 401, permission 403, hidden or foreign resource 404, validation 422, stale quote 409, missing pricing policy 503. All offline money is USD cents; company wallet settlement remains USD. No payment or supplier action is initiated by discovery or read endpoints.

## Changed endpoints

| Method and path | Permission | Change |
|---|---|---|
| GET `/b2b/destinations?q=Moscow&language=en&limit=10` | `hotels.view` | The existing city result `data` can include `{id:"moscow",type:"city",name:"Moscow",country_code:"RU"}`. `offline_properties` still carries separate authorized property suggestions. City selection uses the existing legacy destination token `moscow`. The request rules remain q 2–100 characters, language en/ar, limit 1–20. |
| GET `/b2b/offline-bookings/{uuid}` | `bookings.view`, creator and company | `data.guests` is added. Each entry has `first_name`, `last_name`, `guest_type` (`adult` or `child`), `is_lead` boolean, `room_index` zero based integer, nullable `age`, nullable `nationality_code`. `data.special_requests` retains its existing object/null shape. |
| GET `/b2b/bookings/{uuid}` | `bookings.view`, creator and company for offline | The offline response also includes the same `data.guests` list. Supplier response is unchanged. |
| POST `/b2b/offline-bookings` | `bookings.create`, creator and company | Optional `guests.*.nationality_code` is accepted as a two-character string and returned in reads. Other body, quote, hold, and idempotency rules remain as documented in `offline-deals-client-handoff.md`. |

Example offline booking read: `{"data":{"booking_id":"<uuid>","source":"offline","payment_status":"held","guests":[{"first_name":"First","last_name":"Adult","guest_type":"adult","is_lead":true,"room_index":0,"age":null,"nationality_code":"EG"}],"special_requests":null}}`. Other existing booking fields remain in the response.

## Payment boundary

The existing bank top-up service is a sandbox mock and approves wallet credit; its linked booking resume path can automatically confirm a supplier booking. It cannot safely verify and settle a direct offline transfer. Offline booking submission still accepts `payment_mode: pay_now|pay_later` with existing USD wallet behavior. There is no direct bank transfer method or EGP/SAR customer payment endpoint in this change. A receipt must not confirm or capture an offline booking. Direct transfer requires a business-approved verification, currency snapshot, refund destination, and separate payment and hotel confirmation transitions before implementation.

## Admin permissions

Migration `2026_12_22_000000_grant_offline_booking_management_to_super_admin.php` grants only `offline_bookings.manage` and `offline_refunds.manage` to the existing Admin `super_admin` role. New installs receive the pair through `RolesAndPermissionsSeeder`. `offline_inventory.restock` remains a separate explicit permission and is not granted by this change. Existing action routes and CSRF checks remain.

## Client changes

React and Flutter should render `data.guests` for offline details using `room_index` for assignment and `is_lead` for the lead indicator. Submit `nationality_code` when collected. Destination suggestions should treat `data` city rows as destinations and `offline_properties` as direct hotels; do not convert offline UUIDs to supplier HIDs. See the separate integration prompts.
