#!/bin/sh
# felt container entrypoint.
#   web        migrate, create the admin from FELT_ADMIN_*, serve on :8000
#   worker     process queued research, persona and spec jobs
#   scheduler  run scheduled maintenance (stuck job reaper, pruning)
#   *          any other command, e.g. "php artisan felt:demo"
set -e

cd /var/www/felt

require_app_key() {
    if [ -z "$APP_KEY" ]; then
        echo "APP_KEY is empty. Generate one with:" >&2
        echo "  docker compose run --rm --no-deps app php artisan key:generate --show" >&2
        echo "put it into .env and start again." >&2
        exit 1
    fi
}

wait_for_db() {
    i=0
    until php -r 'try { new PDO("pgsql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 5432).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
        i=$((i + 1))
        if [ "$i" -ge 60 ]; then
            echo "Database not reachable after 60 s." >&2
            exit 1
        fi
        sleep 1
    done
}

case "$1" in
    web)
        require_app_key
        wait_for_db
        php artisan migrate --force
        php artisan felt:user --from-env
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
        exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
        ;;
    worker)
        require_app_key
        wait_for_db
        exec php artisan queue:work redis --queue=default --sleep=1 --tries=1 --timeout=900 --max-time=3600
        ;;
    scheduler)
        require_app_key
        wait_for_db
        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
