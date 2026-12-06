# Privacy and retention review

The proposed account privacy request table records password-confirmed deletion or data-access requests. Super administrators can record review progress; claimants can withdraw. This is intake, not fulfillment. Reviewers can filter requests and explicitly inspect aggregate account record counts for an open request. The read-only inspection is audited, omits record contents and never deletes or disables an account. Do not enable until a monitored support route, responsible reviewer, response deadlines, retention rules and a method of recording fulfillment are agreed.

Never delete a user by a raw cascade. Inspect business ownership, active listings, shared conversations, reports, pending disputes, commercial records, media, sessions, OAuth tokens and backups. Establish legal holds and minimization rules before a reviewed execution design. Preserve other participants' legitimate access where appropriate and do not expose their personal records in self-service exports. Do not promise historical deletion from backups without a verified backup expiration and restoration procedure.

Run `php artisan messages:attachment-inventory --limit=500` for aggregate counts of missing references, unexpected entries and files older than 48 hours with no matching attachment row. This is bounded, not exhaustive; truncation flags explicitly signal incomplete scans. A candidate is not approval to delete. Pause writes, verify database and private media backups, check reports/holds and inspect a full reconciliation before any future cleanup. Do not schedule deletion. No filenames or private bodies are printed.

The dedicated attachment disk is inside shared private storage. Keep private storage out of public roots. Review orphan cleanup following account erasure and attachment-specific moderation before enabling uploads.

Exports are password-confirmed, allowlisted and limited to 500 current records per request; bookmark cursors use the referenced ID. Optional sections appear only when their table exists. Internal notes, security credentials, received messages, files and third-party records are excluded. Full access requests remain separate.

The self-export includes participant-local conversation metadata and sent-photo metadata (IDs and dates only), excluding the other participant's read/archive state, identity fields, message body and storage paths. Privacy impact counts now include bookmarks, follows, notification settings, blocks, advertising authorship, inquiry preferences and owned listing/property photos. These counts do not authorize erasure or demonstrate backup deletion.

### Photo metadata exports

Member exports include the identifiers and display order of their own Marketplace and private property photographs. No filesystem paths, thumbnails, image bytes or other members' photographs are included. Continuation downloads include the record cursor in the filename. Historical values of business change requests are excluded from self-service exports; the submitted value and status remain available.

### Marketplace and property media reconciliation

Use `php artisan media:inventory --limit=500` to inspect bounded aggregate photo integrity counts for the Marketplace and private property folders separately. The limit applies to each folder's database rows and file entries. Missing references, unexpected entries, symlinked directories, old unreferenced files and truncation are reported without paths or contents. The command never deletes, moves, repairs or schedules anything. Treat results as observations, not deletion authorization. Verify backup coverage and reconcile reports and legal holds before planning any retention changes.

### Additional staged export coverage

Where the corresponding schemas exist, the member export includes only authored advertising requests and owner-specific business inquiry preferences, with explicit column allowlists and record cursors. Payment-provider identifiers, internal reviewer notes and another person's records remain excluded. Aggregate impact inspection also counts received photo attachments and operator review relationships; these counts are not authorization to access or delete their contents.

### Private attachment retention and evidence access

Text attachments are staged, limited to UTF-8 plain text, and stored in the private database. They are not guaranteed malware-free; social engineering and unsafe instructions remain possible. Participant exports contain sent/received attachment metadata, never storage paths, document content or hashes. Actual attachments are available only through authorized conversation downloads while enabled. A proposed document migration must refuse rollback while retained records exist. Do not delete records or files merely to make a rollback pass. Review retention, backup restoration, account removal and any lawful preservation obligation first. Independent reviewers may access only a specifically reported pending message, photo or text attachment via explicit audited POST; resolution closes that access. No unrestricted conversation search or private inbox browsing. Physical media storage, backup lifecycle and legal review remain prerequisites to activation.

Private photo upload/download/inventory refuse a symlink or non-directory in the private attachment subtree, and reject noncanonical attachment names. The intentional deployment symlink at `storage/app` remains supported. Do not repair an unexpected symlink automatically; inspect privately, reconcile data and backup coverage first.

Signup-community information and access restriction status are included in the account impact inventory. Profile export includes only the member's own access state, reason category and timestamp, not the reviewer identity. Restricted users may request privacy support through the public contact route; restriction is not deletion. Before any irreversible erasure, determine exact records, shared conversation access, ownership transfer, report/legal holds, backup expiration and restore suppression. No automatic deletion or anonymization is authorized by a privacy request.

Data-review requests already in review can now be closed as Responded only by a password-confirmed super-admin recording an explicit attestation that a verified private response was delivered. The application does not send the response, does not mark a deletion request fulfilled and does not delete or anonymize records. Internal notes remain private. Do not use this status until the approved response procedure is complete.

