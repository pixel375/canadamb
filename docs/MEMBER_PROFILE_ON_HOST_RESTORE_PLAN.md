# Member profiles and pictures: private on-host recovery rehearsal

Status: preparation only. This document does not authorize or run a production restore.
Scope: prove recovery of the current private CanadaMB/BrandonMB database and shared media before proposals 000036 and 000037 are activated. Both sites remain password-gated; this check activates nothing.

## Preflight (read-only)

- Verify the active release and the migration ledger through the existing protected operator inspection. At planning time the last independently verified live release is 51ff404c27ed756415b817560d82083432428299 (deploy 48130000499). Reject drift and rebind the plan to the actual release before scheduling.
- Confirm a separate, empty, disposable MariaDB schema on the same hosting boundary and a principal restricted to that schema, without grant option. Verify both identifiers and the principal's effective grants before any import; reject the live schema, the production user, global permissions, and a schema used by any application. Do not provision or broaden access through deploy tooling.
- Confirm a new private mode-0700 media restore location outside the web root, production shared storage, retained backups and release folders, with no links or application reachability. Check available hosting quota and reserve capacity for the database import, expanded archive, evidence and cleanup before starting. If a target or capacity cannot be verified, stop.
- Require the approved source release, snapshot source and window, exact two artifact identities and hashes, both isolated destinations, and the operator accountable for an abort or a cleanup. Do not send connection credentials through a chat, logs or an artifact.

## Source snapshot and rehearsal

- The retained update directory is named after the candidate that created it, but the database dump and media archive are captured from the *previous* active release under the update's maintenance lock. Before using a retained pair, establish its actual source release and consistency from the deployment evidence. Do not infer source release from the backup directory name alone. If no pair represents the actual current release, prepare a fresh matched snapshot under a separately approved protected maintenance window.
- The retained pair consists of the database SQL and storage.tar.gz plus its two checksums. Read/verify the pair on Hostinger; do not stream SQL/media/shadow copies to GitHub, runners, artifacts, caches, logs, other environments or public paths. The historical off-host DB-only restore is not this rehearsal.
- Import only on Hostinger and only using the verified throwaway database principal, with import failures kept private. Validate the ordered migration ledger and both expected portal identities, plus privacy-safe integrity comparisons against the snapshot. Never point the application, scheduler, mailer, web server or a production connection at the restore target. Treat any partial import as failed and retain isolation for review.
- Inspect the authenticated archive before extraction. Reject absolute or traversing paths, ambiguous duplicate file paths, links that may escape, and unexpected special entries. Restore only reviewed regular media files and directories into the new isolated location. Compare private file counts and digests against the authenticated archive and verify the expected media references against the restored database without logging paths or contents. Shared storage may contain non-media material; never publish or load it as a working runtime.
- Record only source release, candidate, snapshot identity and digests, verified database/media outcome, timestamp, isolation evidence, and run identity in the private rehearsal record. No personal data or credentials in release outputs. The production activation path must independently authenticate that record; fixture pass or a checksum alone is never real restore evidence.
- Do not touch live rows, uploads, flags, named backup sets or release directories, and do not run a destructive rollback. Keep failed test targets isolated. Any cleanup must be restricted to the exact positively identified disposable targets, after the operator confirms the evidence and disposition.

## Release handoff

Prepare and verify all code through GitHub Actions with synthetic databases and media only. Before the real test, report the verified target prerequisites and the exact operation for approval. Before private activation, require both valid and current on-host restore evidence and the guarded exact candidate with the two reviewed proposal digests. A green test run or approved preparation by itself is not approval to run the test or change production schema.
