# Latest backend integration handoff

## Release scope

Inspection date 2026-12-12 UTC. Source baseline main 85487eaf4a246f9803529add906e596b437339a4. Previous deployed PHP/Nginx/Reverb/worker SHA 3288a52f24efb10747a57d10b44f40d430ad0048. Final deployed SHA and pipeline evidence will be recorded after deployment.

This release restores the existing Company Portal Markup navigation and makes the Admin sidebar contract test tolerate whitespace while still checking every route and permission. It retains the team's merged Admin UI redesign. The pending main revision also includes a **disabled Sandbox bank-transfer mock**, two additive tables and a nullable receipt-path column. Enabling this financial mock and its booking-resume queue is outside the verified release scope. BANK_TOPUP_MOCK_ENABLED is absent on Staging and defaults false. No business queue worker is added.

## New endpoints since previous deployment

All paths below start with https://staging-api.royalis.tech/api/v1. These routes are registered by the pending main revision but return 403 while the bank mock is disabled. Clients must keep this feature disabled. Headers are Accept: application/json and Authorization: Bearer <B2B token>. Permission bookings.create is required, with company scope, and throttle 20/minute. JSON bodies use Content-Type: application/json.

| Method and full path | Request | Response when enabled |
| --- | --- | --- |
| GET /api/v1/b2b/wallet-topups/bank-accounts | No body | Bare array of active USD bank table rows |
| POST /api/v1/b2b/wallet-topups/instructions | bank_account_id required integer; booking_id optional/null UUID; amount_cents required integer 1–100000000; request_key required string max 100 | Bare top-up row, HTTP 200, including bank_snapshot |
| POST /api/v1/b2b/wallet-topups/{uuid}/submit | multipart/form-data; accept_price required accepted value; receipt required actual image JPEG/PNG/WebP max 5120 KiB | Bare row with has_receipt boolean and receipt_path removed |
| GET /api/v1/b2b/wallet-topups/{uuid} | No body | Same owner/company row with has_receipt and receipt_path removed |

Instructions example:
~~~json
{"bank_account_id":1,"booking_id":null,"amount_cents":7000,"request_key":"flutter-example-unique-001"}
~~~

The instructions/get/submit response has id/company_id/booking_id UUIDs (booking_id nullable), user_id/bank_account_id integers, amount_cents database bigint, currency/reference/request_key/status strings, bank_snapshot database JSON, expires_at/created_at/updated_at timestamps, nullable submitted_at/reviewed_at, nullable reviewed_by/rejection_reason/confirmation_state/client_ip. Database-driver types for bigint, JSON and timestamps are returned directly without a Resource serializer. Instructions returns the raw row; get/submit add has_receipt and remove receipt_path. This mock is unsuitable for a stable production client contract until typed serialization and dedicated finance acceptance tests are reviewed.

Errors include 401 unauthenticated, 403 disabled or permission denial, 404 ownership/bank/booking absence, 409 reused key with changed inputs or existing active transfer, 410 expired prebook, 422 field validation/amount mismatch, 429 throttle, 503 failed receipt storage. Validation uses Laravel message/errors. An identical instructions key reuses the existing row. New keys represent new requests. A receipt replay preserves the existing submission. No customer receipt download endpoint exists.

Two migrations create rt_bank_accounts and rt_wallet_topup_requests, then add nullable receipt_path. Existing booking, wallet, invoice and refund tables are untouched. No historical records are backfilled.

## Changed endpoints

No existing customer REST endpoint or payload is changed by the CI fixes. The Company Portal change restores a link to the existing session-authenticated GET /b2b/company/markup page. Its existing server authorization remains enforced. Admin changes already merged on main affect Blade presentation and add permission-protected bank mock pages.

## Realtime configuration and unchanged notification API

Public configuration read from the active runtime:
~~~dotenv
VITE_REVERB_APP_KEY=207caf58ef9fcaef65e7f20493e712b9
VITE_REVERB_HOST=staging-ws.royalis.tech
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
~~~

Use the self-hosted Reverb Pusher protocol, TLS required, custom host, ws/wss transports. No external Pusher service, Firebase or APNs is involved.

POST https://staging-api.royalis.tech/api/v1/broadcasting/auth uses Accept: application/json, Content-Type: application/json and Authorization: Bearer <current B2B token>.
~~~json
{"socket_id":"123.456","channel_name":"private-b2b.company.{companyId}.user.{userId}"}
~~~
Success 200 is {"auth":"<public-key>:<signature>"}. Errors 401/403 cover guest, inactive/unverified access, incorrect company scope or different user. Logical channel b2b.company.{companyId}.user.{userId}; wire channel private-b2b.company.{companyId}.user.{userId}. Custom event notification.changed has exactly {"refresh_notifications":true}. Laravel Echo listens with .listen('.notification.changed', handler), retaining the leading dot.

