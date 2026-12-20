#!/usr/bin/env bash
set -Eeuo pipefail
[[ $# -eq 1 ]] || exit 2
action=$1
[[ "$GITHUB_REPOSITORY" == pixel375/canadamb && "$GITHUB_REF" == refs/heads/main &&
   "$DEPLOY_SHA" =~ ^[a-f0-9]{40}$ && "$GITHUB_RUN_ID" =~ ^[1-9][0-9]{0,19}$ &&
   "$SSH_HOST" =~ ^[A-Za-z0-9.-]+$ && "$SSH_USER" =~ ^[A-Za-z0-9_-]+$ &&
   "$SSH_PORT" =~ ^[0-9]{1,5}$ && ( "$PROPERTY" == true || "$PROPERTY" == false ) &&
   ( "$ACTIVITY" == true || "$ACTIVITY" == false ) ]] || exit 1
case "$action" in
    apply|confirm|recover) [[ "$PHASE" =~ ^(browse|signup|indexing)$ ]] || exit 1 ;;
    reclose) [[ "$PHASE:$PROPERTY:$ACTIVITY" == private:false:false ]] || exit 1 ;;
    *) exit 1 ;;
esac
# No replay after an ambiguous remote result; recover is separate and
# requires the exact pending receipt. Use the existing pinned host credentials.
ssh -T -o BatchMode=yes -o ConnectTimeout=45 -o ConnectionAttempts=3 -o StrictHostKeyChecking=yes \
    -o "UserKnownHostsFile=$RUNNER_TEMP/canadamb-ssh/known_hosts" -o IdentitiesOnly=yes \
    -i "$RUNNER_TEMP/canadamb-ssh/key" -p "$SSH_PORT" \
    "$SSH_USER@$SSH_HOST" bash -se -- "$DEPLOY_SHA" "$action" "$PHASE" "$PROPERTY" "$ACTIVITY" "$GITHUB_RUN_ID" <<'REMOTE'
set -Eeuo pipefail
umask 077
[[ $# -eq 6 ]] || exit 1
sha=$1
site="$HOME/domains/canadamb.ca"
app="$site/canadamb-app"
release="$app/releases/$sha"
[[ "$sha" =~ ^[a-f0-9]{40}$ && "$(readlink -e "$app/current")" == "$release" && -d "$app/source/.git" ]] || exit 1
git -C "$app/source" cat-file -e "$sha^{commit}"
for file in deploy/hostinger-public-opening.sh deploy/public-opening-files.php app/Support/PublicOpeningTransition.php app/Console/Commands/PublicOpeningState.php app/Http/Middleware/RestrictPrelaunch.php; do
    [[ -f "$release/$file" && ! -L "$release/$file" &&
       "$(git -C "$app/source" hash-object "$release/$file")" == "$(git -C "$app/source" rev-parse "$sha:$file")" ]] || exit 1
done
export CANADAMB_PRODUCTION_DB=u713153343_canadamb
export CANADAMB_PHP_BIN=/usr/bin/php
bash "$release/deploy/hostinger-public-opening.sh" "$site" "$@"
REMOTE
