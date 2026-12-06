# CanadaMB owner-last launch checklist

Private candidate only. No approval implied. Complete in order and record exact SHA, date, accountable reviewer, decision and evidence reference; never record secrets, private documents or raw applicant data here. A skipped optional feature must stay off.

## 0. Independent candidate freeze
- [ ] Exact main SHA: both DB suites, browser suite, dependency audit, populated staged migration and disposable restoration green.
- [ ] Guarded deployment and separate exact-SHA database/access/PWA/retention audits green on both hosts. Two verified releases and two backup sets; last working release identified.
- [ ] Read-only staged plan, launch assessment, queue and bounded media inventory reviewed; no unresolved drift, unexplained errors or missing references. Truncated scans require further review.
- [ ] Unresolved independent source rehearsal and source-monitor report documented. Historical source data is not launch content.

## 1. Owner policy and scope
- [ ] Confirm legal operator, monitored privacy/support contact, policy versions and response ownership. Review terms, moderation/appeal, prohibited content, business ownership/claims, copyright and retention.
- [ ] Approve free core scope and individual staged features. Real estate public advertising, commercial/checkout and newcomer public release separately gated; no requirement to enable them for free launch.
- [ ] Decide account erasure dispositions and lawful holds. Verify identity independently; resolve ownership, disputes, public author attribution, shared messages and attachments, evidence and backup retention. Do not delete via raw cascade.
- [ ] Approve an explicit erasure execution design only after populated isolated tests: retry/idempotence, rollback/failure, held records, ownership transfer and restore suppression. No production execution exists today.

## 2. Providers and infrastructure
- [ ] Confirm DNS/TLS and shared-root SSO for CanadaMB and BrandonMB; test actual verified email and password recovery with controlled accounts.
- [ ] Configure approved SMTP and monitored support; verify SPF/DKIM/DMARC and mail delivery. No secrets in repository/logs.
- [ ] Optional weather/VAPID/push/news feeds: configure only approved credentials, reuse rights and consent; prove controlled delivery, disable otherwise.
- [ ] Check hPanel 200 GB disk / 600,000 inode / 3 GB RAM / 2 CPU limits against actual account dashboard, including shared storage, DB, mail, backups and temporary builds. Host filesystem df is not account quota. Check PHP processes/connections, 5xx and scheduler/queue logs; record actual baseline and owner-approved headroom/stop criteria.
- [ ] Controlled scheduler canary, no real outbound sends. Bounded load test only with explicit target/window/request limit and stop thresholds, preferably isolated; no uncontrolled production stress.

## 3. Restore and schema decision
- [ ] Verify private checksums, permissions and recoverability of both retained backup sets, plus storage and OAuth keys. Test recovery in approved isolated environment using least necessary data; no overwrite of live.
- [ ] Explicit authorization before any production data leaves hosting. Historical hosted-runner restore workflow copies actual SQL and pins an older backup script; do not invoke as routine diagnostic. Prefer approved isolated in-host or private restore; confirm deletion of temporary copies and retention after rehearsal.
- [ ] Record exact staged manifest and selected migration files (29 core, 2 separate commercial). Review dependencies and approve exact subset; no wildcard production migrations, no migrate:fresh, no destructive down.
- [ ] Approved maintenance window: pause writes/cron, capture fresh verified backup, run reviewed schema-only procedure, validate independent schema/DB/backup/access checks before resuming. On partial MariaDB DDL failure hold maintenance and investigate; do not blindly rerun or roll down.
- [ ] Separate feature flag decisions after schema checks. Inquiry/direct messaging requires conversation extension; alert searches require saved searches; push activity requires registry; announcements require consent; property saves require publication snapshots. Consult current staged plan for exact dependencies.

## 4. Owner/device acceptance
- [ ] Desktop/mobile both domains: nav/location preference, SSO/signout, verification/recovery, profiles/settings, listings/photos/sold, messages/reports/block, discussions/events, business/jobs and news.
- [ ] Android real installed PWA and iOS home screen; keyboard/screen reader, narrow layout, notification consent/revocation, offline safe behavior. Check selected staged flows and feature-off behavior.
- [ ] Review genuine launch content, current rights and exact Manitoba geography. Import only approved source rows via pending preview; no synthetic public content.
- [ ] Confirm newcomer editorial notes, independent review and expiry/baseline, or keep private. Remove only explicitly reviewed test IDs; no automated purge.
- [ ] Final exact candidate record and rollback plan. Record outstanding items and stop if any selected feature's mandatory gate fails.

## 5. Separately approved public opening
- [ ] Approve public access change; keep public signup/indexing off until their own approval. Current ordinary private deployment must continue refusing public flags; use separately reviewed opening procedure.
- [ ] Verify both hosts externally, TLS, access, legal/support links and private routes. Then approve registration if ready, verify real mail/abuse controls.
- [ ] Approve indexing separately after content/canonical/robots/sitemap checks; optional Search Console and analytics with consent. Never index private/admin/account records.
- [ ] Monitor immediately for errors, resource saturation, queues and privacy/authorization incidents; pause opening or selected feature on severe issue and preserve evidence. Non-destructive rollback only when compatible.

No items are prechecked: this is the execution/acceptance handoff, not authorization or proof of launch. Independent evidence remains in launch-review-a-o.md, STAGED_FEATURES.md, PRIVACY_RETENTION.md and LAUNCH_OPERATIONS.md.

## Final QC reconciliation

