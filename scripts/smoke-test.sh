#!/usr/bin/env bash
set -euo pipefail
base="${DASHBOARD_URL:-http://localhost:8080}"
for attempt in {1..30}; do
  if curl -fsS --max-time 3 "$base/api/health" >/dev/null; then break; fi
  sleep 2
done
curl -fsS --max-time 10 "$base/api/health" | jq -e '.status == "ok"'
curl -fsS --max-time 15 "$base/api/integrations" | jq -e 'type == "object" and has("hue") and has("spotify") and has("netatmo") and has("tahoma") and has("weather")'
for route in / /musique /climat /eclairage /volets /reglages; do
  curl -fsS --max-time 10 "$base$route" | grep -q 'id="app"'
done
asset=$(curl -fsS "$base/" | grep -oE '/assets/[^"]+\.js' | head -n 1)
curl -fsS --max-time 10 "$base$asset" >/dev/null
curl -fsSI "$base/" | grep -i 'cache-control:.*no-store'
curl -fsS -D - -o /dev/null "$base/api/health" | grep -i 'cache-control:.*no-store'
echo "Smoke tests passed"
