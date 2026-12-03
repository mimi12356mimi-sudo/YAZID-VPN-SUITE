#!/bin/bash
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "Run this installer as root." >&2
  exit 1
fi

APP_ROOT="${1:-/var/www/html/mirzaprobotconfig}"
CONFIG_FILE="$APP_ROOT/config.php"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
HELPER_SOURCE="$SCRIPT_DIR/yazid-db-helper.py"

[[ -f "$CONFIG_FILE" ]] || { echo "Missing app config: $CONFIG_FILE" >&2; exit 1; }
[[ -f "$HELPER_SOURCE" ]] || { echo "Missing helper source: $HELPER_SOURCE" >&2; exit 1; }
[[ -r /etc/mysql/debian.cnf ]] || { echo "Missing /etc/mysql/debian.cnf; install/configure MySQL system client credentials first." >&2; exit 1; }
command -v mysql >/dev/null
command -v python3 >/dev/null
command -v sudo >/dev/null
command -v php >/dev/null

PARENT_DB="$(php -r 'require $argv[1]; echo $dbname;' "$CONFIG_FILE")"
[[ "$PARENT_DB" =~ ^[A-Za-z0-9_]{1,64}$ ]] || { echo "Could not safely detect the parent DB name." >&2; exit 1; }

mysql --defaults-file=/etc/mysql/debian.cnf --protocol=socket -Nse "SELECT 1" >/dev/null

# Provision the lifecycle table before the web factory is opened for the first time.
mysql --defaults-file=/etc/mysql/debian.cnf --protocol=socket "$PARENT_DB" <<'SQL'
CREATE TABLE IF NOT EXISTS yazid_bot_instances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    bot_id BIGINT NOT NULL UNIQUE,
    bot_username VARCHAR(191) NOT NULL,
    admin_id BIGINT NOT NULL,
    db_name VARCHAR(64) NOT NULL UNIQUE,
    folder VARCHAR(191) NOT NULL,
    token_cipher MEDIUMTEXT NOT NULL,
    webhook_secret VARCHAR(128) NOT NULL DEFAULT '',
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL

install -o root -g root -m 0750 "$HELPER_SOURCE" /usr/local/sbin/yazid-db-helper
printf '{"parent_db":"%s"}\n' "$PARENT_DB" > /etc/yazid-db-helper.json
chown root:root /etc/yazid-db-helper.json
chmod 0600 /etc/yazid-db-helper.json

cat > /etc/sudoers.d/yazid-db-helper <<'SUDOERS'
www-data ALL=(root) NOPASSWD: /usr/local/sbin/yazid-db-helper ""
SUDOERS
chmod 0440 /etc/sudoers.d/yazid-db-helper
visudo -cf /etc/sudoers.d/yazid-db-helper

# Prove the exact PHP-FPM account can invoke the root helper and reach MySQL.
health="$(printf '{\"action\":\"healthcheck\"}' | runuser -u www-data -- /usr/bin/sudo -n /usr/local/sbin/yazid-db-helper)"
[[ "$health" == *"YAZID_DB_HEALTH_OK"* ]] || { echo "Factory helper healthcheck failed." >&2; exit 1; }

echo "YAZID_DB_HELPER_INSTALLED"
echo "Parent database: $PARENT_DB"
