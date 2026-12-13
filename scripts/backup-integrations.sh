#!/usr/bin/env bash
set -euo pipefail
umask 077
destination="${1:-$HOME/dashboard-backups}"
mkdir -p "$destination"
archive="$destination/integrations-$(date +%Y%m%d-%H%M%S).tar.gz"
tmp=$(mktemp "$destination/.integrations.XXXXXX")
trap 'rm -f "$tmp"' EXIT
docker compose exec -T php tar -czf - -C /var/www/api/var/integrations . > "$tmp"
tar -tzf "$tmp" >/dev/null
mv "$tmp" "$archive"
docker compose exec -T php sh -c 'date +%s > var/integrations/.backup-health.tmp && mv var/integrations/.backup-health.tmp var/integrations/backup-health' || echo "Warning: backup created but diagnostic timestamp unavailable" >&2
echo "Backup: $archive"
