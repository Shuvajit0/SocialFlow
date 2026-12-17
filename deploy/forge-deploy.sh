#!/usr/bin/env bash
# Forge deploy script for SocialFlow (docs/DEPLOY.md, "Deploy script").
# Paste into Forge: Site → Deployments → Deploy Script. Forge sets
# $FORGE_SITE_PATH, $FORGE_SITE_BRANCH and $FORGE_PHP.
set -euo pipefail

cd "$FORGE_SITE_PATH"
PHP="${FORGE_PHP:-php}"

git pull origin "$FORGE_SITE_BRANCH"

# The app goes down only for the migration; assets are built before.
$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci --no-audit --no-fund
npm run build

$PHP artisan down --retry=15 --refresh=15 || true
$PHP artisan migrate --force
$PHP artisan optimize
$PHP artisan up

# Workers pick up the new code: Horizon finishes running jobs first
# (stopwaitsecs in deploy/supervisor/horizon.conf), Reverb restarts.
$PHP artisan horizon:terminate
$PHP artisan reverb:restart || true

# Fails the deploy (and Forge emails you) if the server is not healthy.
$PHP artisan app:doctor --skip=horizon,scheduler
