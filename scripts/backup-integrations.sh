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
echo "Backup: $archive"
