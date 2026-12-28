#!/usr/bin/env bash
# Check the fresh owner receipt and three immutable migration moves.
set -Eeuo pipefail
source=$1 sha=$2 baseline=$3
receipt=deploy/approved-news-schema-base
[[ "$sha" =~ ^[0-9a-f]{40}$ && "$baseline" =~ ^[0-9a-f]{40}$ && "$sha" != "$baseline" ]]
git -C "$source" merge-base --is-ancestor "$baseline" "$sha"
[[ $(git -C "$source" log -1 --format=%H "$sha" -- "$receipt") == "$sha" &&
    $(git -C "$source" show "$sha:$receipt") == "$baseline" &&
    $(git -C "$source" diff --diff-filter=A --name-only "$sha^1" "$sha" -- "$receipt") == "$receipt" ]]

files=(
    '2026_12_26_000001_create_news_automation_runs.php 1f694372c1efead8d5071128394175eaf6042332'
    '2026_12_26_000002_create_news_automation_submissions.php b797bf0a6635afb0ff105d45db19b02f286e8bd8'
    '2026_12_26_000003_create_news_article_locations.php 4f2399eb84b13bdc2c30e9654960ff96b7feb031'
)
added=() removed=()
for pair in "${files[@]}"; do
    read -r file blob <<<"$pair"
    proposed="database/news-automation/$file"
    standard="database/migrations/$file"
    [[ $(git -C "$source" rev-parse "$baseline:$proposed") == "$blob" &&
        $(git -C "$source" rev-parse "$sha:$standard") == "$blob" ]]
    added+=($'A\t'"$standard")
    removed+=($'D\t'"$proposed")
done

expected=$(printf '%s\n' "${added[@]}" "${removed[@]}")
actual=$(git -C "$source" diff --no-renames --name-status "$baseline" "$sha" -- database/ deploy/approved-news-schema-base)
[[ "$actual" == "$expected"$'\nA\t'"$receipt" ]]
