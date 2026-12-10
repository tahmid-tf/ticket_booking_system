#!/usr/bin/env bash
# Deploy script for Laravel Forge or Ploi (paste into the site's "Deploy Script").
# Forge/Ploi zero-downtime deployments run this inside the new release folder;
# for in-place deployments set FORGE_SITE_PATH / the site path below.
set -euo pipefail

cd "${FORGE_SITE_PATH:-${PLOI_SITE_PATH:-$(pwd)}}"

PHP="${FORGE_PHP:-php}"
COMPOSER="${FORGE_COMPOSER:-composer}"

git pull origin "${FORGE_SITE_BRANCH:-main}" 2>/dev/null || true

$COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci --no-audit --no-fund
npm run build

$PHP artisan down --retry=15 --refresh=15 || true

$PHP artisan migrate --force
$PHP artisan optimize
$PHP artisan storage:link 2>/dev/null || true
$PHP artisan filament:optimize

# Running workers keep old code in memory: ask them to restart gracefully.
$PHP artisan horizon:terminate
$PHP artisan reverb:restart

$PHP artisan up

echo "Deployed $(git rev-parse --short HEAD 2>/dev/null || echo 'release')"
