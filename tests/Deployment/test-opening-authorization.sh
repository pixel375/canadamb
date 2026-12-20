#!/usr/bin/env bash
set -Eeuo pipefail
export GITHUB_REPOSITORY=pixel375/canadamb GITHUB_REF=refs/heads/main GITHUB_ACTOR=pixel375 TRIGGERING_ACTOR=pixel375
export DEPLOY_SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa GITHUB_SHA=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa GITHUB_RUN_ATTEMPT=1
export ACTION=open PHASE=browse PROPERTY=true ACTIVITY=false
export APPROVAL="open:$DEPLOY_SHA:browse:true:false"
check() { bash tools/check-opening-authorization.sh >/dev/null 2>&1; }
reject() { if "$@"; then echo 'Authorization accepted an invalid receipt.' >&2; exit 1; fi; }
check
reject env APPROVAL='' bash tools/check-opening-authorization.sh
reject env PROPERTY=false bash tools/check-opening-authorization.sh
reject env GITHUB_ACTOR=someone bash tools/check-opening-authorization.sh
reject env TRIGGERING_ACTOR=someone bash tools/check-opening-authorization.sh
reject env GITHUB_REF=refs/heads/other bash tools/check-opening-authorization.sh
reject env GITHUB_RUN_ATTEMPT=2 bash tools/check-opening-authorization.sh
reject env GITHUB_SHA=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb bash tools/check-opening-authorization.sh
export ACTION=reclose PHASE=private PROPERTY=false ACTIVITY=false APPROVAL="reclose:$DEPLOY_SHA:private:false:false"
export GITHUB_SHA=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb
check
reject env PROPERTY=true bash tools/check-opening-authorization.sh
echo 'Exact authorization and independent emergency reclosure receipts verified.'
