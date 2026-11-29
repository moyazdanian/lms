#!/bin/sh
# Boot preparation for the public demo image.
#
# Differences from the production entrypoint:
#   * There is no required ADMIN_EMAIL/ADMIN_PASSWORD. The demo ships fixed
#     accounts created by DemoSeeder and shown on the login page.
#   * The first boot runs `migrate:fresh --seed`, so the sample catalogue is
#     complete on the first request. Later boots only apply new migrations;
#     the nightly reset command rebuilds the data.
set -e

cd /var/www/html

KEY_FILE="storage/app/.app-key"
INSTALL_MARKER="storage/app/.demo-installed"

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# APP_KEY: reuse the one generated on the first boot unless it is provided.
if [ -z "${APP_KEY:-}" ]; then
    if [ -f "$KEY_FILE" ]; then
        APP_KEY="$(cat "$KEY_FILE")"
    else
        APP_KEY="base64:$(openssl rand -base64 32)"
        printf '%s' "$APP_KEY" > "$KEY_FILE"
        echo "Generated APP_KEY for this demo installation."
    fi
    export APP_KEY
fi

# public/storage -> storage/app/public (thumbnails, logos, avatars).
if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    ln -s ../storage/app/public public/storage
fi

wait_for_database() {
    attempts=0
    while [ "$attempts" -lt 90 ]; do
        if php -r '
            $host = getenv("DB_HOST") ?: "127.0.0.1";
            $port = getenv("DB_PORT") ?: "3306";
            $db   = getenv("DB_DATABASE") ?: "skillforge_demo";
            try {
                new PDO(
                    "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",
                    getenv("DB_USERNAME") ?: "root",
                    getenv("DB_PASSWORD") ?: "",
                    [PDO::ATTR_TIMEOUT => 3]
                );
            } catch (Throwable $e) {
                exit(1);
            }
        ' 2>/dev/null; then
            return 0
        fi
        attempts=$((attempts + 1))
        sleep 2
    done

    echo "Database at ${DB_HOST}:${DB_PORT} did not become available in time." >&2
    exit 1
}

echo "Waiting for the database..."
wait_for_database

if [ ! -f "$INSTALL_MARKER" ]; then
    echo "First boot: creating the demo database and media..."
    php artisan migrate:fresh --seed --force
    touch "$INSTALL_MARKER"
else
    # New image releases may contain migrations. This never reseeds, so an
    # operator restart does not destroy a demo in progress; the nightly
    # `demo:reset` and the manual command do that on purpose.
    php artisan migrate --force
fi

php artisan config:cache >/dev/null

# Migrations run here as root, so ownership is fixed afterwards: php-fpm
# (www-data) and the scheduled reset must be able to write logs, caches and
# uploaded files.
chown -R www-data:www-data storage bootstrap/cache
find storage -type d -exec chmod 755 {} +
find storage -type f -exec chmod 644 {} +

echo "Demo ready. Sign in with the accounts listed on the login page."
exec supervisord -c /etc/supervisord.conf
