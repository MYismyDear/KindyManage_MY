#!/usr/bin/env bash
set -euo pipefail

# Ensure persistent storage directories exist with safe permissions
mkdir -p /var/www/html/storage/logs \
         /var/www/html/storage/private_uploads \
         /var/www/html/storage/sessions
chown -R www-data:www-data /var/www/html/storage
chmod -R 750 /var/www/html/storage

# Wait for MySQL readiness via actual PDO connection (do not rely solely on depends_on)
if [ -n "${DB_HOST:-}" ]; then
    echo "[entrypoint] Waiting for database ${DB_HOST}:${DB_PORT:-3306}..."
    MAX_RETRIES=30
    RETRY=0
    until php -r '
        $host = getenv("DB_HOST") ?: "database";
        $port = getenv("DB_PORT") ?: "3306";
        $db   = getenv("DB_DATABASE") ?: "kindymanage";
        $user = getenv("DB_USERNAME") ?: "kindy_user";
        $pass = getenv("DB_PASSWORD") ?: "";
        try {
            new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $pass, [
                PDO::ATTR_TIMEOUT => 3,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    ' 2>/dev/null; do
        RETRY=$((RETRY + 1))
        if [ "$RETRY" -ge "$MAX_RETRIES" ]; then
            echo "[entrypoint] ERROR: Database did not become ready after ${MAX_RETRIES} attempts." >&2
            exit 1
        fi
        sleep 2
    done
    echo "[entrypoint] Database is ready."
fi

# Drop root privileges when running worker role
if [ "${CONTAINER_ROLE:-web}" = "worker" ]; then
    exec su -s /bin/sh www-data -c "$*"
fi

exec "$@"
