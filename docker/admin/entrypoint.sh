#!/bin/sh
set -eu

cd /var/www/html

mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

php artisan package:discover --ansi --no-interaction >/dev/null 2>&1 || true

auto_migrate="${GOGATE_AUTO_MIGRATE:-true}"
case "$(printf '%s' "$auto_migrate" | tr '[:upper:]' '[:lower:]')" in
    0|false|no|off)
        echo "Automatic migrations disabled by GOGATE_AUTO_MIGRATE."
        ;;
    *)
        echo "Waiting for PostgreSQL before running migrations..."
        database_ready=false
        attempt=1
        while [ "$attempt" -le 60 ]; do
            if php -r '
                $dsn = sprintf(
                    "pgsql:host=%s;port=%s;dbname=%s",
                    getenv("DB_HOST") ?: "postgres",
                    getenv("DB_PORT") ?: "5432",
                    getenv("DB_DATABASE") ?: "gogate"
                );
                try {
                    new PDO($dsn, getenv("DB_USERNAME") ?: "", getenv("DB_PASSWORD") ?: "", [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 2,
                    ]);
                    exit(0);
                } catch (Throwable $exception) {
                    exit(1);
                }
            '; then
                database_ready=true
                break
            fi
            sleep 1
            attempt=$((attempt + 1))
        done

        if [ "$database_ready" != "true" ]; then
            echo "PostgreSQL did not become ready; refusing to start Laravel." >&2
            exit 1
        fi

        echo "Running Laravel migrations..."
        if ! php artisan migrate --force --no-interaction; then
            echo "Laravel migration failed; refusing to start the application." >&2
            exit 1
        fi
        ;;
esac

php-fpm -D
exec nginx -g "daemon off;"
