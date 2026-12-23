# Currency checkout API handoff

All paths below are relative to `/api/v1`. Send `Authorization: Bearer <B2B token>` and `Accept: application/json`. The token supplies the approved company and permissions. POST bodies are JSON unless specified. Types below use `?` for optional keys, `|null` for nullable values, `decimal` for a two-decimal JSON string, and `timestamp` for a server date/time string. UUIDs are strings. Amounts in minor units are integers (100 minor units per USD, EGP or SAR).

## Shared objects

```ts
type Currency = 'USD' | 'EGP' | 'SAR';
type Checkout = {currency: Currency; amount: decimal; amount_minor: number;
  wallet_currency: 'USD'; wallet_amount_minor: number};
type Price = {verified: boolean; selling_price: decimal|null;
  agency_purchase_price: decimal|null; currency: Currency; price_on_request: boolean;
  taxes_at_property?: {amount: decimal; currency: string}[]};
type Policy = {verified: boolean; free_cancellation_until: timestamp|null; timezone: 'UTC';
  type: 'free_cancellation'|'partial_refund'|'non_refundable'|'conditional'|'unavailable';
  is_refundable: boolean|null; message: string};
type Payment = {mode: 'pay_now'|'pay_later'; status: string;
  amount_minor: number|null; currency: string; deadline_at: timestamp|null; paid_at: timestamp|null;
  can_pay: boolean; under_review: boolean; cancellation_state: 'completed'|'under_verification'|null;
  documents: {invoice_available: boolean; voucher_available: boolean}};
```

The display currency is selected at rooms search and carried through selection and prebook. The server locks the verified USD selling price, USD agency purchase price and exchange rate at prebook. Display amounts use half-up rounding to two decimals. `checkout.amount` is the accepted local customer selling total. `checkout.wallet_amount_minor` is the USD customer selling total charged to the wallet. For example, EGP 2750.00 at a rate of 50 EGP/USD has `amount_minor:275000`, `wallet_amount_minor:5500`. The private USD pricing breakdown and FX snapshot stay on the server. Property taxes are separate and retain their original currency. Booking prices, supplier deposit, wallet ledger, reserves, refunds and invoices retain their existing USD semantics. Checkout is optional on historical bookings and drafts created from older USD reviews. A new review in EGP/SAR needs a valid settlement snapshot.

## Room discovery and review (hotels.view)

- `POST /b2b/hotels/{hid}/rooms` (positive integer HID). Body `{checkin: YYYY-MM-DD, checkout: YYYY-MM-DD, residency: string, language?: 'en'|'ar', currency?: Currency, guests: {adults:number, children:number[]}[]}`. Dates must be today or later and checkout after checkin. Residency is two letters; 1–8 rooms, 1–8 adults and at most 8 children aged 0–17 per room. Default language en, currency USD. Response 200 `{hotel_hid:number, hotel:{is_favorite:boolean, latitude:number|null, longitude:number|null}, rooms_token:string, expires_in_seconds:900, total:number, rooms:{rate_index:number, cancellation_policy:Policy, room_name:string|null, bedding_type:string|null, meal_name:string|null, has_breakfast:boolean|null, price:Price, selectable:boolean, booking_enabled:false}[]}`.
- `POST /b2b/hotels/rooms/select` body `{rooms_token:string, rate_index:number}`. Response 200 `{selection_token:string, expires_in_seconds:600, room_name:string|null, price:Price, next_step:'prebook'}`.
- `POST /b2b/hotels/rooms/prebook` body `{selection_token:string}`. Response 200 `{status:'rechecked', cancellation_policy:Policy, payment_options:{mode:'pay_now'|'pay_later',deadline_at:timestamp|null}[], review_token:string, expires_in_seconds:600, price_changed:boolean, review_required:true, room_name:string|null, price:Price, checkout:Checkout, booking_enabled:false, message:string}`. Review the returned price and terms even when `price_changed` is false. Use the new review token to create the draft. The checkout block is present on every successful new prebook. Tokens are 48 lowercase hex characters, bound to user, company and supplier environment.

Errors 422 invalid input, 404 selected rate missing, 403 token ownership mismatch, 410 expired token or changed supplier environment, 409 unbookable rate, unverified price, invalid review/settlement/FX or unavailable checkout quote, 503 rooms/prebook supplier failure. `price.verified:false` means the amount is unavailable and cannot be selected. A currency change requires starting rooms again.

## Draft and confirmation

`POST /b2b/bookings/draft` (hotels.view), header `Idempotency-Key` required (16–128 ASCII letters/digits/underscore/hyphen). Request:

