# Professional-profile schema activation — review proposal only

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
