#!/usr/bin/env bash

# Exact active-code transition only. No migration, seed, queue drain, mail,
# backup/restore, data mutation, deployment or external provider action.
set -Eeuo pipefail
umask 077
die() { echo "$1" >&2; exit 1; }
[[ $# -eq 7 ]] || die 'Expected site, SHA, action, phase, property, activity and run receipt.'
site=$(cd "$1" && pwd -P)
sha=$2 action=$3 phase=$4 property=$5 activity=$6 run=$7
[[ "$sha" =~ ^[0-9a-f]{40}$ && "$run" =~ ^[1-9][0-9]{0,19}$ &&
   ( "$property" == true || "$property" == false ) && ( "$activity" == true || "$activity" == false ) ]] || die 'Invalid transition arguments.'
case "$action" in
    apply|confirm|recover) [[ "$phase" == browse || "$phase" == signup || "$phase" == indexing ]] || die 'Select a public phase.' ;;
    reclose) [[ "$phase:$property:$activity" == private:false:false ]] || die 'Reclosure takes no public scope.' ;;
    *) die 'Invalid opening action.' ;;
esac
app="$site/canadamb-app"
release="$app/releases/$sha"
php_bin="${CANADAMB_PHP_BIN:-/usr/bin/php}"
database="${CANADAMB_PRODUCTION_DB:-}"
pause="$app/update.pause"
boundary="$app/opening-boundary.json"
cache="$release/bootstrap/cache/config.php"
candidate="$release/bootstrap/cache/.opening-config-$run.php"
[[ "$database" =~ ^[A-Za-z0-9_]{1,64}$ && -x "$php_bin" && ! -L "$app" && ! -L "$release" &&
   -d "$release/bootstrap/cache" && ! -L "$release/bootstrap/cache" &&
   -f "$release/artisan" && -f "$release/deploy/public-opening-files.php" &&
   -f "$app/shared/.env" && ! -L "$app/shared/.env" &&
   "$(readlink -e "$release/.env")" == "$app/shared/.env" &&
   ! -L "$app/update.lock" && ! -L "$app/release.lock" && ! -L "$pause" && ! -L "$boundary" ]] || die 'Invalid production paths or configuration.'
exec 8>"$app/update.lock"
flock -w 120 8 || die 'Update lock unavailable.'
exec 9>"$app/release.lock"
flock -w 120 9 || die 'Release lock unavailable.'
[[ "$(readlink -e "$app/current")" == "$release" && -f "$cache" && ! -L "$cache" ]] || die 'Requested SHA is not the exact active cached release.'
# Do not inherit a different Laravel configuration cache path from the shell.
unset APP_CONFIG_CACHE
cd "$release"
files() { "$php_bin" "$release/deploy/public-opening-files.php" "$@"; }
artisan() { "$php_bin" "$release/artisan" "$@"; }
read_boundary() {
    local record
    record=$(files read) || return 1
    if [[ "$record" == none ]]; then
        stage=none; boundary_sha=; boundary_run=; boundary_phase=; boundary_property=; boundary_activity=; expires=0
    else
        IFS=: read -r stage boundary_sha boundary_run boundary_phase boundary_property boundary_activity expires <<<"$record"
        [[ "$stage" =~ ^(stable|trial|blocked)$ && "$boundary_sha" =~ ^[0-9a-f]{40}$ &&
           "$boundary_run" =~ ^[1-9][0-9]{0,19}$ && "$expires" =~ ^[0-9]+$ ]] || return 1
    fi
}
read_boundary || die 'Opening boundary unavailable.'
if [[ -e "$candidate" || -L "$candidate" ]]; then
    [[ "$action" == recover && ( "$stage" == trial || "$stage" == blocked ) && "$boundary_sha:$boundary_run" == "$sha:$run" && -f "$candidate" && ! -L "$candidate" ]] || die 'Unexpected prior candidate cache.'
    rm -f -- "$candidate"
