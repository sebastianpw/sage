#!/bin/sh
# db_name.sh – outputs DB names, MySQL CLI args, or datadir from ../.env.local

ENV_FILE="$(dirname "$0")/../.env.local"

if [ ! -f "$ENV_FILE" ]; then
  echo "Error: .env.local not found at $ENV_FILE" >&2
  exit 1
fi

get_dbname_from_url() {
  key="$1"
  line=$(grep -E "^${key}=" "$ENV_FILE" | head -n 1 || true)
  [ -z "$line" ] && return 1
  line=${line#*=}
  line=${line#\"}
  line=${line%\"}
  line=${line#mysql://}
  case "$line" in
    *@*) hostport_and_rest=${line#*@} ;;
    *) hostport_and_rest="$line" ;;
  esac
  case "$hostport_and_rest" in
    */*)
      db_and_more=${hostport_and_rest#*/}
      db=${db_and_more%%\?*}
      [ -z "$db" ] && return 1
      echo "$db"
      ;;
    *) return 1 ;;
  esac
}

get_mysql_args_from_url() {
  key="$1"
  include_db="${2:-1}"
  line=$(grep -E "^${key}=" "$ENV_FILE" | head -n 1 || true)
  [ -z "$line" ] && return 1
  line=${line#*=}
  line=${line#\"}
  line=${line%\"}
  line=${line#mysql://}

  userpass=""
  hostport_and_rest=""
  hostport=""
  db_and_more=""
  user=""
  pass=""
  host=""
  port=""
  db=""

  case "$line" in
    *@*)
      userpass=${line%@*}
      hostport_and_rest=${line#*@}
      ;;
    *)
      hostport_and_rest="$line"
      ;;
  esac

  case "$hostport_and_rest" in
    */*)
      hostport=${hostport_and_rest%%/*}
      db_and_more=${hostport_and_rest#*/}
      db=${db_and_more%%\?*}
      ;;
    *)
      hostport=${hostport_and_rest%%\?*}
      db=""
      ;;
  esac

  if [ -n "$userpass" ]; then
    case "$userpass" in
      *:*)
        user=${userpass%%:*}
        pass=${userpass#*:}
        ;;
      *)
        user="$userpass"
        ;;
    esac
  fi

  case "$hostport" in
    *:*)
      host=${hostport%%:*}
      port=${hostport#*:}
      ;;
    *)
      host="$hostport"
      ;;
  esac

  args=""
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