```ts
{review_token:string; payment_mode?:'pay_now'|'pay_later';
 customer_id?:uuid|null; customer?:{first_name:string;last_name:string;email?:string|null;phone?:string|null}|null;
 contact_email:string; contact_phone:string; special_requests?:string|null;
 guests:{first_name:string;last_name:string;guest_type:'adult'|'child';date_of_birth?:string|null;
 nationality_code?:string|null;room_index:number;age?:number|null;gender?:'male'|'female'|'unknown'|null;is_lead:boolean}[]}
```

Exactly one customer or customer_id. Names up to 100 characters; valid supplier guest names; email max 254, contact phone 5–35, customer phone max 35; special requests max 256. 1–64 guests matching reviewed occupancy; room index 0–7, age 0–17 required for children, nationality two letters, birth date YYYY-MM-DD no later than today. Default pay_now. Response 201:

```ts
{customer_id:uuid; order_id:uuid;order_no:string;booking_id:uuid;booking_no:string;
 status:'draft';currency:'USD';customer_total:decimal;agency_purchase_price:decimal;
 next_step:'confirm';payment_collected:false;supplier_booking_created:false;payment:Payment;checkout?:Checkout}
```

Identical idempotency key and request returns the recorded response while the review is valid. 422 invalid fields, key, occupancy or guest; 403 wrong user/company; 410 expired review/prebook or changed environment; 409 inconsistent review price/settlement, supplier unavailable, idempotency conflict, pay later unavailable/terms changed. No payment is collected at draft creation.

`POST /b2b/bookings/{booking}/confirm` (bookings.create) body `{accept_price:true}`. Optional restricted certification-only `certification_scenario` is `unknown_success|unknown_soldout|unknown_book_limit`; `partner_order_id` is forbidden. Response 200 is the status object below. Sandbox confirmation requires the server gate. Pay now reserves USD at confirmation and captures once when confirmed. A failed eligible attempt releases the hold; ambiguous supplier results retain it for reconciliation. Pay later creates no hold and requires explicit payment after confirmation. Never infer payment or confirmation from a successful HTTP status alone.

`GET /b2b/bookings/{booking}/status` (bookings.view), no body/query. Response 200 `{booking_id:uuid,status:string,confirmation_state:string|null,confirmed_at:timestamp|null,payment:Payment,checkout?:Checkout}`. Poll status for pending/unknown outcomes. Confirmation 409 may return `{booking_id:uuid,confirmation_state:string|null,message:string}`; other 409 cases include confirmation lock, invalid booking context, checkout mismatch, manual review, unavailable supplier, offline admin confirmation required. 403 disabled sandbox or unauthorized certification, 404 booking not found, 410 prebook expired, 422 `errors.wallet` for insufficient available wallet or invalid acceptance, 503 supplier notification configuration unavailable.

`POST /b2b/bookings/{booking}/pay` (existing, bookings.create) no required body; creator only, confirmed pay later within frozen deadline. 200 `{data:{booking_id:uuid,payment:Payment}}`. 409 `{code,message}` with PAY_LATER_UNAVAILABLE, PAY_LATER_TERMS_CHANGED, PAYMENT_WINDOW_EXPIRED or BOOKING_NOT_PAYABLE where applicable; 422 INSUFFICIENT_WALLET_BALANCE; 404 inaccessible booking. Payment statuses include unpaid, held, paid, void, unknown and expired. Use `can_pay` and document flags. Neither bank transfer nor Pay Now fallback is automatic for Pay Later.

## Booking reads (bookings.view)

```ts
type Summary = {booking_id:uuid;booking_no:string;order_no:string;service_type:string;status:string;
 currency:string;customer_total:decimal|null;check_in:string|null;check_out:string|null;rooms_count:number|null;
 customer:{id:uuid;first_name:string;last_name:string}|null;created_at:timestamp;updated_at:timestamp;
 source?:'offline';checkout?:Checkout;payment:Payment};
type EmployeeSummary = Summary & {confirmation_state:string|null;confirmed_at:timestamp|null;can_resume_draft:boolean};
type Page<T> = {current_page:number;data:T[];first_page_url:string;from:number|null;last_page:number;
 last_page_url:string;links:{url:string|null;label:string;page?:number|null;active:boolean}[];next_page_url:string|null;
 path:string;per_page:number;prev_page_url:string|null;to:number|null;total:number};
```

- `GET /b2b/bookings?status=&page=` → 200 `Page<Summary>`; page 1–1000; 20 per page, company scoped.
- `GET /b2b/bookings/my-bookings?status=&page=&per_page=` → 200 `Page<EmployeeSummary>`; caller's bookings, 1–100 per page (default 20).
- `GET /b2b/bookings/my-incomplete?status=&page=&per_page=` → same employee schema, only draft/pending/pending_supplier.
- `GET /b2b/bookings/{booking}` → 200 `{data: Summary & {guests:{first_name:string,last_name:string,guest_type:string,is_lead:boolean,room_index:number|null,age:number|null,nationality_code:string|null}[],special_requests:{text:string,delivery_status:string,supplier_accepted_at:timestamp|null,hotel_confirmed:false,follow_up:{ticket_id:uuid,status:string|null}|null,disclaimer_en:string,disclaimer_ar:string}|null}}`.

