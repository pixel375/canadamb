#!/usr/bin/env bash
# Resolve only a known explicit approval or a receipt added by this exact
# checked-out commit. Never infer approval from a pre-existing file.
set -Eeuo pipefail
sha=${DEPLOY_SHA:?}
allow=${ALLOW_DATABASE_CHANGES:?}
manifest=${REVIEWED_FEATURE_MANIFEST:-}
integrated='5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d'
other_rural='921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3'
receipt=deploy/approved-other-rural-manifest

[[ "$sha" =~ ^[0-9a-f]{40}$ && $(git rev-parse HEAD) == "$sha" ]] || exit 1
[[ "$allow" == true || "$allow" == false ]] || exit 1

if [[ -e "$receipt" || -L "$receipt" ]]; then
    [[ -f "$receipt" && ! -L "$receipt" ]] || exit 1
    introduced=$(git log -1 --format=%H "$sha" -- "$receipt")
    if [[ "$introduced" == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" ]] || exit 1
        [[ $(git show "$sha:$receipt") == "$other_rural" && $(cat "$receipt") == "$other_rural" ]] || exit 1
        if [[ -z "$manifest" ]]; then
            # The new, explicit, hash-pinned commit receipt authorizes only this
            # feature. The ordinary dispatcher need not supply extra inputs.
            manifest=$other_rural
            allow=true
        elif [[ "$manifest" != "$other_rural" ]]; then
            echo 'Conflicting approval on the Other/Rural activation candidate.' >&2
            exit 1
        fi
    fi
fi

case "$manifest" in
    '') ;;
    "$integrated")
        [[ "$allow" == true && $(cat deploy/approved-integrated-feature-manifest) == "$integrated" ]] || exit 1 ;;
    "$other_rural")
        [[ "$allow" == true && -f "$receipt" && ! -L "$receipt" &&
            $(git show "$sha:$receipt") == "$other_rural" && $(cat "$receipt") == "$other_rural" &&
            $(git rev-parse refs/remotes/origin/main) == "$sha" ]] || exit 1 ;;
    *) echo 'Unrecognized activation manifest.' >&2; exit 1 ;;
esac
printf 'manifest=%s\nallow=%s\n' "$manifest" "$allow"
