#!/usr/bin/env bash

# One approved prelaunch UPDATE, never the initial installation.
# Prepare while the old release is still serving, then pause writes, back up,
# fingerprint the schema, activate and verify. No public_html directory rename.
set -Eeuo pipefail
umask 077

usage() {
    echo "Usage: CANADAMB_PRODUCTION_DB=exact_database bash hostinger-upgrade.sh SITE_HOME TARGET_SHA VITE_BUILD [allow-reviewed-db-changes]" >&2
    exit 2
}
[[ $# -ge 3 && $# -le 4 ]] || usage

site=$(cd "$1" && pwd -P)
sha=$2
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || usage
assets=$(cd "$3" && pwd -P)
allow_database_changes=${4:-false}
[[ "$allow_database_changes" == false || "$allow_database_changes" == true ]] || usage
approved_manifest=${CANADAMB_APPROVED_FEATURE_MANIFEST:-}
other_rural_manifest=${CANADAMB_APPROVED_OTHER_RURAL_MANIFEST:-}
if [[ -n "$other_rural_manifest" ]]; then
    [[ -z "$approved_manifest" && "$allow_database_changes" == true && "$other_rural_manifest" == '921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3' ]] || usage
fi
if [[ -n "$approved_manifest" ]]; then
    [[ "$allow_database_changes" == true && "$approved_manifest" =~ ^[a-f0-9]{64}$ ]] || usage
fi

app="$site/canadamb-app"
source="$app/source"
web="$site/public_html"
release="$app/releases/$sha"
database="${CANADAMB_PRODUCTION_DB:-}"
php="${CANADAMB_PHP_BIN:-/usr/bin/php}"
composer="${CANADAMB_COMPOSER_BIN:-/usr/local/bin/composer}"
[[ "$database" =~ ^[a-zA-Z0-9_]{1,64}$ &&
   -x "$php" && -x "$composer" && -d "$web" && ! -L "$web" &&
   -d "$source/.git" && -f "$app/shared/.env" && ! -L "$app/shared/.env" ]] || usage
[[ -s "$assets/source-commit" && $(cat "$assets/source-commit") == "$sha" &&
   -s "$assets/manifest.json" && -d "$assets/assets" ]] || usage

# Serialize complete updates independently of per-command release locks.
exec 8>"$app/update.lock"
flock -w 120 8 || { echo "Update lock remained busy after 120 seconds; no release changed." >&2; exit 1; }
old=$(readlink -e "$app/current" || true)
[[ "$old" == "$app/releases/"* && -s "$old/artisan" && "$old" != "$release" ]] || {
    echo "No valid previous live release, or requested SHA is already active." >&2
    exit 1
}
old_sha=${old##*/}
[[ "$old_sha" =~ ^[0-9a-f]{40}$ ]] || exit 1
[[ -s "$old/vendor/autoload.php" ]] || exit 1
# Do not prepare another release during an interrupted opening transition.
# This ordinary path still supports only private production (including a
# confirmed reclosure); public-phase-preserving updates are a separate mode.
if [[ -e "$app/opening-boundary.json" || -L "$app/opening-boundary.json" ]]; then
    [[ -f "$old/deploy/public-opening-files.php" ]] || exit 1
    opening_record=$("$php" "$old/deploy/public-opening-files.php" read)
    [[ "$opening_record" =~ ^stable:[a-f0-9]{40}:[1-9][0-9]{0,19}:private:false:false:0$ ]] || {
        echo 'Private deployment refuses an unfinished or public opening boundary.' >&2; exit 1;
    }
fi
[[ -s "$web/index.php" && -s "$web/.htaccess" && ! -e "$web/.git" ]] || exit 1
[[ -s "$app/shared/storage/oauth-private.key" && -s "$app/shared/storage/oauth-public.key" ]] || exit 1

# Use immutable Git object content. Working-copy files previously became empty
# on the actual Hostinger account; do not execute those mutable copies.
git -C "$source" cat-file -e "$sha^{commit}"
git -C "$source" cat-file -e "$old_sha^{commit}"
git -C "$source" merge-base --is-ancestor "$old_sha" "$sha" || {
    echo "Target must descend from currently deployed code." >&2
    exit 1
}
git -C "$source" cat-file -e "$sha:deploy/hostinger-release.sh"
if [[ -n "$approved_manifest" ]]; then
    [[ $(git -C "$source" show "$sha:deploy/approved-integrated-feature-manifest") == "$approved_manifest" ]] || { echo 'Manifest not approved by exact candidate.' >&2; exit 1; }
    # Explicit approved proposal batch is not blanket approval of unrelated standard migrations.
    [[ -z $(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/migrations/ database/seeders/) ]] || { echo 'Unexpected standard migration/seeder change in feature activation.' >&2; exit 1; }
fi
if [[ -n "$other_rural_manifest" ]]; then
    [[ $(git -C "$source" show "$sha:deploy/approved-other-rural-manifest") == "$other_rural_manifest" ]] || { echo 'Other/Rural manifest not approved by exact candidate.' >&2; exit 1; }
    [[ -z $(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/migrations/ database/seeders/ database/proposed-migrations/) ]] || { echo 'Unexpected unrelated schema or seeder change.' >&2; exit 1; }
fi
[[ $(git -C "$source" cat-file -s "$sha:deploy/hostinger-release.sh") -gt 10000 ]] || exit 1

changed_database=$(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/migrations/ database/seeders/)
if [[ -n "$changed_database" && "$allow_database_changes" != true ]]; then
    echo "Database migrations or seeders differ. Obtain reviewed database-change approval before deploying." >&2
    printf 'CANADAMB_MIGRATION_APPROVAL_REQUIRED %s\n' "$sha"
    exit 78
fi

# Recheck the commit-bound receipt against the actual live baseline before
# preparing a release or pausing traffic. No general migration approval.
category_receipt=deploy/approved-marketplace-category-base
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$category_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$category_receipt" 2>/dev/null; then
    category_path=database/migrations/2026_12_10_000044_add_hunting_trapping_listing_category.php
    category_blob=e9ffa7700b659e24aa446d4057e220b287669807
    if [[ "$changed_database" == 'database/migrations/2026_12_13_000045_add_food_listing_category.php' ]]; then
        category_path=database/migrations/2026_12_13_000045_add_food_listing_category.php
        category_blob=aa1321a9b6565f0545de76ac99de156f59c60102
    fi
    [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" &&
        $(git -C "$source" show "$sha:$category_receipt") == "$old_sha" &&
        "$changed_database" == "$category_path" &&
        $(git -C "$source" diff --diff-filter=A --name-only "$old_sha" "$sha" -- "$category_path") == "$category_path" &&
        $(git -C "$source" rev-parse "$sha:$category_path") == "$category_blob" &&
        -z $(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/proposed-migrations/) ]] || {
        echo 'Category approval does not match the live baseline or exact migration.' >&2; exit 1;
    }
fi

# Only the fresh approval receipt, exact live baseline and reviewed blob
# can authorize the IP table. Other pending schema changes still fail closed.
ip_receipt=deploy/approved-member-ip-schema-base
ip_path=database/migrations/2026_12_24_210000_create_member_ip_records_table.php
ip_blob=6efe76ad6261f6460e3effc09902a73390901ad6
reviewed_ip=false
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$ip_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$ip_receipt" 2>/dev/null; then
    [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" &&
        $(git -C "$source" show "$sha:$ip_receipt") == "$old_sha" &&
        "$changed_database" == "$ip_path" &&
        $(git -C "$source" diff --diff-filter=A --name-only "$old_sha" "$sha" -- "$ip_path") == "$ip_path" &&
        $(git -C "$source" rev-parse "$sha:$ip_path") == "$ip_blob" &&
        -z $(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/proposed-migrations/) ]] || {
        echo 'Member IP approval does not match the live baseline or exact migration.' >&2; exit 1;
    }
    reviewed_ip=true
fi

# A News activation is a separate schema-only release. Recheck against the
# actual live baseline even if a dispatcher supplied general database approval.
news_receipt=deploy/approved-news-schema-base
reviewed_news=false
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$news_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$news_receipt" 2>/dev/null; then
    if ! [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" ]] ||
        ! git -C "$source" show "$sha:deploy/check-news-schema-approval.sh" | bash -s -- "$source" "$sha" "$old_sha"; then
        echo 'News schema approval does not match the live baseline or exact migration batch.' >&2
        exit 1
    fi
    reviewed_news=true
fi

# Determine the permitted plan options from the pinned Git objects before
# pausing. The plan itself and its live database checks still run after drain.
plan_args=()
reviewed_email_path=database/migrations/2026_12_09_000042_create_transactional_email_tables.php
if [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" &&
      "$changed_database" == "$reviewed_email_path" &&
      $(git -C "$source" diff --diff-filter=A --name-only "$old_sha" "$sha" -- "$reviewed_email_path") == "$reviewed_email_path" &&
      $(git -C "$source" rev-parse "$sha:$reviewed_email_path") == '382c75623bc1b0e46a2ad964632a96641699ef69' ]]; then
    plan_args+=(--reviewed-email-schema)
fi
reviewed_weather_path=database/migrations/2026_12_09_000043_create_member_weather_preferences.php
if [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" &&
      "$changed_database" == "$reviewed_weather_path" &&
      $(git -C "$source" diff --diff-filter=A --name-only "$old_sha" "$sha" -- "$reviewed_weather_path") == "$reviewed_weather_path" &&
      $(git -C "$source" rev-parse "$sha:$reviewed_weather_path") == 'a6286958a2a18a014f5a20a09c5913d456f0d044' ]]; then
    plan_args+=(--reviewed-weather-schema)
