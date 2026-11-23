#!/usr/bin/env bash
set -euo pipefail

TARGET="${1:-all}"
INFRA_DIR="/opt/skinaware-infra"
cd "$INFRA_DIR"

if podman compose version >/dev/null 2>&1; then
    COMPOSE="podman compose"
elif command -v podman-compose >/dev/null 2>&1; then
    COMPOSE="podman-compose"
else
    echo "Error: neither 'podman compose' nor 'podman-compose' found." >&2
    exit 1
fi

echo "Deploying Skin-Aware Fashion Assistant (Target: $TARGET) using $COMPOSE..."

echo "Ensuring MySQL is up and healthy..."
$COMPOSE up -d mysql

echo "Checking MySQL health..."
until [ "$(podman inspect --format='{{.State.Health.Status}}' skinaware-mysql 2>/dev/null || true)" = "healthy" ]; do
    echo "MySQL status: $(podman inspect --format='{{.State.Health.Status}}' skinaware-mysql 2>/dev/null || echo 'starting')... waiting 3s"
    sleep 3
done
echo "MySQL is healthy."

if [ "$TARGET" = "app" ] || [ "$TARGET" = "all" ]; then
    echo "Pulling latest web application image via podman..."
    podman pull ghcr.io/bluzee-igni/skin-aware-web:latest

    echo "Recreating web application container..."
    $COMPOSE up -d --no-deps --force-recreate app

    echo "Running database migrations..."
    $COMPOSE exec -T app php artisan migrate --force

    echo "Seeding idempotent catalog data..."
    $COMPOSE exec -T app php artisan db:seed --class=MaterialSeeder --force
    $COMPOSE exec -T app php artisan db:seed --class=GarmentSeeder --force
    $COMPOSE exec -T app php artisan db:seed --class=RegionSeeder --force

    echo "Optimizing Laravel configuration and routes..."
    $COMPOSE exec -T app php artisan optimize

    echo "Executing smoke test on http://127.0.0.1:8081/up..."
    ATTEMPTS=0
    MAX_ATTEMPTS=12
    SMOKE_OK=0
    while [ $ATTEMPTS -lt $MAX_ATTEMPTS ]; do
        ATTEMPTS=$((ATTEMPTS + 1))
        if curl -fsS http://127.0.0.1:8081/up >/dev/null 2>&1; then
            echo "Healthcheck passed on attempt $ATTEMPTS."
            SMOKE_OK=1
            break
        fi
        echo "Attempt $ATTEMPTS/$MAX_ATTEMPTS failed, waiting 2s..."
        sleep 2
    done

    if [ $SMOKE_OK -ne 1 ]; then
        echo "ERROR: Healthcheck failed after $MAX_ATTEMPTS attempts." >&2
        echo "Recent 50 logs of skinaware-app:" >&2
        podman logs --tail 50 skinaware-app >&2 || true
        exit 1
    fi
fi

echo "Cleaning up dangling images..."
podman image prune -f || true

echo "Deployment completed successfully!"
