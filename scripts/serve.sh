#!/usr/bin/env bash
# Runs the app locally with PHP's built-in server. Stop it with Ctrl+C.
set -euo pipefail
cd "$(dirname "$0")/.."
command -v php >/dev/null || { echo "PHP not found. Mac: brew install php"; exit 1; }
PORT="${PORT:-8000}"
echo "PaceMate running at http://localhost:$PORT   (Ctrl+C to stop)"
PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" exec php -S "localhost:$PORT" -t public
