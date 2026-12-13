# Private-preview monitoring and incident response — proposed, not activated

Prepared 2026-12-10 for master launch checklist #35, A30. Owner approval B18 remains outstanding. No recurring workflow, cron, external monitoring provider, new credentials, email or push delivery is enabled by this document. Keep both preview gates intact. Existing guarded release checks continue independently.

## Proposed operating scope

Use existing GitHub Actions read-only receipts and bounded diagnostics. Proposed cadence after B18: unauthenticated HTTPS gate check every 15 minutes, aggregate operations review once daily, and incident-only 503 diagnostics. These are proposals, not active schedules. Suppress ordinary green reports; deliver actionable incidents and one recovery notice to the owner through the approved private channel only. Agree recipient, cadence, retention and escalation responsibility before enabling. No third-party raw logs, cookies, URLs with query strings, request bodies, credentials, personal information or message content.

| Signal | Proposed trigger | Response |
| --- | --- | --- |
| Preview access | Either exact HTTPS host unexpectedly returns content (2xx) or redirects away from its expected origin without a preview cookie | Immediate review; do not follow redirects, publish content or automatically modify access. Confirm gate status with existing private audit. |
| Availability | Two consecutive network failures or 5xx observations, separated by 2–5 minutes outside an active release window | One incident, identify affected host(s), exact SHA and UTC, classify existing bounded logs. An isolated probe failure is not proof of an outage. |
| Queue | Failed count greater than zero, retryable reservation, or oldest ready job over five minutes | Review aggregate counters and cause; no automatic retry, purge or outbound send. |
| Scheduler | Log older than five minutes, absent or clock mismatch | Distinguish missing observation from confirmed failure. Recent timestamp is not execution evidence. Existing controlled canary requires separate authorization. |
| Resource pressure | hPanel shows sustained account-limit faults or an incident-correlated resource ceiling | Owner supplies redacted account-level charts; compare incident UTC. Shared filesystem space, RSS snapshot and old charts do not prove account capacity. |
| Schema / release | Exact-SHA postdeploy verification fails, drift or required feature readiness fails | Stop new release advancement; inspect actual failed job and correct on main. No unapproved migration, gate change or rollback. |
| Privacy / security | Confirmed or credible exposure, cross-account access or credential compromise | Immediate private escalation; limit exposure through separately authorized containment, preserve minimal evidence, assess legal obligations. No automatic deletion, exports, disclosure or notification to affected parties without review. |

## Existing evidence paths

