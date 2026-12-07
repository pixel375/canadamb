# Professional-profile schema activation — review proposal only

> Current status: [v0.9.104 readiness reconciliation](CURRENT_READINESS_RECONCILIATION.md). Historical notes below remain for traceability; the current evidence and scope take precedence. No activation or launch authorization.


Status: not authorized, not executable. Keep CanadaMB.ca and BrandonMB.ca password protected; registration, indexing, new professional flags and public property publication remain unchanged. This document is not a migration manifest or a workflow dispatch request.

## Exact review scope

Eight proposals in ProfessionalProfileReadiness::PROPOSALS, 000034–000041. Freeze the exact commit and per-file digests plus combined fingerprint at a later approved release. The existing frozen 29 core + 2 commercial manifest and separate Other/Rural receipt must be preserved. Do not promote proposal files into ordinary migrations, modify the approved manifest, or add an activation receipt in this pass.

| Order | Proposal | Prerequisites / preservation |
| --- | --- | --- |
| 1 | 000034 agent profiles | Existing users; preserve identity and approval generations |
| 2 | 000035 business verifications | Users, businesses, claims, memberships; preserve independent verification and ownership history |
| 3 | 000036 member profile preferences | Users; existing privacy choices must survive any pause |
| 4 | 000037 member avatars | Users and profile preferences for runtime; private media and digests |
| 5 | 000038 agent links | Agent approval and existing property snapshots; exact publication reference |
| 6 | 000039 automatic provenance | Property snapshots, audit logs, published policy revisions |
| 7 | 000040 publication history | Property records and retained authority evidence |
| 8 | 000041 report generations | Existing content_reports and exact legacy uniqueness; preserve every report and decision |

## 000041 transition

Legacy key: reporter_id, target_type, target_id. New key: the same columns plus target_generation. Existing rows acquire an empty generation and null evidence; application writes for nonproperty reports continue to use the empty default, while property reports bind to a specific approved generation. A reporter can report a new property generation, but not the same generation twice across portals. Existing nullable reporter semantics remain unchanged; null reporter rows are retained, not reattributed. Do not manufacture historical evidence.

The isolated rehearsal models column-only and dual-index intermediate states and checks the existing legacy uniqueness remains until the new key is present. A partial DDL state is a stop condition, not permission to rerun. MariaDB DDL is not assumed atomic. Verify exact columns, nullability/defaults, unique keys, foreign keys, row counts and protected reconciliation of legacy row identity and review fields. Check the old key is removed only after the new one exists and the final migration record is present. No real member data in logs or artifacts.

The current production guard intentionally rejects new migration history and the replacement key. Future work requires a separately reviewed, commit-bound transition design that accepts only the exact old or exact new schema with its correct history and authorization receipt, never a partial state. The old manifest, normal deploy behavior and guard are unchanged now. Test old, partial, new, tampered manifest, absent approval, wrong SHA, replay, and gate-off cases before seeking owner approval.

## Future execution gates (not authorized)

1. Finish exact isolated SQLite/MariaDB verification including populated upgrade, repeat no-op, all rollback guards, historical report/agent/business/privacy evidence, and normal deploy refusal.
2. Review a separate schema-only release procedure and its exact approved file list. Confirm hPanel account capacity, maintenance window, current independent DB/media restore and compatible rollback candidate. Do not copy production data off-host without specific consent.
3. Obtain explicit owner approval for exact schema-only operation. Keep both password gates and all new switches unchanged. Suspend writes/cron, take fresh verified private backups, apply only reviewed migrations in order, and independently audit before returning to service.
4. If a DDL step fails, keep maintenance and preserve evidence; no blind reruns, destructive down or invented history. Reconcile actual state with the reviewed recovery plan. Reversing populated proposals is intentionally refused. A restore or forward correction needs explicit review; restoring an old backup after new writes can lose data.
5. Separate feature approval follows successful schema verification. Dependency order: member profiles before avatars, verified agent profiles before portfolios, publication lifecycle plus snapshots and reporting before property exposure. Existing owner privacy choices and verification records survive feature pause. Real property publication additionally requires regulatory/advertiser authority review and real-device acceptance. No activation inferred from installation.
6. Public opening, registration, mail delivery, push and indexing are separate decisions. No production change is requested by this file.

