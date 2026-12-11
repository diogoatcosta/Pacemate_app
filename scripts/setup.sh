#!/usr/bin/env bash
# Creates the local PostgreSQL database, the tables and the demo data.
#   ./scripts/setup.sh           create the database if needed, build tables if needed, load demo data
#   ./scripts/setup.sh --reset   delete everything in the database first (local development only!)
# Uses DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD if set. Defaults: localhost, 5432, pacemate, your Mac user.
set -euo pipefail
cd "$(dirname "$0")/.."

HOST="${DB_HOST:-localhost}"; PORT="${DB_PORT:-5432}"; NAME="${DB_NAME:-pacemate}"
[ -n "${DB_PASSWORD:-}" ] && export PGPASSWORD="$DB_PASSWORD"
PSQL=(psql -h "$HOST" -p "$PORT" -v ON_ERROR_STOP=1 -q)
if [ -n "${DB_USER:-}" ]; then PSQL+=(-U "$DB_USER"); fi

command -v psql >/dev/null || { echo "psql not found. Install PostgreSQL first (Mac: brew install postgresql@16 && brew services start postgresql@16)."; exit 1; }
"${PSQL[@]}" -d postgres -c "select 1" >/dev/null 2>&1 || { echo "Cannot connect to PostgreSQL on $HOST:$PORT. Is it running? (Mac: brew services start postgresql@16)"; exit 1; }

case "$NAME" in
  *[!a-zA-Z0-9_]*|'') echo "Invalid database name: $NAME"; exit 1;;
esac

if ! "${PSQL[@]}" -d postgres -tAc "select 1 from pg_database where datname='$NAME'" | grep -q 1; then
  echo "Creating database $NAME ..."
  "${PSQL[@]}" -d postgres -c "CREATE DATABASE \"$NAME\""
fi

if [ "${1:-}" = "--reset" ]; then
  echo "Resetting $NAME (all tables dropped) ..."
  "${PSQL[@]}" -d "$NAME" -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
fi

if ! "${PSQL[@]}" -d "$NAME" -tAc "select to_regclass('public.users')" | grep -q users; then
  echo "Creating tables ..."
  "${PSQL[@]}" -d "$NAME" -f db/schema.sql
else
  echo "Tables already exist (use --reset to rebuild)."
fi

echo "Loading demo data ..."
"${PSQL[@]}" -d "$NAME" -f db/seed.sql

cat <<MSG

Done. Start the app with:   ./scripts/serve.sh
Then open:                  http://localhost:8000
Demo logins (password pacemate123):
  runner      ana.runner@example.com
  organizer   sofia.organizer@example.com
MSG
