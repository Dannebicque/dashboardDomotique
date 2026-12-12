#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
destination="${1:-$HOME/dashboard-backups}"
mkdir -p "$destination"
destination=$(cd "$destination" && pwd)
[[ -f api/.env.local ]] || { echo "Missing api/.env.local" >&2; exit 1; }
lock="$destination/.backup-lock"
mkdir "$lock" || { echo "Backup already running" >&2; exit 1; }
stage=$(mktemp -d "$destination/.stage.XXXXXX")
running=$(docker compose ps --status running --services)
resume=0
cleanup(){
  if [[ "$resume" == 1 ]]; then
    for service in php scheduler climate hue-events web; do
      if grep -qx "$service" <<< "$running"; then docker compose start "$service" || true; fi
    done
  fi
  rm -rf "$stage"; rmdir "$lock"
}
trap cleanup EXIT
resume=1
docker compose stop web hue-events scheduler climate php
docker compose run --rm --no-deps -T php tar -czf - -C /var/www/api/var/integrations . > "$stage/integrations.tar.gz"
tar -tzf "$stage/integrations.tar.gz" >/dev/null
cp api/.env.local "$stage/api.env.local"
[[ ! -f .env ]] || cp .env "$stage/compose.env"
git rev-parse HEAD > "$stage/revision"
stamp=$(date +%Y%m%d-%H%M%S)
archive="$destination/dashboard-$stamp.tar.gz"
tar -czf "$stage/full.tar.gz" -C "$stage" integrations.tar.gz api.env.local revision $( [[ ! -f "$stage/compose.env" ]] || echo compose.env )
tar -tzf "$stage/full.tar.gz" >/dev/null
mv "$stage/full.tar.gz" "$archive"
for service in php scheduler climate hue-events web; do
  if grep -qx "$service" <<< "$running"; then docker compose start "$service"; fi
done
resume=0
docker compose exec -T php sh -c 'date +%s > var/integrations/.backup-health.tmp && mv var/integrations/.backup-health.tmp var/integrations/backup-health' || echo "Backup saved; status unavailable" >&2
# Retain newest 7 distinct days, 4 ISO weeks and 3 months (union).
python3 - "$destination" <<'PY'
import pathlib, datetime, sys, re
root=pathlib.Path(sys.argv[1])
seen=[set(),set(),set()]
for p in sorted(root.glob('dashboard-*.tar.gz'),reverse=True):
    if not re.fullmatch(r'dashboard-\d{8}-\d{6}\.tar\.gz',p.name): continue
    try: d=datetime.datetime.strptime(p.name[10:18],'%Y%m%d').date()
    except ValueError: continue
    keys=[d,d.isocalendar()[:2],(d.year,d.month)]
    keep=False
    for s,k,n in zip(seen,keys,[7,4,3]):
        if k not in s and len(s)<n: s.add(k);keep=True
    if not keep: p.unlink()
PY
echo "Backup: $archive"
