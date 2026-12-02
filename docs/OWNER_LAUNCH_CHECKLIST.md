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
