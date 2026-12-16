#!/usr/bin/env bash
# Runs the API test suite against a real MySQL database and a throwaway PHP server.
# Usage: tests/run.sh   (override the port with TEST_PORT=8098)
set -euo pipefail
set -o pipefail

cd "$(dirname "$0")/.."

export DB_NAME="${TEST_DB_NAME:-synbarq_test}"
PORT="${TEST_PORT:-8099}"
BASE="http://127.0.0.1:${PORT}"

php scripts/migrate.php >/dev/null

php -S "127.0.0.1:${PORT}" -t . > /tmp/synbarq-test-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT

for _ in $(seq 1 40); do
  if curl -s -o /dev/null "${BASE}/api/admin/session.php"; then
    break
  fi
  sleep 0.25
done

php tests/api_test.php "$BASE"
