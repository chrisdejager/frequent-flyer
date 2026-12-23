#!/usr/bin/env bash
# Smoke test for the production images: starts compose.prod.yaml without
# internet access, checks it from the inside, and always tears it down again.
#
# Build first, the script never builds or pulls:
#   docker compose -f compose.prod.yaml build
#   scripts/smoke-test.sh
#
# TAG selects the images (default: latest), as in compose.prod.yaml.
set -euo pipefail

cd "$(dirname "$0")/.."

export APP_ENV_FILE=docker/smoke/app.env
compose=(docker compose -p flights-smoke -f compose.prod.yaml -f compose.smoke.yaml)
failures=0

cleanup() {
  "${compose[@]}" down --remove-orphans >/dev/null 2>&1 || true
}
trap cleanup EXIT

fail() {
  echo "FAIL  $1"
  failures=$((failures + 1))
}

pass() {
  echo "ok    $1"
}

# GET a path through the nginx container. Prints the body, then the status
# code on the last line.
get() {
  "${compose[@]}" exec -T nginx curl -s -w '\n%{http_code}' "http://localhost$1"
}

# expect <path> <status> <text the body must contain>
expect() {
  local response status body
  response=$(get "$1")
  status=${response##*$'\n'}
  body=${response%$'\n'*}

  if [[ "$status" != "$2" ]]; then
    fail "GET $1: expected $2, got $status: ${body:0:200}"
  elif [[ "$body" != *"$3"* ]]; then
    fail "GET $1: body lacks '$3': ${body:0:200}"
  else
    pass "GET $1 → $2"
  fi
}

# in_php <description> <shell command>: runs inside the php container.
in_php() {
  if "${compose[@]}" exec -T php sh -c "$2" >/dev/null 2>&1; then
    pass "$1"
  else
    fail "$1"
  fi
}

"${compose[@]}" up -d --pull never >/dev/null 2>&1 || { "${compose[@]}" up -d --pull never; exit 1; }

for _ in $(seq 30); do
  [[ "$(get / 2>/dev/null | tail -n1)" == 200 ]] && break
  sleep 1
done

# Static: the Vue build is in the nginx image and served from the right root.
expect / 200 '<div id="app">'
asset=$(get / | grep -o '/assets/[^"]*\.js' | head -n1 || true)
if [[ -n "$asset" ]]; then
  expect "$asset" 200 ''
else
  fail "no /assets/*.js referenced in index.html"
fi

# API: nginx → php-fpm → Symfony in prod mode, both routes.
expect /api/search 400 'valid date'
expect '/api/booking-link?ref=x' 400 'Invalid or missing ref'

# A real search on the default route (contracts/route-examples.json, URL-encoded
# as the frontend sends it), with IGNAV_API_KEY empty: the env reaches the
# adapter through the prod container and the user gets the cause, not an
# empty list.
search="/api/search?date=2030-01-15&direction=ab&traveller=default&route=%7B%22v%22%3A1%2C%22from%22%3A%5B%22AMS%22%5D%2C%22to%22%3A%5B%22HEL%22%2C%22TKU%22%5D%2C%22conditions%22%3A%7B%22airlines%22%3A%5B%22AY%22%2C%22SK%22%2C%22KL%22%5D%2C%22maxStops%22%3A1%2C%22maxConnectionMinutes%22%3A120%2C%22connectVia%22%3A%5B%22ARN%22%2C%22CPH%22%5D%2C%22ab%22%3A%7B%22leaveFrom%22%3Anull%2C%22arriveBy%22%3Anull%7D%2C%22ba%22%3A%7B%22leaveFrom%22%3Anull%2C%22arriveBy%22%3Anull%7D%7D%2C%22exceptions%22%3A%5B%7B%22pair%22%3A%5B%22AMS%22%2C%22HEL%22%5D%2C%22conditions%22%3A%7B%22maxStops%22%3A0%2C%22ab%22%3A%7B%22arriveBy%22%3A%2221%3A00%22%7D%2C%22ba%22%3A%7B%22leaveFrom%22%3A%2212%3A00%22%7D%7D%7D%5D%7D"
expect "$search" 503 'IGNAV_API_KEY'

# The request id end to end: sent in through nginx, echoed in the header, and
# in a JSON line of the php container's log. Without internet the booking-link
# call to ignav fails, and the adapter logs a warning for it.
rid="smoke-$RANDOM$RANDOM$RANDOM"
headers=$("${compose[@]}" exec -T nginx curl -s -o /dev/null -D - -H "X-Request-Id: $rid" \
  "http://localhost/api/booking-link?ref=3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1" | tr -d '\r')
if grep -qix "x-request-id: $rid" <<<"$headers"; then
  pass "X-Request-Id $rid echoed through nginx"
else
  fail "X-Request-Id $rid not echoed: ${headers:0:300}"
fi

# logged_as_json <id> [<useCase>]: a line of `logs php` is a JSON object with
# that requestId, and when a use case is given, it is that request's closing
# line. PHP-FPM passes the app's lines on as they are, among its own
# plain-text ones; it may take a moment to pass them on.
logged_as_json() {
  "${compose[@]}" logs --no-log-prefix php 2>&1 | "${compose[@]}" exec -T php php -r '
    foreach (file("php://stdin") as $line) {
        $json = json_decode($line, true);
        if (is_array($json) && ($json["requestId"] ?? null) === $argv[1]
            && ("" === $argv[2] || ($json["context"]["useCase"] ?? null) === $argv[2])) {
            exit(0);
        }
    }
    exit(1);' -- "$1" "${2:-}"
}

# expect_logged <description> <id> [<useCase>]
expect_logged() {
  local ok=1
  for _ in $(seq 5); do
    logged_as_json "$2" "${3:-}" && { ok=0; break; }
    sleep 1
  done
  if (( ok == 0 )); then
    pass "$1"
  else
    fail "$1"
  fi
}

expect_logged "a JSON line in logs php carries request id $rid" "$rid"

# The closing line of a search: written however the request ends, here a 503
# without a key, which costs no ignav call.
rid="smoke-$RANDOM$RANDOM$RANDOM"
"${compose[@]}" exec -T nginx curl -s -o /dev/null -H "X-Request-Id: $rid" \
  "http://localhost$search"
expect_logged "the search's closing line (\"useCase\":\"search\") in logs php carries request id $rid" "$rid" search

# The php image itself.
in_php "container compiles with the prod config" 'php bin/console lint:container'
in_php "no dev dependencies in the image" '! test -d vendor/phpunit'
in_php "php-fpm keeps a log line up to 8192 bytes, whole and undecorated" \
  'php-fpm -tt 2>&1 | grep -q "log_limit = 8192" && php-fpm -tt 2>&1 | grep -q "decorate_workers_output = no"'
in_php "var/ is writable by php-fpm" 'su -s /bin/sh www-data -c "touch var/cache/prod/.smoke && rm var/cache/prod/.smoke"'

# The guarantee behind all of the above: nothing here can reach the internet.
in_php "no internet access from the stack" '! php -r "exit(@fsockopen(\"ignav.com\", 443, \$c, \$m, 3) ? 0 : 1);"'

if (( failures > 0 )); then
  echo "--- php logs"
  "${compose[@]}" logs --tail 30 php
  echo "$failures check(s) failed"
  exit 1
fi

echo "all checks passed"
