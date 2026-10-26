#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

echo "[evoucher] preparing storage..."
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs/nginx \
    storage/app/public \
    storage/app/private \
    bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Wait for the database (self-contained: "db"; bare-metal: host.docker.internal).
if [ "${WAIT_FOR_DB:-true}" = "true" ] && [ -n "${DB_HOST:-}" ]; then
    echo "[evoucher] waiting for postgres at ${DB_HOST}:${DB_PORT:-5432}..."
    tries=0
    until pg_isready -h "${DB_HOST}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-postgres}" >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "[evoucher] database not reachable after 120s — aborting." >&2
            exit 1
        fi
        sleep 2
    done
    echo "[evoucher] postgres is ready."
fi

# Generate an app key only if one isn't set.
#
# NEVER overwrite an existing key. Beyond sessions, APP_KEY encrypts
# vouchers.qr_payload — the beneficiary fingerprint holding a name, national ID
# and package. Rotate it and every voucher ever issued becomes permanently
# unreadable. There is no recovery.
if ! grep -qE '^APP_KEY=base64:.+' .env 2>/dev/null; then
    echo "[evoucher] generating APP_KEY..."
    php artisan key:generate --force --no-interaction
fi

# Skipped at build time via --no-scripts.
php artisan package:discover --ansi || true

php artisan storage:link || true

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "[evoucher] running migrations..."
    php artisan migrate --force --no-interaction
fi

# Idempotent: roles, the permission catalog, the administrative hierarchy and
# the message templates. Without them a fresh database has no way in and no
# wording to send. DemoDataSeeder is deliberately NOT wired into DatabaseSeeder.
if [ "${RUN_SEEDERS:-true}" = "true" ]; then
    echo "[evoucher] seeding roles, permissions, admin units and message templates..."
    php artisan db:seed --force --no-interaction
fi

# Reconcile the two code-owned catalogs with the database, in case this image is
# newer than the database it just connected to. Both are idempotent.
php artisan db:seed --class=PermissionsSeeder --force --no-interaction || true
php artisan sms:sync-templates || true

# Warnings worth shouting about, because each one is a system that looks healthy
# and silently does not work.
if [ "${MAIL_MAILER:-log}" = "log" ]; then
    echo "[evoucher] WARNING: MAIL_MAILER=log. Web sign-in always sends a one-time"
    echo "[evoucher]          code by email, so NOBODY CAN LOG IN to the console"
    echo "[evoucher]          until SMTP is configured. Until then the code is"
    echo "[evoucher]          written to storage/logs/mail-YYYY-MM-DD.log."
fi

if [ "${AUTH_REQUIRE_SECOND_FACTOR:-true}" = "false" ]; then
    echo "[evoucher] *** WARNING: AUTH_REQUIRE_SECOND_FACTOR=false ***"
    echo "[evoucher]     A CORRECT PASSWORD ALONE SIGNS IN, and also binds the"
    echo "[evoucher]     device it came from. There is no second factor on this"
    echo "[evoucher]     deployment. This is for demonstrations only — turn it"
    echo "[evoucher]     back on before any real beneficiary data is loaded."
fi

if [ "${SMS_GATEWAY:-log}" = "log" ]; then
    echo "[evoucher] NOTE: SMS_GATEWAY=log — messages are recorded but not sent."
fi

# Cache config/routes/views outside local; keep them clear in local for fast
# iteration.
if [ "${APP_ENV:-production}" != "local" ]; then
    php artisan config:cache || true
    php artisan route:cache || true
    php artisan view:cache || true
else
    php artisan optimize:clear || true
fi

echo "[evoucher] startup complete — handing off to: $*"
exec "$@"
