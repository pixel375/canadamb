#!/usr/bin/env bash
# Real Git objects and release helpers with disposable paths and PHP double.
set -Eeuo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
export CANADAMB_PRODUCTION_DB=fixture
export CANADAMB_PHP_BIN="$tmp/php" CANADAMB_COMPOSER_BIN="$tmp/composer"
printf '#!/usr/bin/env bash\nexit 0\n' > "$tmp/composer"
cat > "$tmp/php" <<'PHP'
#!/usr/bin/env bash
set -eu
file=$1 command=$2
release=$(dirname "$file")
if [[ "$file" == */deploy/public-opening-files.php ]]; then
    cat "$FIXTURE_APP/opening-boundary.json"
    exit
fi
echo "$command" >> "$FIXTURE_APP/calls"
case "$command" in
    network:public-opening-state) printf '%s\n' "$FIXTURE_SCOPE" ;;
    network:deployment-check)
        [[ " $* " == *" --public-code-state "* ]]
        if [[ "${FAIL_ACTIVE:-false}" == true && "$release" == "$(readlink -e "$FIXTURE_APP/current")" && "$release" != "$FIXTURE_OLD" ]]; then exit 1; fi
        printf 'Migration state: %064d\nCanadaMB deployment checks passed.\n' 1 ;;
    config:cache|route:cache|view:cache) : ;;
    down) touch "$release/storage/framework/down" ;;
    up) rm -f "$release/storage/framework/down" ;;
    *) echo "Unexpected mutation or invocation" >&2; exit 1 ;;
esac
PHP
chmod +x "$tmp/php" "$tmp/composer"
mkdir "$tmp/bin"
printf '#!/usr/bin/env bash\nexit 0\n' > "$tmp/bin/sleep"
chmod +x "$tmp/bin/sleep"
export PATH="$tmp/bin:$PATH"
fixture() {
    local name=$1 scope=$2
    site="$tmp/$name"
    app="$site/canadamb-app"
    export FIXTURE_APP="$app" FIXTURE_SCOPE="$scope" FAIL_ACTIVE=false
    src="$app/source" web="$site/public_html"
    mkdir -p "$src/deploy" "$src/storage/app" "$src/storage/logs" "$src/public/images" \
        "$src/storage/framework/views" "$src/bootstrap/cache" "$app/releases" "$app/shared/storage" "$web/build/assets" "$web/images" "$site/assets/assets"
    git -C "$src" init -q
    git -C "$src" config user.name QA
    git -C "$src" config user.email qa@example.test
    cp "$root/deploy/"{hostinger-release.sh,public-deployment-state.sh,hostinger-public-upgrade.sh} "$src/deploy/"
    printf 'x\n' > "$src/artisan"
    printf 'x\n' > "$src/deploy/public-opening-files.php"
    printf 'index\n' > "$src/deploy/front-controller.php"
    printf 'rules\n' > "$src/deploy/hostinger.htaccess"
    printf 'image\n' > "$src/public/images/example.png"
    printf 'x\n' > "$src/storage/app/.gitkeep"
    printf 'x\n' > "$src/storage/logs/.gitkeep"
    printf 'x\n' > "$src/storage/framework/views/.gitkeep"
    printf 'x\n' > "$src/bootstrap/cache/.gitkeep"
    git -C "$src" add .
    git -C "$src" commit -qm baseline
    oldsha=$(git -C "$src" rev-parse HEAD)
    old="$app/releases/$oldsha"
    mkdir -p "$old"
    git -C "$src" archive "$oldsha" | tar -x -C "$old"
    ln -s "$old" "$app/current"
    export FIXTURE_OLD="$old"
    printf 'unchanged\n' > "$app/shared/.env"
    printf 'stable:%s:1:%s:0\n' "$oldsha" "$scope" > "$app/opening-boundary.json"
    printf 'key\n' > "$app/shared/storage/oauth-private.key"
    printf 'key\n' > "$app/shared/storage/oauth-public.key"
    cp "$src/deploy/front-controller.php" "$web/index.php"
    cp "$src/deploy/hostinger.htaccess" "$web/.htaccess"
    printf 'new code\n' > "$src/README"
    git -C "$src" add .
    git -C "$src" commit -qm candidate
    target=$(git -C "$src" rev-parse HEAD)
    printf '%s\n' "$target" > "$site/assets/source-commit"
    printf '{}\n' > "$site/assets/manifest.json"
    printf 'asset\n' > "$site/assets/assets/example.js"
}
run_update() { bash "$root/deploy/hostinger-public-upgrade.sh" "$site" "$target" "$site/assets" "$1"; }
assert_unchanged() {
    [[ "$(cat "$app/shared/.env")" == unchanged &&
       "$(cat "$app/opening-boundary.json")" == "stable:$oldsha:1:$FIXTURE_SCOPE:0" ]]
    ! grep -Eq '^(migrate|db:seed|network:sync-sso|passport:keys)' "$app/calls"
}
for scope in browse:false:false signup:true:false indexing:true:true; do
    fixture "${scope%%:*}" "$scope"
    [[ "$(bash "$root/deploy/public-deployment-state.sh" "$site")" == "$scope" ]]
    run_update "$scope"
    [[ "$(readlink -e "$app/current")" == "$app/releases/$target" && ! -e "$app/update.pause" &&
       ! -e "$app/current/storage/framework/down" ]]
    assert_unchanged
done
fixture mismatched signup:false:false
if run_update indexing:false:false; then exit 1; fi
[[ "$(readlink -e "$app/current")" == "$old" && ! -e "$app/update.pause" ]]
fixture pending browse:false:false
printf 'trial:%s:1:browse:false:false:1234\n' "$oldsha" > "$app/opening-boundary.json"
if run_update browse:false:false; then exit 1; fi
[[ "$(readlink -e "$app/current")" == "$old" && ! -e "$app/update.pause" ]]
fixture database signup:true:true
mkdir -p "$src/database/migrations"
printf 'unreviewed\n' > "$src/database/migrations/one.php"
git -C "$src" add .
git -C "$src" commit -qm migration
target=$(git -C "$src" rev-parse HEAD)
printf '%s\n' "$target" > "$site/assets/source-commit"
if run_update signup:true:true; then exit 1; fi
[[ "$(readlink -e "$app/current")" == "$old" && ! -e "$app/update.pause" ]]
fixture rollback indexing:true:false
export FAIL_ACTIVE=true
if run_update indexing:true:false; then exit 1; fi
[[ "$(readlink -e "$app/current")" == "$old" && ! -e "$app/update.pause" && ! -e "$old/storage/framework/down" ]]
assert_unchanged
echo 'Public code update rehearsal passed (three phases, authority/schema refusal, code-only recovery).'
