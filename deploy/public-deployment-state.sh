#!/usr/bin/env bash
# Read the authorized stable boundary, never infer permission from HTTP.
set -Eeuo pipefail
[[ $# == 1 ]] || exit 2
app="$(cd "$1" && pwd -P)/canadamb-app"
active=$(readlink -e "$app/current")
php_bin="${CANADAMB_PHP_BIN:-/usr/bin/php}"
[[ "$active" =~ ^"$app/releases/"[a-f0-9]{40}$ && -f "$active/artisan" &&
   -f "$active/deploy/public-opening-files.php" && ! -L "$app/opening-boundary.json" ]] || exit 1
unset APP_CONFIG_CACHE
state=$("$php_bin" "$active/artisan" network:public-opening-state --no-ansi)
receipt=$("$php_bin" "$active/deploy/public-opening-files.php" read)
[[ "$state" =~ ^(private|browse|signup|indexing):(true|false):(true|false)$ ]] || exit 1
if [[ "$receipt" == none ]]; then
    [[ "$state" == private:false:false ]] || exit 1
else
    [[ "$receipt" =~ ^stable:[a-f0-9]{40}:[1-9][0-9]{0,19}:((private|browse|signup|indexing):(true|false):(true|false)):0$ &&
       "${BASH_REMATCH[1]}" == "$state" ]] || exit 1
fi
printf '%s\n' "$state"