fi
reviewed_category_path=database/migrations/2026_12_10_000044_add_hunting_trapping_listing_category.php
reviewed_category_blob=e9ffa7700b659e24aa446d4057e220b287669807
if [[ "$changed_database" == 'database/migrations/2026_12_13_000045_add_food_listing_category.php' ]]; then
    reviewed_category_path=database/migrations/2026_12_13_000045_add_food_listing_category.php
    reviewed_category_blob=aa1321a9b6565f0545de76ac99de156f59c60102
fi
if [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" &&
      "$changed_database" == "$reviewed_category_path" &&
      $(git -C "$source" diff --diff-filter=A --name-only "$old_sha" "$sha" -- "$reviewed_category_path") == "$reviewed_category_path" &&
      $(git -C "$source" rev-parse "$sha:$reviewed_category_path") == "$reviewed_category_blob" &&
      -z $(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/proposed-migrations/) ]]; then
    plan_args+=(--reviewed-category)
fi
if [[ "$reviewed_ip" == true ]]; then
    plan_args+=(--reviewed-member-ip-schema)
fi
if [[ "$reviewed_news" == true ]]; then
    plan_args+=(--reviewed-news-schema)
fi
discussion_receipt=deploy/approved-discussion-photo-schema
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$discussion_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$discussion_receipt" 2>/dev/null; then
    if ! [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" ]] ||
        ! git -C "$source" show "$sha:deploy/check-discussion-photo-approval.sh" | bash -s -- "$source" "$sha" "$old_sha"; then
        echo 'Discussion photo approval does not match the live baseline or reviewed migration.' >&2
        exit 1
    fi
    plan_args+=(--reviewed-discussion-photo-schema)
fi
jobs_receipt=deploy/approved-job-application-schema
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$jobs_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$jobs_receipt" 2>/dev/null; then
    if ! [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" ]] ||
        ! git -C "$source" show "$sha:deploy/check-job-application-approval.sh" | bash -s -- "$source" "$sha" "$old_sha"; then
        echo 'Job application approval does not match the live baseline or reviewed migration.' >&2
        exit 1
    fi
    plan_args+=(--reviewed-job-application-schema)
fi

homepage_receipt=deploy/approved-homepage-preference-schema
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$homepage_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$homepage_receipt" 2>/dev/null; then
    if ! [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" ]] ||
        ! git -C "$source" show "$sha:deploy/check-homepage-preference-approval.sh" | bash -s -- "$source" "$sha" "$old_sha"; then
        echo 'Homepage preference approval does not match the live baseline or reviewed migration.' >&2
        exit 1
    fi
    plan_args+=(--reviewed-homepage-preference-schema)
fi

profile_review_receipt=deploy/approved-profile-review-schema
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$profile_review_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$profile_review_receipt" 2>/dev/null; then
    if ! [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" ]] ||
        ! git -C "$source" show "$sha:deploy/check-profile-review-approval.sh" | bash -s -- "$source" "$sha" "$old_sha"; then
        echo 'Profile review approval does not match the live baseline or reviewed migration.' >&2
        exit 1
    fi
    plan_args+=(--reviewed-profile-review-schema)
fi

business_location_receipt=deploy/approved-business-location-schema
if [[ $(git -C "$source" log -1 --format=%H "$sha" -- "$business_location_receipt") == "$sha" ]] &&
   git -C "$source" cat-file -e "$sha:$business_location_receipt" 2>/dev/null; then
    if ! [[ "$allow_database_changes" == true && -z "$approved_manifest" && -z "$other_rural_manifest" ]] ||
        ! git -C "$source" show "$sha:deploy/check-business-location-approval.sh" | bash -s -- "$source" "$sha" "$old_sha"; then
        echo 'Business location approval does not match the live baseline or reviewed migration.' >&2
        exit 1
    fi
    plan_args+=(--reviewed-business-location-schema)
fi

export CANADAMB_DEPLOYMENT_MODE=production-update
export CANADAMB_PRODUCTION_DB="$database"
export CANADAMB_PHP_BIN="$php"
export CANADAMB_COMPOSER_BIN="$composer"
export CANADAMB_APPROVED_CURRENT_SHA="$old_sha"
export CANADAMB_ACTIVATION_CONFIRMED="$sha"
export CANADAMB_PRODUCTION_CONFIRMED="$database"
unset CANADAMB_STAGING_DB

run_release_step() {
    git -C "$source" show "$sha:deploy/hostinger-release.sh" |
      bash -s -- "$@"  # pipefail required
}

timed() {
    local label=$1 started=$SECONDS status=0
    shift
    "$@" || status=$?
    printf 'CANADAMB_TIMING update %s seconds=%d status=%d\n' "$label" "$((SECONDS - started))" "$status" >&2 || :
    return "$status"
}

# Reclaim only known older code releases, retaining active and previous complete
# code. No backup inspection or retention prerequisite. Failure is non-blocking.
if ! git -C "$source" show "$sha:deploy/reclaim-inactive-code.sh" | bash -s -- "$app" "$old_sha"; then
    echo 'Code-only housekeeping unavailable; continuing guarded preparation.' >&2
fi

# First prepare release while the OLD application is still live.
echo "Preparing private update $sha; prior release $old_sha."
if ! timed prepare run_release_step prepare "$site" "$sha" "$assets"; then
    # Only classify the private log; never forward raw lines or credentials.
    log="$app/shared/storage/logs/release-$sha.log"
    if [[ -f "$log" && ! -L "$log" ]]; then
        if tail -n 100 "$log" | grep -Ei 'Disk quota exceeded|No space left on device' >/dev/null; then
            echo 'Preparation failure classification: storage quota or space error.' >&2
        elif tail -n 100 "$log" | grep -Ei 'Permission denied|Read-only file system' >/dev/null; then
            echo 'Preparation failure classification: filesystem access error.' >&2
        else
            echo 'Preparation failure classification: other or unknown; private log retained.' >&2
        fi
    fi
    exit 1
fi
[[ -f "$release/.prepared" && -s "$release/artisan" ]] || {
    echo "Prepared receipt missing; stopping before downtime." >&2
    exit 1
}

state=preparing
maintenance_started=
paused_marker="$app/update.pause"
cleanup() {
    status=$?
    if (( status != 0 )); then
        if [[ -n "$maintenance_started" ]]; then
            printf 'CANADAMB_TIMING update maintenance_until_failure seconds=%d status=%d\n' "$((SECONDS - maintenance_started))" "$status" >&2 || :
        fi
        echo "CanadaMB update FAILED at stage $state. Inspect private release logs." >&2
        if [[ ( "$state" == pausing || "$state" == paused ) && $(readlink -f "$app/current" || true) == "$old" ]]; then
            # Safe recovery: migration/activation has NOT started.
            "$php" "$old/artisan" up >/dev/null 2>&1 || true
            rm -f "$paused_marker"
            echo "Old release resumed after pre-activation failure." >&2
        elif [[ "$state" == activating || "$state" == verifying ]]; then
            echo "Leave maintenance/cron pause in place; review partial migrations before recovery." >&2
        fi
    fi
}
trap cleanup EXIT

# A planned cron command must respect this marker; the shared release lock
# allows any existing bounded scheduler invocation to drain before preflight.
[[ ! -e "$paused_marker" && ! -L "$paused_marker" ]] || {
    echo "Maintenance pause marker already exists. Investigate prior update." >&2; exit 1;
}
: > "$paused_marker"
state=pausing
exec 7>"$app/release.lock"
timed drain_scheduler flock -w 90 7 || { echo "Scheduler did not finish within the timeout." >&2; exit 1; }
flock -u 7
exec 7>&-

maintenance_started=$SECONDS
timed pause_live_release "$php" "$old/artisan" down --retry=60
state=paused
# Flush already-open requests before the migration preflight.
timed drain_requests sleep 5

# Routine backups are independent of release eligibility. Preserve all existing archives.
timed preflight run_release_step preflight "$site" "$sha"
[[ -s "$release/.preflight" ]] || {
    echo "Missing migration preflight receipt." >&2
    exit 1
}
timed staged_plan "$php" "$release/artisan" network:staged-plan "${plan_args[@]}"
echo "Read-only migration and staged-plan preflight passed."

# Failure after this point may have performed schema mutations. NEVER
# auto-rollback or resume a potentially incompatible release after errors.
state=activating
timed activate run_release_step activate "$site" "$sha"
[[ -f "$app/current/artisan" &&
   $(readlink -f "$app/current") == "$release" &&
   -s "$web/index.php" && -s "$web/.htaccess" ]] || {
    echo "Release or public entrypoint was not activated." >&2; exit 1;
}
state=verifying
timed verify_database "$php" "$release/artisan" network:deployment-check --hostinger "--production-database=$database" --database
timed verify_migration_history "$php" "$release/artisan" migrate:status --no-ansi >/dev/null
timed verify_staged_plan "$php" "$release/artisan" network:staged-plan
timed resume_live_release "$php" "$release/artisan" up
[[ ! -f "$release/storage/framework/down" ]] || {
    echo "Release remained in maintenance." >&2; exit 1;
}
rm -f "$paused_marker"
state=complete
printf 'CANADAMB_TIMING update maintenance seconds=%d status=0\n' "$((SECONDS - maintenance_started))" >&2 || :
echo "CanadaMB prelaunch update OK: $old_sha -> $sha"
echo "Hostinger PHP/DB verified; manual password-unlocked browser and SSO acceptance is still required."
