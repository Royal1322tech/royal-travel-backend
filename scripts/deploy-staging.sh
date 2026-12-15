#!/usr/bin/env bash
set -Eeuo pipefail

# Prevent concurrent staging deployments
exec 9>/opt/royal-travel/staging/.deploy.lock
if ! flock -n 9; then
  echo "Another staging deployment is already running"
  exit 1
fi

: "${DEPLOY_SHA:?DEPLOY_SHA is required}"

if [[ ! "$DEPLOY_SHA" =~ ^[0-9a-f]{40}$ ]]; then
  echo "Invalid deployment commit SHA"
  exit 1
fi

# Verify the latest main commit while holding the deployment lock
: "${GITHUB_TOKEN:?GITHUB_TOKEN is required}"

echo "Verifying latest main commit before deployment"

LATEST_SHA="$(curl --fail --silent --show-error --max-time 15 \
  -H "Authorization: Bearer ${GITHUB_TOKEN}" \
  -H "Accept: application/vnd.github+json" \
  "https://api.github.com/repos/Royal1322tech/royal-travel-backend/git/ref/heads/main" \
  | python3 -c 'import json,sys; print(json.load(sys.stdin)["object"]["sha"])')"

if [[ "$DEPLOY_SHA" != "$LATEST_SHA" ]]; then
  echo "A newer commit exists on main. Deployment aborted."
  exit 1
fi

cd /opt/royal-travel/staging

export BACKEND_IMAGE="ghcr.io/royal1322tech/royal-travel-backend/php:${DEPLOY_SHA}"
export NGINX_IMAGE="ghcr.io/royal1322tech/royal-travel-backend/nginx:${DEPLOY_SHA}"

# Keep the release SHA pinned even for subsequent Compose invocations with an old .env.
umask 077
mkdir -p backups
candidate="$(mktemp ./compose.release.XXXXXXXX.yaml)"
trap 'rm -f -- "$candidate"' EXIT
sed -e 's|${BACKEND_IMAGE:?BACKEND_IMAGE is required}|'"$BACKEND_IMAGE"'|g' \
    -e 's|${NGINX_IMAGE:?NGINX_IMAGE is required}|'"$NGINX_IMAGE"'|g' \
    "releases/$DEPLOY_SHA/compose.backend.yaml" > "$candidate"
candidate_compose=(docker compose -f "$candidate")
"${candidate_compose[@]}" config --quiet
echo "Pulling images for commit ${DEPLOY_SHA}"
"${candidate_compose[@]}" pull
"${candidate_compose[@]}" run --rm --no-deps php php docker/php/broadcast-health.php config

# Save previous Compose, env and actual images under the deployment lock.
# The separate pre-provision backup retains the original broadcast settings on first rollout.
snapshot="$(mktemp -d "backups/realtime-${DEPLOY_SHA:0:12}-XXXXXXXX")"
install -m 600 compose.backend.yaml "$snapshot/compose.backend.yaml"
install -m 600 .env "$snapshot/runtime.env"
for service in php nginx reverb broadcast-worker default-worker; do
  container="royal-staging-backend-${service}-1"
  if image="$(docker inspect --format '{{.Config.Image}}' "$container" 2>/dev/null)"; then
    printf '%s %s\n' "$service" "$image" >> "$snapshot/images"
  elif [[ "$service" == php || "$service" == nginx ]]; then
    echo "Missing running $service image reference. Deployment aborted."
    exit 1
  fi
done
echo "Rollback snapshot: $snapshot"

echo "Creating PostgreSQL backup"
BACKUP_DIR="/opt/royal-travel/staging/backups"
BACKUP_FILE="${BACKUP_DIR}/royal_staging_$(date -u +%Y%m%dT%H%M%SZ)_${DEPLOY_SHA:0:12}.dump"

mkdir -p "$BACKUP_DIR"
umask 077

if ! docker exec royal-staging-postgres pg_dump   -U royal_staging   -d royal_staging   -Fc > "${BACKUP_FILE}.tmp"; then
  rm -f "${BACKUP_FILE}.tmp"
  echo "Database backup failed. Deployment aborted."
  exit 1
fi

mv "${BACKUP_FILE}.tmp" "$BACKUP_FILE"
echo "Database backup completed successfully"

echo "Running Laravel migrations"
"${candidate_compose[@]}" run --rm --no-deps php \
  php artisan migrate --force

echo "Starting backend containers"
mv -f -- "$candidate" compose.backend.yaml
docker compose -f compose.backend.yaml up -d --force-recreate --wait --wait-timeout 120 --no-build php nginx reverb broadcast-worker default-worker
for service in php nginx reverb broadcast-worker default-worker; do
  expected="$BACKEND_IMAGE"
  if [[ "$service" == nginx ]]; then expected="$NGINX_IMAGE"; fi
  actual="$(docker inspect --format '{{.Config.Image}}' "royal-staging-backend-${service}-1")"
  [[ "$actual" == "$expected" ]] || { echo "Image mismatch: $service"; exit 1; }
done

echo "Checking Laravel API health"

HEALTH_URL="https://staging-api.royalis.tech/up"
HEALTH_OK=false

for attempt in $(seq 1 12); do
  if curl --fail --silent --show-error --max-time 10 --output /dev/null "$HEALTH_URL"; then
    HEALTH_OK=true
    break
  fi

  echo "Health check attempt ${attempt}/12 failed"
  sleep 5
done

if [[ "$HEALTH_OK" != "true" ]]; then
  echo "API health check failed. Deployment marked as failed."
  exit 1
fi

echo "Deployment completed successfully for ${DEPLOY_SHA}"
