#!/usr/bin/env bash
# Bind the current private release to one reviewed, additive migration.
set -Eeuo pipefail
source=$1 sha=$2 live=$3
receipt=deploy/approved-business-location-schema
migration=database/migrations/2026_12_31_000001_add_business_location_ownership.php
blob=936f1003fcb2d33fae4586127ffa1f7e060edd7d
[[ "$sha" =~ ^[0-9a-f]{40}$ && "$live" =~ ^[0-9a-f]{40}$ && "$sha" != "$live" ]]
git -C "$source" merge-base --is-ancestor "$live" "$sha"
[[ $(git -C "$source" log -1 --format=%H "$sha" -- "$receipt") == "$sha" ]]
approval=$(git -C "$source" show "$sha:$receipt")
version=$(sed -n 's/^version=//p' <<<"$approval")
[[ "$version" =~ ^[0-9]+[.][0-9]+[.][0-9]+$ && "$approval" == "baseline=$live"$'\n'"version=$version" ]]
git -C "$source" show "$sha:config/release.php" | grep -Fxq "    'version' => '$version',"
[[ $(git -C "$source" diff --name-status --no-renames "$live" "$sha" -- database/) == $'A\t'"$migration" &&
   $(git -C "$source" rev-parse "$sha:$migration") == "$blob" ]]
