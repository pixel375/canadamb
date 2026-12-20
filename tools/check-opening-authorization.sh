#!/usr/bin/env bash
# No secrets, network access or mutations. The workflow also verifies exact CI
# and main before asking the locked active-release executor to apply a phase.
set -Eeuo pipefail
[[ "$GITHUB_REPOSITORY" == pixel375/canadamb && "$GITHUB_REF" == refs/heads/main &&
   "$GITHUB_ACTOR" == pixel375 && "$TRIGGERING_ACTOR" == pixel375 &&
   "$DEPLOY_SHA" =~ ^[a-f0-9]{40}$ && ( "$PROPERTY" == true || "$PROPERTY" == false ) &&
   ( "$ACTIVITY" == true || "$ACTIVITY" == false ) ]] || exit 1
case "$ACTION" in
    open)
        [[ "$GITHUB_RUN_ATTEMPT" == 1 && "$GITHUB_SHA" == "$DEPLOY_SHA" &&
           "$PHASE" =~ ^(browse|signup|indexing)$ ]] || exit 1 ;;
    reclose)
        [[ "$PHASE:$PROPERTY:$ACTIVITY" == private:false:false ]] || exit 1 ;;
    *) exit 1 ;;
esac
[[ "$APPROVAL" == "$ACTION:$DEPLOY_SHA:$PHASE:$PROPERTY:$ACTIVITY" ]] || {
    echo 'Explicit exact SHA, phase and independent scope authorization is required.' >&2
    exit 1
}
