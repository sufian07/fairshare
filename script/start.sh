#!/bin/sh
# Starts the web server, the worker and the clock. Used by the production image.
set -eu

: "${APP_SECRET:?Set APP_SECRET to a long random value}"
: "${DB_CONNECTION:?Set DB_CONNECTION to pgsql, or to sqlite for a throwaway demo}"
# Laravel wants a key of exactly 32 bytes, so make one from a secret of any length.
APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_SECRET"), true));')"
# The worker writes links to answer, so it must know the public address. Render tells us.
APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://127.0.0.1:$PORT}}"
export APP_KEY APP_URL

if [ "$DB_CONNECTION" = sqlite ]; then
    export DB_DATABASE="${DB_DATABASE:-/app/storage/demo/demo.sqlite}"
    [ -e "$DB_DATABASE" ] || touch "$DB_DATABASE"
fi
php artisan config:cache --quiet
# Not while building the image: Livewire's addresses depend on the key.
php artisan route:cache --quiet
php artisan migrate --force --quiet
if [ "${FAIRSHARE_DEMO:-false}" = true ]; then
    php artisan db:seed --force --quiet
fi

# Both start again by themselves. They may be killed at any moment: what they were doing was
# not saved, and the check every minute picks up what is left.
(while true; do php artisan queue:work --sleep=1 --tries=5 --max-time=900 --memory=128 --quiet || true; sleep 1; done) &
(while true; do php artisan schedule:work --quiet > /dev/null || true; sleep 1; done) &

export SERVER_NAME=":$PORT"
exec frankenphp run --config /etc/frankenphp/Caddyfile
