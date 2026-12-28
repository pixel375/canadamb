#!/usr/bin/env bash
# Bind the current private release to one reviewed, additive migration.
set -Eeuo pipefail
source=$1 sha=$2 live=$3
receipt=deploy/approved-discussion-photo-schema
migration=database/migrations/2026_12_28_230000_create_community_thread_photos_table.php
blob=b2f658a833842efd3ea422b92b05263d54635ad4
[[ "$sha" =~ ^[0-9a-f]{40}$ && "$live" =~ ^[0-9a-f]{40}$ && "$sha" != "$live" ]]
git -C "$source" merge-base --is-ancestor "$live" "$sha"
[[ $(git -C "$source" log -1 --format=%H "$sha" -- "$receipt") == "$sha" ]]
approval=$(git -C "$source" show "$sha:$receipt")
version=$(sed -n 's/^version=//p' <<<"$approval")
[[ "$version" =~ ^[0-9]+[.][0-9]+[.][0-9]+$ && "$approval" == "baseline=$live"$'\n'"version=$version" ]]
git -C "$source" show "$sha:config/release.php" | grep -Fxq "    'version' => '$version',"
[[ $(git -C "$source" diff --name-status --no-renames "$live" "$sha" -- database/) == $'A\t'"$migration" &&
   $(git -C "$source" rev-parse "$sha:$migration") == "$blob" ]]
