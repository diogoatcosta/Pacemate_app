#!/usr/bin/env bash
# Runs every automated test: PHP (unit + integration + HTTP) and JavaScript.
#   ./scripts/test.sh
# The PHP tests use their OWN database (default "pacemate_test"), created automatically and wiped on each run.
set -euo pipefail
cd "$(dirname "$0")/.."

HOST="${DB_HOST:-localhost}"; PORT="${DB_PORT:-5432}"; TEST_DB="${TEST_DB_NAME:-pacemate_test}"
[ -n "${DB_PASSWORD:-}" ] && export PGPASSWORD="$DB_PASSWORD"
PSQL=(psql -h "$HOST" -p "$PORT")
if [ -n "${DB_USER:-}" ]; then PSQL+=(-U "$DB_USER"); fi

case "$TEST_DB" in *test*) ;; *) echo "TEST_DB_NAME must contain the word 'test'."; exit 2;; esac
if ! "${PSQL[@]}" -d postgres -tAc "select 1 from pg_database where datname='$TEST_DB'" | grep -q 1; then
  echo "Creating test database $TEST_DB ..."
  "${PSQL[@]}" -d postgres -q -c "CREATE DATABASE \"$TEST_DB\""
fi

echo "== PHP tests (database: $TEST_DB) =="
TEST_DB_NAME="$TEST_DB" php tests/run.php "$@"

if command -v node >/dev/null; then
  echo; echo "== JavaScript tests =="
  node --test tests/js/*.test.mjs
else
  echo "(node not found: JavaScript tests skipped)"
fi
