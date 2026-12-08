#!/bin/sh
# bash/shadow_db_import.sh
# $1: Action ('create_and_source' or 'drop')
# $2: Shadow Database Name (e.g. _sage_shadow_12345)
# $3: Path to canonical schema SQL file (required for create_and_source)

set -eu
export PATH="$PATH:/data/data/com.termux/files/usr/bin:/usr/local/bin:/usr/bin:/bin"

ACTION="${1:-}"
SHADOW_DB="${2:-}"
CANONICAL_SQL="${3:-}"

if [ -z "$ACTION" ] || [ -z "$SHADOW_DB" ]; then
    echo "Usage: $0 {create_and_source|drop} <shadow_db_name> [schema_file.sql]" >&2
    exit 1
fi

# Validate shadow DB identifier to prevent SQL injection
case "$SHADOW_DB" in
    *[!a-zA-Z0-9_]*)
        echo "Error: Invalid database identifier: $SHADOW_DB" >&2
        exit 1
        ;;
esac

if command -v realpath >/dev/null 2>&1; then
    SCRIPT_PATH="$(realpath "$0")"
else
    case "$0" in
        /*) SCRIPT_PATH="$0" ;;
        *) SCRIPT_PATH="$(pwd)/$0" ;;
    esac
fi

SCRIPT_DIR="$(cd "$(dirname "$SCRIPT_PATH")" && pwd)"
. "$SCRIPT_DIR/bin_lookup.sh"

MYSQL="$(find_bin mysql)"
if [ -z "$MYSQL" ]; then
    MYSQL="$(require_bin mariadb)"
fi

# Retrieve connection flags without trailing database name
MYSQL_CONN="$("$SCRIPT_DIR/db_name.sh" root-conn-nodb 2>/dev/null || true)"
if [ -z "$MYSQL_CONN" ]; then
    MYSQL_CONN="$("$SCRIPT_DIR/db_name.sh" conn-nodb 2>/dev/null || true)"
fi
if [ -z "$MYSQL_CONN" ]; then
    echo "Error: Could not resolve MySQL connection arguments from .env.local" >&2
    exit 1
fi

if [ "$ACTION" = "create_and_source" ]; then
    if [ -z "$CANONICAL_SQL" ] || [ ! -f "$CANONICAL_SQL" ]; then
        echo "Error: Canonical SQL file not found at $CANONICAL_SQL" >&2
        exit 1
    fi

    echo "[*] Creating shadow database $SHADOW_DB..."
    "$MYSQL" $MYSQL_CONN -e "CREATE DATABASE IF NOT EXISTS \`$SHADOW_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"

    echo "[*] Sourcing canonical schema into $SHADOW_DB..."
    {
        echo "SET NAMES utf8mb4;"
        echo "SET FOREIGN_KEY_CHECKS = 0;"
        echo "USE \`$SHADOW_DB\`;"
        cat "$CANONICAL_SQL"
        echo ""
        echo "SET FOREIGN_KEY_CHECKS = 1;"
    } | "$MYSQL" $MYSQL_CONN

    echo "[✓] Shadow DB populated successfully."

elif [ "$ACTION" = "drop" ]; then
    echo "[*] Dropping shadow database $SHADOW_DB..."
    "$MYSQL" $MYSQL_CONN -e "DROP DATABASE IF EXISTS \`$SHADOW_DB\`;"
    echo "[✓] Shadow DB dropped."
else
    echo "Error: Unknown action $ACTION" >&2
    exit 1
fi
