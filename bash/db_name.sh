#!/usr/bin/env bash
# db_name.sh – outputs DB names, MySQL CLI args, or datadir from ../.env.local
# Usage:
#   ./db_name.sh               -> project DB name (DATABASE_URL)
#   ./db_name.sh sys           -> system DB name (DATABASE_SYS_URL)
#   ./db_name.sh root          -> root DB name (DATABASE_ROOT_URL)
#   ./db_name.sh both          -> project + sys DB names
#   ./db_name.sh conn          -> mysql CLI args for project DB
#   ./db_name.sh conn-nodb     -> mysql CLI args for project server (no DB arg)
#   ./db_name.sh sys-conn      -> mysql CLI args for system DB
#   ./db_name.sh sys-conn-nodb -> mysql CLI args for system server (no DB arg)
#   ./db_name.sh root-conn     -> mysql CLI args for root URL
#   ./db_name.sh root-conn-nodb-> mysql CLI args for root URL (no DB arg)
#   ./db_name.sh datadir       -> DATABASE_DATADIR

ENV_FILE="$(dirname "$0")/../.env.local"

if [ ! -f "$ENV_FILE" ]; then
  echo "Error: .env.local not found at $ENV_FILE" >&2
  exit 1
fi

get_dbname_from_url() {
  local key="$1"
  local line
  line=$(grep -E "^${key}=" "$ENV_FILE" | head -n 1 || true)
  if [ -z "$line" ]; then
    return 1
  fi
  line=${line#*=}
  line=${line#\"}
  line=${line%\"}
  line=${line#mysql://}
  local hostport_and_rest=${line#*@}
  if [[ "$hostport_and_rest" != *"/"* ]]; then
    return 1
  fi
  local db_and_more=${hostport_and_rest#*/}
  local db="${db_and_more%%\?*}"
  [ -z "$db" ] && return 1
  echo "$db"
}

get_mysql_args_from_url() {
  local key="$1"
  local include_db="${2:-1}"
  local line
  line=$(grep -E "^${key}=" "$ENV_FILE" | head -n 1 || true)
  if [ -z "$line" ]; then
    return 1
  fi
  line=${line#*=}
  line=${line#\"}
  line=${line%\"}
  line=${line#mysql://}

  local userpass="" hostport_and_rest="" hostport="" db_and_more="" user="" pass="" host="" port="" db=""

  if [[ "$line" == *"@"* ]]; then
    userpass=${line%@*}
    hostport_and_rest=${line#*@}
  else
    hostport_and_rest="$line"
  fi

  if [[ "$hostport_and_rest" == *"/"* ]]; then
    hostport=${hostport_and_rest%%/*}
    db_and_more=${hostport_and_rest#*/}
    db="${db_and_more%%\?*}"
  else
    hostport="${hostport_and_rest%%\?*}"
    db=""
  fi

  if [ -n "$userpass" ]; then
    if [[ "$userpass" == *":"* ]]; then
      user="${userpass%%:*}"
      pass="${userpass#*:}"
    else
      user="$userpass"
    fi
  fi

  if [[ "$hostport" == *":"* ]]; then
    host="${hostport%%:*}"
    port="${hostport#*:}"
  else
    host="$hostport"
  fi

  local args=""
  [ -n "$user" ] && args="$args -u $user"
  [ -n "$pass" ] && args="$args -p$pass"
  [ -n "$host" ] && args="$args -h $host"
  [ -n "$port" ] && args="$args -P $port"
  if [ "$include_db" = "1" ] && [ -n "$db" ]; then
    args="$args $db"
  fi

  echo "$args"
}

get_datadir() {
  local line
  line=$(grep -E "^DATABASE_DATADIR=" "$ENV_FILE" | head -n 1 || true)
  if [ -z "$line" ]; then
    echo "Error: DATABASE_DATADIR not defined in $ENV_FILE" >&2
    exit 1
  fi
  echo "${line#*=}" | tr -d '"'
}

case "$1" in
  datadir)
    get_datadir
    ;;
  sys)
    get_dbname_from_url "DATABASE_SYS_URL" || exit 1
    ;;
  both)
    get_dbname_from_url "DATABASE_URL" || echo ""
    get_dbname_from_url "DATABASE_SYS_URL" || echo ""
    ;;
  root)
    get_dbname_from_url "DATABASE_ROOT_URL" || exit 1
    ;;
  conn|main-conn)
    get_mysql_args_from_url "DATABASE_URL" 1 || exit 1
    ;;
  conn-nodb|main-conn-nodb)
    get_mysql_args_from_url "DATABASE_URL" 0 || exit 1
    ;;
  sys-conn)
    get_mysql_args_from_url "DATABASE_SYS_URL" 1 || exit 1
    ;;
  sys-conn-nodb)
    get_mysql_args_from_url "DATABASE_SYS_URL" 0 || exit 1
    ;;
  root-conn)
    get_mysql_args_from_url "DATABASE_ROOT_URL" 1 || exit 1
    ;;
  root-conn-nodb)
    get_mysql_args_from_url "DATABASE_ROOT_URL" 0 || exit 1
    ;;
  "")
    get_dbname_from_url "DATABASE_URL" || exit 1
    ;;
  *)
    get_dbname_from_url "DATABASE_URL" || exit 1
    ;;
esac
