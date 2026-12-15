#!/usr/bin/env bash
# Retry only unsuccessful transport for read-only external PWA probes.
# HTTP responses (including unexpected 200/403/5xx) are never retried.
pwa_http() {
    local attempt status response
    for attempt in 1 2 3; do
        if response=$(curl -sS --connect-timeout 30 --max-time 35 "$@"); then
            printf '%s' "$response"
            return 0
        else
            status=$?
        fi
        case "$status" in
            6|7|18|28|52|55|56) ;;
            *) return "$status" ;;
        esac
        if [ "$attempt" -eq 3 ]; then
            printf 'PWA HTTP transport exhausted after %s attempts (curl exit %s)\n' "$attempt" "$status" >&2
            return "$status"
        fi
        printf 'PWA HTTP transport attempt %s failed (curl exit %s); retrying\n' "$attempt" "$status" >&2
        sleep "$((attempt * 4))"
    done
}
