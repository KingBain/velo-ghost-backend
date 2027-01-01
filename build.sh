#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
# Explicit allowlist. Never append to an existing archive or include live settings.
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
files=(index.php private/{.htaccess,api.php,config.example.php,db.php,oidc.php,records.php,schema.sql,sessions.sql})
for file in "${files[@]}"; do
  [[ -f "$file" && ! -L "$file" ]] || exit 1
done
zip -Xq "$tmp/package.zip" "${files[@]}"
unzip -tq "$tmp/package.zip"
mv "$tmp/package.zip" velo-ghost-backend.zip
