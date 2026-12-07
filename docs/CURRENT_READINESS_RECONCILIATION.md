# Current prelaunch readiness — v0.9.111 review candidate

Evidence cutoff: exact verified main and private release v0.9.110, `320056c0c1e2f25f3a11b2987889a3992df23854`, independent live audit 2026-12-07 04:15:19 UTC. v0.9.111 is a documentation-only review candidate, not a verified deployment. Private preparation only; no final freeze, legal clearance, activation or rollout authorization.

## Evidence and scope

### Exact-main verification history

All rows below are completed successful main checks for the indicated SHA; the private deployment column includes independent database/backup, PWA/access and retention jobs. Earlier failed attempts are superseded, not silently counted as passes.

| Version | SHA | Backend | Desktop | Integrated | Private deploy/audits | Scope |
| --- | --- | --- | --- | --- | --- | --- |
| 0.9.104 | `9b245ed5` | [47699012819](https://github.com/pixel375/canadamb/actions/runs/47699012819) | [47699012835](https://github.com/pixel375/canadamb/actions/runs/47699012835) | [47699012788](https://github.com/pixel375/canadamb/actions/runs/47699012788) | [47699787300](https://github.com/pixel375/canadamb/actions/runs/47699787300) | Readiness crosswalk; weather configuration distinguished from provider acceptance. |
| 0.9.105 | `1fbd971c` | [47705051653](https://github.com/pixel375/canadamb/actions/runs/47705051653) | [47705051619](https://github.com/pixel375/canadamb/actions/runs/47705051619) | [47705051714](https://github.com/pixel375/canadamb/actions/runs/47705051714) | [47705699207](https://github.com/pixel375/canadamb/actions/runs/47705699207) | Bounded read-only privacy/evidence reconciliation; formatter correction. |
| 0.9.106 | `2d0bc115` | [47713995360](https://github.com/pixel375/canadamb/actions/runs/47713995360) | [47713995474](https://github.com/pixel375/canadamb/actions/runs/47713995474) | [47713995344](https://github.com/pixel375/canadamb/actions/runs/47713995344) | [47714568606](https://github.com/pixel375/canadamb/actions/runs/47714568606) | Professional browser acceptance; corrected login, child SSO and sold label assertions. |
| 0.9.107 | `2439c1c7` | [47720263274](https://github.com/pixel375/canadamb/actions/runs/47720263274) | [47720263277](https://github.com/pixel375/canadamb/actions/runs/47720263277) | [47720263295](https://github.com/pixel375/canadamb/actions/runs/47720263295) | [47721165626](https://github.com/pixel375/canadamb/actions/runs/47721165626) | Manual review, edits, republication, withdrawal and paused consent. |
| 0.9.108 | `5195a904` | [47726825747](https://github.com/pixel375/canadamb/actions/runs/47726825747) | [47726825754](https://github.com/pixel375/canadamb/actions/runs/47726825754) | [47726825774](https://github.com/pixel375/canadamb/actions/runs/47726825774) | [47727517635](https://github.com/pixel375/canadamb/actions/runs/47727517635) | Photo editor and galleries; retention retry passed on attempt 2. |
| 0.9.109 | `50e3eb60` | [47736601669](https://github.com/pixel375/canadamb/actions/runs/47736601669) | [47736601850](https://github.com/pixel375/canadamb/actions/runs/47736601850) | [47736601765](https://github.com/pixel375/canadamb/actions/runs/47736601765) | [47737374439](https://github.com/pixel375/canadamb/actions/runs/47737374439) | Manual renewal and pending/resolved report preservation. |
| 0.9.110 | `320056c0` | [47746944807](https://github.com/pixel375/canadamb/actions/runs/47746944807) | [47746944812](https://github.com/pixel375/canadamb/actions/runs/47746944812) | [47746944884](https://github.com/pixel375/canadamb/actions/runs/47746944884) | [47747804510](https://github.com/pixel375/canadamb/actions/runs/47747804510) | Ordinary owner expiry and renewal; corrected browse result assertions. |

v0.9.108 retention attempt 1 failed before its remote script due to SSH timeout; the failed-job retry succeeded. v0.9.110 isolated correction [backend](https://github.com/pixel375/canadamb/actions/runs/47743555119) and [integrated](https://github.com/pixel375/canadamb/actions/runs/47743555059) passed before promotion. v0.9.103 baseline (historical): backend [47695857483](https://github.com/pixel375/canadamb/actions/runs/47695857483) passed 416 tests / 13,056 assertions per engine and native synthetic restore 2 tests / 141 assertions per engine; this is not a current production restore.

### Latest independently observed private deployment

- Exact SHA v0.9.110: [database/backup audit](https://github.com/pixel375/canadamb/actions/runs/47747804510/job/146393891828), [PWA/private access audit](https://github.com/pixel375/canadamb/actions/runs/47747804510/job/146393891932), [retention](https://github.com/pixel375/canadamb/actions/runs/47747804510/job/146393999586), all successful. Both domains returned external HTTP 403; sensitive routes gated, public install metadata intentionally fetchable, robots disallow. Protected test registration enabled, public registration/indexing off, two active portals. Approved integrated flags missing none, retired flags on none; 29 core + 2 commercial proposals recorded, separately approved Other/Custom 000032–33 already installed. Frozen schema blockers zero.
- Eight professional proposals 000034–41 remain unapplied, all seven associated switches off, legacy report unique intact, no detected drift. Read-only review manifest is not activation authority. Ordinary private deployment does not exercise the staged professional features live.
- Queue ready/delayed/reserved/failed zero at audit; scheduler log age 74 seconds, not execution proof. Historical scheduler canary v0.9.74 run 47603332229 passed once. Bounded media inventory: 5 Marketplace rows / 10 files, 2 message-photo rows / 4 files, private property/business media zero rows, no missing/invalid/unreferenced/unexpected entries or truncation; avatar schema absent. Current hPanel account quota and current production restore still unverified. Retention job confirms existing two-release/two-verified-backup policy, not recoverability of a freshly restored current production DB/media.
- Weather configured and enabled on both, actual provider acceptance false. PWA enabled, push registration/delivery unavailable, sender/public key off, mail non-delivering, support not configured. External member announcements, public property advertising, news polling and checkout remain unavailable/off. Commercial planning schema is not monetization activation.

Owner-approved preparation scope: both portals, registration/SSO, communities including Other/Custom, discussions/events, Marketplace, business/jobs, news, private messages/attachments, in-site notifications, weather, PWA, Web Push, public real estate. Later professional-profile requirements are included in preparation. Paid features and Move to Manitoba deferred; no new portal launch. Legal operator name supplied (see current handoff); monitored support and final policy remain outstanding. No new production migrations, restore, gate changes or feature activation.

## Classification

Implemented = code present; verified = specific automated/private audit evidence; staged = review-only schema or switch off; deferred = not required in current scope; owner-only = requires actual credentials, decision, device, authorized data or explicit approval. A feature may be verified in CI yet staged in production. Historical counts: TODO 39 checked/57 open, finalization 23 checked/102 open, owner checklist 2 checked/27 open at earlier read (checklists contain overlapping and historical items; not completion percentages). Do not mark physical or policy items done based on CI. Existing 18 open issue titles overlap these requirements; do not close without item-specific acceptance or merge stale stacked PRs.

| Requirement crosswalk | Current disposition and evidence | Remaining |
| --- | --- | --- |
| A01–03,A07,A09; ACT-06; QA-05 | Signup/location, central identity, restrictions, protected SSO implemented; approved flags active; automated browser/backend verified | Actual cross-host login/verification/recovery, device, appeal and privacy acceptance |
| A06; POL-01–07,11; OPS-02–05 | Operator identity supplied; policy drafts, mail suppression, support config diagnostics implemented | Owner legal/contact/policy, SMTP/DNS authentication and controlled inbox |
| A08,J04; POL-08–10 | Password-confirmed allowlisted export, privacy intake, impact and read-only erasure plan; no automatic erasure | Bounded combined-schema disposition review verified; owner retention/holds/fulfillment decisions and reviewed execution design still required |
| B10–13,B15; DATA-01–03a | Other/Custom active, hidden until promotion; geographic scope and mirrored URLs tested; source inventory/import preview exists | Authoritative relationship/source curation, no import without approval; real scope acceptance; new portals deferred (B11) |
| C03–10; DEV-07; ACT-08 | Replies, event linkage/series and calendar implemented and private active | Physical acceptance, genuine dated organizer content; optional reactions/reminders deferred |
| D01,D03–05; ACT-13; OPS-13–14 | In-site notifications and preferences active; push implementation staged for delivery | VAPID/consent/revocation, actual device delivery; external announcements/digests separately approved, saved-search alerts retired |
| E02–04,E07,E11; DEV-08; ACT-09–10 | Direct/inquiry messaging, private photo and text attachments and narrow evidence review active | Real keyboard/media/participant tests and retention; PDF/Office/arbitrary files not supported; shared business inbox not selected |
| F01–07; DEV-05–06 | Category-first discovery, gallery, seller flows, sold status, collapsed filters and responsive cleanup verified targeted | Real accessibility and visual acceptance, fix concrete findings; radius and optional extras deferred |
| G01–03; RE-01–07 | Private drafts existing; public lifecycle, agent approvals, consent, history, reports, manual review, photos, renewal and expiry verified in synthetic CI; public switch off | Regulatory review, current schema approval, separate property activation, real devices; historical photo bytes not independently retained; map deferred |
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

Existing production guard deliberately refuses these records and changed index. Test-only transition does not authenticate actual owner or durably consume production receipts. No production activation workflow is introduced. See [professional activation review](PROFESSIONAL_PROFILE_ACTIVATION_REVIEW.md).

## Synthetic acceptance reconciled (not live feature acceptance)

- v0.9.105: bounded aggregate privacy disposition checks current and historical publication, agent, authority audit, policy and report relationships, missing/mismatched references and unavailable/truncated scans. Read-only; no executable erasure, retention clearance or complete evidence authentication.
- v0.9.106: real synthetic login and child SSO, agent and business independent approval, avatar upload, profile privacy, automatic publication/renewal, reports, sold visibility, same-host links, 390/1440 Chromium viewports. Both enabled and populated-disabled phases green on corrected SHA.
- v0.9.107: manual listing approval, offline owner edit and renewed publication, original report evidence retained, owner withdrawal and sold consent revocation while paused.
- v0.9.108: normal PNG fixtures, local previews, cover/order changes, full/thumbnail WebP and lightbox, removal during ordinary synthetic edit, empty-card fallback, public denial when paused while owner private media remains available.
- v0.9.109: ordinary pending report retains reference and original copy through synthetic moderation change; independent resolution precedes renewal, as required by existing guard. Manual renewal stays offline until approved; gallery/profile restored, prior report preserved.
- v0.9.110: controlled Laravel clock advances beyond existing 60-day sale lifetime; ordinary owner advertisement disappears from both browse results, remains in Published owner workspace with expiry label, renews under manual policy and only reappears after independent approval. Historical-clock fixture and corrected result/card assertions, not query echo. Existing populated-disabled checks remain green. No professional registration-clock or real-device acceptance inferred.

Remaining technical coverage is selective: avatar removal, broader media formats and actual device/keyboard/accessibility testing, concurrent transitions and full retention disposition are not established by these browser passes. Do not manufacture real consent, provider or registry verification from synthetic approval.

## Next actions — responsibilities and stop conditions

| Order | Responsibility | Action / required evidence |
| --- | --- | --- |
| 1 | Development / independent reviewer | Review this exact documentation candidate and prior evidence; prioritize review-only production transition design (durable authenticated single-use authorization, exclusive maintenance, exact manifest/history, partial DDL stop and post-transition guard) without applying schema or relaxing the ordinary guard. Address concrete acceptance gaps only. |
| 2 | Owner / policy reviewer | Adopt final legal/privacy/retention/moderation/appeals and erasure fulfillment rules; confirm business-name applicability and actual property advertiser, registration/brokerage, consent and image-rights obligations, including proposed expiry durations. Existing individual operator identity and preliminary choices are not final policy. |
| 3 | Owner / operator / provider | Establish monitored support/privacy inbox and responsibilities, choose approved SMTP sender and DNS verification, approve VAPID and controlled delivery, confirm weather provider acceptance. No credentials in Git or chat; no delivery without approval. |
| 4 | Owner authorizes; operator verifies | Obtain current hPanel quota/503 incident-window evidence, monitoring cadence and accountable recipient; agree isolated current DB/media recovery destination and window, capacity criteria and verified restore. No production transfer or overwrite without permission. |
| 5 | Owner / device testers / development | Real desktop/mobile, Android/iOS PWA, keyboard/accessibility and controlled cross-host identity, media, notification/recovery acceptance; record actual provider results and fix concrete issues. Approve genuine opening content/source rights and specific test-record dispositions. |
| 6 | Independent reviewer then owner | Review exact transition and recovery evidence; separately authorize schema-only change, independently audit, then separately decide feature activation. Final freeze and separate public access, registration and indexing decisions only after required gates pass. |

See [activation review](PROFESSIONAL_PROFILE_ACTIVATION_REVIEW.md), [launch handoff](CURRENT_LAUNCH_HANDOFF.md), [owner checklist](OWNER_LAUNCH_CHECKLIST.md), [policy review](LAUNCH_POLICY_REVIEW.md), [privacy and retention](PRIVACY_RETENTION.md), [operations](LAUNCH_OPERATIONS.md) and [property publication gate](PROPERTY_PUBLICATION_GATE.md) for prerequisites. No new scope or approval implied.

## Owner-only / final acceptance

1. Final privacy/retention/moderation/legal policy, account erasure decisions and real property advertising/registration/brokerage regulatory clearance.
2. Monitored support address, approved SMTP sender and DNS verification; approved push credentials and controlled real-device delivery; weather provider terms/actual acceptance.
3. Fresh hPanel account quota and incident-window evidence, monitoring responsibility; authorized isolated current database/media recovery destination/window and any capacity test.
4. Explicit exact schema-only authorization after review; separate feature activation after independent audit.
5. Real devices, genuine opening content and approved test-record dispositions; final freeze and separate public access, registration and indexing decisions.

No owner action is needed to review this documentation or continue separately scoped read-only development. Owner decisions above remain mandatory before the relevant live actions. Launch is not ready while these mandatory gates remain.