- Guarded deployment and independent audits: [v0.9.138 exact live receipt](https://github.com/pixel375/canadamb/actions/runs/48658631105). Both hosts externally returned 403; the independent database/access and PWA checks passed. No ongoing uptime claim.
- [503 diagnostic](../.github/workflows/hostinger-503-diagnostic.yml): one bounded, read-only sample from existing log tails. Counts may overlap and files may be missing; not complete incident-window rates. Use the stable active SHA receipt and maintenance markers to reject samples overlapping deployment. Do not repeatedly dispatch or expose raw log data.
- [Protected guest timing](../.github/workflows/hostinger-preview-timing.yml): existing optional preview-authorized sequential guest HTML measurement only. No capacity or signed-in latency inference. No request to change credentials.
- [Operations runbook](LAUNCH_OPERATIONS.md): existing independent deployment, queue, media and cron evidence. Backup/restore is not a release prerequisite. No production data transfer or restoration.
- C11: current redacted Hostinger account CPU/RAM, I/O, process/PHP worker, disk/inode and fault charts for an actual incident window. If evidence is missing, record unknown cause instead of guessing.

## Incident record (private)

UTC observed / UTC resolved; incident ID; host(s); confirmed active SHA or unknown; signal and sanitized result; known deployment window; supporting Actions link; severity; owner decision or approved action; next review; recovery evidence. Never include credentials, member details or raw logs.

Deduplicate by signal and affected host(s); correlate related multi-host failures in one incident. For availability, require two normal observations separated by 2–5 minutes before reporting recovery; for privacy/access require independently verified containment and owner review. During a guarded release, suppress expected transient availability warnings but never suppress suspected access exposure. Missing evidence is inconclusive. Escalate changed severity or persistent failure once; no alert storm.

## Approval boundary

B18 decides cadence, private recipient/channel and who owns response. B19 separately decides whether any bounded live capacity test is necessary. A28 remains open for actual 503 cause and account evidence. C11 remains manual. B05 covers policy/legal incident response and evidence holds. This proposal does not change public browse, signup, indexing, property, mail, push, news or commercial settings.


## December 12 implementation boundary

Owner approval B18 is recorded in checklist #35. Repository visibility was verified as public. Do not create private incident records in its issues, Actions artifacts or logs: those are not a confidential channel. The daily locked dependency audit uses only public source and advisory information; it has no production credentials and never modifies lockfiles. The preview classifier and regression fixtures establish safe decisions for 403 password form, exposure, transient errors, release suppression, deduplication and recovery. They perform no live requests. The live 15-minute probe and daily production aggregate collection remain pending a private incident sink; do not infer uptime or delivery from synthetic tests. Keep C11 manual. Do not expose production incidents or automatically close security cases.


## Private implementation candidate v0.9.172

The previously missing private sink is a bounded 0600 JSON record in persistent nonpublic hosting storage. The protected readiness panel is available only to administrators with manage-theme permission. GitHub Actions probes both fixed HTTPS hosts without credentials, redirects, or response logging, confirms normal/availability observations twice two minutes apart, and records fixed classifications through SSH. Security signals bypass release suppression and remain open after healthy observations. Each host has one current incident and latest recovery receipt, not an unbounded history. Daily aggregate collection records queue, scheduler timestamp, recent push failure/retry states, enabled news failures, and feed check counts; no per-member information is collected. Activity mail records best-effort daily counters (last seven observed UTC days); transport return is not inbox delivery, uncertain attempts are never replayed. Monitoring runs are best effort, not a guaranteed 15-minute SLA. The admin panel is the private review channel; no proactive private message or external incident alert is configured. A complete host outage may prevent recording, so stale observations or generic Actions receipt failure require review. No source activation, mail or push test, data export or public opening. Verify first production receipt and daily schedule before claiming operation.


## Exact receipt follow-up

v0.9.173 passed all exact CI and independent deployment audit 49033937606; both password gates intact. The monitor workflow is registered active but no actual run was observed at this checkpoint. Replace the unobserved completion event with a trusted main push on monitor-related paths: a source job without production credentials waits for exact CI and successful deployment, then checks the active release SHA before recording gate and daily observations. Scheduled and manual runs remain available and do not wait for a new deployment. The initial push run is separate from production deployment; a monitor failure does not undo a verified release. Gate observations older than 45 minutes and daily observations older than 36 hours are flagged in the owner panel. This is not external proactive notification. The isolated public-mode classification fixture is preparation only; public-mode probing, correct portal identity checks, private-route denial and expected robots/indexing policy require separate approved opening integration. Keep the actual private probe unchanged until then.


## v0.9.175 PWA audit compatibility correction

v0.9.174 production update and independent exact database/access audit 150852762304 succeeded, but independent PWA job 150852762308 failed at the hard-coded default icon version assertion. This is incompatible with the existing administrator-managed icon generator; the actual selected asset was not inspected or altered. The monitor source job correctly withheld recording pending a wholly green deployment. The replacement audit validates host identity, manifest identity/scope, standalone display, six-digit color syntax and either a complete default icon set or complete custom hash-versioned set including its separate maskable icon. It fetches the exact manifest-listed same-origin paths, verifies PNG dimensions and type, rejects redirects, and retains all private route and robots checks. New synthetic fixtures reject malformed or external icon paths, mixed versions and missing/incorrect maskable metadata. This does not certify visual branding or physical installations. Exact CI and new private deployment must pass before the monitor can record.


## v0.9.176 follow-up

Exact .175 deployment 49045079599 attempt 2 and independent database job 150864778927 succeeded; private monitoring 49044375660 job 150865296920 recorded the first gate and daily observation receipt. Both hosts independently returned 403 with zero queue jobs, zero schema blockers, zero operational observations, and scheduler log age 16 seconds. These are bounded receipts, not ongoing uptime or actual email/push delivery. This follow-up adds the protected account messages route and strict all-disallow robots/noindex verification to the existing credential-free probe, with bounded response sizes and no response logging. It does not read account information: any unexpected successful protected response is treated as a security signal without persisting the response. No redirect is followed. A separate daily dependency review starts on trusted main lockfile/workflow changes in addition to its existing schedule; no package upgrades or production credentials. The first recurring scheduled run, external private exception notification channel, account-level resource evidence and separately approved public-mode transition remain unverified or incomplete. No public activation.
