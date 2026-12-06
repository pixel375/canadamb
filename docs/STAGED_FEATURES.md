# Staged features and migration review

**No production migration or switch activation is authorized by this document.** Proposed files remain outside ordinary Laravel migrations. `network:staged-plan` emits a read-only fixed manifest, per-file SHA-256, combined fingerprint, schema state, switch state and blockers. `network:staged-features` and Admin → Launch readiness distinguish recorded schema from dependency/activation readiness. Partial/unrecorded or recorded-but-incomplete schema is drift even with switches off. Selected FK delete rules, unique keys and conversation nullability are checked; this is not a full type/data or legal audit.

## Fixed core batch (K01)

| Proposal | Scope | Acceptance before flags |
| --- | --- | --- |
| 000003 | Content reports | Staffing, private evidence, retention |
| 000004 | Event discussion links | Independent approvals, cancellation |
| 000005–000007 | Business invitations, disputes and changes | Independent evidence, consent, ownership |
| 000008 | Saved jobs | Opt-in and portal scope |
| 000009 | Existing conversations | Preserve messages, participants, cursors and listing FK; no destructive rollback |
| 000010 | Photos and inquiry preferences | Private backups, inventory, consent; inquiry controls require 000009 enabled |
| 000011–000012 | Privacy intake and notification preferences | Response procedure, private history |
| 000013–000014 | News candidate reviews, Marketplace saved searches | Rights, scope, retention; no automatic publishing |
| 000015–000016 | Signup communities and reply links | Legacy accounts remain unknown, parent visibility |
| 000017 | Owner notifications | Private delivery, retention and warnings |
| 000018–000020 | Push device registry, announcement consent/delivery | Explicit consent; announcement delivery requires 000019, no sends during prelaunch |
| 000021–000022 | Direct messaging, text attachments | 000009 enabled for direct; participant-only private data |
| 000023–000025 | Date-only events, push activity, recurring identity | Existing timed events unchanged; push activity requires 000018 and credentials; no inferred series |
| 000026–000027 | Account restrictions, Marketplace alerts | Appeals, moderator revocation; 000014 enabled for alerts, legacy opt-out |
| 000028–000029 | Property snapshots and saves | Legal/publication workflow incomplete; both remain disabled; saves depend on snapshots |
| 000030–000031 | Business media and local moderators | Rights, retention, independent staff assignment |

Core contains exactly 29 files (000003–000031); commercial 000001–000002 stay separate (K02). Unknown/new proposals are not silently included. No wildcard proposal migration command on production. Feature switches are independent of schema approval, and default off. Other non-schema switches (registration, recurring events, news polling, mail, push delivery, real estate drafts) require separate operational approval.

## Rehearsal and owner-last sequence

1. Freeze exact commit, run `php artisan network:staged-plan`; record manifest and exact selected migration files. Reconcile any mismatch before approval. CI runs the populated core-only rehearsal on disposable SQLite and MariaDB, preserving old chats, messages, listings, timed events, discussion follows/notifications, configuration and saved-search defaults; repeat migration is a no-op. Commercial tables must remain absent.
2. Owner approves explicit subset, dependencies, retention/legal policies and database change. Promotion requires reviewed migration paths and adapted test harness; ordinary Hostinger update refuses changes to standard migrations/seeders. Do not bypass this gate. No production writer is added by K01.
3. Capture verified private database and storage backups, exact database target/grants, recorded migration state, free capacity, pause cron and writes, rehearse restore in isolated disposable schema. MariaDB DDL can be non-atomic. If partial failure, leave maintenance in place, preserve backup and evidence, reconcile independently; never use migrate:fresh, destructive down, direct cascade or unreviewed seeders on production.
4. Approved schema-only change: keep all new flags off; independent exact-SHA schema/backup/access audits, manifest comparison and portal verification. Then approve switches in dependency order, test selected feature and flag-off behavior; do not enable live external delivery or commercial features. Existing restrictions must not be silently reversed.
5. Physical device and provider acceptance, support and retention procedure, registration and launch are separate owner decisions. Record receipts with exact SHA and approved flags; no credential values or private records in logs.

See PRIVACY_RETENTION.md, NOTIFICATION_ACCEPTANCE.md and COMMERCIAL_SCHEMA_REVIEW.md. Marketplace alerts remain on-demand, scoped to saved portal, opt-in per search, same-second-safe cutoff, no external delivery.

The ordinary private Hostinger update now runs the read-only staged plan after the exact database/backup preflight, before activation, and again before leaving maintenance. The independent live audit repeats it. CI also restores the checksummed populated update backup into a separate disposable MariaDB schema and checks the preserved member fixture and commercial absence. No production dump is exported by this new rehearsal.

Section K QC expands inspection to the declared foreign keys and delete rules across all proposed tables, separates migration-level schema state from individual switch dependencies, and flags duplicate, unrecognized or missing standard migration history and duplicate proposal/standard paths. Ordinary private updates must not promote new migrations; the later owner-approved schema-release path will explicitly adapt the plan and guards. No production data or schema is changed by these checks.

