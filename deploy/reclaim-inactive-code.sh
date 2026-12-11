#!/usr/bin/env bash
# Invoked inside the guarded update lock, before preparation. Code releases only.
# Never inspect, require, modify or delete any backup, shared data or unknown release.
set -Eeuo pipefail
[[ $# == 2 ]] || exit 2
app=$1
expected=$2
releases="$app/releases"
source="$app/source"
shared="$app/shared"
[[ "$expected" =~ ^[a-f0-9]{40}$ && -d "$app" && ! -L "$app" &&
   -d "$releases" && ! -L "$releases" && -d "$source/.git" &&
   "$(readlink -e "$releases")" == "$releases" &&
   ! -L "$app/release.lock" ]] || exit 1
exec 9>"$app/release.lock"
flock -w 30 9 || exit 1
active="$releases/$expected"
stable() {
    [[ "$(readlink -e "$app/current")" == "$active" &&
       ! -e "$app/update.pause" && ! -L "$app/update.pause" &&
       ! -e "$active/storage/framework/down" && ! -e "$active/storage/framework/maintenance.php" ]]
}
complete() {
    local id=$1 root="$releases/$1" file actual wanted
    [[ "$id" =~ ^[a-f0-9]{40}$ && -d "$root" && ! -L "$root" &&
       "$(readlink -e "$root")" == "$root" && -f "$root/.prepared" &&
       ! -L "$root/.prepared" && -s "$root/.last-preflight" && ! -L "$root/.last-preflight" &&
       -s "$root/vendor/autoload.php" && ! -L "$root/vendor/autoload.php" &&
       -L "$root/.env" && "$(readlink "$root/.env")" == "$shared/.env" &&
       -L "$root/storage/app" && "$(readlink "$root/storage/app")" == "$shared/storage/app" &&
       -L "$root/storage/logs" && "$(readlink "$root/storage/logs")" == "$shared/storage/logs" ]] || return 1
    for file in artisan composer.lock; do
        [[ -s "$root/$file" && ! -L "$root/$file" ]] || return 1
        actual=$(git -C "$source" hash-object "$root/$file") || return 1
        wanted=$(git -C "$source" rev-parse "$id:$file") || return 1
        [[ "$actual" == "$wanted" ]] || return 1
    done
    [[ "$(find -P "$root" -xdev -type d -printf '%D\n' | sort -u)" == "$(stat -c %d "$root")" ]]
}
stable && complete "$expected" || exit 1
history=$(git -C "$source" rev-list --first-parent "$expected")
rollback=
removed=0
for id in $history; do
    [[ "$id" != "$expected" ]] || continue
    [[ -d "$releases/$id" ]] || continue
    complete "$id" || continue
    if [[ -z "$rollback" ]]; then
        rollback=$id
        echo "Protected previous complete code release: $id"
        continue
    fi
    stable && complete "$rollback" && complete "$id" || exit 1
    rm -rf --one-file-system -- "$releases/$id"
    [[ ! -e "$releases/$id" && ! -L "$releases/$id" ]] || exit 1
    removed=$((removed+1))
done
stable || exit 1
echo "Inactive completed code releases reclaimed: $removed; shared data and existing archives untouched."
