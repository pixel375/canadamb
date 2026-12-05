#!/usr/bin/env bash
# Bounded, sequential guest preview timings. Never bypass the normal gate.
set +x
set -Eeuo pipefail
if [[ -z "${PREVIEW_PASSWORD:-}" ]]; then
    echo 'Preview timing not run: owner must configure the optional HOSTINGER_PRELAUNCH_PASSWORD secret.'
    exit 1
fi
umask 077
dir=$(mktemp -d)
trap 'rm -rf -- "$dir"' EXIT
printf '%s' "$PREVIEW_PASSWORD" > "$dir/password"
unset PREVIEW_PASSWORD
request=(curl -q --silent --show-error --connect-timeout 5 --max-time 12 --proto '=https')
format='%{http_code} %{time_starttransfer} %{time_total} %{size_download}'
routes=(/ '/marketplace?view=all' /community /events /jobs /businesses /news)
observed_version=''
for host in canadamb.ca brandonmb.ca; do
    # Use a distinct cookie jar per origin and never follow redirects.
    jar="$dir/$host.cookies"
    gate=$("${request[@]}" --output /dev/null --write-out '%{http_code}' "https://$host/")
    if [[ "$gate" != 403 ]]; then
        printf 'STOP %s expected locked gate, received HTTP %s\n' "$host" "$gate"
        exit 1
    fi
    unlock=$("${request[@]}" --output /dev/null --cookie-jar "$jar" --write-out '%{http_code}' \
        --data-urlencode "preview_password@$dir/password" --data-urlencode 'return_to=/' \
        "https://$host/prelaunch-access")
    if [[ "$unlock" != 303 ]]; then
        printf 'STOP %s preview unlock HTTP %s; no retry\n' "$host" "$unlock"
        exit 1
    fi
    for sample in 1 2; do
        for route in "${routes[@]}"; do
            metrics=$("${request[@]}" --cookie "$jar" --cookie-jar "$jar" --compressed \
                --dump-header "$dir/headers" --output "$dir/body" --max-filesize 2097152 --write-out "$format" "https://$host$route")
            read -r status ttfb total bytes <<< "$metrics"
            if [[ "$status" != 200 ]]; then
                printf 'STOP %s %s HTTP %s; no retry\n' "$host" "$route" "$status"
                exit 1
            fi
            duration=$(awk 'tolower($0) ~ /^server-timing:[[:space:]]*canadamb;dur=[0-9]+\.[0-9][[:space:]]*$/ {
                sub(/\r$/, ""); sub(/^.*dur=/, ""); sub(/[[:space:]]+$/, ""); print
            }' "$dir/headers")
            if [[ ! "$duration" =~ ^[0-9]+\.[0-9]$ ]]; then
                printf 'STOP %s %s missing or invalid protected Server-Timing\n' "$host" "$route"
                exit 1
            fi
            # Only extract the existing numeric release marker; never emit HTML.
            version=$(grep -oE 'data-build-version="[0-9]+\.[0-9]+\.[0-9]+"' "$dir/body" | sort -u | cut -d '"' -f 2 || true)
            rm -f -- "$dir/body"
            if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
                printf 'STOP %s %s missing or ambiguous release marker\n' "$host" "$route"
                exit 1
            fi
            if [[ -n "$observed_version" && "$version" != "$observed_version" ]]; then
                echo 'STOP: release changed during sampling; do not combine results.'
                exit 1
            fi
            observed_version=$version
            printf 'PREVIEW_GUEST %s %s sample=%s version=%s status=%s app_ms=%s ttfb_s=%s total_s=%s bytes=%s\n' \
                "$host" "$route" "$sample" "$version" "$status" "$duration" "$ttfb" "$total" "$bytes"
            sleep 1
        done
    done
    rm -f -- "$jar" "$dir/headers"
done
echo 'Completed 28 sequential preview-authorized guest HTML samples. Not authenticated member, browser-render, load-test or capacity evidence.'
