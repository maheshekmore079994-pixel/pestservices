#!/usr/bin/env bash
# Deploys the latest release to this server. Run from the cPanel Terminal:
#   cd ~/admin.naturepestservices.com && bash deploy.sh
# What it does: pulls the `release` branch (code + built assets published by GitHub Actions),
# installs PHP packages, applies migrations, checks ledger integrity, rebuilds caches.
# It never touches .env or storage/. See docs/runbooks/cpanel-deploy.md.
set -euo pipefail
cd "$(dirname "$0")"

pick_php() {
    local candidate
    for candidate in "${PHP_BIN:-}" /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php "$(command -v php || true)"; do
        [ -n "$candidate" ] && [ -x "$candidate" ] || continue
        if [ "$("$candidate" -r 'echo PHP_VERSION_ID >= 80400 ? "ok" : "old";')" = "ok" ]; then
            echo "$candidate"
            return
        fi
    done
    echo "No PHP 8.4 or newer found. Run again as: PHP_BIN=/path/to/php bash deploy.sh" >&2
    exit 1
}

PHP="$(pick_php)"
echo "Using PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

if [ ! -f .env ]; then
    echo ".env is missing. Copy the live .env into $(pwd) first (see docs/runbooks/cpanel-deploy.md)." >&2
    exit 1
fi

if command -v composer >/dev/null 2>&1; then
    COMPOSER="$(command -v composer)"
else
    if [ ! -f composer.phar ]; then
        echo "composer not installed on this server; downloading composer.phar once."
        curl -sS https://getcomposer.org/installer -o composer-setup.php
        "$PHP" composer-setup.php --quiet --install-dir=. --filename=composer.phar
        rm -f composer-setup.php
    fi
    COMPOSER="$(pwd)/composer.phar"
fi

echo "Fetching the release branch…"
git fetch --quiet origin release
git reset --hard --quiet origin/release
echo "Deploying $(git log -1 --format='%h %s')"

on_error() {
    echo
    echo "Deploy FAILED. The site is in maintenance mode. Fix the problem and run deploy.sh again," >&2
    echo "or bring the previous version back with: $PHP artisan up" >&2
}
trap on_error ERR

"$PHP" artisan down --retry=60 --secret=naturepest-release >/dev/null || true
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
"$PHP" artisan migrate --force
"$PHP" artisan naturepest:verify-integrity
"$PHP" artisan optimize:clear --quiet
"$PHP" artisan config:cache --quiet
"$PHP" artisan route:cache --quiet
"$PHP" artisan view:cache --quiet
"$PHP" artisan event:cache --quiet
"$PHP" artisan storage:link --quiet 2>/dev/null || true
"$PHP" artisan up

trap - ERR
echo
echo "Deployed $(git log -1 --format='%h') at $(date -u +%Y-%m-%dT%H:%M:%SZ). Open the site and run the smoke test."
