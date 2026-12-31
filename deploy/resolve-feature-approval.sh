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

# A fresh category receipt binds this exact deployment to one known migration
# and the reviewed live baseline. It cannot authorize a later ordinary commit.
category_receipt=deploy/approved-marketplace-category-base
category_path=database/migrations/2026_12_10_000044_add_hunting_trapping_listing_category.php
category_blob=e9ffa7700b659e24aa446d4057e220b287669807
if [[ -e "$category_receipt" || -L "$category_receipt" ]]; then
    [[ -f "$category_receipt" && ! -L "$category_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$category_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(cat "$category_receipt")
        [[ "$baseline" =~ ^[0-9a-f]{40}$ && $(git show "$sha:$category_receipt") == "$baseline" ]] || exit 1
        git merge-base --is-ancestor "$baseline" "$sha"
        if [[ $(git diff --name-only "$baseline" "$sha" -- database/migrations/ database/seeders/ database/proposed-migrations/) == 'database/migrations/2026_12_13_000045_add_food_listing_category.php' ]]; then
            category_path=database/migrations/2026_12_13_000045_add_food_listing_category.php
            category_blob=aa1321a9b6565f0545de76ac99de156f59c60102
        fi
        [[ $(git diff --name-only "$baseline" "$sha" -- database/migrations/ database/seeders/ database/proposed-migrations/) == "$category_path" &&
            $(git diff --diff-filter=A --name-only "$baseline" "$sha" -- "$category_path") == "$category_path" &&
            $(git rev-parse "$sha:$category_path") == "$category_blob" ]] || exit 1
        allow=true
    fi
fi

# The member IP table is a single additive, hash-pinned standard migration.
ip_receipt=deploy/approved-member-ip-schema-base
ip_path=database/migrations/2026_12_24_210000_create_member_ip_records_table.php
ip_blob=6efe76ad6261f6460e3effc09902a73390901ad6
if [[ -e "$ip_receipt" || -L "$ip_receipt" ]]; then
    [[ -f "$ip_receipt" && ! -L "$ip_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$ip_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(cat "$ip_receipt")
        [[ "$baseline" =~ ^[0-9a-f]{40}$ && $(git show "$sha:$ip_receipt") == "$baseline" ]] || exit 1
        git merge-base --is-ancestor "$baseline" "$sha"
        [[ $(git diff --name-only "$baseline" "$sha" -- database/migrations/ database/seeders/ database/proposed-migrations/) == "$ip_path" &&
            $(git diff --diff-filter=A --name-only "$baseline" "$sha" -- "$ip_path") == "$ip_path" &&
            $(git rev-parse "$sha:$ip_path") == "$ip_blob" ]] || exit 1
        allow=true
    fi
fi

news_receipt=deploy/approved-news-schema-base
if [[ -e "$news_receipt" || -L "$news_receipt" ]]; then
    [[ -f "$news_receipt" && ! -L "$news_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$news_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(cat "$news_receipt")
        if ! bash deploy/check-news-schema-approval.sh . "$sha" "$baseline"; then
            echo 'News schema approval does not match the exact migration batch.' >&2
            exit 1
        fi
        allow=true
    fi
fi

discussion_receipt=deploy/approved-discussion-photo-schema
if [[ -e "$discussion_receipt" || -L "$discussion_receipt" ]]; then
    [[ -f "$discussion_receipt" && ! -L "$discussion_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$discussion_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(sed -n 's/^baseline=//p' "$discussion_receipt")
        if ! bash deploy/check-discussion-photo-approval.sh . "$sha" "$baseline"; then
            echo 'Discussion photo approval does not match the exact migration batch.' >&2
            exit 1
        fi
        allow=true
    fi
fi
jobs_receipt=deploy/approved-job-application-schema
if [[ -e "$jobs_receipt" || -L "$jobs_receipt" ]]; then
    [[ -f "$jobs_receipt" && ! -L "$jobs_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$jobs_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(sed -n 's/^baseline=//p' "$jobs_receipt")
        if ! bash deploy/check-job-application-approval.sh . "$sha" "$baseline"; then
            echo 'Job application approval does not match the exact migration batch.' >&2
            exit 1
        fi
        allow=true
    fi
fi

homepage_receipt=deploy/approved-homepage-preference-schema
if [[ -e "$homepage_receipt" || -L "$homepage_receipt" ]]; then
    [[ -f "$homepage_receipt" && ! -L "$homepage_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$homepage_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(sed -n 's/^baseline=//p' "$homepage_receipt")
        if ! bash deploy/check-homepage-preference-approval.sh . "$sha" "$baseline"; then
            echo 'Homepage preference approval does not match the exact migration batch.' >&2
            exit 1
        fi
        allow=true
    fi
fi

profile_review_receipt=deploy/approved-profile-review-schema
if [[ -e "$profile_review_receipt" || -L "$profile_review_receipt" ]]; then
    [[ -f "$profile_review_receipt" && ! -L "$profile_review_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$profile_review_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(sed -n 's/^baseline=//p' "$profile_review_receipt")
        if ! bash deploy/check-profile-review-approval.sh . "$sha" "$baseline"; then
            echo 'Profile review approval does not match the exact migration batch.' >&2
            exit 1
        fi
        allow=true
    fi
fi

business_location_receipt=deploy/approved-business-location-schema
if [[ -e "$business_location_receipt" || -L "$business_location_receipt" ]]; then
    [[ -f "$business_location_receipt" && ! -L "$business_location_receipt" ]] || exit 1
    if [[ $(git log -1 --format=%H "$sha" -- "$business_location_receipt") == "$sha" ]]; then
        [[ $(git rev-parse refs/remotes/origin/main) == "$sha" && -z "$manifest" ]] || exit 1
        baseline=$(sed -n 's/^baseline=//p' "$business_location_receipt")
        if ! bash deploy/check-business-location-approval.sh . "$sha" "$baseline"; then
            echo 'Business location approval does not match the exact migration batch.' >&2
            exit 1
        fi
        allow=true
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