## Current limitations

Evidence JSON contains historical approved text and digests, not independently retained photo bytes. Audit/configuration references embedded in history require retention protection beyond active foreign keys; no automatic purge is approved. Current combined rehearsal is synthetic, not a production restore or compliance certification. Review application-level nonproperty default generation, legacy null-reporter handling and production-size performance before approval.


## Consolidated QC pass 8c — v0.9.102

Exact v0.9.101 6ba2dcc7 backend 47689642128, desktop 47689642157, integrated 47689642174 and guarded deployment 47690214774 green; independent database/backup audit 146211070401, PWA/private audit 146211070404 and retention 146211148028 passed. Test-only ProfessionalTransitionReview pins all eight Git blob IDs from exact reviewed commit 6ba2dcc78078c5f2db0c5f392f557d14959b5a72, computes ordered SHA-256 file manifest, binds a synthetic trusted receipt to commit, scope, manifest, baseline history and nonce, checks expected complete migration history and batch, and distinguishes old guard compatibility from reviewed new-schema compatibility. Missing/mismatched receipt, replay, incomplete history, wrong batch and gate or flag changes fail closed in fixtures. Empty review reversal returns to old guard compatibility without permitting receipt reuse. Historical authority and policy references are reconciled against fixture rows and tested for missing/mismatched evidence and preservation after refused rollback. No production guard, workflow, migration, feature, receipt or access change. Synthetic receipt/consumption is not production authentication or durable replay protection. CI pending; next verify and extend recovery rehearsal with independent populated backup restore and exact evidence reconciliation, still isolated. Owner-only approval remains outstanding for any actual schema or feature activation.

### Review model limits

The test-only helper is intentionally not loaded from app code or a console command. The pinned SHA identifies the prior reviewed migration tree; the current code release is not itself a production approval. Trusted receipt data and consumption state are supplied by the test harness; a later approved implementation would require independently authenticated owner approval, durable atomic single-use receipt storage, exclusive maintenance locking, exact deployment SHA, backup identifiers, and fresh independent verification. No production signature keys or actual approval records are introduced. The old deployment guard must still refuse the complete new history. The rehearsal checks schema compatibility, not a live recovery or real owner authorization.


## Consolidated QC pass 8d — v0.9.103

Exact v0.9.102 f77cd629 backend 47692710425, desktop 47692710442, integrated 47692710486 and guarded deploy 47693270386 passed; independent database/backup audit 146220727767, PWA/private audit 146220727780 and retention 146220814469 passed. Extend existing Verify workflow with native synthetic recovery on SQLite (VACUUM INTO, restored independent file) and MariaDB (single-transaction SQL dump, restored into two separate CI-only schemas). Test helper accepts only in-memory SQLite or the exact loopback CI service configuration and explicit test flag under GitHub Actions. Compare ordered migration ledger, selected table column sets, sorted row fingerprints, history reference reconciliation and frozen guard compatibility before/after recovery; reject truncated artifact by digest; simulate lost migration record and, for populated copy, changed privacy and historical authority evidence, then rebuild from verified artifact and compare source unchanged. No host access or production backup used. CI pending. Next verify, then consolidate independent prelaunch technical readiness and prepare non-executable exact activation review for owner; do not treat fixture restore as live recovery evidence.

## Remaining activation prerequisites — consolidated review (not authorization)

| Gate | Required evidence / decision | Responsibility |
| --- | --- | --- |
| Isolated schema and recovery | Exact successful CI, both native fixture restores, incomplete state rejection, unchanged frozen ordinary guard | Development |
| Production transition design | Exact release and migration fingerprint; independently authenticated durable single-use approval, exclusive maintenance lock, partial DDL stop and reviewed post-transition guard; no execution yet | Development then owner review |
| Production recovery readiness | Current on-host private database/media backup and independently verified isolated restore, matching release, capacity and recovery window; no off-host copying without permission | Owner authorization, operator verification |
| Data lifecycle | Historical reference and photo evidence retention, privacy/erasure/disputes, legal policy and manual reviewer procedures | Development and owner policy approval |
| Protected schema-only activation | Separate explicit approval of exact commit, manifest, maintenance window and recovery plan | Owner |
| Feature activation | Separate approval after schema audit, agent/business verification, member privacy, property advertising authority and moderation acceptance | Owner |
| Public launch | Support mailbox/SMTP, push credentials and actual devices, content and operational acceptance, public registration/indexing and removal of gates expressly approved | Owner |

