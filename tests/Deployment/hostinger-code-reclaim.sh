#!/usr/bin/env bash
set -Eeuo pipefail
repo=$(git rev-parse --show-toplevel)
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
export HOME="$tmp"
app="$HOME/domains/canadamb.ca/canadamb-app"
source="$app/source"
mkdir -p "$app/releases" "$app/shared/storage/app" "$app/shared/storage/logs" "$app/shared/backups" "$source"
printf 'private fixture\n' > "$app/shared/.env"
printf 'data fixture\n' > "$app/shared/storage/app/sentinel"
printf 'archive fixture\n' > "$app/shared/backups/sentinel"
git init -q -b main "$source"
git -C "$source" config user.name 'Fixture'
git -C "$source" config user.email 'fixture@example.invalid'
for i in 1 2 3 4 5; do
    printf '<?php // fixture %s\n' "$i" > "$source/artisan"
    printf '{}\n' > "$source/composer.lock"
    git -C "$source" add artisan composer.lock
    git -C "$source" commit -qm "fixture $i"
    id=$(git -C "$source" rev-parse HEAD)
    root="$app/releases/$id"
    mkdir -p "$root/vendor" "$root/storage/framework"
    cp "$source/artisan" "$source/composer.lock" "$root/"
    printf 'fixture\n' > "$root/vendor/autoload.php"
    touch "$root/.prepared"
    printf 'receipt\n' > "$root/.last-preflight"
    ln -s "$app/shared/.env" "$root/.env"
    ln -s "$app/shared/storage/app" "$root/storage/app"
    ln -s "$app/shared/storage/logs" "$root/storage/logs"
    case "$i" in 1) oldest=$id;; 2) older=$id;; 3) unknown=$id;; 4) rollback=$id;; 5) active=$id;; esac
done
ln -s "$app/releases/$active" "$app/current"
touch "$app/update.lock"
rm "$app/releases/$unknown/.prepared"
touch "$app/update.pause"
if bash "$repo/deploy/reclaim-inactive-code.sh" --pre-intake; then exit 1; fi
test -d "$app/releases/$oldest"
rm "$app/update.pause"
bash "$repo/deploy/reclaim-inactive-code.sh" --pre-intake
test ! -e "$app/releases/$oldest"
test ! -e "$app/releases/$older"
test -d "$app/releases/$unknown"
test -d "$app/releases/$rollback"
test -d "$app/releases/$active"
test "$(cat "$app/shared/storage/app/sentinel")" = 'data fixture'
test "$(cat "$app/shared/backups/sentinel")" = 'archive fixture'
bash "$repo/deploy/reclaim-inactive-code.sh" "$app" "$active"
echo 'Inactive code reclamation, archive/data preservation, pause refusal and idempotency passed.'
