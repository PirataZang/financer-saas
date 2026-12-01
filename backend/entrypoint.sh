#!/bin/sh
# Shared by every PHP container (backend, queue, scheduler); CONTAINER_ROLE picks the extra work:
#   web (default)  migrations, seed and the uploads bucket before serving.
#   worker         only caches config, then runs the command (queue:work / schedule:work).
set -e
cd /var/www/html

role="${CONTAINER_ROLE:-web}"

# --- Development only: code mounted from the host, composer available in the image -------------
if [ ! -f vendor/autoload.php ] && command -v composer > /dev/null; then
    echo "Installing Composer dependencies..."
    composer install --no-interaction --prefer-dist
fi
if [ ! -f .env ] && [ -w . ] && [ -f .env.example ]; then
    cp .env.example .env
fi
if [ -w .env ] && ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

# --- Every environment -------------------------------------------------------------------------
if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64:' .env 2> /dev/null; then
    echo "APP_KEY ausente: defina em backend/.env (php artisan key:generate --show)." >&2
    exit 1
fi

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs

echo "Waiting for Postgres at ${DB_HOST:-postgres}:${DB_PORT:-5432}..."
php -r '
    $host = getenv("DB_HOST") ?: "postgres"; $port = (int) (getenv("DB_PORT") ?: 5432);
    for ($i = 0; $i < 60; $i++) {
        if ($s = @fsockopen($host, $port, $errno, $errstr, 2)) { fclose($s); exit(0); }
        sleep(2);
    }
    fwrite(STDERR, "Postgres unreachable\n"); exit(1);
'

if [ "${APP_ENV:-production}" = "production" ]; then
    # Built from the env of this boot: a changed .env takes effect on the next restart.
    php artisan config:cache
    php artisan route:cache
    php artisan event:cache
else
    php artisan optimize:clear > /dev/null
fi

if [ "$role" = "web" ]; then
    php artisan migrate --force --seed
    # Uploads bucket (FILES_DISK=s3). Not fatal: the API still starts, only uploads wait for the storage.
    php artisan files:bucket || echo "Storage de arquivos indisponível." >&2
fi

exec "$@"