Native fixture recovery is not a production backup certification. Test snapshots compare selected database records and ledger, not every media file or production recovery time. A corrupted artifact is rejected before use; a simulated incomplete restored target must be discarded or rebuilt and reconciled before acceptance. No production command, activation receipt, provider setting or gate has been introduced.


## Consolidated readiness pass 9a — v0.9.104

See [current reconciliation](CURRENT_READINESS_RECONCILIATION.md). Latest verified candidate at preparation: v0.9.103 773d4b52; CI 47695857483 (416 tests / 13,056 assertions on each DB; native recovery 2 / 141 on each), desktop 47695857544, integrated 47695857552, private deployment 47696702057, independent audit 146231571617, PWA 146231571567, retention 146231661477. Older staged/activation statements are historical; approved existing 31 plus Other/Custom are recorded, eight professional proposals remain unapplied, all seven related switches off; no new authorization. Weather is selected and enabled, provider acceptance separate. Do not count deferred work or repeat prior activation to close historical checkboxes. Next independent pass: read-only privacy disposition and historical reference reconciliation for the combined schema, including unknown/indirect references and evidence holds; no erasure execution. v0.9.104 verification pending.


## Consolidated privacy QC pass 9b — v0.9.105

Exact v0.9.104 9b245ed5 CI 47699012819, desktop 47699012835, integrated 47699012788, private deploy 47699787300 and independent audit 146241267306, PWA 146241267333, retention 146241343449 passed. Read-only erasure preview distinguishes personal profile privacy/media minimization and public anonymized attribution review from professional identity, ownership and publication evidence preservation. New bounded aggregate property evidence review includes current snapshot/automatic authority relationships, historical agent/audit/policy references (including indirect policy author), current/retired report generation and pending reports, missing/mismatched references and unavailable/truncated scans. No private contents, identifiers or evidence digests are returned. No retention clearance or executable anonymization/deletion. Combined SQLite/MariaDB fixtures check scope, reference mismatch, feature pause, legacy absence, no disclosure and existing rollback/recovery behavior. The existing operator inspection audit remains, no new production data-writing path. CI pending. Next independent pass: integrated professional-profile synthetic desktop/mobile browser acceptance, not actual devices or production activation.


### v0.9.107 — isolated property lifecycle browser QC

Baseline exact main 2d0bc115 passed backend 47713995360, desktop 47713995474, integrated 47713995344 and private deploy/audits 47714568606. Extend existing Chromium fixture/suite: real synthetic admin moderation-policy draft and publish, manual listing pending/independent approval, owner withdrawal, reopen/edit/re-submit/manual approval, both-host visibility and private-field checks, historical resolved report retains original copy, sold consent restored via owner UI then revoked after feature pause; withdrawal remains available while disabled. No live settings or deployment/activation policy changes, migrations or deletion. Candidate must pass both populated isolated phases before promotion. Remaining scope: stale/concurrent submissions, manual renewal with pending reports, additional media and physical-device coverage, independent regulatory approval and actual production activation review.


### v0.9.108 — isolated professional property photo browser acceptance

Baseline exact main 2439c1c7 passed backend 47720263274, desktop 47720263277, integrated 47720263295 and guarded private deploy/audits 47721165626. Extend existing synthetic owner photo editor and gallery checks with generated ordinary PNGs, local preview, selected cover and retained reorder, published full/thumbnail WebP and lightbox, owner removal during offline edit, empty gallery and browse-card icon fallback, and populated-disabled public media denial while owner media remains available. No media-policy or production application changes, schema, live activation, or deletion of production data. Synthetic removals follow the existing owner edit UI. Physical device and wider format/media review remain separate. Both phases must pass before promotion.


### v0.9.109 — isolated manual renewal acceptance

