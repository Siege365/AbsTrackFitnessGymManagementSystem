#!/bin/bash
set -e

# Dynamically bind Apache to the platform's $PORT (Railway injects PORT, Render uses 10000)
LISTEN_PORT="${PORT:-10000}"
sed -i "s/Listen [0-9]\+/Listen ${LISTEN_PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]\+>/<VirtualHost *:${LISTEN_PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Clear any stale cached config before evaluating runtime environment variables
php artisan config:clear >/dev/null 2>&1 || true

# If no APP_KEY is set via environment variable, generate one into .env
if [ -z "$APP_KEY" ]; then
    php artisan key:generate --force
fi

# Ensure storage symlink and writable upload directories exist
php artisan storage:link --force >/dev/null 2>&1 || true
mkdir -p /var/www/html/storage/app/public/uploads
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Wait for MySQL/database readiness and run migrations cleanly (handles Railway DB wake-up)
MIGRATED=0
for i in $(seq 1 10); do
    if php artisan migrate --force; then
        MIGRATED=1
        break
    fi
    echo "Database not ready yet (attempt ${i}/10) — retrying in 3s..."
    sleep 3
done

if [ "$MIGRATED" -ne 1 ]; then
    echo "ERROR: Database migrations failed after 10 attempts." >&2
    exit 1
fi

# Seed initial accounts & demo data once if the database has zero users
if [ "${SEED_IF_EMPTY:-true}" = "true" ]; then
    USER_COUNT=$(php -r '
        require "/var/www/html/vendor/autoload.php";
        $app = require "/var/www/html/bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo App\Models\User::withTrashed()->count();
    ' 2>/dev/null || echo "1")

    if [ "$USER_COUNT" = "0" ]; then
        echo "Empty users table detected — running DatabaseSeeder..."
        php artisan db:seed --force
    fi
fi

# Cache config, routes, and views for production performance
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "Starting Apache on port ${LISTEN_PORT}..."
exec apache2-foreground