### Erasure execution handoff (policy approval required)

Before implementing destructive fulfillment, freeze the approved policy and map each installed schema to an explicit disposition: remove credentials, reset tokens, device subscriptions and private preferences; separately review public authored content and identifiers for removal or anonymization; preserve other participants' access and legally required evidence without disclosing their data; transfer or resolve business ownership and active obligations before erasure; reconcile physical media and backups independently. Unknown tables or unresolved ownership/holds must block execution. Rehearse a read-only plan on disposable populated SQLite and MariaDB, then test authorization, idempotence, failure recovery, legal holds, and restoration that does not resurrect an erased account. Require an independently verified requester, documented approval, verified backup/restore and a separately authorized execution path. Do not infer retention durations or perform automatic deletion. No deletion execution is implemented or authorized by this handoff.

### Property publication and saved discovery proposals

000028 and 000029 remain unapplied in production. Approved public snapshots must exclude private addresses, legal descriptions and authority/registration evidence references. The reviewed photo references have restrictive foreign keys: do not delete underlying photos/records until approved revocation, retention and archival procedures are complete. Public media is served only when exact approved bytes match recorded digests. Private per-portal saved properties/searches are user-owned, exportable and removable; expired, revoked or otherwise unavailable property references reveal no private listing fields. Approve the property-specific retention and deletion/restore policy before enabling either feature.

### Proposed business media (000030)
Private local business-media files are retained after withdrawal/rejection. Restrictive business FK and guarded down migration prevent blind deletion. Before activation approve image rights, retention, inventory/orphan reporting, backup restore and takedown, and test limits and scope. Self-export includes only authored row metadata, not paths, hashes or other parties' private records. No file deletion from this pass.

Proposed local moderator assignments are restricted to one selectable Manitoba community, central-only discussion/reply/event review, and no private report evidence or network settings. Assign/revoke by password-confirmed super administrator with audit and stale-version checks. Include assignments in erasure impact; no raw cascade. Warnings record only a reason category in audit and a generic private in-site notification; access remains active. Approval of staffing, warning policy, appeals, and retention remains manual-last.

The super-admin readiness page includes an explicit CSRF-protected POST retention inventory for 30/90/180/365-day age observations. It records the inspection window in audit and displays aggregate counts only; pending reports and open privacy requests are not included in closed-record counts. No deletion, file access, legal-hold determination or approved retention duration is implied.

Section J QC: suspending or banning a delegated moderator revokes the assignment even if local moderation is disabled; restoring account access never restores moderation authority. A new independently confirmed assignment is required. Warning and assignment form versions include the account session revision. Local community review returns only to a fixed, validated queue context and does not display private cancellation notes to delegated moderators.

Privacy impact inspection now requires an explicit CSRF-protected POST on an open request and rechecks the verified, unrestricted super-admin and request under lock. Legacy GET query parameters no longer inspect or audit. Aggregate-only orphan private-report observations are available on the retention inventory; no destructive action.

### Pass 5: erasure planning and operator relationships

Read-only impact counts now include OAuth authorization/device codes, refresh tokens linked through member access tokens, business access/dispute/change reviewers, moderator/restriction update actors and news editor/revision relationships. The allowlisted report is intentionally not exhaustive; unknown schema relationships, orphan refresh tokens, external records and backups require independent review. Never infer deletion eligibility or completion from zero counts. Do not transfer production dumps to a CI runner without separate explicit approval. See OWNER_LAUNCH_CHECKLIST.md for approval and recovery sequence.

### A08/J04 erasure planning preview

An open deletion request now provides a read-only, grouped disposition review, covering credential revocation, public attribution/media, shared ownership and evidence/retention decisions. Aggregate counts intentionally overlap; do not sum. Direct foreign keys referencing users in the current database schema are compared against the mapped relationships, with unknown table.column identifiers flagged, bounded to 200 tables. This is not a complete schema inventory (indirect, polymorphic/non-FK links, external systems, files and backups still need review). Data-review requests retain the existing aggregate inspection. Execution is always false; no deletion, account restriction, token revocation, or fulfillment transition was added. The existing super-admin-only, verified/unrestricted, audited POST and open request checks remain. Regression exercises a synthetic unmapped FK and proves no data is removed. Actual retention/legal policy, requester verification, isolated restore suppression and approved execution design remain prerequisites.

## Stage 2 draft policy linkage

Owner is proposed accountable privacy/moderation operator; legal name and contact pending. See LAUNCH_POLICY_DRAFTS.md for proposed retention windows, request handling, age/terms acceptance, incident records and backup restoration suppression. All windows require approval and actual implementation; no automatic deletion or new collection authorized.
