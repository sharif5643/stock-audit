#!/bin/sh
# Stock Audit App on Render.
# Secrets live ONLY in Render's Environment: APP_KEY (generated), DATABASE_URL (the app's OWN Neon database —
# never the shop's database). The shop is added from AUDIT_SHOP_NAME + AUDIT_SHOP_URL (not secret).
set -e
cd /app
[ -n "$APP_URL" ] || export APP_URL="${RENDER_EXTERNAL_URL:-http://localhost:${PORT:-10000}}"
# Render's generated APP_KEY is a random string, not Laravel's "base64:" 32-byte form: derive a proper key from it.
case "$APP_KEY" in base64:*) ;; "") echo "stock-audit: APP_KEY missing"; exit 1 ;; *)
  APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_KEY"), true));')"; export APP_KEY ;; esac
trim() { printf '%s' "$1" | tr -d '\r\n' | sed 's/^[[:space:]]*//; s/[[:space:]]*$//'; }
DB_URL="$(trim "${DB_URL:-${DATABASE_URL:-}}")"
case "$DB_URL" in
  postgres://*|postgresql://*)
    export DB_CONNECTION=pgsql DB_URL DB_SSLMODE="${DB_SSLMODE:-require}" DB_PG_EMULATE_PREPARES="${DB_PG_EMULATE_PREPARES:-true}" ;;
  *)
    echo "stock-audit: no DATABASE_URL — using a temporary SQLite file (rounds are lost on restart)"
    export DB_CONNECTION=sqlite DB_DATABASE=/tmp/stock_audit.sqlite DB_URL=
    touch /tmp/stock_audit.sqlite ;;
esac
php artisan migrate --force --no-interaction
if [ -n "$AUDIT_SHOP_URL" ]; then
  php artisan shop:add "${AUDIT_SHOP_NAME:-ร้าน}" "$(trim "$AUDIT_SHOP_URL")" || true
fi
php artisan config:cache && php artisan route:cache && php artisan view:cache
exec frankenphp php-server --listen ":${PORT:-10000}" --root public/