Baseline exact main 5195a904 passed backend 47726825747, desktop 47726825754, integrated 47726825774 and guarded private deploy 47727517635 (attempt 2 retention recovery successful). Extend the existing professional browser fixture only: preserve the ordinary pending property report and its original copy/reference through the synthetic manual moderation policy change, resolve through independent reviewer UI before renewal as required by existing pending-report guard, renew with fresh owner declarations, confirm submitted listing offline and private photos retained, approve independently and verify restored detail/gallery/profile links on both hosts. Resolved report evidence remains available; existing subsequent edit tests distinguish old from new copy. Preserve populated-disabled checks. No adversarial requests, application or policy changes, production data or activation. Candidate isolated CI required; main promotion separately authorized. Expiry/time simulation, broader renewal concurrency and physical-device checks remain outside this pass.


### v0.9.110 — isolated ordinary owner expiry and renewal acceptance

Baseline exact main 50e3eb60 passed backend 47736601669, desktop 47736601850, integrated 47736601765 and guarded private deploy/audits 47737374439. Extend existing backend clock-travel test to assert both normal browse and owner workspace before/after expiry, manual renewal pending and republished on both portals. Under existing synthetic CI guard, use a historical Laravel clock (61 days) and real publication writer for an ordinary owner fixture, check visible at that clock then expired after resetting it; no direct status/expiry edits or live clock change. Normal browser owner workspace, expiry label, renewal attestations, independent reviewer approval and browse detail links verify expired and restored states; preserve populated-disabled checks. No product/policy/schema changes or production records. Professional recheck timing is intentionally separate; existing sale lifetime unchanged. Candidate isolated CI required, main promotion separately authorized.


### v0.9.112 — isolated ordinary avatar removal acceptance

Baseline exact main 64943c55 passed backend 47754019230, desktop 47754019209, integrated 47754019137 and guarded private deploy/audits 47754689620. Extend the existing synthetic professional browser suite only: verify uploaded fixture picture on owner settings and both member profiles, reach labeled Remove picture via Tab from Update picture, activate with Enter and accept the existing native confirmation, verify default icon after removal/reload and both-host profile fallback, then reupload the original disposable fixture through the existing form and verify restored image. Preserve populated-disabled checks with the restored fixture. No new route probes, application behavior, policies, workflow, schema or production data changes. Chromium keyboard/viewport acceptance is not physical-device or full accessibility certification. Isolated CI required; main promotion separately authorized.


### v0.9.113 — isolated ordinary JPEG property photo acceptance

Baseline exact main 3006938b passed backend 47761249073, desktop 47761248862, integrated 47761248919 and guarded private deploy/audits 47761978218. Existing property controls and validation allow JPEG, PNG and WebP (six images, 5 MB each). Generate one ordinary 320×240 JPEG locally under the existing disposable CI fixture guard. Use the existing sale fixture before marking it sold: owner file selection, decoded preview, normal save, private gallery, existing publication UI, then same saved photo in decoded public browse thumbnail and detail gallery on both loopback portals. Keep existing PNG, expiry, moderation and populated-disabled checks unchanged. No new direct photo requests, malformed inputs, supported-format changes, live calls, production records, schema, settings, workflow or activation. Isolated CI required; main promotion separately authorized.


### v0.9.114 — isolated ordinary WebP property photo acceptance

Baseline exact main 0b68287b passed backend 47769125094, desktop 47769125214, integrated 47769125128 and guarded private deploy/audits 47769856706. Existing property UI, validator and decoder allow JPEG, PNG and WebP (six images, 5 MB each). Generate one ordinary 400×300 WebP locally under the existing disposable CI guard and add a separate synthetic sale draft for the same owner. Verify normal file selection, decoded preview, private draft save/gallery, existing publication UI and exact saved photo in decoded browse thumbnail and detail gallery on both loopback portals. Preserve the existing PNG, JPEG, expiry, moderation and populated-disabled acceptance scenarios. No new direct photo requests or denial probes, malformed inputs, supported-format changes, live calls, production records, branding, policy, schema, workflow or activation. Isolated CI required; main promotion separately authorized. Ordinary synthetic coverage of three input formats does not establish exhaustive format variants or physical-device acceptance.
