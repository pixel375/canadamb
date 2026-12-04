# CanadaMB — finalization and launch master register

Owner authorized recording the consolidated review and beginning finalization on 2026-12-02. This is an execution view of [TODO.md](../TODO.md) and [O roadmap](deferred-newcomer-roadmap.md), not a replacement for their stable IDs or an authorization to open features. Detailed acceptance evidence remains in [A–O review](launch-review-a-o.md), [owner checklist](OWNER_LAUNCH_CHECKLIST.md), [staged features](STAGED_FEATURES.md) and module-specific documents.

## Scope and rules

Manitoba only; English first; cozy/simple member experience. All changes on main, private guarded deployment, exact CI and independent live receipts, two releases/two verified backup sets. Do independent work first; queue owner credentials, policy, physical devices and approved production changes last. Free-core launch is distinct from all planned features being complete. Real estate, commercial payments, additional portals, external digests and translations are separately gated; newcomer public release also requires independent editorial acceptance. If owner chooses full scope, the relevant optional phases become required. Do not imply scope approval from this register. No automatic destructive erasure, arbitrary attachments, unapproved source import, live sends, migration promotion or public opening.

Status labels: implementation, automated verification, live verification, owner/operational acceptance are separate. Check only when the specified item is satisfied with evidence; selected optional work may stay disabled and be explicitly deferred, never falsely completed. No qualitative percentage is an acceptance metric. The previous review's approximate 93% core technical / 75% free-launch / 70% full-vision estimates were judgment only, not measured progress.

## Pass 01 — verified baseline (2026-12-02 UTC)