Optional status filters are draft, pending, pending_supplier, confirmed, failed, cancelled, completed. 422 invalid filter, 404 inaccessible/invalid booking ID. Offline list/status/detail keep their existing creator scope, USD and no checkout block. Offline status response is `{booking_id:uuid,booking_no:string,source:'offline',status:string,confirmation_state:null,confirmed_at:timestamp|null,fulfillment_status:string,payment_status:string,cancellation_status:string|null,refund_status:string|null,approved_refund_minor:number|null,settled_refund_minor:number|null,hotel_name:string,check_in:string,check_out:string,rooms_count:number,room_name:string,board:string,total_minor:number,currency:'USD',hotel_confirmation_reference:string|null,special_requests:{text:string,delivery_status:'operations_follow_up',hotel_confirmed:false,disclaimer:string}|null,free_cancellation_until:timestamp|null,payment:Payment}`. Offline detail wraps the merged summary and status under `data`. For old/offline records display existing `currency` and `customer_total`; use `payment` for settlement. Checkout does not change the original booking or payment state.

## Mock bank transfer (bookings.create)

`GET /b2b/wallet-topups/bank-accounts?currency=EGP` → 200 array of `{id:number,bank_name:string,account_name:string,account_number:string,iban:string,currency:Currency,is_active:boolean,created_at:timestamp|null,updated_at:timestamp|null}`. Currency defaults to USD.

`POST /b2b/wallet-topups/instructions` body `{bank_account_id:number,booking_id?:uuid|null,currency?:Currency,amount_cents:number,request_key:string}`. Currency defaults USD. Integer amount 1–100000000 in selected local minor units, key required max 100 characters. Select a corresponding active bank. For a linked draft in its checkout currency use exactly `checkout.amount_minor` even if FX has moved; the credited USD amount is the frozen `checkout.wallet_amount_minor`. Other currencies and legacy drafts use current FX and must match the approved USD total converted and rounded half-up. Unlinked top-ups use current FX and truncate USD credit to two decimals. Linked instructions expire at prebook expiry (10 minutes from verification), unlinked in 30 minutes. Creator only, draft USD settlement, no linked Pay Later transfers.

Response 200 is a direct row:

```ts
{id:uuid;company_id:uuid;user_id:number;bank_account_id:number;booking_id:uuid|null;
 amount_cents:number;currency:Currency;wallet_credit_cents:number|null;exchange_rate:string|null;
 reference:string;request_key:string;bank_snapshot:string;status:'instructions'|'pending'|'approved'|'rejected';
 expires_at:timestamp;submitted_at:timestamp|null;reviewed_by:number|null;reviewed_at:timestamp|null;
 rejection_reason:string|null;confirmation_state:string|null;client_ip:string|null;
 created_at:timestamp|null;updated_at:timestamp|null;receipt_path:string|null}
```

`bank_snapshot` is JSON text of `{bank_name,account_name,account_number,iban,currency}` (strings). `exchange_rate` is local units per USD, stored decimal with 12 fractional digits. Same key and same request returns prior row; changed request yields 409. 403 mock disabled, 404 bank or owned draft unavailable, 410 expired prebook, 422 invalid request/credit/precision or amount mismatch, 409 FX unavailable, existing transfer, changed checkout total, linked Pay Later or key reuse.

Existing `POST /b2b/wallet-topups/{id}/submit` multipart `{accept_price:true,receipt:file}` (jpg/jpeg/png/webp, up to 5120 KiB), `GET /b2b/wallet-topups/{id}` return same row except receipt_path replaced by `has_receipt:boolean`. 410 expired instructions, 422 invalid receipt, 503 storage failure, 404 inaccessible ID. Staff approval simulates USD wallet credit and queues linked draft resume; upload is pending, not paid. Approval and booking confirmation are distinct outcomes. Poll both transfer and booking status. Standalone top-up is required for Pay Later.

## Common errors

JSON `{message:string}` for HTTP refusals, `{message:string,errors:Record<string,string[]>}` for validation, `{code:string,message:string}` for deferred payment business errors. 401 unauthenticated, 403 permission/company denied, 429 throttled. Rooms/select/prebook and transfer routes allow 20 requests/minute, booking reads/status 30, confirm/pay 5; handle Retry-After. Booking draft allows 20 requests/minute. Treat timestamps as server times and never send client-computed settlement or FX values.