Obtain companyId from the existing POST /api/v1/b2b/auth/login response company_id and userId from user.id, along with access_token and token_type. Retain the active token/company pair. Never infer identity from client input alone.

The deployed ingress allows the exact browser Origin https://staging.royalis.tech or an absent Origin for native clients, then normalizes the upstream Origin. Public access is restricted to GET WebSocket upgrade on /app/{publicKey}. Publishing paths /apps and health /up are internal. Private subscriptions require the server signature and match both company and user.

All notification REST endpoints use the API base and current scoped B2B bearer token:
| Method/path | Response |
| --- | --- |
| GET /api/v1/b2b/notifications | Bare Laravel paginator, data is Notification[] |
| GET /api/v1/b2b/notifications/unread-count | {"unread_count":0} |
| PATCH /api/v1/b2b/notifications/{uuid}/read | {message:string,data:Notification} |
| PATCH /api/v1/b2b/notifications/read-all | {message:string,updated_count:int,unread_count:int} |
| DELETE /api/v1/b2b/notifications/{uuid} | {message:string} |

List query page optional integer, per_page optional/null integer 1–100 default20, unread_only optional/null Laravel boolean (use 0/1). Invalid filters return422; out-of-scope item actions404; auth401/403. Results sort descending created_at then id.
~~~ts
type Notification = {
  id:string; type:string;
  title:{en:string;ar:string}; body:{en:string;ar:string};
  data:Record<string,unknown>|unknown[]; action_url:string|null;
  is_read:boolean; read_at:string|null; created_at:string|null;
};
type Page = {
  current_page:number; data:Notification[]; first_page_url:string;
  from:number|null; last_page:number; last_page_url:string;
  links:{url:string|null;label:string;page?:number|null;active:boolean}[];
  next_page_url:string|null; path:string; per_page:number;
  prev_page_url:string|null; to:number|null; total:number;
};
~~~
Dates serialize as ISO UTC. Null notification data becomes []. Render title/body as text. Validate action_url before navigation.

React minimum:
~~~js
const echo = new Echo({
  broadcaster: 'reverb', key: import.meta.env.VITE_REVERB_APP_KEY,
  wsHost: 'staging-ws.royalis.tech', wsPort: 443, wssPort: 443,
  forceTLS: true, enabledTransports: ['ws', 'wss'],
  authorizer: channel => ({
    authorize: (socketId, callback) => fetch(
      'https://staging-api.royalis.tech/api/v1/broadcasting/auth',
      {method:'POST', headers:{Accept:'application/json',
        'Content-Type':'application/json', Authorization:'Bearer '+token},
       body:JSON.stringify({socket_id:socketId,channel_name:channel.name})}
    ).then(async r => {if(!r.ok) throw new Error('Subscription denied'); return r.json();})
     .then(data => callback(null,data)).catch(error => callback(error,null))
  })
});
echo.private('b2b.company.'+companyId+'.user.'+userId)
    .listen('.notification.changed', refetchNotificationsAndCount);
~~~
Import Echo from laravel-echo and set window.Pusher to the installed pusher-js client. Own one connection per active session.

Flutter protocol configuration, independent of package selection:
~~~dart
const realtime = {
  'key': '207caf58ef9fcaef65e7f20493e712b9',
  'host': 'staging-ws.royalis.tech',
  'port': 443,
  'scheme': 'wss',
  'authEndpoint': 'https://staging-api.royalis.tech/api/v1/broadcasting/auth',
};
// Configure a custom-host Pusher-protocol adapter with TLS.
// POST socket_id and channel_name with the bearer header.
// Subscribe to private-b2b.company.$companyId.user.$userId.
// Listen for notification.changed and refetch list + unread count.
~~~

Coalesce event-driven refetches. Refetch on successful subscription, reconnect and app resume. Disconnect and clear subscriptions/state on logout or account/company change. Reuse the existing polling fallback and maintain one polling timer/connection. REST remains usable during WebSocket outages. Events are refresh signals and may be missed/repeated.

Favorites remain unchanged under /api/v1/b2b/favorites/hotels, including GET/POST /, GET /check and DELETE /{hid}. Booking, cancellation, refunds, pricing, wallet, loyalty, auth, registration, documents, Special Requests and Contact Us contracts retain their existing behavior.

## Verification and release evidence

Unchanged main baseline reproduced both reported failures on isolated PostgreSQL. Focused corrected tests passed 15 tests /254 assertions. Required full CI suite and production build are release gates. Public WSS, deployed image/migration/route checks and final pipeline results will be appended after deployment. No dedicated authorized Staging B2B test identity has been supplied; authenticated live E2E is BLOCKED. Existing isolated private-scope results do not establish live authenticated success.