fi
owned_pause() {
    [[ -f "$pause" && ! -L "$pause" && "$stage" != none &&
        "$(cat "$pause")" == "public-opening:$boundary_sha:$boundary_run" ]]
}
matching_trial() {
    [[ "$stage" == trial && "$boundary_sha:$boundary_run:$boundary_phase:$boundary_property:$boundary_activity" == "$sha:$run:$phase:$property:$activity" ]]
}
set_boundary() { files boundary "$1" "$run" "$phase" "$property" "$activity" "$2"; }
start_blocked() {
    # Only this executor's existing pause may be taken over. Never resume an
    # unrelated interrupted update or maintenance session.
    if [[ -e "$pause" ]]; then
        if ! owned_pause; then
            # A killed transition may have installed its blocked boundary just
            # before replacing its previous opening-owned pause receipt.
            if [[ "$action" == reclose && "$stage" == stable && "$(cat "$pause")" =~ ^public-code:([a-f0-9]{40}):([a-f0-9]{40})$ &&
                  ( "$sha" == "${BASH_REMATCH[1]}" || "$sha" == "${BASH_REMATCH[2]}" ) ]]; then
                : # A public code-only update never runs migrations; close, not roll back.
            elif [[ "$stage" == blocked && "$boundary_sha" == "$sha" && "$(cat "$pause")" =~ ^public-opening:$sha:[1-9][0-9]{0,19}$ ]]; then
                :
            else
                die 'An unrelated update owns the maintenance pause.'
            fi
        fi
    elif [[ -e "$release/storage/framework/down" && "$stage" != blocked && "$stage" != trial ]]; then
        die 'Unrelated maintenance is active.'
    fi
    # If killed between these writes, no environment change has occurred.
    set_boundary blocked 0
    printf 'public-opening:%s:%s\n' "$sha" "$run" > "$pause"
    artisan down --retry=60 >/dev/null
    sleep 5
}
state() { artisan network:public-opening-state "$@"; }
check_args() {
    check=(network:deployment-check --hostinger "--production-database=$database" --database)
    if [[ "$1" != private ]]; then
        check+=("--public-phase=$1")
        [[ "$2" == false ]] || check+=(--include-property)
        [[ "$3" == false ]] || check+=(--include-activity-email)
    fi
}
build_and_check() {
    # Compile into a separate private cache and verify it before replacing the
    # active cache. Traffic and scheduler are blocked throughout. A failed or
    # interrupted compile leaves the boundary blocked; no stale cache is trusted.
    files environment "$phase" "$property" "$activity"
    APP_CONFIG_CACHE="$candidate" artisan config:cache >/dev/null
    [[ -s "$candidate" && ! -L "$candidate" ]] || die 'Candidate config cache missing.'
    chmod 600 "$candidate"
    check_args "$phase" "$property" "$activity"
    APP_CONFIG_CACHE="$candidate" artisan "${check[@]}" >/dev/null
    [[ "$(APP_CONFIG_CACHE="$candidate" state)" == "$phase:$property:$activity" ]] || die 'Candidate opening state mismatch.'
    mv -Tf "$candidate" "$cache"
    [[ "$(state)" == "$phase:$property:$activity" ]] || die 'Installed opening state mismatch.'
    artisan up >/dev/null
    [[ ! -e "$release/storage/framework/down" ]] || die 'Maintenance did not end.'
}
finish_stable() {
    # Stable boundary still verifies the actual runtime flags on every request.
    set_boundary stable 0
    [[ "$(cat "$pause")" == "public-opening:$sha:$run" ]] || die 'Transition pause ownership changed.'
    rm -f -- "$pause"
    echo "OPENING STABLE $sha $phase $property $activity"
}
close_sites() {
    phase=private; property=false; activity=false
    start_blocked
    build_and_check
    finish_stable
}

case "$action" in
    apply)
        [[ "$stage" == none || "$stage" == stable ]] || die 'An unfinished opening requires explicit recovery.'
        [[ ! -e "$pause" && ! -e "$release/storage/framework/down" ]] || die 'An update or maintenance session is active.'
        current=$(state "--target=$phase") || die 'Current production state or requested phase is inconsistent.'
        IFS=: read -r source_phase source_property source_activity <<<"$current"
        if [[ "$stage" == stable && "$boundary_phase:$boundary_property:$boundary_activity" != "$current" ]]; then
            die 'Stable boundary disagrees with current settings.'
        fi
        check_args "$source_phase" "$source_property" "$source_activity"
        artisan "${check[@]}" >/dev/null
        projection=(network:public-opening-check "--phase=$phase")
        [[ "$property" == false ]] || projection+=(--include-property)
        [[ "$activity" == false ]] || projection+=(--include-activity-email)
        artisan "${projection[@]}" >/dev/null || die 'Prospective opening assessment has unresolved blockers.'
        # No phase/environment changes before the positive checks above.
        start_blocked
        build_and_check
        set_boundary trial "$(( $(date +%s) + 900 ))"
        echo "OPENING TRIAL $sha $phase $property $activity; anonymous probe-only HTTP, cron paused, expires in 15 minutes."
        ;;
    confirm)
        matching_trial && owned_pause || die 'No matching trial to confirm.'
        [[ "$(date +%s)" -lt "$expires" && ! -e "$release/storage/framework/down" ]] || die 'Trial expired or maintenance active; reclose.'
        [[ "$(state)" == "$phase:$property:$activity" ]] || die 'Trial configuration changed.'
        finish_stable
        ;;
    recover)
        if [[ ( "$stage" == blocked || "$stage" == trial ) && "$boundary_sha:$boundary_run" == "$sha:$run" ]]; then
            # The same run may have died leaving its temporary cache. Remove
            # only that exact non-symlink temporary file, never the active cache.
            close_sites
        else
            echo 'No unfinished transition owned by this run; no configuration changed.'
        fi
        ;;
    reclose)
        close_sites
        ;;
esac
