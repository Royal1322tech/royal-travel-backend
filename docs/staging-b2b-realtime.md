# Staging B2B notifications

## Release and configuration

Base verified 2026-12-08: origin/main, Staging PHP and Nginx all used `3e5d3fe67bc6a80891af9cd2c63b27cb5857caf6`. The API uses Laravel 12.75 and Reverb 1.14. Reverb's origin setting accepts hostnames. The upstream API signs events against the internal host. The public connection uses the Pusher protocol implemented by Reverb. [Laravel Reverb configuration](https://laravel.com/docs/12.x/reverb#configuration)

| Consumer | Settings |
| --- | --- |
| PHP and queue worker | `BROADCAST_CONNECTION=reverb`, existing `QUEUE_CONNECTION=redis`, `REVERB_HOST=reverb`, `REVERB_PORT=8080`, `REVERB_SCHEME=http` |
| Listener | `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT=8080` |
| Server credentials | Staging-specific `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` |
| Client build | `VITE_REVERB_APP_KEY` = provisioned public key, `VITE_REVERB_HOST=staging-ws.royalis.tech`, `VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https` |

1. Obtain DNS, configuration and release approvals. Create a **proxied CNAME** from `staging-ws.royalis.tech` to `staging-api.royalis.tech` in the same Cloudflare zone. Verify WebSockets, Full (strict) origin TLS and an active public edge certificate covering the hostname. Both A and AAAA queries currently return NXDOMAIN. The existing Traefik origin certificate covers `*.royalis.tech` and is issued by Cloudflare Origin CA. Direct browser trust requires the Cloudflare edge.
2. Before triggering a main deployment, run the reviewed `python3 scripts/staging-reverb-env.py` as deploy on the Staging host during the approved change window. It takes the existing deploy lock, saves a mode-0600 backup under `staging/backups`, updates only managed settings and atomically replaces the server env. It generates credentials locally once using the OS CSPRNG. Record the backup pathname privately. Existing complete credentials are reused. Partial or ambiguous credentials require review. Keep normal backup retention and access controls. Supply **only the public key** to the client build owners through the approved configuration channel. Keep the secret server-side. Full Compose interpolation, env dumps, shell tracing and configuration archives can expose secrets.
3. Release through `.github/workflows/staging-deploy.yml`. It stages versioned inputs, locks and checks latest main, pins the immutable PHP/Nginx tags into the active Compose file, pulls images and checks effective publisher/queue settings. It snapshots prior Compose, configured env and actual image references, then follows the existing PostgreSQL backup and migration sequence. This feature adds no migration. The rollout recreates PHP, Nginx, Reverb and the worker and checks image identities, service health and public API health. The host scheduler continues targeting the existing PHP container.
4. Check the deployed SHA for all four services, both health checks, API `/up`, scheduler activity and Redis queue **counts only**. Verify browser and native subscription using an approved Staging test identity, the public certificate and a synthetic notification. Inspect successful REST refetch and denial for the wrong scope. Public WSS, edge trust and authenticated Staging E2E are **pending**.

## Routing and worker operation

Traefik uses the existing read-only socket proxy and the `websecure` entrypoint. The WS router matches GET, WebSocket upgrade, the exact host and the exact `/app/{publicKey}` path. It admits the exact HTTPS website origin or an omitted origin for native clients. After that check it sets the upstream origin to the approved website so Reverb's host check also succeeds for native clients. `Origin: null`, off-origin browsers, plain GET, `/up` and the server API under `/apps` are outside the public router. Channel authorization still requires a valid signature. Reverb accepts only the private B2B user channel pattern and disables client-generated events. No host ports are published for Reverb or Redis.

The dedicated Redis worker listens only to `broadcasts` on the Staging internal network. Timeout is 30 s, retry visibility 90 s, stop grace 60 s, five attempts, 10 s backoff. Reverb has 45 s stop grace. Both use SIGTERM, the original PHP image entrypoint, persistent application storage, 0.5 CPU and 256 MiB limits. Reverb verifies Redis/cache before binding and serves an internal HTTP health check. Worker health checks the queue process and reads the configured Redis queue length. Monitor the age/count of pending, reserved, delayed and failed broadcast jobs separately from process health. A terminally failed refresh hint can be recovered by refetching REST. Leave default/business queues, historical work and unrelated failed jobs untouched.

## Rollback

Coordinate an exclusive Staging change window and suspend overlapping CI/manual releases. Use the snapshot path emitted by the deployment. Keep the reviewed provisioning script available. A first-rollout rollback uses the **pre-provision** env backup because the deployment snapshot already contains the new credentials.

1. With the new Compose/env still in place, stop the worker and Reverb gracefully. For the first rollout remove only those two stopped containers. Preserve Redis, volumes, scheduler and database.
2. Restore the original managed broadcast settings with `python3 scripts/staging-reverb-env.py --restore-managed-from /absolute/private/pre-reverb-backup`. For a later rollback to a working realtime release, use that release's previous effective settings. The helper also backs up the current env and preserves unrelated changes. An originally absent variable must be removed so Laravel uses its original default.
3. Restore the saved Compose file and recorded **actual** image references. For example, from `/opt/royal-travel/staging`, set `snapshot` to the release's private snapshot directory and run the following in a shell with `set -eu`. Already pinned Compose files pass through unchanged.

