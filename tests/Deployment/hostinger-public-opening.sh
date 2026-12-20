#!/usr/bin/env bash
# Isolated filesystem and fake Artisan transport, real environment/boundary
# writer and exact locked shell executor. No live network or database.
set -Eeuo pipefail
root=$(pwd -P)
real_php=$(command -v php)
temp=$(mktemp -d)
trap 'rm -rf -- "$temp"' EXIT
site="$temp/site"
app="$site/canadamb-app"
sha=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
release="$app/releases/$sha"
mkdir -p "$release/deploy" "$release/bootstrap/cache" "$release/storage/framework" "$app/shared" "$temp/bin"
ln -s "$release" "$app/current"
ln -s "$app/shared/.env" "$release/.env"
ln -s "$root/vendor" "$release/vendor"
cp deploy/public-opening-files.php "$release/deploy/"
touch "$release/artisan"
cat > "$app/shared/.env" <<'ENV'
APP_NAME=CanadaMB
MAIL_PASSWORD=synthetic
CANADAMB_PRELAUNCH=true
CANADAMB_PUBLIC_REGISTRATION_ENABLED=false
CANADAMB_PUBLIC_INDEXING_ENABLED=false
CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS=false
CANADAMB_PUBLIC_ACTIVITY_MAIL=false
CANADAMB_NEWS_POLLING=false
CANADAMB_COMMERCIAL_TEST_CHECKOUT=false
CANADAMB_PROPERTY_SAVES=true
ENV
cp "$app/shared/.env" "$release/bootstrap/cache/config.php"
printf '%s\n' 'private-content-sentinel' > "$app/shared/content"
export REAL_PHP="$real_php" FIXTURE_RELEASE="$release" FIXTURE_APP="$app"
cat > "$temp/bin/php" <<'FAKE'
#!/usr/bin/env bash
set -Eeuo pipefail
script=$1; shift
if [[ "$script" == */deploy/public-opening-files.php ]]; then
    exec "$REAL_PHP" "$script" "$@"
fi
[[ "$script" == "$FIXTURE_RELEASE/artisan" ]] || exit 1
command=$1; shift
cache="${APP_CONFIG_CACHE:-$FIXTURE_RELEASE/bootstrap/cache/config.php}"
case "$command" in
    down) touch "$FIXTURE_RELEASE/storage/framework/down" ;;
    up) rm -f "$FIXTURE_RELEASE/storage/framework/down" ;;
    config:cache)
        [[ -n "${APP_CONFIG_CACHE:-}" && -f "$FIXTURE_APP/update.pause" ]] || exit 1
        cp "$FIXTURE_APP/shared/.env" "$cache"
        [[ ! -e "$FIXTURE_APP/fail-cache" ]] || exit 1 ;;
    network:public-opening-state)
        # Synthetic env is controlled solely by this disposable fixture.
        source "$cache"
        phase=private
        if [[ "$CANADAMB_PRELAUNCH" == false ]]; then
            phase=browse
            [[ "$CANADAMB_PUBLIC_REGISTRATION_ENABLED" != true ]] || phase=signup
            [[ "$CANADAMB_PUBLIC_INDEXING_ENABLED" != true ]] || phase=indexing
        fi
        if [[ $# -eq 1 ]]; then
            case "$phase:$1" in
                private:--target=browse|browse:--target=browse|browse:--target=signup|signup:--target=signup|signup:--target=indexing|indexing:--target=indexing) ;;
                *) exit 1 ;;
            esac
        fi
        printf '%s:%s:%s\n' "$phase" "$CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS" "$CANADAMB_PUBLIC_ACTIVITY_MAIL" ;;
    network:deployment-check)
        [[ ! -e "$FIXTURE_APP/fail-db" ]] || exit 1
        [[ -f "$cache" ]] || exit 1 ;;
    network:public-opening-check)
        [[ ! -e "$FIXTURE_APP/fail-projection" ]] || exit 1 ;;
    *) echo 'Unexpected Artisan action' >&2; exit 1 ;;
esac
FAKE
printf '#!/usr/bin/env bash\nexit 0\n' > "$temp/bin/sleep"
chmod +x "$temp/bin/"*
export PATH="$temp/bin:$PATH" CANADAMB_PHP_BIN="$temp/bin/php" CANADAMB_PRODUCTION_DB=fixture
run() { bash "$root/deploy/hostinger-public-opening.sh" "$site" "$sha" "$@"; }
reject() { if "$@" >/dev/null 2>&1; then echo "Unexpected successful transition: $*" >&2; exit 1; fi; }
assert_state() { [[ "$("$temp/bin/php" "$release/artisan" network:public-opening-state)" == "$1" ]]; }
assert_boundary() { [[ "$("$real_php" "$release/deploy/public-opening-files.php" read)" == "$1" ]]; }

# Invalid sequencing and a known readiness blocker do not touch the environment.
reject run apply signup false false 1
touch "$app/fail-projection"
reject run apply browse false false 2
rm "$app/fail-projection"
assert_state private:false:false
[[ ! -e "$app/update.pause" && ! -e "$app/opening-boundary.json" ]]
printf 'ordinary update' > "$app/update.pause"
reject run reclose private false false 3
[[ "$(cat "$app/update.pause")" == 'ordinary update' ]]
rm "$app/update.pause"

# Open browse, reject a mismatched run and then confirm the exact trial.
run apply browse true false 4
assert_state browse:true:false
[[ "$(cat "$app/update.pause")" == "public-opening:$sha:4" ]]
reject run confirm browse true false 5
reject run confirm browse false false 4
run confirm browse true false 4
assert_boundary "stable:$sha:4:browse:true:false:0"
[[ ! -e "$app/update.pause" ]]
reject run apply indexing true true 6
run apply signup true true 7
assert_state signup:true:true
run confirm signup true true 7
run apply indexing true true 8
run confirm indexing true true 8
assert_state indexing:true:true
# Explicit close bypasses blocked public projections, preserves member controls.
touch "$app/fail-projection"
run reclose private false false 9
rm "$app/fail-projection"
assert_boundary "stable:$sha:9:private:false:false:0"
assert_state private:false:false
grep -Fxq 'CANADAMB_PROPERTY_SAVES=true' "$app/shared/.env"
grep -Fxq 'MAIL_PASSWORD=synthetic' "$app/shared/.env"

# Interrupted cache build: no public trial, exact owned recovery can close.
touch "$app/fail-cache"
reject run apply browse false true 10
assert_boundary "blocked:$sha:10:browse:false:true:0"
[[ -e "$app/update.pause" && -e "$release/storage/framework/down" ]]
rm "$app/fail-cache"
run recover browse false true 11
assert_boundary "blocked:$sha:10:browse:false:true:0"
run recover browse false true 10
assert_boundary "stable:$sha:10:private:false:false:0"
assert_state private:false:false
[[ ! -e "$app/update.pause" && ! -e "$release/storage/framework/down" ]]
# Expired trials never get confirmed; a different owner-approved closure is
# allowed to take over only an opening-owned pause.
run apply browse false false 12
"$real_php" "$release/deploy/public-opening-files.php" boundary trial 12 browse false false 1
reject run confirm browse false false 12
run reclose private false false 13
assert_state private:false:false
assert_boundary "stable:$sha:13:private:false:false:0"
[[ "$(cat "$app/shared/content")" == private-content-sentinel ]]
echo 'Opening, phase sequencing, exact confirmation, reclosure and interruption rehearsal passed.'
