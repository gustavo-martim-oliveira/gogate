#!/bin/sh
set -eu

cd /var/www/html

mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

if [ ! -f .env ]; then
    echo "Environment file not found."

    if [ -f .env.example ]; then
        cp .env.example .env
    else
        echo ".env.example not found." >&2
        exit 1
    fi
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    echo "APP_KEY not configured. Generating Laravel key..."

    php artisan key:generate --force --no-interaction

    echo "APP_KEY successfully generated."
fi

# Remove the APP_KEY injected by Docker Compose.
# Laravel will now load the generated key from the mounted .env file.
unset APP_KEY

# Ensure Laravel does not use stale cached configuration.
php artisan config:clear --no-interaction

database_config="/var/www/html/storage/app/gogate/database.json"
if [ -f "$database_config" ]; then
    eval "$(php -r '
        $path = "/var/www/html/storage/app/gogate/database.json";
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            exit(0);
        }
        foreach ([
            "host" => "DB_HOST",
            "port" => "DB_PORT",
            "database" => "DB_DATABASE",
            "username" => "DB_USERNAME",
            "password" => "DB_PASSWORD",
        ] as $key => $variable) {
            echo "export ".$variable."=".escapeshellarg((string) ($data[$key] ?? ""))."\n";
        }
    ')"
fi

php artisan package:discover --ansi --no-interaction >/dev/null 2>&1 || true

auto_migrate="${GOGATE_AUTO_MIGRATE:-true}"
installation_marker="/var/www/html/storage/app/gogate/installed.lock"
case "$(printf '%s' "$auto_migrate" | tr '[:upper:]' '[:lower:]')" in
    0|false|no|off)
        echo "Automatic migrations disabled by GOGATE_AUTO_MIGRATE."
        ;;
    *)
        if [ ! -f "$installation_marker" ]; then
            echo "GoGate is not installed yet; automatic migrations are deferred until the web installer completes."
            php-fpm -D
            exec nginx -g "daemon off;"
        fi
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
