#!/usr/bin/env bash

# Run in Linux CI after publishing the exact checkout's Vite build locally.
set -euo pipefail
umask 077

repo=$(git rev-parse --show-toplevel)
commit=$(git rev-parse HEAD)
site=$(mktemp -d /tmp/canadamb-release-test.XXXXXXXX)
trap 'rm -rf -- "$site"' EXIT
app="$site/canadamb-app"
release="$app/releases/$commit"
export CANADAMB_DEPLOYMENT_MODE="${1:-staging}"
case "$CANADAMB_DEPLOYMENT_MODE" in
    staging)
        export CANADAMB_STAGING_DB=canadamb_ci_staging
        database=$CANADAMB_STAGING_DB
        database_option=staging-database
        staging=true
        prelaunch=false
        partner_user=release_probe
        ;;
    production-initial)
        export CANADAMB_PRODUCTION_DB=canadamb_ci_production
        database=$CANADAMB_PRODUCTION_DB
        database_option=production-database
        staging=false
        prelaunch=true
        partner_user=production_probe
        ;;
    *) exit 2 ;;
esac
mkdir -p "$site/public_html" "$app/shared"
git clone --quiet --no-hardlinks "$repo" "$app/source"

literal_database=${database//_/\\_}
MYSQL_PWD="$CI_MARIADB_ROOT_PASSWORD" docker exec -i -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -u root <<SQL
CREATE DATABASE $database;
CREATE USER '$partner_user'@'%' IDENTIFIED BY 'release-probe-test-only';
GRANT ALL PRIVILEGES ON \`$literal_database\`.* TO '$partner_user'@'%';
SQL

key=$(php -r 'echo base64_encode(random_bytes(32));')
preview_hash=$(php -r 'echo password_hash("isolated-release-fixture", PASSWORD_BCRYPT, ["cost" => 4]);')
cat > "$app/shared/.env" <<ENV
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:$key
APP_URL=https://canadamb.ca
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_DATABASE=$database
DB_USERNAME=$partner_user
DB_PASSWORD=release-probe-test-only
CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CANADAMB_STAGING=$staging
CANADAMB_PRELAUNCH=$prelaunch
CANADAMB_PRELAUNCH_PASSWORD_HASH='$preview_hash'
CANADAMB_PRELAUNCH_IPS=127.0.0.1
CANADAMB_CRON_QUEUE_DRAIN=true
MAIL_MAILER=smtp
ENV

deploy() {
    bash "$repo/deploy/hostinger-release.sh" "$1" "$site" "$commit" "${@:2}"
}

expect_rejection() {
    if "$@"; then
        echo 'Expected the release operation to be rejected.' >&2
        exit 1
    fi
}

# Regression guard: deployed scripts must not depend on /dev/fd process substitution.
if grep -Fq 'exec > >(' "$repo/deploy/hostinger-release.sh" ||
   grep -Fq 'tee /dev/stderr' "$repo/deploy/hostinger-release.sh"; then
    echo 'The Hostinger release script uses an unsupported /dev/fd-dependent pattern.' >&2
    exit 1
fi
release_script_checksum=$(sha256sum "$repo/deploy/hostinger-release.sh" | awk '{print $1}')
deploy prepare "$repo/public/build"
test -s "$repo/deploy/hostinger-release.sh"
deploy preflight
test -s "$release/.preflight"
test "$(sha256sum "$repo/deploy/hostinger-release.sh" | awk '{print $1}')" = "$release_script_checksum"
tables=$(MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -N -u "$partner_user" "$database" -e 'SHOW FULL TABLES')
test -z "$tables"
echo 'Preflight left the empty database untouched.'

expect_rejection php "$release/artisan" network:deployment-check --hostinger "--$database_option=unexpected_staging"

export CANADAMB_ACTIVATION_CONFIRMED="$commit"
if [[ $CANADAMB_DEPLOYMENT_MODE == production-initial ]]; then
    expect_rejection deploy activate
    test ! -e "$app/current"
    export CANADAMB_PRODUCTION_CONFIRMED="$database"
fi
mkdir "$site/public_html/.git"
expect_rejection deploy activate
test ! -e "$app/current"
rmdir "$site/public_html/.git"
deploy activate
test -s "$repo/deploy/hostinger-release.sh"
test "$(sha256sum "$repo/deploy/hostinger-release.sh" | awk '{print $1}')" = "$release_script_checksum"
test "$(readlink -f "$app/current")" = "$release"
test -f "$release/storage/framework/down"
test -f "$site/public_html/index.php"
test ! -e "$site/public_html/build/manifest.json"
php "$release/artisan" up

cat > "$site/dispatch-probe.php" <<'PHP'
<?php

require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Queue::connection('database')->push(Illuminate\Queue\CallQueuedClosure::create(static function () {
    file_put_contents(storage_path('logs/queue-probe'), 'processed');
}));
PHP
php "$site/dispatch-probe.php" "$release"
bash "$repo/deploy/hostinger-cron.sh" "$site" "$(command -v php)"
if [[ $CANADAMB_DEPLOYMENT_MODE == staging ]]; then
    test ! -e "$app/shared/storage/logs/queue-probe"
    pending_jobs=$(MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -N -u "$partner_user" "$database" -e 'SELECT COUNT(*) FROM jobs')
    test "$pending_jobs" -ge 1
    echo 'Verified the staging scheduler leaves queued work pending.'
else
    grep -qx processed "$app/shared/storage/logs/queue-probe"
fi

if [[ $CANADAMB_DEPLOYMENT_MODE == production-initial ]]; then
    domains=$(MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -N -u "$partner_user" "$database" -e 'SELECT host FROM domains WHERE host IN ("canadamb.ca", "brandonmb.ca") ORDER BY host')
    test "$domains" = $'brandonmb.ca\ncanadamb.ca'
    echo 'Verified both domains in the disposable release database.'

    # Same tables and history, changed column metadata: the preflight receipt must differ.
    fingerprint() {
        php "$release/artisan" network:deployment-check --hostinger "--$database_option=$database" --migration-state | grep '^Migration state: '
    }
    before=$(fingerprint)
    MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -u "$partner_user" "$database" -e 'ALTER TABLE users ADD COLUMN ci_drift_probe INT NULL'
    after=$(fingerprint)
    test "$before" != "$after"
    MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -u "$partner_user" "$database" -e 'ALTER TABLE users DROP COLUMN ci_drift_probe'
    test "$(fingerprint)" = "$before"
    echo 'Migration preflight fingerprint detected column-only drift and returned to baseline.'

    # Match the integrated production baseline in this disposable test database.
    php -r '
      require $argv[1]."/vendor/autoload.php";
      $app = require $argv[1]."/bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      App\Support\PrelaunchFeatureRelease::migrateReviewed(App\Support\PrelaunchFeatureRelease::MANIFEST);
      App\Support\MemberProfileRelease::applyReviewed();
    ' "$release"
    printf 'member-profiles-avatars-v1\n' > "$app/shared/storage/app/private/member-profiles-avatars-v1"
    php -r '
      require $argv[1]."/vendor/autoload.php";
      $app = require $argv[1]."/bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      App\Support\MemberProfileRelease::applyReviewed(App\Support\MemberProfileRelease::VERIFICATION);
    ' "$release"
    printf 'professional-verification-v1\n' > "$app/shared/storage/app/private/professional-verification-v1"
    php "$release/artisan" config:cache
    php -r '
      require $argv[1]."/vendor/autoload.php";
      $app = require $argv[1]."/bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      App\Support\MemberProfileRelease::applyReviewed(App\Support\MemberProfileRelease::PROPERTY_FOUNDATION);
    ' "$release"
    printf 'property-foundation-v1\n' > "$app/shared/storage/app/private/property-foundation-v1"
    test ! -e "$app/shared/storage/app/private/private-property-preview-v1"

    # Simulate the NEXT release on an installation which already contains data.
    # This is a local-only empty commit with identical source, not a production push.
    php -r '
      require $argv[1]."/vendor/autoload.php";
      $app = require $argv[1]."/bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      Illuminate\Support\Facades\DB::table("users")->insert([
        "name" => "Prelaunch User",
        "email" => "ci-update@example.invalid",
        "password" => password_hash("test-only", PASSWORD_BCRYPT),
        "created_at" => now(),
        "updated_at" => now(),
      ]);
      $db = Illuminate\Support\Facades\DB::getFacadeRoot();
      $db->table("content_reports")->insert([
        "reporter_id" => $db->table("users")->where("email", "ci-update@example.invalid")->value("id"),
        "site_id" => $db->table("domains")->where("host", "canadamb.ca")->value("site_id"),
        "target_type" => "discussion", "target_id" => 745001, "reason" => "privacy",
        "explanation" => "Legacy report must remain unchanged", "status" => "pending",
        "created_at" => now(), "updated_at" => now(),
      ]);
    ' "$release"
    test "$(MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -N -u "$partner_user" "$database" -e 'SELECT count(*) FROM users WHERE email="ci-update@example.invalid"')" = 1
    git -C "$app/source" config user.email 'ci@example.invalid'
    git -C "$app/source" config user.name 'Release rehearsal'
    git -C "$app/source" commit --allow-empty -m 'simulated next release' --quiet
    next=$(git -C "$app/source" rev-parse HEAD)
    install -d "$site/.builds/$next"
    cp -a "$repo/public/build/." "$site/.builds/$next/"
    printf '%s\n' "$next" > "$site/.builds/$next/source-commit"
    old_inode=$(stat -c '%i' "$site/public_html")
    old_key_hash=$(sha256sum "$app/shared/storage/oauth-private.key" | cut -d' ' -f1)
    # Verify public and private media are unchanged after the upgrade.
    mkdir -p "$app/shared/storage/app/public/listings" "$app/shared/storage/app/private/property-drafts"
    printf 'public media fixture\n' > "$app/shared/storage/app/public/listings/ci-existing-media.webp"
    printf 'private media fixture\n' > "$app/shared/storage/app/private/property-drafts/ci-existing-media.webp"
    export CANADAMB_PRODUCTION_DB="$database"
    export CANADAMB_PHP_BIN="$(command -v php)"
    export CANADAMB_COMPOSER_BIN="$(command -v composer)"
    unset CANADAMB_STAGING_DB
    timings="$site/update-timings.log"
    if ! bash "$repo/deploy/hostinger-upgrade.sh" "$site" "$next" "$site/.builds/$next" false 2>"$timings"; then
        cat "$timings" >&2
        exit 1
    fi
    for step in 'prepare composer_install' 'preflight migration_state' 'activate migration_state' \
        'activate migrate' 'activate seed' 'activate sync_sso' 'activate deployment_check' \
        'activate switch_current_release' 'update verify_staged_plan' 'update maintenance'; do
        grep -Eq "^CANADAMB_TIMING $step seconds=[0-9]+ status=0$" "$timings"
    done
    if grep '^CANADAMB_TIMING ' "$timings" | grep -qvE '^CANADAMB_TIMING [a-z_]+ [a-z_]+ seconds=[0-9]+ status=[0-9]+$'; then
        echo 'Timing output must contain only fixed labels, duration and status.' >&2
        exit 1
    fi
    test "$(readlink -f "$app/current")" = "$app/releases/$next"
    test "$(stat -c '%i' "$site/public_html")" = "$old_inode"
    test "$(sha256sum "$app/shared/storage/oauth-private.key" | cut -d' ' -f1)" = "$old_key_hash"
    test ! -f "$app/update.pause"
    test ! -f "$app/releases/$next/storage/framework/down"
    grep -qx member-profiles-avatars-v1 "$app/shared/storage/app/private/member-profiles-avatars-v1"
    grep -qx professional-verification-v1 "$app/shared/storage/app/private/professional-verification-v1"
    grep -qx property-foundation-v1 "$app/shared/storage/app/private/property-foundation-v1"
    grep -qx private-property-preview-v1 "$app/shared/storage/app/private/private-property-preview-v1"
    php -r '
      require $argv[1]."/vendor/autoload.php";
      $app = require $argv[1]."/bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      $report = App\Support\ProfessionalProfileReadiness::inspect();
      $names = App\Support\MemberProfileRelease::recognizedNames();
      $actualOrder = Illuminate\Support\Facades\DB::table("migrations")->whereIn("migration", $names)->orderBy("id")->pluck("migration")->all();
      if ($actualOrder !== $names || count($names) !== 8) exit(1);
      foreach ($report["migrations"] as $name => $row) {
        $expected = in_array($name, $names, true);
        if ($row["recorded"] !== $expected || $row["schema_ready"] !== $expected) exit(1);
      }
      foreach (["member_profiles", "member_avatars", "agent_profiles", "business_verification", "agent_portfolios", "property_publication_lifecycle"] as $flag) {
        $row = $report["flags"][$flag];
        if (!$row["configured"] || !$row["schema_ready"] || !$row["dependencies_ready"]) exit(1);
      }
      if ($report["flags"]["real_estate_public_listings"]["configured"] || config("network.property_saves") || $report["report_index_transition"]["state"] !== "Generation schema recorded") exit(1);
      $assessment = app(App\Support\LaunchAssessment::class)->inspect();
      if ($assessment["private_property_preview"] !== ["enabled" => true, "listing_and_bookmark_portals" => ["brandonmb.ca", "canadamb.ca"]]) exit(1);
      $legacy = Illuminate\Support\Facades\DB::table("content_reports")->where("target_type", "discussion")->where("target_id", 745001)->sole();
      if ($legacy->reason !== "privacy" || $legacy->explanation !== "Legacy report must remain unchanged" || $legacy->status !== "pending" || $legacy->target_generation !== "" || $legacy->property_evidence !== null) exit(1);
      config(["network.prelaunch" => false]);
      if (App\Support\PublicProperties::privatePreviewEnabled() || App\Support\PropertySaves::manageable()) exit(1);
      config(["network.prelaunch" => true]);
      if (!config("network.prelaunch") || config("network.public_registration_enabled") || config("network.public_indexing_enabled")) exit(1);
    ' "$app/releases/$next"
    test "$(MYSQL_PWD=release-probe-test-only docker exec -e MYSQL_PWD "$CI_MARIADB_CONTAINER" mariadb -N -u "$partner_user" "$database" -e 'SELECT count(*) FROM users WHERE email="ci-update@example.invalid"')" = 1
    cmp "$app/shared/storage/app/public/listings/ci-existing-media.webp" <(printf 'public media fixture\n')
    cmp "$app/shared/storage/app/private/property-drafts/ci-existing-media.webp" <(printf 'private media fixture\n')
    echo 'Production-update rehearsal preserved user data, private keys and the public_html inode.'

    printf '\n// Synthetic database-change approval fixture.\n' >> "$app/source/database/seeders/DatabaseSeeder.php"
    git -C "$app/source" add database/seeders/DatabaseSeeder.php
    git -C "$app/source" commit -qm 'require database change approval'
    blocked_sha=$(git -C "$app/source" rev-parse HEAD)
    install -d "$site/.builds/$blocked_sha"
    cp -a "$repo/public/build/." "$site/.builds/$blocked_sha/"
    printf '%s\n' "$blocked_sha" > "$site/.builds/$blocked_sha/source-commit"
    blocked_status=0
    bash "$repo/deploy/hostinger-upgrade.sh" "$site" "$blocked_sha" "$site/.builds/$blocked_sha" false \
        > "$site/migration-review.log" 2>&1 || blocked_status=$?
    test "$blocked_status" -eq 78
    grep -Fxq "CANADAMB_MIGRATION_APPROVAL_REQUIRED $blocked_sha" "$site/migration-review.log"
    test "$(readlink -f "$app/current")" = "$app/releases/$next"
    test ! -e "$app/releases/$blocked_sha"
    test ! -e "$app/update.pause"
    test ! -e "$app/releases/$next/storage/framework/down"
fi
