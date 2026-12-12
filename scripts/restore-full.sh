#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
archive="${1:?Usage: bash scripts/restore-full.sh ARCHIVE}"
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
python3 - "$archive" "$stage" <<'PY'
import tarfile, pathlib, sys
root=pathlib.Path(sys.argv[2])
with tarfile.open(sys.argv[1],'r:gz') as t:
    allowed={'integrations.tar.gz','api.env.local','compose.env','revision'}
    members=t.getmembers()
    names=[m.name for m in members]
    if len(names)!=len(set(names)) or not {'integrations.tar.gz','api.env.local','revision'}<=set(names): raise ValueError('Invalid manifest')
    for m in members:
        if m.name not in allowed or not m.isfile(): raise ValueError('Invalid archive member')
        with t.extractfile(m) as src, (root/m.name).open('wb') as dst:
            import shutil
            shutil.copyfileobj(src,dst)
with tarfile.open(root/'integrations.tar.gz','r:gz') as t:
    for m in t:
        p=pathlib.PurePosixPath(m.name)
        if p.is_absolute() or '..' in p.parts or not (m.isfile() or m.isdir()): raise ValueError('Unsafe volume member')
        if m.isfile():
            with t.extractfile(m) as f:
                while f.read(1024*1024): pass
PY
echo "Archive revision: $(cat "$stage/revision")"
echo "Current revision: $(git rev-parse HEAD)"
echo "Restore replaces integration data and api/.env.local. Existing services will be stopped."
read -r -p "Type RESTORE to continue: " answer
[[ "$answer" == RESTORE ]] || exit 1
if [[ -f api/.env.local ]]; then
  bash scripts/backup-full.sh "$HOME/dashboard-pre-restore"
else
  echo "Initialize api/.env.local and the Docker stack before restoring." >&2; exit 1
fi
docker compose stop web hue-events scheduler climate php
# On failure leave the stack stopped for inspection.
docker compose run --rm --no-deps -T --user root php sh -ec 'cd /var/www/api/var/integrations; find . -mindepth 1 -maxdepth 1 -exec rm -rf {} +; tar -xzf -; chown -R www-data:www-data .; chmod -R go-rwx .' < "$stage/integrations.tar.gz"
cp "$stage/api.env.local" api/.env.local
chmod 600 api/.env.local
if [[ -f "$stage/compose.env" ]]; then cp "$stage/compose.env" .env; chmod 600 .env; fi
echo "Review LAN addresses and OAuth callback URLs in api/.env.local before restarting."
echo "Run: docker compose up -d --build"
