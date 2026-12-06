# Current prelaunch readiness — v0.9.104 review

Cutoff: verified v0.9.103, 773d4b528379f2e5287d0c522b3c9c64e6643a08, 2026-12-06 20:18:49 UTC. v0.9.104 changes are pending exact verification. Private preparation only. This is the current crosswalk, not final freeze, legal clearance, activation authorization or a claim that all defects are resolved.

## Evidence and scope

- Backend [47695857483](https://github.com/pixel375/canadamb/actions/runs/47695857483), job 146228545356: 416 tests / 13,056 assertions on each SQLite and MariaDB; native synthetic restore 2 tests / 141 assertions per engine; formatter, locked dependency audits, build, SSH transport, audit annotations, populated release rehearsal and retention checks passed.
- Desktop [47695857544](https://github.com/pixel375/canadamb/actions/runs/47695857544), integrated [47695857552](https://github.com/pixel375/canadamb/actions/runs/47695857552), guarded deploy [47696702057](https://github.com/pixel375/canadamb/actions/runs/47696702057): exact independent live audit 146231571617, PWA/private 146231571567, retention 146231661477 all passed.
- Both CanadaMB.ca and BrandonMB.ca anonymous HTTP 403; registration, policy, sitemap and service worker gated, robots disallow. Install metadata intentionally fetchable. Protected test registration on; public registration/indexing off. Two active portals, approved integrated flags missing none, retired flags enabled none, zero frozen schema blockers. 29 core + 2 commercial recorded proposals and separate Other/Custom 000032–33 already approved and installed; don't reapply. Eight 000034–41 proposals not applied; seven switches off; legacy report unique intact; no professional schema drift.
- Queue ready/delayed/reserved/failed zero; scheduler log 103 seconds old (not execution proof). Historical canary v0.9.74 run 47603332229 passed once. Latest bounded media: 5 Marketplace rows / 10 files; 2 message-photo rows / 4 files; private property/business media zero rows; no missing/invalid/unreferenced/unexpected, no truncation in these scans. Avatar schema absent. Current account quota and actual current production restore remain unverified.
- Weather enabled on both, PWA enabled; Web Push registration/delivery unavailable, public key and sender off; mail non-delivering, support contact not configured; external member announcements, public property advertising, checkout disabled. Commercial planning schema is not monetization activation.

Owner-approved preparation scope: both portals, registration/SSO, communities including Other/Custom, discussions/events, Marketplace, business/jobs, news, private messages/attachments, in-site notifications, weather, PWA, Web Push, public real estate. Later professional-profile requirements are included in preparation. Paid features and Move to Manitoba deferred; no new portal launch. Legal operator name supplied (see current handoff); monitored support and final policy remain outstanding. No new production migrations, restore, gate changes or feature activation.

## Classification

Implemented = code present; verified = specific automated/private audit evidence; staged = review-only schema or switch off; deferred = not required in current scope; owner-only = requires actual credentials, decision, device, authorized data or explicit approval. A feature may be verified in CI yet staged in production. Historical counts: TODO 39 checked/57 open, finalization 23 checked/102 open, owner checklist 2 checked/27 open at earlier read (checklists contain overlapping and historical items; not completion percentages). Do not mark physical or policy items done based on CI. Existing 18 open issue titles overlap these requirements; do not close without item-specific acceptance or merge stale stacked PRs.

| Requirement crosswalk | Current disposition and evidence | Remaining |
| --- | --- | --- |
| A01–03,A07,A09; ACT-06; QA-05 | Signup/location, central identity, restrictions, protected SSO implemented; approved flags active; automated browser/backend verified | Actual cross-host login/verification/recovery, device, appeal and privacy acceptance |
| A06; POL-01–07,11; OPS-02–05 | Operator identity supplied; policy drafts, mail suppression, support config diagnostics implemented | Owner legal/contact/policy, SMTP/DNS authentication and controlled inbox |
| A08,J04; POL-08–10 | Password-confirmed allowlisted export, privacy intake, impact and read-only erasure plan; no automatic erasure | Independent combined-schema disposition review, then owner retention/holds/fulfillment decisions and reviewed execution design |
| B10–13,B15; DATA-01–03a | Other/Custom active, hidden until promotion; geographic scope and mirrored URLs tested; source inventory/import preview exists | Authoritative relationship/source curation, no import without approval; real scope acceptance; new portals deferred (B11) |
| C03–10; DEV-07; ACT-08 | Replies, event linkage/series and calendar implemented and private active | Physical acceptance, genuine dated organizer content; optional reactions/reminders deferred |
| D01,D03–05; ACT-13; OPS-13–14 | In-site notifications and preferences active; push implementation staged for delivery | VAPID/consent/revocation, actual device delivery; external announcements/digests separately approved, saved-search alerts retired |
| E02–04,E07,E11; DEV-08; ACT-09–10 | Direct/inquiry messaging, private photo and text attachments and narrow evidence review active | Real keyboard/media/participant tests and retention; PDF/Office/arbitrary files not supported; shared business inbox not selected |
| F01–07; DEV-05–06 | Category-first discovery, gallery, seller flows, sold status, collapsed filters and responsive cleanup verified targeted | Real accessibility and visual acceptance, fix concrete findings; radius and optional extras deferred |
| G01–03; RE-01–07 | Private drafts existing; public lifecycle, agent approvals and associations, consent, publication history, report generation and cross-module fixture recovery verified; public switch off | Regulatory review, current schema approval, separate property activation, real devices; historical photo bytes not independently retained; map deferred |
| H01–04; DATA-04–08; ACT-11 | Business directory, jobs, claims/transfers/disputes and media active; enhanced business verification staged | Legitimate source rights, genuine opening records, independent approval and device acceptance; bulk import not mandatory |
| I01–03; DATA-09–11; ACT-14 | News candidate review implemented/active; feed polling suppressed during prelaunch | Approved rights/editorial sources, controlled provider verification and current content; no scheduled polling authorization |
| J01–03; ACT-07 | Reporting, local moderation and restrictions private active, broader property reporting staged | Review procedures, policies/appeals, independent moderator acceptance |
| K01; ACT-01–05,15 | Existing reviewed batch installed and audited; eight new proposals separate. Test-only exact manifest/receipt and SQLite/MariaDB backup/restore passed | Separately reviewed future guard transition, fresh actual recovery and owner schema-only approval. K02 commercial delivery deferred; no reapplication |
| L01–02; OPS-12; QA-02–04 | PWA metadata/worker and weather configuration observed; automated tests | Real Android/iOS installation and actual provider acceptance; weather enabled is not a failure or proof of provider health |
| M01–06; OPS-01,06–11; GO-01–13 | Private audits, scoped SEO, queue/retention, historical scheduler canary and synthetic restore verified | hPanel account metrics, 503 incident evidence, live recovery and provider/device checks, final content/freeze, separate public access/signup/indexing approvals |
| N01–02; MON-01–11 | Deferred paid delivery/checkout; private planning existing | No work needed to enable for initial free launch |
| O; NEW-01–14; QA-12 | Deferred newcomer publication; source tooling/private preparation exists | Separate scope and editorial approval, no launch dependency |

DATA-12 and GO-04: only specifically approved test records may be removed; no automated cleanup. GO-05 CanadaManitoba.ca separate landing deployment not verified here; optional promotion, not a blocker to the two portals. QA-01–14 except deferred newcomer remain owner/device acceptance or concrete remediation, not automatically checked.

## Professional profiles and real estate

| Feature / proposal | Status |
| --- | --- |
| 000034 agent registration, independent approval and generation | Implemented; synthetic verification; staged |
| 000035 business authority/ownership confirmation and invalidation | Implemented; synthetic verification; staged |
| 000036 privacy preferences and public activity profile | Implemented; synthetic verification; staged |
| 000037 avatar record and private file handling | Implemented; synthetic verification; staged |
| 000038 exact agent/publication link, active/sold consent | Implemented; synthetic verification; staged |
| 000039 automatic verified publication / optional manual mode | Implemented; synthetic verification; staged |
| 000040 retired snapshot, audit/policy/agent reference evidence | Implemented; synthetic verification; staged; image bytes not independently archived |
| 000041 report generation and historical approved copy | Implemented; synthetic verification; staged; legacy index intact in production |

Existing production guard deliberately refuses these records and changed index. Test-only transition does not authenticate actual owner or durably consume production receipts. No production activation workflow is introduced. See PROFESSIONAL_PROFILE_ACTIVATION_REVIEW.md.

## Next independent work (one concrete pass)

v0.9.105: privacy disposition and evidence-hold QC. Extend read-only PrivacyImpact erasure categories and combined-schema fixtures to explicitly map new member preferences/avatars, professional and property history relationships, audit/policy JSON references and property report evidence. Identify unmapped/indirect references and distinguish current vs historical holds; check hidden preferences survive feature pause; test missing/partial schema fail-safe and non-disclosure. No deletions, anonymization, retention durations, execution route, production migrations or policy adoption. After verification, prioritize integrated professional browser acceptance (synthetic only), then review future schema guard design without production activation, source preparation and operational monitoring.

## Owner-only / final acceptance

1. Final privacy/retention/moderation/legal policy, account erasure decisions and real property advertising/registration/brokerage regulatory clearance.
2. Monitored support address, approved SMTP sender and DNS verification; approved push credentials and controlled real-device delivery; weather provider terms/actual acceptance.
3. Fresh hPanel account quota and incident-window evidence, monitoring responsibility; authorized isolated current database/media recovery destination/window and any capacity test.
4. Explicit exact schema-only authorization after review; separate feature activation after independent audit.
5. Real devices, genuine opening content and approved test-record dispositions; final freeze and separate public access, registration and indexing decisions.

No owner action is needed to continue the next read-only development pass. Launch is not ready while these mandatory gates remain.


## Consolidated privacy QC pass 9b — v0.9.105

Exact v0.9.104 9b245ed5 CI 47699012819, desktop 47699012835, integrated 47699012788, private deploy 47699787300 and independent audit 146241267306, PWA 146241267333, retention 146241343449 passed. Read-only erasure preview distinguishes personal profile privacy/media minimization and public anonymized attribution review from professional identity, ownership and publication evidence preservation. New bounded aggregate property evidence review includes current snapshot/automatic authority relationships, historical agent/audit/policy references (including indirect policy author), current/retired report generation and pending reports, missing/mismatched references and unavailable/truncated scans. No private contents, identifiers or evidence digests are returned. No retention clearance or executable anonymization/deletion. Combined SQLite/MariaDB fixtures check scope, reference mismatch, feature pause, legacy absence, no disclosure and existing rollback/recovery behavior. The existing operator inspection audit remains, no new production data-writing path. CI pending. Next independent pass: integrated professional-profile synthetic desktop/mobile browser acceptance, not actual devices or production activation.


## Integrated professional browser acceptance pass 9c — v0.9.106

Exact v0.9.105 correction 1fbd971c CI 47705051653, desktop 47705051619, integrated 47705051714, private deploy 47705699207 and independent DB audit 146259975166, PWA 146259975232, retention 146260069929 passed. Extend the existing Other Rural/integrated browser workflow with two CI-only loopback phases and synthetic SQLite fixtures, not a separate ungated workflow. Real login and child SSO, agent and business intake/independent approval, avatar upload/read, public profile preferences, automatic publication/renewal, report/independent resolution, agent-reported sold consent/hide, both host links and 390/1440 viewport checks, private-field non-disclosure, and disabled feature behavior with retained privacy choices. No live flags, production guards or schema changes. No destructive fixture cleanup, real provider calls or production data. CI pending; test coverage is Chromium viewport emulation, not real devices, manual-mode property approval/reopen/withdraw, avatar removal, exhaustive failure paths or production activation evidence. Next verify and repair concrete browser findings, then complete remaining manual publication and withdrawal browser scenarios plus privacy pause safeguards before separate review-only transition design. Owner regulatory/policy, credentials, current recovery, device and launch approvals remain outstanding.