QC receipt hardening: MariaDB migration-state hashes now bind columns (types/defaults/nullability), indexes and referential rules alongside table names and recorded history. Mutable row counts and auto-increment counters are excluded. Disposable release tests introduce and remove a column-only change to verify the receipt changes, then returns to baseline. Independent core-only and commercial-only rehearsals remain separate; no live migration or payment action.

## Priority activation group — requested prelaunch features (2026-12-02)

Owner reported that specific-comment replies and chat photo/text attachments are not visible. Confirmed main c04a54c6, last independent live 9833b5d3 (46841330424, audit 143322891227); live staged manifest 5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d records 000010, 000016, 000022 as not applied, schema_ready false, configured false. No branch discrepancy. d3dfbd85 and a612eeed both CI green, newer c04a54c6 still testing at inspection. Prioritize a narrow private activation group rather than holding these requested features until entire launch. Exact proposed files: 2026_11_25_000010_create_message_attachments_and_inquiry_settings.php (a46be4ab06825054351a8159774b43c4ed1bfc0d1847603bf5cbf03a1edae78a), 2026_11_26_000016_create_community_reply_links.php (db857dad144c734aad1cebbf9b0ad5874ba1c27991a95112c2b8c3491462e6ad), 2026_11_27_000022_create_message_documents.php (d5021fe509b27bcee83101eda87ed23e2b75ee8f6fc6eec3fce7c3ba5d494b08). Proposed switches only CANADAMB_MESSAGE_ATTACHMENTS, CANADAMB_REPLY_LINKS, CANADAMB_MESSAGE_DOCUMENTS. Plain UTF-8 .txt only, not arbitrary PDFs/Office files. 000010 also creates empty inquiry-settings table; inquiry controls stay off; no conversation extension needed for existing Marketplace chat. Dedicated populated subset rehearsal added to CI, verifies schema isolation, repeat migration, before/after visible controls on both hosts, specific replies, photo/text delivery and participant-only access, pause retains records. Exact CI pending; requires reviewed schema-only activation procedure, exact frozen manifest, verified private backups and isolated restore, capacity check and explicit owner approval before live schema or flags; never bypass existing production guard or export private dump without authorization. Registration/indexing/mail, commercial, external notification delivery unchanged. Continue DEV-09 after priority activation preparation. No live data or settings changed in this commit.


## Owner-directed integrated prelaunch activation (2026-12-02)

See docs/INTEGRATED_FEATURE_ACTIVATION.md for the new policy, full reviewed batch, completed profile, real blockers and execution status. The previous owner-last feature-off default is superseded. Exact 13fddf00 browser passed; backend still in progress at inspection. Last independently verified live 9833b5d3. Explicit owner approval for all staged schema and completed feature activation recorded; no production writes yet. Exact main CI, safe private restore/capacity and guarded dispatch still pending. Never call implementation-only work completed without live activation receipts.


## Consolidated QC pass 8a — v0.9.100

Exact v0.9.99 5aade53f backend 47687020650, desktop 47687020671, integrated 47687020696 and guarded deployment 47687557541 green. Add separate read-only ProfessionalProfileReadiness inventory for 000034–000041, file fingerprint, recorded history, columns, unique keys, restrictive references, feature dependencies and configuration mismatch; expose through launch assessment JSON and admin readiness. Eight proposals remain excluded from the production migration manifest. Combined disposable PHPUnit rehearsal uses the existing SQLite/MariaDB CI suites, all approved baseline proposals and Other/Rural schema, populated member/property/report fixtures, repeat migration, legacy report preservation, dependency mismatch, disabled public routes, populated rollback refusal for privacy choices/report evidence, empty review rollback and reapply. Important integration finding: 000041 replaces the three-column content report unique key expected by the existing frozen production guard; ordinary deployment must continue rejecting this new history until a separate reviewed transition. No production migration, activation, provider or public setting change. Fresh CI/deploy pending; next verify exact workflow results, expand populated cross-module/rollback evidence and prepare a separate non-executable activation transition plan. Owner approval only needed later for actual schema application, property policy and launch.


## Consolidated QC pass 8b — v0.9.101

Exact v0.9.100 adf63d4e backend 47688220831, desktop 47688220600, integrated 47688220681 and deployment 47689014455 green; independent audit 146207319718, PWA 146207319798 and retention 146207396531 passed. Add explicit read-only legacy/partial/generation report index transition state; flag partial columns, dual keys or inconsistent history without relaxing frozen production guard. Expand disposable combined QA for populated legacy report review preservation, cross-portal uniqueness, distinct generation reports, partial DDL interruption, all eight populated rollback refusals, agent publication replacement, historical authority evidence, business ownership and privacy inventory. Separate non-executable activation review in docs/PROFESSIONAL_PROFILE_ACTIVATION_REVIEW.md. No production schema, guard, flag, access or delivery changes. Fresh CI/deploy pending; next verify then design/test exact commit-bound guard transition on disposable data only and extend retention/recovery evidence. Owner approval remains required before any production migration or activation.
