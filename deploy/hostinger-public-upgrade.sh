#!/usr/bin/env bash
# Code-only public update: retain the exact opening boundary and DB schema.
set -Eeuo pipefail
umask 077
die() { echo "$1" >&2; exit 1; }
[[ $# == 4 ]] || die 'Expected site, exact SHA, asset intake and authorized scope.'
site=$(cd "$1" && pwd -P)
sha=$2 assets=$(cd "$3" && pwd -P) scope=$4
app="$site/canadamb-app" web="$site/public_html"
source="$app/source" release="$app/releases/$sha" pause="$app/update.pause"
php="${CANADAMB_PHP_BIN:-/usr/bin/php}" database="${CANADAMB_PRODUCTION_DB:-}"
composer="${CANADAMB_COMPOSER_BIN:-/usr/local/bin/composer}"
[[ "$sha" =~ ^[a-f0-9]{40}$ && "$scope" =~ ^(browse|signup|indexing):(true|false):(true|false)$ &&
   "$database" =~ ^[A-Za-z0-9_]{1,64}$ && -x "$php" && -x "$composer" &&
   -d "$source/.git" && ! -L "$web" && ! -L "$app" && ! -L "$app/update.lock" &&
   ! -L "$app/release.lock" && ! -L "$app/shared/.env" &&
   -z "${CANADAMB_APPROVED_FEATURE_MANIFEST:-}${CANADAMB_APPROVED_OTHER_RURAL_MANIFEST:-}" ]] || die 'Invalid public code update.'
unset APP_CONFIG_CACHE CANADAMB_STAGING_DB
exec 8>"$app/update.lock"
flock -w 120 8 || die 'Update lock unavailable.'
old=$(readlink -e "$app/current")
old_sha="${old##*/}"
[[ "$old" == "$app/releases/$old_sha" && "$old_sha" =~ ^[a-f0-9]{40}$ && "$old_sha" != "$sha" &&
   ! -e "$pause" && ! -L "$pause" && ! -e "$old/storage/framework/down" ]] || die 'Active release is not ready.'
git -C "$source" merge-base --is-ancestor "$old_sha" "$sha" || die 'Target must descend from live.'
actual_scope() { git -C "$source" show "$sha:deploy/public-deployment-state.sh" | bash -s -- "$site"; }
[[ "$(actual_scope)" == "$scope" ]] || die 'Authorized phase changed.'
# A changed schema, activation receipt or fixed shared entrypoint requires
# independent reviewed maintenance, never an ordinary public push.
[[ -z $(git -C "$source" diff --name-only "$old_sha" "$sha" -- database/migrations/ database/proposed-migrations/ database/seeders/ ':(glob)deploy/approved-*' ':(glob)deploy/required-*' deploy/front-controller.php deploy/hostinger.htaccess public/favicon.ico public/images/) ]] ||
    die 'Public code updates refuse schema, activation or fixed shared-file changes.'
[[ -s "$assets/source-commit" && "$(cat "$assets/source-commit")" == "$sha" &&
   -s "$assets/manifest.json" && -d "$assets/assets" &&
   -s "$app/shared/storage/oauth-private.key" && -s "$app/shared/storage/oauth-public.key" &&
   -f "$app/opening-boundary.json" && ! -L "$app/opening-boundary.json" ]] || die 'Missing immutable inputs.'
cmp -s "$old/deploy/front-controller.php" "$web/index.php" && cmp -s "$old/deploy/hostinger.htaccess" "$web/.htaccess" ||
    die 'Managed shared entrypoints differ.'
for asset in "$assets/assets/"*; do
    [[ -f "$asset" && ! -L "$asset" ]] || die 'Unexpected asset.'
    previous="$web/build/assets/$(basename "$asset")"
    if [[ -e "$previous" || -L "$previous" ]]; then
        [[ ! -L "$previous" ]] && cmp -s "$asset" "$previous" || die 'Shared asset collision.'
    fi
done
IFS=: read -r CANADAMB_PUBLIC_PHASE CANADAMB_PUBLIC_PROPERTY CANADAMB_PUBLIC_ACTIVITY <<<"$scope"
export CANADAMB_PUBLIC_PHASE CANADAMB_PUBLIC_PROPERTY CANADAMB_PUBLIC_ACTIVITY
export CANADAMB_DEPLOYMENT_MODE=production-public-update CANADAMB_PRODUCTION_DB="$database"
export CANADAMB_PHP_BIN="$php" CANADAMB_COMPOSER_BIN="$composer"
export CANADAMB_APPROVED_CURRENT_SHA="$old_sha" CANADAMB_ACTIVATION_CONFIRMED="$sha" CANADAMB_PRODUCTION_CONFIRMED="$database"
check=(network:deployment-check --hostinger "--production-database=$database" --database "--public-phase=$CANADAMB_PUBLIC_PHASE" --public-code-state)
[[ "$CANADAMB_PUBLIC_PROPERTY" == false ]] || check+=(--include-property)
[[ "$CANADAMB_PUBLIC_ACTIVITY" == false ]] || check+=(--include-activity-email)
fingerprint() {
    local output
    output=$("$php" "$1/artisan" "${check[@]}" --no-ansi) || return 1
    [[ $(grep -c '^Migration state: ' <<<"$output") == 1 ]] || return 1
    grep -E '^Migration state: [a-f0-9]{64}$' <<<"$output"
}
release_step() { git -C "$source" show "$sha:deploy/hostinger-release.sh" | bash -s -- "$@"; }
immutable=$(sha256sum "$app/shared/.env" "$app/opening-boundary.json")
baseline=$(fingerprint "$old")
release_step prepare "$site" "$sha" "$assets"
[[ -f "$release/.prepared" && "$(fingerprint "$release")" == "$baseline" &&
   "$(sha256sum "$app/shared/.env" "$app/opening-boundary.json")" == "$immutable" ]] || die 'Prepared public release differs from authorized schema or configuration.'
stage=paused
marker="public-code:$old_sha:$sha"
cleanup() {
    local status=$?
    if (( status != 0 )); then
        echo "Public code update failed at $stage; private release logs retained." >&2
        # Before any attempted resume, rollback only code with unchanged schema,
        # stable boundary, and unchanged fixed shared entrypoints/assets.
        if [[ "$stage" != resuming && "$stage" != complete && -f "$pause" && ! -L "$pause" &&
              "$(cat "$pause")" == "$marker" &&
              "$(sha256sum "$app/shared/.env" "$app/opening-boundary.json")" == "$immutable" &&
              "$(fingerprint "$old")" == "$baseline" ]]; then
            local current
            current=$(readlink -e "$app/current")
            if [[ "$current" == "$old" || ( "$current" == "$release" && -f "$release/storage/framework/down" && -f "$old/storage/framework/down" ) ]]; then
                if [[ "$current" == "$release" ]]; then
                    ln -s "$old" "$app/.recover-$sha" && mv -Tf "$app/.recover-$sha" "$app/current" || return
                fi
                if [[ "$(actual_scope)" == "$scope" ]] && "$php" "$old/artisan" up >/dev/null && [[ ! -e "$old/storage/framework/down" ]]; then
                    rm -f -- "$pause"
                    echo 'Prior code resumed; no database rollback performed.' >&2
                    return
                fi
            fi
        fi
        echo 'Release pause retained for explicit emergency reclosure/review; no data rollback attempted.' >&2
    fi
}
trap cleanup EXIT
( set -o noclobber; printf '%s\n' "$marker" > "$pause" )
exec 7>"$app/release.lock"
flock -w 90 7 || die 'Scheduler did not drain.'
flock -u 7
exec 7>&-
"$php" "$old/artisan" down --retry=60
sleep 5
[[ "$(actual_scope)" == "$scope" && "$(fingerprint "$old")" == "$baseline" ]] || die 'Live baseline changed.'
release_step preflight "$site" "$sha"
[[ -s "$release/.preflight" && "$(fingerprint "$release")" == "$baseline" ]] || die 'Public preflight mismatch.'
stage=activating
release_step activate "$site" "$sha"
[[ "$(readlink -e "$app/current")" == "$release" && -f "$release/storage/framework/down" &&
   "$(actual_scope)" == "$scope" && "$(fingerprint "$release")" == "$baseline" &&
   "$(sha256sum "$app/shared/.env" "$app/opening-boundary.json")" == "$immutable" ]] || die 'Activated public code verification failed.'
stage=resuming
"$php" "$release/artisan" up
[[ ! -e "$release/storage/framework/down" && "$(cat "$pause")" == "$marker" ]] || die 'Resume not confirmed.'
rm -f -- "$pause"
stage=complete
echo "Public code update verified: $old_sha -> $sha ($scope)."
