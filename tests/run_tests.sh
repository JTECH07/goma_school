#!/usr/bin/env bash
# Lance la suite complète sur une base SQLite temporaire et un serveur PHP local.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

DB="$(mktemp /tmp/goma_test_XXXXXX.sqlite)"
PORT="$(python3 - <<'PY'
import socket
s = socket.socket()
s.bind(("127.0.0.1", 0))
print(s.getsockname()[1])
s.close()
PY
)"
LOG_INSTALL="$(mktemp /tmp/goma_install_XXXXXX.log)"
LOG_SERVER="$(mktemp /tmp/goma_server_XXXXXX.log)"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  rm -f "$DB" "$LOG_INSTALL" "$LOG_SERVER"
}
trap cleanup EXIT

export DB_DRIVER=sqlite
export DB_SQLITE_PATH="$DB"
export APP_ENV=development
export APP_URL="http://127.0.0.1:$PORT"
export SEED_ADMIN_PASSWORD="Admin12345secret"
export MAIL_FROM="contact@gomaschool.bj"
export MOBILE_MONEY_NUMBER="+229 01 XX XX XX XX"
export WEBHOOK_SECRET="secret-test"

DB_DRIVER=sqlite DB_SQLITE_PATH="$DB" php install.php >"$LOG_INSTALL" 2>&1 || {
  echo "Échec de l'installation de la base de test :"
  cat "$LOG_INSTALL"
  exit 1
}

php -S "127.0.0.1:$PORT" -t "$ROOT" "$ROOT/router.php" >"$LOG_SERVER" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 40); do
  if curl -fsS "http://127.0.0.1:$PORT/index.php" >/dev/null 2>&1; then
    break
  fi
  sleep 0.2
done
if ! curl -fsS "http://127.0.0.1:$PORT/index.php" >/dev/null 2>&1; then
  echo "Le serveur PHP de test n'a pas démarré :"
  cat "$LOG_SERVER"
  exit 1
fi

python3 -u tests/test_e2e.py "$PORT" "$DB"
STATUS=$?
exit "$STATUS"