- Exact main/live candidate `4cf2ccf6385559a40a98724d18faf14c96464ac5`: [backend](https://github.com/pixel375/canadamb/actions/runs/46818221948), job 143245096186, 324 tests / 9,181 assertions on each SQLite and MariaDB; Composer/npm audits, formatting, build, populated MariaDB release/restore and retention rehearsals passed. [Chromium](https://github.com/pixel375/canadamb/actions/runs/46818221972) passed.
- [Guarded deployment](https://github.com/pixel375/canadamb/actions/runs/46818867966) all five jobs green. Independent exact-SHA audit 143247665637 (05:41:54 UTC), PWA 143247665666 and retention 143247782865 (05:42:18 UTC). Active release exact SHA, 22,293 release entries, 11,147 reclaimed, two releases and two backup sets, no unverified entries, both hosts HTTP 403.
- Read-only production plan: 29 core + 2 commercial proposals, all unapplied and flags off, no drift/blockers. Manifest SHA-256 `5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d`. No approval implied.
- Public access protected; public signup/indexing off (protected testing registration enabled), public property/checkout/weather off, debug off, secure host-only sessions, two active portals. Support unconfigured. Queue ready/delayed/reserved/failed zero; scheduler log age 50s, execution not proven. Marketplace inventory two rows/four files, zero missing/invalid; staged business media and attachment schemas absent. Actual hPanel quota and real production restore unverified.
- Source monitor at a83a7a69: 139 registered URLs, 20 checked, all review-required; 68 draft claim notes, 19 detailed country contact snapshots, 12 pathways and 249 territory choices. Triggered source execution only; no unattended-run or semantic/editorial approval proof. Direct MPNP source access and business dataset rights/coverage remain unresolved.
- Canonical checklist reconciliation: 82 A–N entries, 26 checked/56 open; 14 separate O entries open; total 96, 26/70. Historical supplementary M02a and historical checkbox examples are not additional master requirements. No A–O checkbox closed solely by this pass.
- DEV-01 verified for the baseline only. DEV-13 documentation reconciliation begun by this register; future code defects remain open. This documentation commit itself requires fresh CI and exact live receipts; do not reuse the baseline as its deployment receipt. No application, schema, settings, data, providers or public access changed.

## Expanded working checklist (124 execution tasks)

### Phase 1 — Final core development and quality control

Mapping: A–M; independent first

- [x] DEV-01 Verify latest deployment and independent production audits. **Baseline receipt:** Pass 01 above; refresh after subsequent commits.
- [x] DEV-02 Final cross-domain audit of mirrored records, actions, notifications and navigation. **Targeted automated/live acceptance:** 9afe7913; actual cross-host identity, devices and enabled-flow acceptance remain OPS-05 and QA-01–14.
- [x] DEV-03 Verify persistent community selection, explicit overrides and fixed local scope. **Pass 02:** exact d591a2b6 CI and live receipt below.
- [x] DEV-04 Review required fields, accessible validation and unnecessary form copy. **Targeted automated/live acceptance:** e5b858ff and 12c1701c; real assistive technology and device acceptance remain QA-13.
- [x] DEV-05 Desktop/mobile and light/dark visual consistency. **Targeted automated/live acceptance:** e5b858ff and 12c1701c; owner visual and physical device acceptance remain QA-01/02.
- [x] DEV-06 Marketplace filters, attributes, gallery, seller dashboard, renewals and sold handling. Targeted acceptance verified in e215ebc9; device acceptance remains Pass 15.
- [x] DEV-07 Discussion replies, event linkage, recurrence, cancellation and calendar exports. Targeted acceptance verified in e7caa0b8; device acceptance remains Pass 15.
- [x] DEV-08 Inbox, messaging, attachments, block/report and mobile composer. **Targeted automated/live acceptance:** c4e2a71f; physical keyboard/device acceptance remains Pass 15.
- [x] DEV-09 Notification wording, unified feed, navigation, read state and preferences. **Targeted automated/live acceptance:** c4e2a71f; saved-search alerts retired from production at owner direction; external delivery and device acceptance remain separately gated.
- [x] DEV-10 Business claims, transfers, disputes, branches, media and employer tools. **Targeted automated/live acceptance:** 8585f69a; physical device and external-service acceptance remain separately gated.
- [x] DEV-11 Admin navigation, settings, moderation, privacy and operations diagnostics. **Targeted automated/live acceptance:** 531e7324; independent host-service and physical-device checks remain separate.
- [x] DEV-12 Final security, dependencies, accessibility and SEO regressions. **Targeted automated/live acceptance:** 12c1701c; independent security, real assistive technology and external indexing acceptance remain separate.
- [x] DEV-13 Resolve discovered defects and reconcile obsolete/contradictory roadmap documentation. **Core-pass closeout:** 9afe7913 verified; this reconciliation records evidence and outstanding acceptance, not a guarantee of no undiscovered defects.

### Phase 2 — Manitoba locations and content

Mapping: B10, C10, H01/H04, I01–03, M04; source approvals last

- [ ] DATA-01 Research authoritative Manitoba locations including northern and Indigenous communities. **In progress:** refreshed official source inventory in LOCATIONS.md; record-level review and current dataset rehearsal remain.
- [ ] DATA-02 Review municipalities, geography, relationships, boundaries and names.
- [ ] DATA-03 Prepare reviewed production location import; approve before applying.
- [ ] DATA-03a Owner-requested Other/Rural community selection and private admin suggestion ranking/approval; see B15 and LOCATIONS.md. Independent implementation and migration rehearsal before production activation.
- [ ] DATA-04 Identify legitimately reusable Manitoba business sources, especially Brandon.
- [ ] DATA-05 Resolve dataset format, reuse rights, dedupe and branch mapping.
- [ ] DATA-06 Prepare genuine business records and approved import preview.
- [ ] DATA-07 Prepare genuine organizer-sourced events close to launch.
- [ ] DATA-08 Prepare legitimate jobs and approved employer sources close to launch.
- [ ] DATA-09 Prepare legitimate local news and attribution close to launch.
- [ ] DATA-10 Review news rights, Manitoba coverage and editorial policy.
- [ ] DATA-11 Verify scheduled news polling, dedupe, retry and admin review if enabled.
- [ ] DATA-12 Remove only explicitly reviewed test records at acceptance; no automated purge.

### Phase 3 — Move to Manitoba

Mapping: O01–O14; private until separate release approval

- [ ] NEW-01 Complete primary-source research and editorial architecture.
- [ ] NEW-02 Directly verify MPNP pathways, current intake and application stages.
- [ ] NEW-03 Complete relevant federal pathway guides.
- [ ] NEW-04 Expand country-specific document and departure procedures.
- [ ] NEW-05 Expand detailed country coverage based on Manitoba relevance.
- [ ] NEW-06 Finish official mission, visa centre, immigration and settlement contacts.
- [ ] NEW-07 Finish pre-departure checklist, documents, budgets, travel and winter preparation.
- [ ] NEW-08 Finish arrival guides: housing, work, healthcare, school, banking, taxes and transport.
- [ ] NEW-09 Verify links to jobs, Marketplace, business directory, communities and approved housing.
- [ ] NEW-10 Complete newcomer discussions, country/topic discovery and privacy acceptance.
- [ ] NEW-11 Define sustainable editorial review, correction and retraction.
- [ ] NEW-12 Prepare risk-based source review periods and reviewed baselines instead of blanket renewals.
- [ ] NEW-13 Verify actual unattended source monitor execution and review alerts.
- [ ] NEW-14 Independent editorial/physical acceptance and separate public release safeguards.

### Phase 4 — Legal, privacy and moderation

Mapping: A08, E04, J, M01; owner decisions and approval

- [ ] POL-01 Confirm legal operator and contact information.
- [ ] POL-02 Configure monitored support/privacy contact.
- [ ] POL-03 Finalize terms, privacy and community guidelines.
- [ ] POL-04 Finalize prohibited goods, scam/spam and acceptable use policies.
- [ ] POL-05 Finalize moderation, warnings, suspension, bans and appeals.
- [ ] POL-06 Finalize business claims/disputes and copyright policy.
- [ ] POL-07 Review Canadian privacy and electronic communication consent obligations.
- [ ] POL-08 Set retention for messages, attachments, listings, reports, accounts and backups.
- [ ] POL-09 Approve export, deletion/anonymization and lawful holds procedures.
- [ ] POL-10 Prepare safe deletion fulfillment process, failure handling and restore suppression; no destructive execution without approval.
- [ ] POL-11 Assign moderation, privacy, support and abuse response responsibilities.

### Phase 5 — Database and feature activation

Mapping: K01, A–J; exact approved subset only

- [ ] ACT-01 Freeze staged manifest and selected feature scope.
- [ ] ACT-02 Prepare independently reviewed schema-only production procedure.
- [ ] ACT-03 Verify fresh database, media and configuration backups.
- [x] ACT-04 Apply only approved migrations in controlled maintenance window. Integrated private activation 6c417dc9, deployment 46850876788; latest audit 143831365981 confirms all 31 recorded schemas present. Do not reapply.
- [ ] ACT-05 Independently verify resulting schema and preserved existing data. Latest audit 143831365981 confirms 31 recorded schemas and zero blockers; full preserved-data acceptance remains separate.
- [ ] ACT-06 Activate selected signup locations, restrictions and privacy intake.
- [ ] ACT-07 Activate selected reporting and local moderation.
- [ ] ACT-08 Activate selected reply links, event linkage/date-only/recurrence.
- [ ] ACT-09 Activate selected extended Marketplace/business/job inquiries and archives.
- [ ] ACT-10 Activate selected direct messaging and private photo/text attachments.
- [ ] ACT-11 Activate selected business ownership/invitations/transfers/disputes/media.
- [ ] ACT-12 Marketplace/job saved searches and in-site alerts — **not applicable / retired from production at owner direction; retain data and ordinary bookmarks. Do not reactivate.** Exclude from required activation work.
- [ ] ACT-13 Activate selected preferences and approved in-site announcements.
- [ ] ACT-14 Activate approved news candidate review/publishing tools.
- [ ] ACT-15 Verify dependencies, selected feature behavior and disabled-feature behavior.

### Phase 6 — Hosting and external services

Mapping: A06, D, K, L, M03; controlled config and acceptance

- [ ] OPS-01 Verify DNS/TLS on both hosts.
- [ ] OPS-02 Configure approved SMTP and branded senders.
- [ ] OPS-03 Verify SPF/DKIM/DMARC and real mail delivery.
- [ ] OPS-04 Test actual verification, reset and recovery mail.
- [ ] OPS-05 Verify real cross-domain SSO and sign-out.
- [ ] OPS-06 Prove scheduler execution and controlled queue canary without real outbound sends.
- [ ] OPS-07 Check hPanel account quota, disk/inodes/RAM/CPU and database usage.
- [ ] OPS-08 Approved bounded concurrent-user test with stop thresholds.
- [ ] OPS-09 Approved isolated restore from actual verified backups including media; no production data export without authorization.
- [ ] OPS-10 Verify rollback, backup retention and cleanup.
- [ ] OPS-11 Establish uptime/error/capacity/queue/scheduler monitoring.
- [ ] OPS-12 Optional approved weather credentials, terms and live provider test.
- [ ] OPS-13 Optional VAPID and real Web Push acceptance.
- [ ] OPS-14 Approve consent, frequency and unsubscribe before any external alerts/digests.

### Phase 7 — Final real-world acceptance

Mapping: A09, B–J, L01, M05; physical devices

- [ ] QA-01 Real desktop on both domains.
- [ ] QA-02 Real Android and iOS on both domains.
- [ ] QA-03 Android standalone PWA/WebAPK installation.
- [ ] QA-04 iOS home screen, updates and offline behavior.
- [ ] QA-05 Signup, verification, profile, login and recovery.
- [ ] QA-06 Marketplace posting, edit, photos, inquiries, renewals and sold status.
- [ ] QA-07 Messaging, keyboard, upload, block/report.
- [ ] QA-08 Discussions, replies, events and moderation.
- [ ] QA-09 Businesses, claims and jobs.
- [ ] QA-10 Notifications, ordinary bookmarks and selected delivery; verify retired saved-search controls remain unavailable in production.
- [ ] QA-11 Restrictions, appeals, admin permissions and privacy requests.
- [ ] QA-12 Newcomer guides/discussions if selected.
- [ ] QA-13 Keyboard, screen reader and narrow-screen usability.
- [ ] QA-14 Fix acceptance defects and repeat affected tests.

### Phase 8 — SEO and public launch

Mapping: M04–M07; separate explicit opening approvals

- [ ] GO-01 Domain-specific SEO titles, descriptions, structured data and previews.
- [ ] GO-02 Canonical URLs, mirrored records, robots and sitemaps.
- [ ] GO-03 Verify private/admin/member data never indexed.
- [ ] GO-04 Review genuine launch content and remove approved placeholders.
- [ ] GO-05 Prepare CanadaManitoba.ca promotion and correct launch links (separate site; verify rather than assume deployment).
- [ ] GO-06 Prepare announcements and community promotion.
- [ ] GO-07 Freeze exact final candidate with selected mandatory gates green.
- [ ] GO-08 Capture final verified backup and rollback reference.
- [ ] GO-09 Separately approve public access and verify anonymous routes.
- [ ] GO-10 Separately approve public registration and verify mail/abuse controls.
- [ ] GO-11 Separately approve indexing, verify and submit sitemaps.
- [ ] GO-12 Search Console and optional consent-aware analytics.
- [ ] GO-13 Monitor incidents/errors/resources after opening; stop/rollback as appropriate.

### Phase 9 — Public real estate

Mapping: G01–G03; separate gated expansion

- [ ] RE-01 Manitoba regulatory and advertising review.
- [ ] RE-02 Owner/agent authority, registration and disclosures.
- [ ] RE-03 Finish public submission, independent approval and publication.
- [ ] RE-04 Contact, expiry, renewal, withdrawal and correction.
- [ ] RE-05 Verify galleries, related results, search and saves.
- [ ] RE-06 Approve property schemas and flags separately.
- [ ] RE-07 Physical, privacy and moderation acceptance.

### Phase 10 — Commercial features and monetization

Mapping: N01–N02; separate gated expansion

- [ ] MON-01 Finalize products, prices, inventory and placement rules.
- [ ] MON-02 Advertiser dashboard, creative approval and campaign management.
- [ ] MON-03 Implement actual public banner/sponsored delivery.
- [ ] MON-04 Featured listings and Business Pro entitlements.
- [ ] MON-05 Separate commercial schema review/activation.
- [ ] MON-06 Stripe sandbox checkout and actual webhook endpoints.
- [ ] MON-07 Reconciliation, invoices, refunds, cancellation and taxes.
- [ ] MON-08 Fraud safeguards and privacy-conscious ad statistics.
- [ ] MON-09 Commercial terms and payment policies.
- [ ] MON-10 Test actual sandbox payments and failure paths.
- [ ] MON-11 Explicit approval before real charges and public delivery.

## Review intervals — proposal only

Current draft claims expire after seven days; this is an editorial guard, not a legal expiry. Stored notes remain; stale claims are suppressed with official fallback links. Proposed volatility-based review: active intake/temporary policies 7–14 days, application procedures 30 days, visa/consular 30–90 days, settlement procedures 90 days, general living information 180–365 days. A detected source change can shorten the interval. No date extension from a successful HTTP check or fingerprint alone. Accountable reviewer, baseline, correction/retraction and explicit policy approval required; no automatic claim publication.

## Execution sequence

| Pass | Target | Status |
|---|---|---|
| 01 | Latest deployment verification and master TODO reconciliation | Baseline verified; register recorded; new commit receipt pending |
| 02 | Cross-domain navigation and geographic scope | Completed targeted pass; exact live verified d591a2b6 |
| 03 | Core UX, forms and mobile responsiveness | Completed targeted pass; exact live verified e5b858ff |
| 04 | Marketplace, discussions, events and messaging acceptance | Started; Marketplace lifecycle and navigation |
| 05 | Administration, moderation, security and privacy | Open |
| 06 | Authoritative Manitoba locations and business data | Open |
| 07 | News, jobs and event source infrastructure | Open |
| 08 | Move to Manitoba pathway and country research | Open |
| 09 | Settlement guides and editorial maintenance | Open |
| 10 | Staged migration and feature activation preparation | Open |
| 11 | Hosting, backup, monitoring and operational preparation | Open |
| 12 | SEO and launch preparation | Open |
| 13 | Consolidated final quality control | Open |
| 14 | Owner-assisted configuration and activation | Owner-last |
| 15 | Physical-device acceptance and launch | Owner-last |

Before each pass inspect current main and newest workflow receipts. Prefer targeted tests and actual defects rather than repeating settled work without evidence. For each pass update this register with outcomes, exact receipts, unresolved blockers and next independent step; maintain canonical A–O evidence and owner-last handoff. Do not age launch content prematurely. Final candidate freeze comes after selected scope and acceptance.

## Pass 02 — discussion activity scope (2026-12-02)

At inspection Pass 01 documentation SHA a8b37cd0 backend 46820603006 and Chromium 46820602769 remained running; last independently verified live 4cf2ccf6. Do not infer a8b37cd0 deployment. Found temporary browsing scope lost at the notification hub/followed discussions and in notification open POST/reply navigation. Carry validated optional GET browse scope on account activity paths, desktop/mobile entry links, follow/notification filters, pagination and read actions, and same-host notification reply redirect; fixed local portal and recipient authorization unchanged. Explicit all-Manitoba override retained even with a remembered community. Profile header entry preserves existing supported scope; other account/owner actions and broader mirrored-module audit still require review. Added targeted feature regression for provincial override, local denial, read marker, same-host permalink and unchanged preference. Exact CI/live pending; no migrations, feature switches or production writes. Next: verify this exact commit, then finish targeted B12/B13 remaining routes before moving to Pass 03.

## Pass 02 — saved listing and job navigation (2026-12-02)

Pass 01 a8b37cd0 backend 46820603006 and Chromium 46820602769 passed; no exact live receipt found. Prior Pass 02 1a9cf1dd backend 46821074310 failed at Pint (one missing blank line in CommunityForumController::notificationReturnPath, no PHPUnit execution); Chromium 46821074376 passed. Guarded deployment withheld; last independently verified live 4cf2ccf6. Corrected exact formatter diff. Expanded explicit temporary browse propagation through saved Marketplace/job bookmarks, filters, pagination, removal actions and return links. Bookmark visibility, ownership, fixed local scope and persistent preference untouched. Added regression for saved Winnipeg listing with temporary Brandon scope, wrong-host removal protection, explicit all-Manitoba return and unchanged remembered preference. Exact new CI/live pending. No migrations, flags, production data or owner actions. Remaining B12/B13 audit: saved searches/property, other account/owner and business/report paths, exact regression verification.

## Pass 02 — staged saved searches and property navigation (2026-12-02)

At initial inspection b340f810 backend 46821727032 and Chromium 46821727007 running; last confirmed live 4cf2ccf6. Extended temporary browse context through staged Marketplace/job search management, matching job pagination and view filters, save/edit/rename/remove and alert actions, saved property/search links and return actions. Original saved search execution retains stored filters, including explicit all-Manitoba, independent of temporary context. Added staged Marketplace regression for stored-wide search and temporary Winnipeg navigation, versioned rename return and remembered Brandon preference. Existing owner/site permissions and feature gates unchanged. New exact CI/live pending. Business/account/report navigation and consolidated verification remain before Pass 03.

## Pass 02 — business and report entry/return paths (2026-12-02)

b340f810 backend 46821727032 job 143256848945 formatting 340 files and 326 tests / 9,230 assertions each SQLite/MariaDB passed; browser 46821727007 passed. 7de43f8a browser 46821962491 passed; backend 46821962499 still running at inspection. Last independent live receipt remains 4cf2ccf6. Preserve temporary browse on business claims/profile intake, business management index and primary profile edit/return, public business link, disputes, report intake/history, profile shortcuts to supported activity screens and notification links to saved alerts. Regression covers report same-host return, local denial, and unchanged preference; added local dispute override assertion. No authorization or publication rules changed. Deep owner management subworkflows (teams/media/changes/employer and settings) remain their own private operations; not claiming all private management routes preserve scope. Exact new CI/live pending; finish consolidated verification before marking DEV-02/03 or advancing to Pass 03. No production settings or migrations changed.

## Pass 02 closeout / Pass 03 opening (2026-12-02)

Exact d591a2b66cf0729f824dc7222025fd7192cbae4b: backend 46822494617 job 143259417136 formatting 340 files, 327 tests / 9,257 assertions on each SQLite and MariaDB; browser 46822494687 passed. Deploy 46823263824 all five jobs green, independent job 143262309813 verified live exact SHA 06:16:40 UTC; PWA 143262309775 and retention 143262405714 passed. Both external HTTP 403 gates intact; 29 core + 2 commercial proposals unapplied, manifest unchanged, no blockers, queue empty; 2 releases and 2 verified backup sets, 22,294 release entries after reclaiming 11,147, no unverified entries. Marketplace media 2 rows/4 files, no missing/invalid. Public registration/indexing off, staged flags off, support unconfigured. Scheduler log age 35 seconds is not execution proof; account quota and actual production restore remain unverified. Pass 02 targeted work complete; DEV-03 checked; DEV-02 stays open for full per-module/owner-action acceptance in Passes 04/05/13/15. Prior candidates superseded by newer main before dispatch; no failure hidden. Pass 03 first defect: stale native error descriptions and label styling when a conditional field becomes disabled or is removed; clear obsolete native feedback without erasing an independent server rejection, preserve radio-group rejection until group selection changes. Added isolated browser regression for disabling/re-enabling/removing invalid controls. New CI/live pending. No schema, production setting or public-access changes.

## Pass 03 — readable mobile forms and accessible field guidance (2026-12-02)

Prior d5b45373 Chromium 46824827383 passed, including conditional-field lifecycle regression; backend 46824827316 still running at inspection. Live baseline d591a2b6 remains independently verified. Added responsive text sizing (at least 16px for standard stacked/grid/filter controls at widths <=767px), distinct light/dark validation accent tokens, character-count descriptions that preserve existing aria-describedby associations without announcing every keystroke, and explicit password-rule associations in signup/reset/settings. Browser assertions cover real discussion composer controls, counter association, no mobile overflow, theme-specific validation colours and password guidance. No changes to server validation, data, feature gates or production settings. DEV-04/05 remain open; exact new CI/deploy and broader form/visual review required. Physical iOS focus zoom is not verified by Chromium.

## Pass 03 — posting form consistency (2026-12-02)

Prior d5b45373 backend 46824827316 and Chromium 46824827383 passed. 25d4dfa0 backend 46825499906 and Chromium 46825499734 in progress at inspection; last verified live d591a2b6. Reviewed actual server pay rules and event date normalization against posting templates. Added progressive compensation required-state matching existing required_with rules and amount bounds, optional pay guidance, one-time event occurrence count disabled only by JS, date-only event error aliases for normalized starts_at/ends_at, simpler scheduling instructions, HTTPS link guidance, consistent edit-event and business update counters, shorter publication note. Staged browser checks added for repeat count and eligible employer pay form (conditional on existing fixture link). No server rules, database or settings changed; no-JS forms remain functional. DEV-04/05 still open, new exact CI/live pending.

## Pass 03 — theme and responsive quality control (2026-12-02)

25d4dfa0 browser 46825499734 passed; backend 46825499906 still running at inspection. 52e2e54c backend 46825816396 and browser 46825816581 running. Last independent live d591a2b6. Fixed appearance synchronization between same-origin open tabs and restored back/forward-cache pages; origin-local preference remains private to each portal. Aligned interactive custom palette warning with the five existing server contrast checks, improved invalid-input keyboard focus and forced-colors fallback. Expanded browser test matrix for light/dark 320/1440px across seven public routes per host, OS scheme changes and matching PWA chrome. New checks not executed locally; exact CI/live pending. Custom palettes beyond warning checks, actual screenshots and physical devices remain separately reviewable; no palette publication, data, flags or migration changes.

## Pass 03 — verification repair (2026-12-02)

25d4dfa0 and 52e2e54c backend and browser checks completed successfully (327 tests / 9,257 assertions each SQLite and MariaDB; format 340 files). d262b18a browser 46826086518 job 143271382587 failed before executing the new theme matrix: Playwright's browser.newPage convenience context does not allow a second page (Please use browser.newContext). Backend 46826086444 was still running at inspection. Corrected harness to use an explicit shared browser context, clean up context, wait for persisted theme application/selector updates and assert HTTP success in the added matrix. No production code or settings changed in this repair. New exact CI and deployment remain pending; last independent live d591a2b6. Do not mark DEV-04/05 complete or advance Pass 04 until corrected verification. Older green candidates were superseded; no deployment override.

## Pass 03 closeout / Pass 04 Marketplace opening (2026-12-02)

Exact e5b858ff backend 46826750432 (327 tests / 9,257 assertions each SQLite and MariaDB; formatting 340 files), browser 46826750326 (both host theme matrix passed), deploy 46827725330 all five jobs passed; independent job 143277260074 verified active SHA at 06:50:57 UTC. Retention job 143277359374: 22,295 release entries, 11,147 reclaimed, two releases and two verified backup sets, no unverified entries, both HTTP 403 gates intact. 29 core + 2 commercial proposed migrations remain unapplied; no blockers, queue empty, media 2 rows/4 files no missing or invalid. Support not configured, scheduler execution, account quota and production restore not verified. DEV-04/05 targeted implementation and CI/live complete; physical device/visual acceptance remains Pass 15. Pass 04: effective expired status for deadline-passed active listings on seller dashboard (counts, filters, labels, reuse and unchanged edits) without mutating records during GET; preserve temporary browsing through seller and report navigation while retaining explicit owner filters and fixed portal restrictions. Regression checks boundary, counts, ownership, no GET mutation and renewal return. Null expiry anomaly left unchanged, and report link from settings/other deeper owner workflows remain follow-up. New exact CI/live pending; no migration, settings or production data changes.

## Pass 04 — Marketplace lifecycle feedback and report acceptance (2026-12-02)

3b101438 browser 46828389603 passed, backend 46828389697 still running at inspection. Last independent live e5b858ff. Status history now distinguishes effective expiration from scheduled history recording; unchanged edits retain status and communicate that explicitly; edited listings and renewal/sold/removal actions have specific confirmation messages. Photo guidance states the enforced 5 total, 4 MB and 16 MP limits; aggregate upload validation links to the file input; duplicate form no longer implies photos are mandatory. Reported listing links directly to scoped report history. Added regression checks for pre-scheduler history, independent new listing publication location and browse return, unchanged edit and renewal feedback, report history scope. No new authorization, database migrations, feature flags or production writes. New CI pending; DEV-06 remains open for final gallery/filter and lifecycle checks, including anomalous missing deadlines. No physical-device claim.

## Pass 04 — Marketplace verified closeout candidate (2026-12-02)

3b101438 and b20ed5fe backend and Chromium both passed. Exact b20ed5fe backend 46828927084 (328 tests / 9,294 assertions on each SQLite and MariaDB; formatting 340 files), browser 46828927168; deploy 46829912113 all five jobs passed. Independent 143284507186 verified live at 07:07:11 UTC, retention 143284583789 two releases/two verified backups, 22,295 entries, 11,148 reclaimed, zero unverified; both HTTP403 gates intact. All 31 proposals unapplied, no blockers, queue empty, Marketplace 2 media rows/4 files zero missing/invalid; support unconfigured, scheduler recent log activity only, quota and actual restore not proven. Final anomaly addressed: active listing without expiry is already non-public, now counts as effectively expired, can be submitted for review and scheduled expiry records explicit reason exactly once. No GET-side writes, no automatic publication, existing first-publication vs renewal timing remains unchanged; only reviewed approval republishes. Added regression for missing deadline, ownership, sold rejection, idempotent expiry and approved renewal. Existing normal-deadline behavior unchanged; no migrations/flags or live data intervention. DEV-06 still open until exact new CI/live verification. Preliminary DEV-07 source review identified raw owner-event return paths and generic unchanged-edit messages; next targeted pass. Calendar export existing scope uses publicSelection; retain 50-item bound. Physical device acceptance remains later.

## Pass 04 — discussion and event owner workflows (2026-12-02)

Marketplace final anomaly candidate fa62d12e backend 46835033248 and browser 46835033043 still running at inspection; last exact verified live b20ed5fe. DEV-07 work: preserve temporary browsing context in discussion/reply/event management, status filters, pagination, editor and withdrawal/cancellation actions, series links and batch actions, without filtering private ownership or changing fixed local portal permissions. Explicit unchanged-save feedback for discussions, replies and events; changed content still enters moderation with existing version checks and linked-event rules. Tests exercise network owner records outside temporary browsing scope, unchanged status and scoped redirects. New exact CI/live pending; DEV-06 remains pending latest regression and DEV-07 remains open. Composer submission/standalone event detail and calendar boundary review next. No migration, production settings, schema or manual data changes.

## Pass 04 — composer context and calendar acceptance (2026-12-02)

fa62d12e backend 46835033248 and browser 46835033043 completed successfully. 42b75943 browser 46835398632 passed; backend 46835398612 running at inspection. Last verified live b20ed5fe; do not claim newer deployment. Composer browsing context now remains independent of reused event's publication location, survives ordinary discussion/event submissions and owner event create/reuse links, and carries explicit province-wide selection. Event detail links preserve owner browsing scope; calendar snapshot warning is always visible on approved event detail, including date-only and near-start cases with no reminder controls. Added end-to-end feature regression for posting in a different community, reuse, scope retention, cancellation and denied cancelled calendar download. Existing recurring export bounds, approval, reminders, private cancellation notes and time handling preserved. DEV-06 code verified, mark completion after exact live; DEV-07 still open for calendar edge/batch and linked-discussion final QC. No migrations, production settings or data changes. Exact new CI/live pending.

## Pass 04 — event dashboard regression repair (2026-12-02)

42b75943 exact backend 46835398612 and browser 46835398632 passed, but candidate superseded. bb0bcb98 backend 46836100703 job 143304812883 failed six tests (330 executed, 9,176 assertions before repair); browser 46836100635 job 143304813228 failed private event dashboard HTTP 500. Both traces identify undefined composerUrl in compiled own-events Blade template after adding mixed inline/block @php directives. Replaced the entire initialization sequence with a single ordinary PHP block (consistent with existing view patterns), retaining the scoped composer closure, independent publication location, filter semantics and existing regression checks. No authorization, schema, data or settings changes; do not bypass CI. Last verified live b20ed5fe; final Marketplace anomaly and owner context CI passed, exact live still outstanding. DEV-07 additional calendar/series review deferred until repaired candidate passes. No test assertions removed or weakened.

## Pass 04 — event cancellation boundary and batch feedback (2026-12-02)

Repaired e215ebc9 exact backend 46836990445 (330 tests / 9,357 assertions each SQLite and MariaDB) and browser 46836990464 passed. Deployment 46837858382 dispatched and running at inspection; independent live not yet confirmed, last verified b20ed5fe. Aligned model, owner dashboard and single/batch cancellation to the public upcoming-calendar end boundary: explicit end exclusive, instantaneous event inclusive at start, pending submissions remain withdrawable. Added boundary/atomic mixed-selection regression and unchanged shared-detail feedback test. Reviewed existing series limits, date-only DST behavior, linked discussion approval/withdrawal and independent calendar scopes; retained those policies. No schema/settings changes. New CI pending; verify exact live and close DEV-06/07 only after successful candidate. Remaining calendar export cap regression and linked management reference navigation can be handled in final module QC. No physical device or actual production restore claims.

## Pass 04 — exact live verification and final calendar QC (2026-12-02)

Exact e215ebc9 backend 46836990445 (330 tests / 9,357 assertions per SQLite and MariaDB), browser 46836990464 and all five deploy jobs 46837858382 passed. Independent job 143311159393 verified live 08:04:44 UTC; retention 143311266888 two verified backup sets, 22,295 release entries, 11,148 reclaimed, zero unverified; both HTTP403 gates intact. All 31 staged proposals unapplied, queue empty, no missing/invalid Marketplace media. Support unconfigured; scheduler log activity alone, actual account quota and production restore not verified. 56a68cea backend 46837955894 failed Pint only (fully_qualified_strict_types, ordered imports in EventEditingTest); corrected exact import. Added calendar export cap, deterministic order and exclusion regression; owner discussion management now opens the specific linked event instead of all events. No test weakening, settings, migrations or live data changes. DEV-06 targeted Marketplace acceptance complete in deployed e215ebc9. DEV-07 cancellation/limit/reference checks pending exact CI/live; remaining module tests and device acceptance tracked separately.

## Pass 04 — event closeout and messaging opening (2026-12-02)

Exact e7caa0b8 backend 46838268139 (332 tests / 9,384 assertions each SQLite and MariaDB), browser 46838268145 and all five deploy jobs 46838985835 passed. Independent 143314880924 verified live at 08:12:09 UTC; retention 143315008127 two verified backup sets, 22,295 release entries, 11,148 reclaimed, zero unverified; both HTTP403 gates intact. 31 proposals remain unapplied, zero queue backlog/failures and missing/invalid Marketplace files. Support, scheduler execution, actual account quota and production restore not verified. DEV-07 targeted acceptance checked. DEV-08 starts: blocked-member search, paging, unblock return and inbox links retain browsing context without narrowing network-wide block ownership; no-op unblocks have truthful feedback. Server-rendered and polling-inserted chat report links retain context (including explicit all); no attachment download permission changes. Clarified actual photo size limit. Added blocked-list and staged photo-report regressions; exact new CI/live pending, dynamic chat report browser verification and composer/attachment review remain. No migrations, flags or live data changes.

## Pass 04 — live messaging verification and polling safeguard (2026-12-02)

Exact 9833b5d3 backend 46840466234 (332 tests / 9,395 assertions per SQLite and MariaDB), browser 46840466484 and deploy 46841330424 all five jobs passed. Independent job 143322891227 verified live at 08:27:49 UTC; retention 143323117963 two verified backup sets, 22,295 release entries, 11,148 reclaimed, zero unverified; both HTTP403 gates intact. DEV-08: polling now disables stale archive action immediately on received messages and explains why; only the existing server-issued archive version after acknowledged latest history can re-enable it. Added staged browser controlled polling regression preserving draft and attachment link, scoped report link when reporting is enabled, and disabled archive feedback. Synthetic response is confined to test browser; no synthetic messages written. Existing actual server optimistic concurrency tests retained. No changes to server privacy, schema, settings or feature flags. Latest candidate CI pending; further attachment validation and inbox return filters remain review targets. Production restore, quota and scheduler execution remain unverified.

## Pass 04 — polling test isolation and attachment validation (2026-12-02)

Exact a814f111 backend 46842384021 passed 332 tests / 9,395 assertions on each database; staged browser 46842383917 job 143325992155 passed new polling checks but later recurring event POST assertion failed (HTTP 200 instead of 302). Deployment withheld. Root cause of later HTTP response not confirmed; synthetic polling now runs last in independent browser context using session state, with service workers blocked for request interception, closed in finally; existing event redirect and two-record assertions kept and diagnostic enhanced. Photo/document mutual exclusion now validated on both controls, with exact text byte limit and explicit one-attachment guidance. Test simultaneous valid inputs reject both and create no messages/files/metadata. Last verified live 9833b5d3. New CI pending; inbox return filters and dynamic reporting re-enable checks remain DEV-08 follow-ups. No migrations/settings or live data changes.

## Pass 04 — inbox return context (2026-12-02)

a612eeed browser 46845751400 job 143337468356 passed, including recurring submission and isolated polling; backend 46845751132 still running at inspection. Last exact verified live 9833b5d3. DEV-08: validated inbox search, view, kind, role and sort follow conversation navigation, history cursor, send, block and archive/restore returns; archive/restore selects the destination view while preserving other filters. Stale feature-specific filters are dropped on chat entry when optional features pause. Page number deliberately not retained because inbox membership/order changes after reading or sending. Existing participant authorization and history/read logic unchanged; no arbitrary return URLs accepted. Added feature and browser checks; latest CI pending. No migrations, flags or production data changes.

## Pass 04 — submission notification navigation (2026-12-02)

a612eeed exact backend 46845751132 and browser 46845751400 passed; candidate superseded before exact live confirmation. d3dfbd85 backend 46846446789 and browser 46846446817 still running at inspection; last independently verified live 9833b5d3. DEV-08 remains pending exact final CI/live. DEV-09 starts with owner status notification links and mark-read/open 303 redirects: retain only the validated temporary browsing parameter on internally generated authorized destinations, preserving existing reference/claim reference and local portal restrictions. Account settings, employer jobs/updates and property dashboard/history destinations recognize the parameter on entry; full deep owner workflow propagation remains later DEV-10. Added tests for read/unread notification navigation, explicit province-wide selection, cross-community ownership and local denial. No arbitrary request redirect accepted; existing read-state idempotence and authorization unchanged. No migrations, feature flags or live data changes. New candidate CI pending. Notification preferences, announcements/devices and saved-search alert acceptance remain open.

## Priority activation group — requested prelaunch features (2026-12-02)

Owner reported that specific-comment replies and chat photo/text attachments are not visible. Confirmed main c04a54c6, last independent live 9833b5d3 (46841330424, audit 143322891227); live staged manifest 5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d records 000010, 000016, 000022 as not applied, schema_ready false, configured false. No branch discrepancy. d3dfbd85 and a612eeed both CI green, newer c04a54c6 still testing at inspection. Prioritize a narrow private activation group rather than holding these requested features until entire launch. Exact proposed files: 2026_11_25_000010_create_message_attachments_and_inquiry_settings.php (a46be4ab06825054351a8159774b43c4ed1bfc0d1847603bf5cbf03a1edae78a), 2026_11_26_000016_create_community_reply_links.php (db857dad144c734aad1cebbf9b0ad5874ba1c27991a95112c2b8c3491462e6ad), 2026_11_27_000022_create_message_documents.php (d5021fe509b27bcee83101eda87ed23e2b75ee8f6fc6eec3fce7c3ba5d494b08). Proposed switches only CANADAMB_MESSAGE_ATTACHMENTS, CANADAMB_REPLY_LINKS, CANADAMB_MESSAGE_DOCUMENTS. Plain UTF-8 .txt only, not arbitrary PDFs/Office files. 000010 also creates empty inquiry-settings table; inquiry controls stay off; no conversation extension needed for existing Marketplace chat. Dedicated populated subset rehearsal added to CI, verifies schema isolation, repeat migration, before/after visible controls on both hosts, specific replies, photo/text delivery and participant-only access, pause retains records. Exact CI pending; requires reviewed schema-only activation procedure, exact frozen manifest, verified private backups and isolated restore, capacity check and explicit owner approval before live schema or flags; never bypass existing production guard or export private dump without authorization. Registration/indexing/mail, commercial, external notification delivery unchanged. Continue DEV-09 after priority activation preparation. No live data or settings changed in this commit.


## Owner-directed integrated prelaunch activation (2026-12-02)

See docs/INTEGRATED_FEATURE_ACTIVATION.md for the new policy, full reviewed batch, completed profile, real blockers and execution status. The previous owner-last feature-off default is superseded. Exact 13fddf00 browser passed; backend still in progress at inspection. Last independently verified live 9833b5d3. Explicit owner approval for all staged schema and completed feature activation recorded; no production writes yet. Exact main CI, safe private restore/capacity and guarded dispatch still pending. Never call implementation-only work completed without live activation receipts.

## Owner authorization and execution dispatch (2026-12-02)

Owner explicitly approved the database migration and temporary isolated production backup restore. Repository visibility independently confirmed public; no SQL is printed or uploaded to artifacts/caches, no published container ports or container networking. New exact-SHA dispatcher reads the fixed approved manifest request from the green candidate. Trusted deploy performs a checksummed retained production backup restoration into ephemeral isolated MariaDB 11.8, validates both domains and baseline history without printing counts or records, destroys container/volumes/temp files, and only then proceeds to fresh maintenance backup, preflight, schema-only core and commercial batches, and completed profile activation. No extra hosting backup set created for rehearsal. Host filesystem capacity is checked conservatively (1 GiB/30k free inodes minimum); hPanel account-specific quota still not directly available; existing retention and fresh snapshot must succeed. 13fddf00 exact CI passed and deployed 46849026501, audit 143349130856 live 09:15:42 UTC both gates intact. d4e8eef6 browser passed, backend still running at inspection. This request commit is deliberately a fresh SHA and the automatic workflow must still verify exact green CI before dispatch. Activation is not yet confirmed; leave request until verified live, then retire the one-time request (persistent private marker keeps feature profile on). Do not introduce additional commits while candidate CI/deployment is proceeding unless repairing actual failure. No public access/mail/payments opened.

## Owner-requested mobile simplification pass (2026-12-02)

Exact integrated release 6c417dc9 deployment 46850876788 all five jobs passed. Owner screenshots confirm live features. Cleanup 3d8832ad and follow-up fc05ed25: compact chat attachment icons and optional message, authenticated thumbnail previews, individual archive confirmation, collapsed preferences, simplified discussion actions, retired saved-search production switches (existing data and saved listings/jobs preserved). First candidate CI found expected old text/control assertions; updated accessible labels and new control checks, no relaxation of authorization. Browse and advanced filters start closed on desktop/mobile even with active values; additional GET filter forms use details enhancement. Quick-search entry points retained. Latest CI/live pending. More thorough website-wide copy, icon consistency, remaining admin layout and mobile acceptance to follow before resuming regular checklist. Owner explicitly waived separate quota review; two releases/backups retained.


## Pass 04 — cleanup closeout and DEV-10 opening (2026-12-02)

Exact c4e2a71f backend 46954672286 (336 tests / 9,701 assertions per SQLite and MariaDB), Chromium 46954672063, deployment 46955610311 all five jobs passed; independent live audit 143729761403 (19:46:57 UTC), retention 143729929814 passed, both HTTP403 gates intact. Owner confirmed appearance and authorized regular development. Targeted DEV-08/09 complete; physical device checks and external services remain separate. Production saved searches retired, not a future activation target. DEV-10 starts with temporary browsing context through team, invitations, branch/contact requests, media, inquiry preferences, updates and employer job management; no change to publication geography or membership authorization. New regression exercises provincial temporary override, explicit province-wide return, fixed local navigation and nonmember denial. New exact CI/live pending. No schema changes, flags, external sends or production data changes.


## Pass 04 — DEV-10 template regression and edit lifecycle (2026-12-02)

Exact 9a947ebc backend 46956979024 failed nine tests (337 executed); Chromium 46956978831 failed waiting for employer posting reuse because the employer dashboard could not render. Both root causes were malformed GET form opening tags in branch management and employer jobs: a hidden browsing-context field had been inserted within a Blade property access. Repaired both tags and retained the hidden field after the completed opening tag. Last verified live c4e2a71f remains intact. Business update and employer job edits now distinguish unchanged saves from submissions entering review; existing renewal/rejected-resubmission, duplicate and version protections unchanged. Regression asserts identical approved status and review version after unchanged save, and retained moderation on genuine changes. New exact CI/live pending. No migrations, flags, production writes or manual actions.


## Pass 04 — DEV-10 live verification and pending publication safeguards (2026-12-02)

Exact c99528e8 backend 46958604484, Chromium 46958605056 and all five deployment jobs 46959509834 passed; independent live audit 143744137131 (20:07:43 UTC), retention 143744406361 two releases, two verified backup sets, 22,307 entries remaining, 11,152 reclaimed, both HTTP403 gates intact. Reviewed transfer and branch approval, which already revalidate current authority; media approval similarly checks current membership. Corrected gap in business update and single/bulk job approval: current verified, unrestricted original author must retain appropriate business role under the business row lock. Invalid or removed authors cannot be approved, including a mixed batch (atomic rejection); rejection remains available. Existing public content is not automatically removed, no authorship reassignment or permission expansion. Authorized teams can withdraw/reuse or create fresh submissions when necessary. New regression tests cover revoked/demoted/unverified submitters and valid approval. Exact new CI/live pending; DEV-10 remains open. No schema, settings or production data changes.


## Pass 04 closeout / DEV-11 administration opening (2026-12-02)

Exact 8585f69a application 46960501878 (339 tests / 9,749 assertions on each SQLite and MariaDB) and Chromium 46960502050 passed. Deployment 46961420476: exact asset build, Hostinger activation, independent database/backup audit 143751021826 at 20:17:39 UTC, PWA/private-access audit 143751022021 passed; both external HTTP403 gates intact. Retention job 143751206985 passed. Targeted DEV-10 complete; DEV-11 opens with missing business-media moderation navigation and overview workload count. Shared reviewableBy query aligns count and list exclusions for own submissions and business affiliations; the module remains hidden when disabled and review authorization is unchanged. Regression checks visibility, conflicts, pending/approved transition and attention-only filtering. New exact CI/live pending; no migrations, settings changes, provider access or live data writes.


## DEV-11 — privacy moderation navigation and response protection (2026-12-02)

Previous 2fa0ffb0 browser 46961810668 passed; backend 46961810675 was still running at inspection, no exact production receipt yet. Last verified production 8585f69a. Added native collapsed status/search controls on the privacy queue; preserve allowlisted status, kind and reference filters after review, resetting pagination after a mutation. Read-only impact inspection returns to the previous filters and page, or the request reference if no context was supplied. Unknown return keys ignored, invalid known filters rejected before recording actions; no external redirect. Privacy queue and inspection explicitly private/no-store and no-referrer. Existing password, audit, version, role and deletion restrictions unchanged. Regression assertions cover response headers, closed filters, return paths, invalid-filter no-mutation, and arbitrary redirect exclusion. New exact CI/live pending; no migrations, feature activation or production data changes.


## DEV-11 — operational observations and settings wording (2026-12-02)

Exact db7a26ce backend 46962886550, Chromium 46962886783 and all five deployment jobs 46963753042 passed, including independent production audit 143759557214, PWA/access audit 143759557119 and retention 143759750648. Business-media changes included; prior 2fa0ffb0 backend also passed. Queue inventory now uses one aggregate statement for ready/delayed/reserved/retryable states and oldest ready age, preserving the existing all-queue scope; failed-job totals remain separate observations. Added empty and boundary-state regressions, private/no-store and no-referrer headers for readiness, distinguish empty ready queue from unavailable data, and corrected obsolete tester-IP wording in global settings. No scheduler execution, backup restore, hosting account quota or service delivery claimed; these still require independent acceptance. No migrations, settings changes, job mutations or feature activations. New exact CI/live pending.


## DEV-11 final regression repair / DEV-12 opening (2026-12-02)

Exact c44045d6 Chromium 46967018224 and SQLite (339 tests, 9,790 assertions) passed; MariaDB backend 46967018160 failed one queue inventory test with SQLSTATE 42000 because the raw aggregate alias `delayed` is a reserved word. Guarded deployment did not activate; last verified live db7a26ce. Prefix internal aggregate aliases with `jobs_` and retain the existing output keys and single-statement design. DEV-11 remains open pending exact CI/live. DEV-12 begins with consistent API response security and indexing directives across both domains (private/no-store, no-referrer and noindex); no change to public HTML indexing eligibility or API authorization. Both-host regression covers JSON listing/location routes, public landing eligibility and sitemap exclusion. No migrations, feature activation or production settings/data changes. Exact new CI/live pending.


## DEV-12 — correct API scope regression and keyboard navigation (2026-12-02)

Exact 2f46ddee Chromium 46975047138 passed; backend 46975047059 failed one newly added SEO test (340 tests, 9,840 assertions) because the test expected HTTP 200 for the deliberately network-only locations API on BrandonMB. Corrected fixture to assert HTTP 404 there, successful listing JSON on both hosts and successful location JSON on CanadaMB only. No access rules changed. Queue alias fix remains included; full MariaDB stage and dependency audits not yet confirmed for this release. Last independently verified live db7a26ce. Mobile navigation drawer now announces expanded/collapsed state, restores focus to the visible opener (or brand on desktop breakpoint), and includes keyboard-open, Escape, initial-focus and restored-focus browser regressions. Existing skip link/main landmark checked in both-host feature tests. DEV-11 remains open until exact production confirmation; DEV-12 is in progress. No migrations, feature activations, production settings or data changes. New CI/live pending.


## DEV-11 closeout / DEV-12 authentication data minimization (2026-12-02)

Exact 531e7324 backend 46977106924 (340 tests / 9,850 assertions on each SQLite and MariaDB), Composer audit no advisories, npm audit zero vulnerabilities, Chromium 46977106952 passed. Hostinger deployment 46978437831 all five jobs passed, including independent production/database audit 143813198555, PWA/access audit 143813198567 and retention 143813354552. DEV-11 targeted closeout complete; earlier MariaDB queue-alias regression and API host-scope test resolved. DEV-12 excludes recovery tokens and preview passwords from flashed old input during validation failure. Added regression covering malformed token, retained ordinary email input, absence of password/credential data in session and no reset token creation. No changes to password policy, authentication boundaries, OAuth continuation, actual mail or registration settings. New exact CI/live pending; DEV-12 remains open. No migrations or activation.


## DEV-12 — password visibility accessibility and exposure minimization (2026-12-02)

Exact 88c7b355 backend 46978976077 and Chromium 46978975989 passed; all five production deployment jobs 46979819061 passed, including independent database/backup 143818167890, PWA/access 143818167792 and retention 143818321487. Authentication flash-data hardening verified live. Password reveal controls now have field-specific accessible action names, match visible Show/Hide wording and remask credentials on tab hiding, page exit and valid form submission. Browser regression verifies keyboard controls, accessible names and simulated pagehide; feature regression checks server-rendered labels. No password value persistence, credential policy changes, provider activity, migrations, activation or settings changes. New exact CI/live pending. DEV-12 remains open; DEV-02/04/05 and independent physical acceptance still require reconciliation.


## DEV-12 — browser selector repair and SEO directive parity (2026-12-02)

Exact 666a2046 backend 46980929492 passed (341 tests / 9,863 assertions on both SQLite and MariaDB; Composer no advisories and npm zero vulnerabilities). Chromium 46980929671 passed public responsive navigation but failed login at exact Password label lookup, before testing reveal actions. Generated required marker text makes exact label-text matching brittle. Corrected test to target password inputs by stable name, separately check associated label and accessible reveal action. Retained keyboard/pagehide regressions. Aligned authenticated site HTML robots metadata with existing HTTP noindex policy; unfiltered anonymous page eligibility and canonical host remain unchanged. Added both-host regression. Last verified live 88c7b355; no bypass of failed browser gate. DEV-12 remains open; DEV-02/04/05 remain separately open. New exact CI/live pending. No migrations, production settings, activations or data changes.


## DEV-12 closeout / DEV-13 consolidated reconciliation (2026-12-02)

Exact 12c1701c backend 46982347888 (342 tests / 9,879 assertions on each SQLite and MariaDB), Composer audit no advisories, npm audit zero vulnerabilities, Chromium 46982347915 passed, including password keyboard/reveal, required-field feedback, responsive public and authenticated workflows, both-host appearance and scoped navigation. All five deployment jobs 46983466652 passed; independent audit 143831365981 verified exact live SHA at 22:18:59 UTC; PWA/access 143831366005 and retention 143831520147 passed. Both HTTP403 gates intact. All 31 proposals recorded with schema present (29 core/2 commercial), no blockers; public registration/indexing/property/checkout/weather off, private test registration enabled, two active portals, support unconfigured, queue empty. Scheduler log age 54s is not execution proof. DEV-04/05 targeted acceptance already recorded at e5b858ff and refreshed with current verification; DEV-12 targeted complete. Physical devices, screen readers, independent security review, operational acceptance and external indexing remain outstanding. DEV-02 remains open for final cross-domain audit; DEV-13 reconciles retired saved-search scope and recorded schema status in master TODO and register, preserving historical evidence and stable IDs. Do not reapply recorded migrations or reactivate retired features. No application code, database, settings, provider or access changes in this reconciliation. Exact documentation commit CI/live pending.


## Phase 1 targeted technical closeout / Phase 2 opening (2026-12-02)

Exact 9afe7913 backend 46985266689, Chromium 46985266487 and all five deployment jobs 46986098420 passed. Independent live audit 143840787754 verified active SHA at 22:34:24 UTC; PWA/access 143840787633 and retention 143840930127 passed. Both external HTTP403 gates intact. All 31 recorded schemas, zero schema blockers, empty queue, support unconfigured; public registration/indexing/property/checkout/weather off, protected test registration enabled. Scheduler log age 79s is not execution proof.

Consolidated targeted DEV-02 acceptance uses prior live scoped-navigation fixes and current exact green suites: HomeDiscoveryNavigationTest (remembered location, temporary override, reply/follow and return links), NetworkTest (fixed local filters), BusinessDirectoryTest (multi-community branch visibility, pagination, canonical separation), NewsTest (same-host detail, local denial, canonical/sitemap and pagination), JobPostingTest (scope and employer actions), PropertyDraftTest (private scope and explicit all-Manitoba), EventDiscussionNavigationTest (linked event/discussion visibility and owner actions), AccountActivityNavigationTest (recipient/participant and portal-scoped read state), plus earlier module acceptance and current Chromium. Reopened LocationScope, ApplyPreferredCommunity and calendar selection source; explicit selection and remembered preference are separate from publication authorization. This is bounded regression acceptance, not exhaustive route enumeration, real-device or independent penetration testing. A broad controller scan exceeded connector per-call budget; narrowed to existing source/test evidence. No new defect identified in inspected paths. DEV-13 current execution reconciliation recorded in 9afe7913; historical notes remain historical. All 13 DEV items have targeted technical acceptance; physical/operational/policy/public-launch gates remain open. Future discovered defects still require repair. Phase 2 begins with authoritative source inventory refresh, without importing or approving any record. This documentation-only closeout needs its own exact CI/live receipt; no schema, settings, data or public access changes.


## Phase 2 — DATA-01/02 aggregate location inventory (2026-12-02)

Exact 9b91c81a backend 46988363149, Chromium 46988363228 and all five deployment jobs 46989095442 passed; independent audit 143851449555, PWA/access 143851449633 and retention 143851582679 green. Core closeout verified live. Reopened existing importer and official-source rehearsal; dry-run previously grouped all eligible types but did not distinguish administrative and settlement candidates or repeated names. Added aggregate review classes and normalized repeated-name/cross-class counts, with no name output, merge, mutation or approval. Synthetic regression verifies categories, repeated-name counts and unchanged location/source records; source workflow now triggers on importer/test changes. Official NRCan and Manitoba boundary metadata reconfirmed; actual new source snapshot and both-engine regression pending. Existing explicit apply semantics unchanged; production import remains blocked by record-level selection/name review and approval. No database migration, production import, settings or public access change. DATA-01/02/03 remain open.


## Phase 2 — DATA-03 selective import guard (2026-12-02)

Exact 48747d8b backend 46992417056 (343 tests / 9,890 assertions on both engines), Chromium 46992417017 and official source rehearsal 46992417030 passed; deployment 46993551492 all five jobs passed, independent audit 143867405658, PWA/access 143867405806, retention 143867532044 green. Official source: 1,884 eligible identifiers, 1,206 settlement candidates, 196 municipal/district, 482 First Nation administrative/reserve, 96 repeated-name groups /195 records, 74 cross-class. CSV SHA-256 8ae7dd0670dafc335f5bf6a8b9d71acd519b5d399c70ad20029df25135b9b3e2. Repeated disposable import preserved references. New import guard requires explicit checksum-bound reviewed ID selection; missing/stale/invalid/repeated/unknown selections reject before writes. Full-source rehearsal requires testing environment and explicit flag; workflow updated. Regression covers no mutation, selected-only apply, idempotence and checksum change. No approved selection, name/municipal boundary review or production import yet. DATA-01/02/03 remain open. New exact CI/source/live pending; no migrations or configuration changes.


## Phase 2 — record-level location review preparation

Exact 307f7c6b backend 46995310260 (344 tests / 9,906 assertions on both engines), Chromium 46995310221, source rehearsal 46995310210 and all five deployment jobs 46996230845 passed; independent audit 143876892651, PWA/access 143876892527, retention 143877013792 green. Source checksum unchanged; 1,884 eligible identifiers, repeated disposable imports preserved references. New exclusive private local JSON candidate inventory binds exact CSV checksum and records source name/class/coordinates, proposed slug/starter mapping, repeated name IDs and cross-class flag; all decisions unreviewed, no approval or selection manifest. Cannot combine output with import or selection. Synthetic tests cover ordering, ambiguity, checksum, no overwrite, no write and rejection as selection; source rehearsal validates structure and discards local file without uploading names. DATA-01/02/03 remain open pending source-level evidence review, municipality boundaries, approved selection and production import. No production data, settings, access or migrations changed. New exact CI/source/live pending.


## Phase 2 — municipal spatial crosswalk preparation

Exact 1702bb7b backend 46996706238, Chromium 46996706176, source rehearsal 46996706229 and all five deployment jobs 46997392743 passed; independent audit 143881101822, PWA/access 143881101812 and retention 143881234058 green. Official Manitoba municipality metadata/service checked: polygon layer supports GeoJSON and MUNI_NO/name/type. Added standalone read-only spatial crosswalk, bounded complete WGS84 snapshot retrieval and count check, distinct interior/edge/overlap/unmatched statuses, source checksum binding and synthetic polygon/hole/overlap/duplicate-ID regressions. No automatic parent assignment or selection. Python/Shapely dependency isolated to source review workflow, not production. Actual official boundary execution and name/relationship acceptance pending; DATA-01/02/03 open. No production import, migrations, settings or access changes. Exact new CI/live pending.


## Phase 2 — municipal source CRS compatibility repair

Exact 2ce77829 backend 47000521476 and Chromium 47000521461 passed; all five deployment jobs 47001199950 passed, independent audit 143894563963, PWA/access 143894563686 and retention 143894688600 green. Separate official geographic workflow 47000521503 failed: 1,884 candidate records validated and three synthetic tests passed, official GeoJSON rejected solely at legacy CRS presence check before geometry processing. Verified source layer metadata and retained explicit outSR=4326; allow only known WGS84/CRS84 named declarations, preserve bounds, completeness, topology and ambiguity checks. Added synthetic accepted/rejected CRS and mislabeled projected-coordinate tests. Exact source response CRS value unavailable in prior logs; actual spatial results remain pending. DATA-01/02/03 open. No production import, migrations, configuration or access changes. New exact CI/source/live pending.


## Owner UI follow-up / Phase 2 geographic repair

Exact b3e3aa24 backend 47003277459 and Chromium 47003277355 passed; deployment 47003915977 all five jobs green, independent audit 143904238880, PWA/access 143904238728, retention 143904357974 passed. Geographic rehearsal 47003277411 failed at invalid polygon after four synthetic tests and CRS compatibility passed. Quarantine invalid topology using extent only to flag uncertain candidates, never as a municipal match; reject missing/nonpolygonal or invalid extent, add regression for overlaps with valid municipality. Owner reports homepage dedicated card incorrectly opens Communities, and remember checkbox separated from text. Correct dynamic portal link to NetworkUrl::to; move hidden remember field out of label, compact checkbox flex layout, add actual two-width portal click and three-width checkbox layout/label interaction regressions. Owner-requested Other/Rural workflow tracked B15/DATA-03a; implementation pending, requires reviewed schema and lifecycle. New exact CI/source/live pending; no production data, schema, settings or activation changed.


## Other/Rural foundation and geography verification

Exact 2b1712db backend 47004992672 (345 tests / 9,922 assertions each engine), Chromium 47004992393 (direct portal and checkbox regressions), official rehearsal 47004992498 and all five deployment jobs 47005626699 passed. Independent audit 143910412406, PWA/access 143910412409 and retention 143910521363 green. B14 fixed live. Source: 183 boundaries, eight invalid polygons quarantined; 1,169 single interior candidates, 144 uncertain, 571 unmatched. No approved relationships. B15/DATA-03a internal service and separate review migration added for normalized name matching, ambiguity refusal, distinct verified member requests, bounded intake and ranking; disposable tests only. Schema intentionally outside frozen proposal paths; no production application/activation. Signup unknown-name lifecycle, forms, admin approval, export/privacy and activation remain open. New exact CI/live pending.


## Other/Rural administrator queue preparation

Exact d0f9a22b Chromium 47007588541 passed; backend 47007588446 stopped at Pint (qualified Schema import and unused DB import); guarded dispatcher did not deploy. Fixed formatting. Added gated central administrator queue, link/add/reject review with confirmation and evidence note, transactional status/replay guard, audit, existing-name duplicate refusal and shared province lock with source importer. Review migration remains isolated, flag false; no public selectors, signup pending assignment, production migration or activation. Tests cover admin gating, local host denial, explicit review and linked-name resolution; exact backend/browser pending. Verified live remains 2b1712db until next guarded deployment. DATA-03a/B15 open.


## Other/Rural administrator verification correction

Exact 35eed5e4 Chromium 47013582378 and geographic rehearsal 47013582340 passed; backend 47013582338 failed before runtime tests solely on routes/web.php ordered_imports (CommunityModerationController must precede CommunitySuggestionController). Corrected the exact Pint diff; no behavioral or schema changes. Guarded dispatch did not deploy; verified live remains 2b1712db. Do not claim runtime acceptance or extend signup behavior until both-engine admin/intake tests execute successfully. No owner intervention required at this stage; review migration and default-off flag unchanged. Exact new CI pending.


## Other/Rural member preference and privacy

Exact 5cfb90d8 backend 47014935320 passed both engines (349 tests / 9,977 assertions each), Chromium 47014935219 passed. New staged central Communities Other / Rural selector, conditional field and exact-name browser/server resolution; verified-member unknown requests keep previous browsing scope unchanged. Account export includes only own request memberships, even when intake is disabled. Added backend regressions for gating, known/unknown, local isolation and export privacy. Registration and publication flows intentionally unchanged pending separate consent/pending lifecycle; schema and flag remain default-off. No production migration, imported data or activation. New exact CI and live verification pending.


## Other/Rural registration lifecycle

Exact 59378644 backend 47016543636 passed both engines (351 tests / 10,012 assertions each), Chromium 47016543548 passed; deployment 47017215547 all five jobs passed, including independent audit 143950077520, PWA/access 143950077583 and retention 143950210805. Added staged central signup option, transactional private pending reference, verified-only ranking, explicit member confirmation of reviewed canonical location and consent, rejected-name fallback, private profile export, and signup regressions. Review-only schema 000033 remains outside deployment manifests. No production migration, registration activation, or publishing changes. Exact new CI pending; DATA-03a/B15 open.

Registration consent follow-up: a previously approved alternate name now creates a private pending confirmation rather than silently assigning a different canonical label. Added focused regression; exact CI pending.


## Other/Rural publication entry

Exact be88c390 backend 47020632037 passed both engines (354 tests / 10,073 assertions each), Chromium 47020632095 and deployment 47021249721 all five jobs passed; independent audit 143963743893, PWA/access 143963743788, retention 143963874044 green. Added central web creation selector and independent server canonical resolution for listings, discussions, events and private property drafts; unknown names create request only and reject content persistence (no null/province fallback, no upload storage), linked alternate names require explicit choice. Added four-flow known/unknown and fixed-host/flag regressions. Existing edit/API/search/branch flows unchanged. Durable drafts, business branch handling, retention, physical browser QA with staged flags and activation remain open. No production schema or configuration changes. New exact CI pending.


## Other/Rural publication verification correction

Exact df6cb5ae Chromium 47035136172 passed; backend 47035136157 stopped at Pint (PropertyDraftController import ordering, job 144009316894), before either database test suite. Applied exact reported import order. No behavioral, schema or flag changes; no deployment of failed SHA. Last independently verified live be88c390. Do not extend pending-content or business workflows until the four publication entry regressions execute successfully. Exact corrected CI pending; no owner action required.


## Other/Rural publication regression isolation

Exact 2d884bdb browser 47036434850 passed; backend 47036434849 (job 144013683435) passed Pint and executed SQLite: 355 tests, 10,118 assertions, one failure. All four known/unknown publication form checks and deduplication assertions executed successfully; the subsequent local portal check hit the shared per-member throttle (429 instead of 422). Separate the portal/flag isolation test into its own database lifecycle and fresh member; keep all application rate limits intact. Additional assertions ensure neither forbidden attempt creates a suggestion, membership or thread. MariaDB, release rehearsal and production deployment remain unverified for the new publication changes. Last verified deployed SHA be88c390; no schema or flag activation.


## Independent community request and business onboarding

Exact 675c71c7 backend 47037139070 succeeded (356 tests / 10,129 assertions each engine), browser 47037139034 succeeded; deployment 47037764497 was still in progress when inspected. Added a dedicated central verified-member CSRF-protected JSON request route and progressive enhancement for publication selectors, preserving live form state and uploads without transmitting them, explicit alternate-name choice, and safe fallback. Added initial business profile creation to canonical-only publication guard; no change to branch authorization or job association. Added endpoint/privacy and business regressions. Browser verification with staged flags, branch-change integration, durable draft decision, retention and activation remain open. No production schema or flags changed.


## Other/Rural branch management and retention inventory

Exact 63eb5444 backend 47037971104 passed both engines (358 tests / 10,169 assertions each), browser 47037970879 passed and deploy 47038583396 all five jobs passed. Added branch-add and owner-only relocation Other/Rural support with pre-intake permission checks, transactional rechecks, excluded current community, scoped form restoration, and canonical-only independent business review. Added non-destructive retention counts and three targeted regressions. No automatic pruning, production migration or flag changes. Feature-enabled browser testing, activation procedure and final privacy/retention decisions remain open. New exact CI pending.


## Other/Rural feature-enabled browser QA

Exact 4a7d72e5 backend 47040839350 passed both engines (361 tests / 10,220 assertions each), existing Chromium 47040839351 passed; deployment 47041696617 queued at initial inspection. Added independent loopback-only SQLite/Chromium QA workflow with both staged flags and review migrations explicitly applied in disposable CI. Covers registration matching, desktop/mobile visibility, real request payload isolation, retained text/photos, admin approval, dynamic canonical selection and all central creation selectors. New browser run must pass before any production activation. Existing production deployment manifests and flags unchanged; dedicated workflow does not itself authorize production migration.


## Other/Rural repeated-selection browser correction

Exact dab10051 standard backend 47042039558 and browser 47042039574 passed; prelaunch deployment 47042613089 passed with Other/Rural not activated. Dedicated browser 47042039619 (job 144032525595) successfully applied isolated review migrations and passed registration matching, but timed out waiting for Marketplace custom field to hide during repeated matching. The matching handler retained previously entered text after canonical selection, so re-entering the identical value could fail to trigger change; this is a plausible cause, not yet verified. Clear stale text on canonical selection, handle blur independently, dispatch canonical change consistently, enforce hidden state in CSS and add precise repeated-selection assertions, viewport logs and failure screenshots. No production migration or flag activation. Dedicated exact-SHA browser verification must pass before activation.


## Other/Rural activation inventory

Exact 3479ecef all three push workflows passed: backend 47044079665, standard browser 47044079743, dedicated browser 47044079613. Dedicated logs confirmed registration, mobile and desktop repeated matching, actual request-only payload, retained photo/text, administrator approval, live selector refresh and all central creation selectors. Hostinger deployment 47044681376 was still undergoing independent verification at last inspection. Added separate OtherRuralSchema inventory to staged plan; frozen Section K counts and manifest unchanged. Added regression for recorded schema and drift, plus direct-review verification eligibility guard. No production migrations or flag changes. Next: review exact activation transport, maintenance backup and marker handling after CI. Production activation remains explicitly withheld.


## Other/Rural activation inventory formatting correction

Exact 2403e8a5 standard browser 47044949608 and feature-enabled browser 47044949618 passed; backend 47044949637 (job 144042288323) stopped at Pint, one issue in SignupLocationsTest (fully qualified class reference/import order). Applied exact reported import correction; no functional or schema changes. Both database suites remain unverified for the new inventory and direct-review guard. Last independently verified deployment 3479ecef. No production activation; recheck exact corrected CI before proceeding.


## Other/Rural controlled activation implementation

Exact e33e91a4 backend 47045474848 passed both engines (363 tests / 10,244 assertions each), standard browser 47045474806 and dedicated browser 47045474885 passed, deployment 47046326361 completed successfully. Added separate hash-pinned review release service and private marker, guarded console phases, additive schema rehearsal and guarded Hostinger shell integration. Exact review manifest 921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3. No approval receipt file or workflow dispatch wiring yet; normal deployment remains unchanged. No production database mutation or feature activation. Verify new CI before adding explicit workflow input transport and approval gate.


## Other/Rural activation service formatting correction

Exact 1f0143d0 standard browser 47046883853 and dedicated browser 47046883871 passed. Backend 47046883838 (job 144048740186) stopped at Pint for one import ordering issue in routes/console.php. Applied exact reported correction. Independently recomputed review file SHA-256 values and manifest hash 921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3; matches implementation. No behavioral changes, no production migration, activation or approval receipt. Both database activation rehearsals and deployment checks must pass before adding workflow input transport. Last independently verified live e33e91a4.


## Other/Rural deployment transport

Exact 32c736ec backend 47064985798, standard browser 47064985758, dedicated browser 47064985873 and deployment 47065931646 passed. Added exact-hash selection, activation-specific third workflow gate, current-main and candidate approval guards, existing protected backup restore rehearsal for the separate marker, mutually exclusive SSH activation variables, separate marker verification and independent postdeploy schema/flag verification. Expanded existing OpenSSH argument simulation for normal, integrated, Other/Rural and refused inputs. No approval receipt yet: this commit is transport infrastructure only, not authorization to activate. No production schema or flags changed. Verify before preparing fresh approved activation candidate and dispatch, avoiding ordinary-deploy race.


## Other/Rural final activation candidate

Exact 91b54f25 backend 47066601001, standard browser 47066601022, dedicated Other/Rural 47066601080 and production prelaunch deployment 47067450958 all passed; all five deployment jobs independently green. Owner-directed continuation now targets only the two reviewed additive migrations with exact hash 921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3. Commit the explicit approval receipt and make the existing automatic dispatcher resolve it only when introduced by the exact current main candidate. Preserve explicit hash dispatch, refuse stale/conflicting approvals, do not replay automatic approval on descendants. Effective approval travels through build outputs to backup restoration, SSH and independent audit; three green exact-SHA workflows remain mandatory. Added disposable Git receipt tests. No public registration, indexing, email, unrelated migration, or retention policy changes authorized. Activation is not verified until this exact candidate completes controlled deployment and independent audit. Remove the one-time approval receipt in a subsequent ordinary update after verification.


## Other/Rural production activation — VERIFIED 2026-12-03

Exact 780e1c96 backend 47157872515 passed SQLite and MariaDB (364 tests / 10,266 assertions each), standard browser 47157872330 and dedicated browser 47157872457 passed. Deployment 47159196523: all five jobs succeeded. Job 144442065992 confirmed actual retained production backup restored in isolation, fresh maintenance backup and successful update, both password forms with HTTP 403. Independent audit 144442993411 explicitly reported Other/Rural recorded schema and active feature independently verified; LIVE POSTDEPLOY VERIFIED 780e1c96cc8fc6b52b8c43313e28fda9cad1002b. Retention 144443171209 succeeded. Both review migrations recorded and enabled via private other-rural-v1 marker; original integrated feature profile unchanged. Remove only the repository's consumed one-time approval file; preserve private marker, schema, records and review migration files. Require the active schema and exact marker for subsequent production audits on this and later release code until an explicit reviewed deactivation changes the policy. Add a disposable approval-removal regression. No further production migration authorized. Remaining: verify ordinary cleanup release, then owner password-unlocked authenticated visual acceptance (central Communities / signup when separately opened / creation forms / admin queue; local portal must not show free-form Manitoba selection). Do not enable registration or email just to test. No persistent content drafts or automated retention deletion authorized. New ordinary-release CI pending.


## Other/Rural cleanup closure and site banners

Exact 1c4b8556 three push workflows 47163836772, 47163836765, 47163836742 passed; deployment 47164797749 all five jobs green, independent audit 144462555713 explicitly verified active Other/Rural and exact live release. DATA-03a technical production activation complete; authenticated visual acceptance remains. Corrected missing community suggestions admin navigation. Owner requests compact site-wide announcements with custom label and all/selected websites, plus immediate comprehensive feature visibility audit. Site banner implementation uses existing immutable configuration revisions, independently preserves draft/previous settings under the configuration lock, no migration or new flag. Up to five concurrent active plain-text notices, network/super admin only, central admin page, no notification delivery, no mail. CI and live verification pending. Next reconcile actual live feature flags, dependent route/UI controls, admin navigation and owner acceptance across all A–O items; distinguish genuinely unavailable, intentionally retired, external credentials/policy gated, and actual UI omissions. Do not open public registration/indexing/checkout or enable external sends to resolve visibility.


## Live availability review pass 01

Exact cff2634e verified via CI 47167241270 / 47167241147 / 47167241563 and deployment 47168491213 all five jobs passed; owner confirmed site announcement works. Live audit 144475987933 confirmed Other/Rural remains active and no staged blockers. Registration audit explicitly reports password-protected testing enabled, public registration switch off. Added non-secret read-only effective availability report to existing launch assessment and regression for portal override and prelaunch guard distinctions. See LIVE_FEATURE_REVIEW.md for A–O work order. No configuration changes, feature activation, new migrations or production test records. Exact new CI/live report pending; next inspect actual production report and target C/E rendered controls. No broad completion claim.


## Live availability review pass 02

Exact b35d581c backend 47169551864 failed with missing seeded sites/locations in downstream tests. Corrected diagnostic test to use established RefreshDatabase $seed=true baseline, no runtime changes. C/E source audit confirms comment replies and attachment controls depend on eligibility, and direct messaging is recipient-opt-in by default. Do not bypass consent or create live test records. Next verify exact CI and production report, then feature-enabled UI acceptance on disposable fixtures.


## Live availability review pass 03

Exact 1d5169fb all CI and five deployment jobs green (47171361918); independent audit 144486136902 confirms no approved flags off, no retired flags on, both active portals' six modules enabled, runtime C/E controls enabled, external guards/keys still as intended. See LIVE_FEATURE_REVIEW.md. Added compact inbox-to-messaging-preferences shortcut and dedicated enabled C/E browser assertions, no consent changes to existing users or new migration. Exact new CI/live pending.


## Live availability review pass 04

Dedicated e2c38f76 browser 47172149753 failed at attachment-only assertion before any file was chosen. Earlier mobile comment selection/cancel and attachment icon checks reached successfully. Corrected test to cover both attachment types and file replacement/removal state, preserving existing empty-message validation. No application or production configuration changes. Fresh CI pending; next complete C/E cross-host acceptance.


## Other/Custom revised scope

Owner changed requirements after verified 04869899 deployment 47173643681. Immediate custom location creation/use with hidden dropdown membership and promotion-only admin, normalization, registration/posting and central preference integration, no new migration. Existing legacy pending signup data preserved; filter/read paths, tests and live verification must be completed before closure. No production test data or external send.

Other/Custom core, public filters and browser/feature test updates prepared. Existing historical review service is retained for legacy data compatibility; public admin routes now only promote. Unknown search-only names do not create database records. Remaining audit: legacy pending signup reconciliation, account/admin-specific filters and full test/live verification.


Other/Custom verification: exact 9d529f93 dedicated browser 47176039278 passed. Backend 47176039313/job 144502030983 stopped at Pint (two style issues, database suites not run). Applied exact reported import and blank-line corrections. No runtime changes in this correction. Recheck both DB suites, standard browser and deployment before historical reconciliation and remaining account/admin filters.


Other/Custom follow-up: afc2ea23 verified deployed 47177517704 (all five jobs). Extended member/admin numeric location filters and removed legacy admin-review requirement from pending signup self-service while preserving member consent before making historical private labels public. No mass conversion, schema changes or production data writes. New CI pending; verify and return to availability review.


Live availability pass 05: exact 39cd7bb6 all CI and deploy 47186218887 (five jobs) green. Other/Custom follow-up technically complete; owner visual acceptance outstanding. Moved collapsed member notification preferences above feed and differentiated member announcements from site banners; linked separate admin page and expanded feature-enabled browser acceptance. No production setting, permission, delivery or schema changes. Fresh CI pending.

Urgent search/history recovery pass: 158889b1 verified all CI and deploy 47189609624. Owner reported raw 422, worker JavaScript and missing conditional field after Back. Fixed shared custom validation recovery, document session history, sessionless PWA endpoints, calendar date validation, and pageshow synchronization. Expanded regression tests including enabled service worker. No new migrations, live data changes or access-gate relaxation. Verification pending.

Deep stability pass 01: exact 97c1544b blocked by all CI (47191777520 / 47191777513 / 47191777728); backend reported 105 failures, primarily missing StartSession cache-factory resolver and malformed nested Blade directives; two browser jobs hit 500s. Last verified live remains 158889b1. Corrected session constructor with cache factory, simplified template error rendering, revised invalid-calendar HTML contract while retaining JSON 422, preserve custom input through secondary invalid filters, and guard pathological page values. Added malformed scalar, huge-page and local-scope regressions. Fresh exact CI and deploy required. No live data/configuration changes.

Deep stability pass 02: b73fd68e browser QA both green (47192743613, 47192743966), including reported bugs with an active worker; backend 47192744085 failed only two redirect-follow HTML assertions (371 tests / 10340 assertions). Added explicit session-cookie continuity and flash input assertion in tests; no weakening of browser acceptance or application changes. CI and deployment still pending.

Deep stability pass 03: baa79697 all CI and deploy 47198950002 green (five jobs), prior user search bugs technically deployed. Corrected hidden cross-section search scope; bcrypt-invalid password checks and expired-form 419 recovery UI added; permissions/CSRF remain enforced. Fresh CI pending.

Deep stability pass 04: exact 665d24cf browser suites green; backend 47200788376 failed only cache directive order (373 tests / 10524 assertions). Semantic directive checks replace exact order assertion, no runtime changes. Source audit identified chat reply duplicate submission gap; next pass after successful release. Fresh CI required; last verified live baa79697.

Deep stability pass 05: 3163d962 all CI and deploy 47202795533 green. Added scoped, signed chat-form replay protection with transactional bounded receipt in existing cache table, browser submit guard and back recovery. New regression tests; legacy clients compatible. Cache clearing can shorten deduplication window. No migrations or live data changes; candidate verification pending.

Deep stability pass 06: Exact 5297636a: desktop navigation 47204816880 and Other/Rural 47204817180 passed. Backend 47204817126/job 144605955272 reported 374 tests, 10559 assertions and one teardown error: new chat replay test leaves a photo attachment fixture, and proposed migration 000010 correctly refuses rollback with retained attachments. Added deletion of synthetic attachment rows in the existing test-only teardown alongside document fixtures; production retention guard, replay behavior, assertions, schema and flags unchanged. Dispatcher 47205398473 explicitly waited for both green checks and did not dispatch. Last verified deployment 3163d962 (47202795533, all five jobs green). Fresh exact CI and live verification required before further mutation-form changes.

Owner bug pass 07: Owner bug feedback: f39fb487 all CI 47206422306 / 47206422190 / 47206422112 and deployment 47207363729 (all five jobs) green. Deployment log 144615351875 confirms intentional maintenance from 21:31:21 UTC until update completion 21:31:40 UTC; plausible intermittent 503 source, not proven for every incident. Preserve write pause, backups, retention and verification. Added dedicated bounded, read-only SSH log classification workflow (counts and 503 minute buckets only, no private log lines); actual host-log visibility and correlation pending. Added standalone friendly 503 HTML without automatic submission retries. Site announcements now home-only on both hosts; member announcements unaffected. Inbox preferences icon aligned right on same title row at desktop/mobile, shared gear redrawn; feature and browser regression assertions. Fresh CI, diagnostic run and live verification pending. Resume deeper mutation-form review after green release.

Deep stability pass 08: Exact d220220e all three CI 47209131795 / 47209132143 / 47209131871 and deployment 47210031960 (five jobs) green. SSH diagnostic 47209131861 verified active f39fb487 at sampling time, no stale maintenance markers, no recent readable Laravel/domain logs at inspected paths; account resource limits and non-deployment 503s remain unverified. Subsequent source review found stale Marketplace edits staged images before status/version checks, plus photo write RuntimeException escaped as generic 500 and single business-photo errors used plural field. Added early status/content/photo-version checks while retaining transactional checks; expected storage failures report privately and return field validation, best-effort cleanup reports failed deletions rather than masking outcome; synthetic thumbnail failure and stale edit regressions. No schema, flags or live-data changes. Fresh exact CI/deploy pending. Next review duplicate first-contact inquiries and remaining mutation forms.

Deep stability pass 09: 79da1f2a desktop browser 47237602433 and Other/Rural 47237602375 green; backend 47237602425/job 144720596278 blocked before Pint/PHPUnit by newly published high severity Laravel advisory CVE-2026-142610 / GHSA-c25c-x5r7-2v5m (locked 13.43.0, fixed 13.44.1). No result yet for new upload regression tests. Last verified live d220220e; dispatcher cannot deploy failed candidate. Prioritize exact patched Composer resolution on PHP 8.3 with minimal changes, no ignored advisories or production credentials. Updated existing read-only resolver to target 13.44.1 and run on its main-path change; apply only verified resolver delta and re-run exact CI/deploy. No application, schema or production changes in this pass. Resume initial inquiry replay review after security release.

Deep stability pass 10: a8649f01 is main but GitHub returned zero push workflow runs on exact SHA after repeated checks; resolver unavailable. Verified official laravel/framework v13.44.1 tag resolves to 8a8c4a84852869e13190d89f9da873cd9a70f14c and official commit timestamp 2026-11-24T16:10:06Z. Compared official package manifest with current lock: runtime constraints, conflict/provide/replace, autoload and other metadata unchanged; only upstream development requirement jasonmccreary/double changes ^1.1 to ^1.2.1. Applied targeted lock entry version, immutable source/dist reference, upstream development requirement and commit timestamp; omitted optional unverified Packagist published-time. No other lock entries or root constraints changed. Composer install/validate/audit and exact full CI must confirm before deployment; no audit exemptions or schema changes. Last verified live d220220e still affected; no confirmation of security patch deployment. If GitHub still creates no push runs, manually dispatch the read-only resolver or investigate Actions availability before further changes.

Deep stability pass 12: exact b38d669e backend 47241295776, desktop 47241295714, Other/Rural 47241295932 and deployment 47243432584 (all five jobs) green. Resolver 47239849690 independently confirmed Laravel 13.44.1, zero advisories, only optional publication timestamp differed from committed lock. Previous security and media regression blockers resolved. Initial Marketplace/business/job contact forms now use signed bounded submission receipts scoped to sender, target path and current recipient, under existing participant locks in the same transaction. Exact retry returns existing thread without duplicate message; changed payload or wrong scope rejected; fresh intentional message and tokenless legacy requests remain supported. Business/job inquiry form preserves message text and reopens on validation; stale owner-bound tokens rejected. Direct starts already return existing conversation without sending again. New feature regressions cover rendered tokens, cross-target/sender, repeat and owner transfer. No new migrations, flags or production writes. Fresh CI/deploy required; next review remaining creation forms and stale updates.

Deep stability pass 13: exact f3765331 backend 47244042256, desktop 47244042307, Other/Rural 47244042291 and deploy 47244737896 all five jobs green. Reviewed property, business, job and discussion creation/editing; business claims and duplicate address, job matching open posts, discussion/reply one-minute duplicate safeguards already present. Property creation lacked replay prevention. Added signed owner/site-scoped 24h tokens, HMAC content and ordered photo hashes, transactional cache receipt linked to original draft under owner row lock; exact replay returns existing authorized draft (or owner list if archived/out of scope), changed payload/other sender/site rejected, fresh intentional copies and tokenless legacy requests supported. Duplicate staged files cleaned after replay or transaction failure; cache clearing can shorten protection. No migrations, flags, publication changes or live data edits. New regression covers replay with media, changed payload, cross-account/site and fresh token. Fresh exact CI/deploy pending. Next review business updates/events and other remaining forms.

Deep stability pass 14: 7229d567 Other/Rural 47246419939 green; backend 47246420005/job 144750717536 ran 378 tests, 10653 assertions, one error in new property replay fixture: queried Site.domain instead of Site.code (domain is a related model). All replay assertions preceding fresh-token fixture lookup executed; remaining assertions must run in fresh CI. Desktop 47246419946/job 144750718745 failed clock assertion at 01:49:00 UTC, consistent with wall-clock minute rollover between separate page reads. Corrected test fixture site lookup and browser clock assertion to compare timestamp and formatted label atomically in browser, verify freshness within 65s and allow bounded 5s hydration; retains named America/Winnipeg and 12-hour format checks. No production source changes or test bypasses. Both auto-deploy dispatchers skipped; last verified live f3765331. New exact CI required before resuming business update/event review.

Deep stability/performance pass 15: c0492642 backend 47248725295, desktop 47248725036, Other/Rural 47248725415 and actual deploy 47249516513 all five jobs green. User reports near-two-second tab navigation, page/button and image opening delays; integrate performance into every stability pass. Inspection found repeated LocationScope browsing and job-name DB queries in link/card rendering. Request-attribute memoization only for safe requests with resolved site, includes null results, separate name/slug keys, no shared cache or write authorization changes. Regression checks 30 repeated lookup cycles issue three queries total, a fresh request uses its own lookup, POST remains uncached. Added non-intercepting same-origin navigation feedback (reduced motion and pageshow reset) and async decoding for lazy marketplace card thumbnails. Existing media no-store and current permissions retained; no blind public caching/prefetch or weakened image integrity. Actual live response latency not measured yet; next establish protected synthetic timings (TTFB, total, media sizes, assets and authenticated paths where authorized), inspect query counts/indexes, safe static asset caching and image lightbox loading. Existing event/business update stability review remains queued. No migrations/flags changed.

Deep stability/performance pass 16 — v0.9.16: 876d2b4d backend 47249912585 and Other/Rural 47249912480 green, desktop 47249912441 still in progress at checkout (job 144762699774), no exact deployment confirmed. Last independently verified live c0492642, no displayed build version. Owner explicitly requested a discreet version marker and reporting on every pushed pass. Added release-local config/release.php v0.9.16, muted footer label shared by both hosts (normal non-chat pages, not admin theme previews), tests of both hosts and several pages, and mandatory version/performance instructions in TODO. No environment override, public access changes or migration; version follows the deployed config cache. This small explicit request is committed despite pending prior desktop QA; exact candidate CI/deploy gates remain mandatory. No performance speed claim or new timings in this pass. Next verify exact deployment and footer then establish bounded baseline, review image delivery and remaining form stability.

Deep stability/performance pass 17 — v0.9.17: v0.9.16 exact SHA 796e2a85 backend 47251077228, desktop 47251077000, Other/Rural 47251077233 and deployment 47251952884 all green; audit job 144770139008 independently verified live SHA and private backup/stable cron wrapper. Prior disposable CI load sample 48 requests, 6 concurrent clients, median 114ms p95 180ms (not production). Extended same fixed loopback smoke with sequential three-sample per-route header/total timing and body sizes; existing independent external gate audit emits DNS/connect/TLS/TTFB/total timings for its existing single request per host, no additional public load or bypass. This does not measure protected page latency. Business image delivery now retrieves only requested approved record instead of loading gallery and filtering in PHP; common approval query preserves reviewer/status constraints and exact-byte checks, no-store retained. Added targeted permission/flag/cache regression checks. No schema, production flags, credential or data changes. Next review image viewer error feedback, protected real page measurements with authorized access, and event/business update stability. Fresh CI and deployment pending.

Deep stability/performance pass 19 — v0.9.18: v0.9.17 exact a2e605d2 backend 47253901750, desktop 47253901851, Other/Rural 47253901862, deployment 47255264780 all green; audit 144781285947 independently verified live SHA and backups/cron. Disposable CI 48 concurrent-smoke requests median 126ms p95 382ms; sequential normal page medians 13–19ms, 3 samples per route. External password gate 403 measured total 263.6ms CanadaMB and 240.7ms BrandonMB, one sample per host, not unlocked latency. Added common image viewer loading/error state, async decoding, generation guards for close/rapid selection, clears source on close; actual image authorization and full resolution requests remain unchanged. Staged browser test simulates 503 then successful reopen. Optional weather now waits for initial window load, retains visibility, freshness, no-store and provider limits; avoids competing with initial assets, does not reduce per-navigation request count. No new migrations, flags or access changes. Fresh exact CI/deploy pending. Next obtain bounded authorized unlocked page timings; continue business/event form review and query/background load investigation.

Deep stability/performance pass 20 — v0.9.19: v0.9.18 b7ff029d backend 47255706478 and Other/Rural 47255706473 green, desktop 47255706523/job 144782341200 failed staged browser test waiting for simulated gallery image error (line 180). Exact dispatch job 144784401106 explicitly waited for both green checks; no deploy. Last independently verified live v0.9.17 a2e605d2. Fixture could be intercepted by real service worker or reuse existing decoded full-size hero; not proven application failure. Block service workers in the staged fault-injection member context (real worker remains separately tested), use a distinct fixture-only query URL to avoid existing decoded image, assert actual intercepted 503 exactly once, remove interception and retry same URL through real disposable backend, assert decoded image and cleared status. No production application change beyond build version; preserve tests, access gates and no-store. New exact CI required. Continue actual protected performance baseline, background/query review and business/event stability after green.

Deep stability/performance pass 21 — v0.9.20: v0.9.19 exact 5e573f40 backend 47260797891, desktop 47260797894, Other/Rural 47260797879, deployment 47261669331 all green; audit 144802788234 verified exact active SHA, backup/cron/root. External password gate total 233ms CanadaMB and 230ms BrandonMB (one sample, not unlocked page timing). Business update submission previously created identical duplicate pending records under existing business lock. Now checks same author/branch/type/exact title/body within one minute among pending/approved rows before five-per-day limit, returns already submitted success without extra audit or row, retains permissions and moderation and allows changed content or later repeat; transaction retries bounded to three. Regression covers duplicate, case-sensitive changed body, later repeat, distinct type/title, quota replay, limit and unauthorized author. Event creation already prevents duplicate author/location/title/start under user lock, atomic recurring series rollback and existing series tests; no redundant change. No migrations, caching or access changes. Protected-page latency remains unmeasured; further performance work pending. Exact candidate verification required.

Deep stability/performance pass 22 — v0.9.21: v0.9.20 exact 6f205315 backend 47262630779, desktop 47262630751, Other/Rural 47262630769 and deploy 47263702499 all green; audit 144809564943 independently verified SHA and backup/cron/root. External gate total 166.6ms CanadaMB and 94.4ms BrandonMB (single samples, not unlocked latency). Added one aggregate Server-Timing canadamb duration for successful preview-authorized HTML GETs only, measured from gate middleware entry through downstream response generation, excludes initial PHP/framework boot/network/rendering; no details, no public endpoint, no cache changes. Tests assert gate/manifest/public release timing absence and authorized format/no-store. Added bounded two public Vite entry asset requests per host to existing SSH postdeploy audit, report cache/encoding/content headers and timings, no credentials or private content, non-blocking, no redirects; timings from hosting server not user network. Real visitor timings can be read in DevTools after normal unlock, no automatic tracking. No schema or feature flag changes. Next use asset receipts to decide scoped caching and inspect remaining form/security issues.

Deep stability/performance pass 23 — v0.9.22: v0.9.21 exact 927de2a1 backend 47268363569, desktop 47268363541, Other/Rural 47268363559 and deploy 47268946902 green; audit 144826916043 verified exact SHA, backup/cron/root. Both hosts returned public Vite CSS 151115 bytes, JS 93945 bytes, 7-day cache-control public max-age=604800 and Vary Accept-Encoding, CSS 238/279ms, JS 27/14ms (single hosting-side samples, uncompressed request); external gate 273/306ms. Keep existing cache policy; audit now negotiates compression with curl --compressed, same request count. Identified chat/activity polling had no finite network deadline; stalled response could leave pending/running forever. Add 15s abort deadline covering request and body decode, clear timer in finally, retain existing exponential backoff, access failure stop, visibility rules and draft. No retry of user mutations; chat sync is existing read/seen-marker operation. Browser regression holds one intercepted sync request, advances clock, checks error and draft, then exercises existing successful refresh. No migrations, flags, private caching or access changes. Exact CI/deploy pending; actual unlocked user latency remains unmeasured.

Deep stability/performance pass 24 — v0.9.23: v0.9.22 exact 1cf23b84 backend 47269563309, desktop 47269563374, Other/Rural 47269563779 and deploy 47270151062 all green; audit 144830922308 confirmed live SHA and backup/cron/root. Both hosts serve Brotli CSS 25895 bytes, JS 29836 bytes (55731 combined), seven-day public static cache; CSS total 90/81ms, JS 19/20ms, external gate 184/168ms single samples. Retain existing asset policy, no need for speculative cache changes. Notifications index previously queried complete private activity totals and layout repeated the same query group. Explicit server-generated request attribute carries counts from index to verified-member layout only for matching member/site and GET account/notifications; all other requests use fresh counts, no cross-request cache, no permissions changes. New regression measures one unread-message count query on both hosts and checks identity/freshness after read marker changes. Actual unlocked page latency unmeasured; continue query review, schema checks where demonstrably redundant, form and security stability. No migrations, feature flag or access changes. Fresh exact CI/deployment pending.

Deep stability/performance pass 26 — v0.9.24: v0.9.23 exact 3922075c backend 47272071333, desktop 47272071473, Other/Rural 47272071332 and deployment 47272960393 all green; audit 144840265054 confirmed live SHA, backups/cron/root. Compressed assets unchanged at 55731 bytes combined; external gate total 530/272ms (single samples, not unlocked latency). Notification index now reads preference/consent/device registration states with one availability check each, uses one job-search availability result in both Blade locations, and skips reply-link schema check for empty IDs. Existing standalone authorization/read helpers still check current flags/schema, no shared memo or stale state. Validate unified page and legacy page numbers with existing public seven-digit bound, before activity queries, preserving valid legacy links and standard HTML/JSON validation. Regression covers both hosts, array/negative/oversized inputs and live preference changes/disabled flag. No changes to feature settings, permissions, migrations or cache policy. Fresh exact CI/deployment pending. Actual unlocked page latency remains unmeasured; continue source review.

Deep stability/performance pass 27 — v0.9.25: v0.9.24 exact c21d2cbe backend 47273711414, desktop 47273711545, Other/Rural 47273711511, deploy 47274318591 all green; audit 144844739859 independently verified SHA and private backup/cron/root. Gate 179/162ms and unchanged compressed assets, single samples. Extend existing seven-digit public page bound via BoundedPages to inbox, owned businesses/updates, admin members/audit/moderation, business review/ownership and community moderation, including named paginators. Only specified query page fields; preserve valid and empty values, authorization/ownership and local scope checks, HTML SearchRecovery and JSON 422; reject array/negative/overflow before paginator offset. Regression both portals, admin queues, valid pages and role protection. No migrations, access or cache changes. Not a comprehensive audit of all remaining paginators; further passes needed. Actual unlocked latency remains unmeasured. Fresh exact verification pending.

Deep stability/performance pass 28 — v0.9.26: v0.9.25 exact 22b28397 backend 47275830244, desktop 47275830050, Other/Rural 47275830051, deploy 47276456735 all green; audit 144851735056 verified SHA, backup/cron/root. Gate 167/110ms, compressed assets unchanged, single samples only. Extend BoundedPages to owned events/listings/discussions/replies, follows, legacy community notifications, saved jobs/listings (both page names), business-managed jobs, listing and content reports, blocked members, property index/history. Reuse same helper in existing public middleware without changing its scope. Feature and ownership checks retained; SearchRecovery extended for blocked members and property history. Regression both portals, valid and malformed pages, optional disabled modules and property history. No migrations, access, feature flags or cache changes. Remaining detail/admin paginators and cursor paths not comprehensively reviewed; exact CI/deploy pending. Actual unlocked page latency remains unmeasured.

Deep stability/performance pass 29 — v0.9.27: v0.9.26 exact b0e2425a desktop 47276939968 and Other/Rural 47276939964 passed; backend 47276939914 failed at Pint before PHPUnit, job 144852868476 shows only import order diff in PropertyDraftController (PublicationCommunity before PublicProperties). Restore Pint's exact requested order. No behavioral changes beyond inherited v0.9.26 pagination work; no new unrelated development until full verification. Guarded deploy did not dispatch the failed candidate. Last independently verified live v0.9.25 22b28397 deploy 47276456735 audit 144851735056. New exact CI/deploy pending; backend runtime regressions not yet verified.

Deep stability/performance pass 30 — v0.9.28: v0.9.27 exact 8cc74a8b backend 47278700903, desktop 47278700887, Other/Rural 47278700878 and deploy 47279358580 green; audit 144861395410 verified exact SHA, private backup/cron/root. Prior Pint error resolved; inherited member pagination tests passed. Apply BoundedPages to business changes/media/advertising, privacy, admin jobs/property, saved-job search detail, public discussion/business details and owned listing history. Preserve existing imports rather than resorting, retain feature/visibility/ownership checks before pagination; restrict detail SearchRecovery to known paginated paths with page validation error. Add both portal thread recovery, hidden content/role/feature protection and saved search ownership regression. Existing seven-digit limit retained; no migrations, feature flags, access or cache changes. Remaining commercial, dispute/access, reports, test account and other controllers/cursors still require review; narrowed this pass to fit connector tool-call limits. Gate samples 276/247ms, static assets unchanged; unlocked latency remains unmeasured. Exact CI/deploy pending.

Deep stability/performance pass 32 — v0.9.29: v0.9.28 exact 10050d7c backend 47362599622, desktop 47362600003, Other/Rural 47362599701, deploy 47364256178 all green; audit 145150416782 verified exact SHA and private backup/cron/root. Gate samples 190/140ms; compressed assets unchanged. Extend BoundedPages to commercial review/entitlements (business_page), content report review, prelaunch test accounts, business dispute/access and transfer queues, editorial articles/candidates (feeds), feed health/revision history, community management/suggestions and network location API. Preserve feature/role/site checks, scope recovery to listed HTML pages. Tests cover API JSON, editorial, admin directory, disabled optional features and roles. Existing message cursor is bounded to 512 characters, validates decoded positive integer ID and boolean direction after participant lookup, uses conversation-scoped query; leave unchanged this pass. No schema, flags, access or cache changes. This covers remaining identified paginators, not a guarantee of exhaustive source review. Exact CI/deploy pending; unlocked latency unmeasured. Next focus frontend and database performance.

Deep stability/performance pass 33 — v0.9.30: v0.9.29 exact 0319f308 backend 47366946001, desktop 47366945955, Other/Rural 47366946057 and deploy 47368113363 green; audit 145164179029 verified SHA/private backup/cron/root. Gate 316/244ms, compressed assets 55731 bytes combined, single samples only. Required marker synchronization indexes named enabled required radio groups by form owner in one pass instead of repeatedly scanning all form elements for every labeled radio; includes external form-associated controls, keeps disabled fieldset/readOnly and shared-label behavior. Avoid extra whole-page validation field enumeration when no server errors. Format Manitoba clock/date/timestamp once per update, reuse in both displays. Browser regression uses isolated DOM fixtures, same-name groups in different forms, external form association, disabled fieldset and dynamic required toggles. No change to submission/native or server validation, observers, feature settings, migrations, access or cache policy. Source-level reduction in repeated work, not measured production speedup. Fresh CI/deploy pending; unlocked production latency remains unmeasured.

Deep stability/performance pass 34 — v0.9.31: v0.9.30 exact 3106661c backend 47370220661, desktop 47370220802, Other/Rural 47370220777, deploy 47371193887 all green; audit 145175001950 verified live SHA/private backup/cron/root. Compressed CSS 25895, JS 29897 bytes (55792 combined); gate 255/227ms, single samples. Compute display-only admin/local moderation navigation permissions once per layout rather than two repeated Gate evaluations; no authorization or write changes, no caching beyond layout. Compute registration link only for guests outside preview. Explicit server-owned preview request attribute suppresses unused private activity-count query in layout; actual member pages unchanged. Regression verifies one local moderator assignment lookup and both menu links per portal, revoked links absent, preview unread count query absent. No migrations, feature settings, access or cache changes. Fresh exact CI/deploy pending; unlocked latency unmeasured.

Deep stability/performance pass 36 — v0.9.32: v0.9.31 exact cc1ef75a backend 47379174643, desktop 47379174581, Other/Rural 47379175011, deploy 47380160604 all green; audit 145206463606 verified live SHA/private backup/cron/root. Gate samples 210/295ms; assets unchanged. MessagingExtensions::enabled uses one hasColumns lookup rather than three independent hasColumn lookups; no global schema cache. Inbox controller computes extended/direct once for filtering, active inbox query and rendering; eliminate per-row feature schema checks and avoid calculating unused bulk-read cutoff on archived view. Mutations retain fresh checks; private filter helpers only consult features when relevant, no authorization or archive behavior changes. Tests cover archive cutoff omission, feature pause/resume, direct filter restriction and visible preference link. No schema migrations, feature settings, access or cache changes. Exact CI/deploy pending; unlocked latency and real-world improvement unmeasured.

Deep stability/performance pass 37 — v0.9.33: v0.9.32 exact a45073d2 backend 47380814288, desktop 47380814322, Other/Rural 47380814250, deploy 47381737672 green; audit 145212126403 verified live SHA/private backup/cron/root. Gate samples 232/201ms and compressed assets 25895/29897 bytes. Discussion and business profile views evaluate report feature availability once, pass display-only result to repeated report-link components (default retains independent check for other callsites). Verified-member requirements and own-reply visibility unchanged; report endpoint still independently checks availability/authorization. Avoid checking business inquiry availability and ownership consent for unauthenticated/unverified visitors who cannot see that form. Regression covers eight foreign replies and own reply, both portals, single schema check, guest and feature pause/re-enable, actual report endpoint checks. No schema, access, feature setting or caching changes. Exact CI/deploy pending; unlocked production latency unmeasured.

Deep stability/performance pass 38 — v0.9.34: v0.9.33 exact da73b96f backend 47383819920 failed SQLite PHPUnit job 145218708317, 389 tests/11296 assertions/one failure at ContentReportsTest line 75: direct GET own reply report returned 200 instead of 404. Earlier assertions including report display/query-count passed. Other/Rural 47383819859 green; desktop 47383820099 pending at initial check. Existing report intake permitted self-report of public discussions/replies even though UI hides those controls. Make server visibility match existing UI for discussion/reply only, preserving nullable former-author content and portal/status scope. Both create and store already call visible, including transactional recheck. Expand regression to both hosts, GET and POST self-report refusal, valid foreign reply report creation. No test weakened, no other report types changed. No migrations, flags, cache or gate changes. Last verified live v0.9.32 a45073d2 deploy 47381737672 audit 145212126403. New exact CI/deploy pending; unrelated performance work deferred until green.

Deep stability/performance pass 39 — v0.9.35: v0.9.34 exact ef2bfcf2 desktop 47384555306 and Other/Rural 47384557673 passed; backend 47384555383 job 145221323062 failed Pint before PHPUnit, one style issue in ContentReports.php. Apply exact CI-provided four-space indentation correction on nested reply thread location condition. Retain self-report GET/POST enforcement and all regressions unchanged. The functional correction has not yet been exercised by backend CI. No other functional changes, migrations, flags, hosting or access changes. Last verified live remains v0.9.32 a45073d2 deploy 47381737672 audit 145212126403. New exact CI/deploy pending; unrelated performance changes deferred until green.

Deep stability/performance pass 40 — v0.9.36: v0.9.35 exact 84e74859 backend 47386778330, desktop 47386778299, Other/Rural 47386778411 and deploy 47387709499 green; audit 145233118502 verified live SHA/private backup/cron/root. Gate samples 144/82ms, CSS/JS 25895/29897 compressed bytes. Preserve non-chat activity polling deadline on visibility changes instead of immediate fetch on each return; initial HTML contains counts, ordinary interval remains 45s, failure backoff remains 90–180s, request timeout remains 15s. No new fetch while hidden or running; pagehide clears timer, persisted pageshow resumes due scheduling. Existing opt-out/storage and chat polling unchanged. Isolated Chromium clock and intercepted 503 regression exercises rapid tab switching, scheduled fetch, backoff, hidden interval and overdue return. No migrations, flags, access or cache changes. Fresh CI/deploy pending; actual unlocked latency and production load reduction unmeasured.

Deep stability/performance pass 41 — v0.9.37: v0.9.36 exact b96b8277 backend 47390265269 and Other/Rural 47390265285 passed; desktop 47390265399 job 145241424038 failed authenticated notifications fixture before polling assertions, line 544: Playwright 'Please use browser.newContext()'. browser.newPage creates a page-owned context, not a reusable multi-page context. Use explicit isolated browser.newContext with copied authenticated storageState, same viewport and blocked service workers; close context in finally. No application logic or test assertions changed. Last verified live remains v0.9.35 84e74859 deploy 47387709499 audit 145233118502. New exact CI/deploy pending; polling regression not yet executed. No migrations, feature settings, access or cache changes. Unrelated performance changes deferred until verification.