```bash
umask 077
old_php=$(awk '$1 == "php" {print $2}' "$snapshot/images")
old_nginx=$(awk '$1 == "nginx" {print $2}' "$snapshot/images")
test -n "$old_php" && test -n "$old_nginx"
tmp=$(mktemp ./compose.rollback.XXXXXXXX.yaml)
sed -e 's|${BACKEND_IMAGE:?BACKEND_IMAGE is required}|'"$old_php"'|g' \
    -e 's|${NGINX_IMAGE:?NGINX_IMAGE is required}|'"$old_nginx"'|g' \
    "$snapshot/compose.backend.yaml" > "$tmp"
docker compose -f "$tmp" config --quiet
mv "$tmp" compose.backend.yaml
docker compose -f compose.backend.yaml up -d --force-recreate --no-build --wait --wait-timeout 120
```

4. Verify the saved image references, `/up`, scheduler and server-side effective broadcast driver. A rollback to a prior realtime release also requires both realtime health checks. Return clients to REST refresh or deploy their previous configuration. Keep queued records and the PostgreSQL backup intact. The restore point predating this fix also contains the original notification model autoload defect.

## React and Flutter contract

API base `https://staging-api.royalis.tech/api/v1`. Connect to `wss://staging-ws.royalis.tech/app/{publicKey}` with a Pusher-protocol client. The key is pending provisioning. Set the custom host and port, require TLS and disable public Pusher cluster fallbacks. Flutter receives the same four public values via its Staging build configuration. The backend Blade asset uses Vite/Echo. Inspection of the deployed separate customer website source at `512c8f97cd5bf4b3de88d3453f94dab07ebd3445` found no Echo/Reverb wiring. React integration and its Staging build are separate from this backend rollout.

**Subscribe.** Obtain the socket ID from the connection-established message. Use the active company UUID and integer user ID from the B2B session. React Echo uses `echo.private("b2b.company."+companyId+".user."+userId).listen(".notification.changed", handler)`. Configure a custom channel authorizer calling the API host. Flutter subscribes to the wire name `private-b2b.company.{companyId}.user.{userId}` and listens for `notification.changed`.

```http
POST /api/v1/broadcasting/auth
Accept: application/json
Content-Type: application/json
Authorization: Bearer <current B2B Sanctum token>

{"socket_id":"123.456","channel_name":"private-b2b.company.{companyId}.user.{userId}"}
```

200 returns `{"auth":"<publicKey>:<server-generated signature>"}`. Pass it to the private subscription for that socket. 401 requires authentication. 403 indicates scope, activation or membership denial. The token must have `b2b:access` and exactly one company scope matching an approved company and active approved membership. The user must be verified, with no pending password change. The user ID must match the authenticated user. Refresh auth on reconnect and tear down the old subscription on logout or identity/company change.

**Receive.** The event body after protocol decoding is exactly `{"refresh_notifications":true}`. Coalesce hints, refetch list and unread count on subscription/reconnect, app resume and notification receipt. Keep REST refresh available during outages. Treat delivery as best effort, with possible missing or repeated hints. Keep bearer tokens and signatures out of URLs and logs.

| REST method/path relative to the API base | Response |
| --- | --- |
| `GET /b2b/notifications?page=1&per_page=20&unread_only=1` | Laravel length-aware paginator. Optional `per_page` 1–100, default 20. Omit `unread_only` to include read items. |
| `GET /b2b/notifications/unread-count` | `{"unread_count":0}` |
| `PATCH /b2b/notifications/{uuid}/read` | `{message:string,data:Notification}` |
| `PATCH /b2b/notifications/read-all` | `{message:string,updated_count:int,unread_count:int}` |
| `DELETE /b2b/notifications/{uuid}` | `{message:string}` |

All routes use the same bearer token. A missing or out-of-scope notification UUID returns 404 on per-item actions. An invalid list filter returns 422. Items are newest first by creation time and ID. The list's top-level `data` is the array of notifications. The complete envelope and item types are:

```ts
type Notification = {
  id: string; type: string;
  title: { en: string; ar: string }; body: { en: string; ar: string };
  data: Record<string, unknown> | unknown[]; // Empty or DB-null serializes as [].
  action_url: string | null; is_read: boolean;
  read_at: string | null; created_at: string | null; // ISO-8601 UTC
};
type Page = {
  current_page: number; data: Notification[]; first_page_url: string;
  from: number | null; last_page: number; last_page_url: string;
  links: { url: string | null; label: string; page?: number | null; active: boolean }[];
  next_page_url: string | null; path: string; per_page: number;
  prev_page_url: string | null; to: number | null; total: number;
};
```

The item types come from `B2BNotification::toClientArray()` and the notification table. `data` contains event-specific JSON. The list and mutation envelopes come from `B2BNotificationController`. Authorization comes from `routes/channels.php` and `B2BNotificationContext`. The event contains no notification body or financial fields.
