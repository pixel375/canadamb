#!/usr/bin/env bash
set -Eeuo pipefail
source tools/pwa-http.sh
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export calls="$tmp/calls"
# Deterministic curl substitute; no live requests or real sleep.
curl() {
    [[ "$1" == -sS && "$2" == --connect-timeout && "$3" == 30 && "$4" == --max-time && "$5" == 35 ]]
    shift 5
    [[ "$*" == '-w %{http_code} https://canadamb.ca/app.webmanifest' ]]
    local n=0
    read -r n < "$calls" || true
    n=$((n + 1))
    echo "$n" > "$calls"
    case "$scenario:$n" in
        recover:1) printf '000'; return 28 ;;
        recover:2) printf '000'; return 7 ;;
        recover:3) printf '200' ;;
        exhausted:*) printf '000'; return 28 ;;
        forbidden:*) printf '403' ;;
        server_error:*) printf '503' ;;
        tls:*) return 60 ;;
        *) return 99 ;;
    esac
}
sleep() { [[ "$1" == 4 || "$1" == 8 ]]; }
check() {
    scenario=$1
    echo 0 > "$calls"
    local output status=0
    output=$(pwa_http -w '%{http_code}' https://canadamb.ca/app.webmanifest 2>"$tmp/errors") || status=$?
    [[ "$status" == "$2" && "$output" == "$3" && "$(cat "$calls")" == "$4" ]]
}
check recover 0 200 3
check exhausted 28 '' 3
grep -q 'exhausted after 3 attempts' "$tmp/errors"
check forbidden 0 403 1
check server_error 0 503 1
check tls 60 '' 1
echo 'PWA HTTP transport retry fixtures passed.'