At the 2026-11-30 QC cutoff, last verified live SHA d0a2cdbb. ec150cf5 was withheld by CI (Pint import order) and the separate historical business source review failed closed. QC correction requires fresh exact CI/live receipts. Requirements count: 26 checked / 96 total, 70 still open, including 14-item separately tracked O roadmap. Many open requirements are implemented but staged or awaiting owner acceptance; some still require substantive research or development. Optional business archive import, newcomer public release, real estate and commercial features may remain off; mandatory policy/support, selected-feature approval, backup/capacity and real-device gates remain.

## Current handoff evidence (2026-12-01)

Exact a4be5caf independently verified live 2026-12-01 21:56:47 UTC: backend 46753115187 (317 / 8,391 per DB suite), Chromium 46753115188, deployment 46754164468, audit 143025897440, PWA 143025897343, retention 143026041804 (22,293 entries, two retained, both HTTP 403). Scheduler log 42 seconds old; not an execution canary. This is the most recent verified baseline, not final freeze or authorization. The historical QC tally (26 of 96) remains unchanged by the targeted source passes. Separate optional deferred work from required acceptance: H01 bulk imports require source-provider rights/export and owner review; O public newcomer guides require deeper primary-source research and independent editorial approval; G/N and external scheduled reminders/digests depend on explicit scope/policy decisions. Do not open extra features just to satisfy old checkboxes. Keep mandatory operator/privacy/support, SMTP, selected schema, actual capacity/restore, device and opening gates intact. Refresh genuine dated launch content near the approved opening date.


## Owner-directed integrated prelaunch activation (2026-12-02)

See docs/INTEGRATED_FEATURE_ACTIVATION.md for the new policy, full reviewed batch, completed profile, real blockers and execution status. The previous owner-last feature-off default is superseded. Exact 13fddf00 browser passed; backend still in progress at inspection. Last independently verified live 9833b5d3. Explicit owner approval for all staged schema and completed feature activation recorded; no production writes yet. Exact main CI, safe private restore/capacity and guarded dispatch still pending. Never call implementation-only work completed without live activation receipts.

## Current acceptance handoff — 2026-12-05 Manitoba / 2026-12-06 UTC

Consolidated stability and launch-readiness pass 79 — v0.9.73: v0.9.72 exact 7cdaa50e backend 47597137922 / 145916664158 (393 tests and 12,322 assertions per SQLite/MariaDB; Composer/npm audit zero), desktop 47597137903, Other/Rural 47597137930 and deploy 47597596159 green; independent live audit 145918410764 verified exact SHA at 2026-12-06 02:20:24 UTC, PWA 145918410830 and retention 145918487877 green. Both gates 403 (361/313ms gate TTFB only), all 31 schema recorded, zero blockers, approved flags off none, retired flags on none, queue ready/delayed/reserved/failed zero, scheduler log age 78s (not execution proof), 5 Marketplace rows/10 files and 2 attachment rows/4 files all valid, private property/business media empty, two releases and backup sets retained. Support unconfigured, non-delivering mail, push sender/key unavailable, feed polling off; latest audit shows weather configured on both portals, actual provider availability not proven. Owner-supplied account resource baseline shows headroom; protected guest timing 28/28 200 on v0.9.63, 14.3–62.5ms app, 156.6–220.8ms total HTML, not member/device/capacity evidence. Intermittent 503 root cause not reproduced; stop speculative micro-fixes unless specific new defect. Add disposable integrated-profile browser QA to existing Other/Rural workflow after its normal suite, provision local-only Passport keys/clients, use prelaunch loopback fixture, public flags off, integrated flag combination and retired searches off; both portals, two widths, normal central-to-child SSO, existing listing bookmark and ordinary saved jobs, direct retired routes 404, absent retired controls and keyless push registration, protected noindex. No production authentication or data changes. This is simulated integrated flags, not production marker or physical device acceptance. Fresh CI/deploy pending.

The historical staged-activation pending entries above are superseded: exact private live integration and schema are verified, not public launch authorization. Account quota baseline supplied; scheduler execution, current isolated production backup recovery acceptance, real authenticated/device acceptance, genuine content and rights, legal operator/support/privacy and SMTP remain open. Previous authorized restore/activation evidence remains in INTEGRATED_FEATURE_ACTIVATION.md; current read-only audit does not certify a fresh restore. Optional gated functions may remain off. Keep public access, signup and indexing separate owner decisions. No further small speculative stability commits unless specific findings justify them.

Launch-readiness pass 80 — v0.9.74: exact v0.9.73 8574c272 backend 47600429063, desktop 47600428979, integrated/Other Rural 47600428986 / 145927130564 (explicit integrated-profile PASS at 02:54:17 UTC), deployment 47600835107 green; independent live audit 145928687448 verified SHA 2026-12-06 02:59:11 UTC, PWA 145928687417, retention 145928743824 green. Both protected gates 403 (412/181ms gate TTFB), zero staged blockers, approved flags off none, retired flags on none, media intact and queue ready/delayed/reserved/failed zero. Scheduler log age 5s is activity only. Update existing manual-only live scheduler queue smoke: require explicit typed authorization, main and exact active SHA, private prelaunch/public gates closed, news polling off, valid private cron wrapper and empty/no-failure database queue before enqueue. Hold shared release lock only while checking and enqueuing, then let actual hPanel scheduler run; no manual worker. Require marker and aggregate idle/no-failure completion, reject deployment interruption, never print raw queue:failed records. No automatic retries or deletion of unrelated jobs, no production mutation executed in this pass. Owner can dispatch after exact v0.9.74 deployment; a failed/ambiguous run may leave probe job or marker, reconcile before retry. No settings, schema, application behavior or access changes. Fresh CI/deploy pending.
