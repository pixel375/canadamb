# CanadaMB — current launch handoff

**Start here: [Current priority launch checklist](PRIORITY_LAUNCH_CHECKLIST.md).** It tracks verified completions, remaining work, and launch order.

> Current status (2026-12-09 UTC): Both password-protected portals have member profiles and avatars, business verification and realtor applications, portfolio and listing history support, and private property listings and bookmarks. Independently verified on the [private release](https://github.com/pixel375/canadamb/actions/runs/48188900938). Public registration, indexing and property advertising remain off.
>
> Use **Admin → Launch readiness** for the current property preview and delivery configuration. Account email, a monitored support inbox and physical Web Push delivery still require their own acceptance. No live sends are inferred from checking configuration. Backups and restore tests are not release prerequisites; preserve existing archives. Notes below from earlier releases are historical, not current gates or launch authorization.


Status: private prelaunch only. Last independently verified candidate v0.9.77, 28aee79f (audit 145945090569). This document organizes remaining decisions; it is not a launch authorization, final freeze or assertion that the site has no defects. The ordinary guarded workflow continues to reject public switches.

## Owner-approved initial scope — preparation only

Owner approved the following launch scope on 2026-12-05 (Winnipeg), after exact v0.9.77 private verification. This decision is for preparation only, NOT authorization to open public access, enable delivery, publish real property records, change live settings, apply migrations or send external messages.

Included:
- CanadaMB.ca and BrandonMB.ca
- Registration, shared accounts and SSO
- Communities and Other/Custom locations
- Discussions and events
- Marketplace
- Business directory and jobs
- Manitoba and local news
- Private messaging and attachments
- In-site notifications
- Weather
- PWA installation
- Web Push notifications
- Public real estate listings

Deferred:
- Paid advertising and commercial features
- Move to Manitoba section

Public real estate and Web Push are now required launch preparation work, not optional post-launch work. Public property publication/renewal/revocation write paths and authority, registration, brokerage, consent, fair-housing, evidence, dispute and retention review remain outstanding; see PROPERTY_PUBLICATION_GATE.md and RE-01–07. No representation, payment, commission or commercial delivery inferred. Confirm the precise sale/rental advertiser roles and legal obligations before implementing final publication decisions. Web Push requires approved VAPID configuration, explicit opt-in/revocation, eligible recipients, controlled physical-device delivery and operational/privacy acceptance; see OPS-13 and D03. No promotional or broadcast consent inferred. Weather is selected but provider acceptance remains. News is selected but feed polling, source reuse rights and publication decisions remain separate. Retired saved searches and alerts stay off; ordinary bookmarks remain. Bulk imports are not implied by module inclusion. Deferred newcomer publication and paid delivery/checkout remain off even where private planning/schema is present.

Stage 1 scope decision complete. Stage 2 preliminary choices received: individual operator (public name pending), 18+ accounts, sale and rental properties, owners/landlords and registered professionals subject to applicable requirements, owner moderation/privacy, prepare drafts. See LAUNCH_POLICY_DRAFTS.md. Stage 2 final decisions, regulatory clearance and adoption remain pending. Do not store personal home addresses, credentials, or nonpublic identity documents in this public repository. Record only approved public-facing policy details and non-sensitive decision/evidence references.

## Already established — do not repeat without changed conditions

- Exact core CI, integrated two-host browser QA, independent production checks, 31 reviewed schema proposals and separate Other/Custom activation, retained rollback/backup pair.
- Scheduler canary succeeded on v0.9.74, run 47603332229; ongoing monitoring remains separate.
- hPanel account baseline supplied; no saturation in the supplied window. Do not confuse host filesystem capacity with account quota. Recheck at final freeze and investigate reported 503s using incident-window evidence.
- The December 2 owner-approved isolated database restoration before integrated activation was historical evidence; not a fresh recovery of the current retained database and media. No new production-data transfer is authorized.
- Retired searches and match alerts remain off; ordinary bookmarks stay. Public property advertising, real payment checkout, external broadcasts/push and news polling remain unavailable or separately gated.

## Ordered owner handoff — approved preparation scope

| Step | Owner decision or action | Technical follow-up and stop condition |
| --- | --- | --- |
| 1 | **Complete:** owner selected initial scope above, including public real estate, weather and Web Push. | Keep all public opening, property publication, actual delivery, credentials and unapproved providers separately gated. Paid/commercial and newcomer publication deferred. |
| 2 | Supply legal operator identity, monitored support/privacy mailbox and responsible person; review the draft policies, minimum age, retention, moderation/appeals and incident ownership. | Prepare final policy version/acceptance mechanism, contact setup and privacy workflow from approved decisions. Do not open while policy/contact or erasure fulfillment path is inadequate. |
| 3 | Choose SMTP provider, approved branded sender and private credential configuration. | Verify DNS authentication and controlled delivery of verification/reset/recovery; keep secrets out of chat and Git. Do not enable external alerts by implication. |
| 4 | Agree isolated current backup recovery approach and authorized destination; approve a bounded capacity test or document a reviewed alternative. | Rehearse DB and media recovery and validate rollback eligibility; no overwrite of live, no unapproved transfer. Define capacity stop criteria. Establish an accountable uptime/error monitoring recipient and cadence. |
| 5 | Review genuine opening content and identified test record IDs, confirm source permissions and geography; do not require optional bulk imports for free launch. | Prepare time-sensitive items near approved opening; no synthetic public listings or automatic purge. No geography inference from unreviewed official matches. |
| 6 | Real desktop/mobile acceptance on both hosts, controlled accounts, Android PWA/iOS home screen, keyboard and accessibility. | Reuse module acceptance documents; record device, version, expected/observed behavior and pass/fail without private contents. Repair concrete findings and repeat affected tests. |
| 7 | Explicit final candidate freeze and separate approvals for public access, signup and indexing. | Follow the opening rehearsal below; no public opening until a reviewed exact release procedure is implemented and verified. |

Read [OWNER_LAUNCH_CHECKLIST.md](OWNER_LAUNCH_CHECKLIST.md), [LAUNCH_POLICY_REVIEW.md](LAUNCH_POLICY_REVIEW.md), [PRIVACY_RETENTION.md](PRIVACY_RETENTION.md), [LAUNCH_OPERATIONS.md](LAUNCH_OPERATIONS.md) and [LAUNCH_SEO.md](LAUNCH_SEO.md) for detailed evidence and prerequisites.

## Opening rehearsal — non-executable review plan

All transitions are separately authorized, first tested on disposable data, and tied to a reviewed SHA, fresh recovery reference and both-domain verification. Do not edit production env or remove password protection based on this file. The existing private deployment workflow is not a public launch procedure.

| Phase | Preview gate | Public registration | Public indexing | Expected external behavior |
| --- | --- | --- | --- | --- |
| Private candidate | On | Off | Off | Both homepages and sensitive routes gated; robots disallow all; public install metadata only. |
| Public browse | Off | Off | Off | Approved public pages available; registration GET/POST denied; robots disallow all and HTML noindex; account/admin routes still require authorization. |
| Public signup | Off | On | Off | Approved signup and verification flows work; local registration fixes community; signup abuse limits and recovery verified; no indexing. |
| Public indexing | Off | On (if separately approved) | On | Only approved public pages eligible; correct same-host sitemaps/canonical metadata; private/account/admin/profile/filtered pages stay nonindexable or access-controlled. |

The actual launch may omit signup or indexing until separately ready. Test both domains, anonymous/private routes, existing members and local scope, protected media, robots, sitemaps, email delivery and disabled optional features. Verify no accidental mail/push/news delivery. Record gates and exact release after each approved change. On exposure, severe errors, data/authorization regression or unintended external sends, stop opening, restore the approved safe configuration through the reviewed procedure, preserve evidence, and verify both hosts. No automated destructive rollback; database compatibility and rollback approval remain mandatory.

## Deferred scope

Paid ads/checkout and newcomer publication explicitly deferred. New portals, bulk business imports, translations and external digests not selected. Public real estate is included, but regulatory review and independent publication authorization remain mandatory.

## Next execution

Stage 2: owner preliminary policy choices recorded and draft package prepared; review pending legal name/contact, business-name applicability, retention, adult eligibility and classified advertising role. Next complete policy review/approval, then Stage 3 email and support configuration. Then implement only approved prerequisites, with private guards unchanged. Separately reviewed opening procedure and current isolated recovery remain necessary.

## Stage 2 owner revision — 2026-12-05 Winnipeg

Use CanadaMB as service branding, Eugen Dik as individual operator in legal fine print where necessary (business-name registration applicability unresolved); intended support@canadamb.ca not yet verified. Owner rejects default manual property listing review; automatic publication after mandatory checks, admin-selectable manual mode; agent profiles and business ownership claims always independently approved. Sale-only agent intake, current MFSA registration/brokerage and business-email confirmation, ordinary identity/SSO preserved, approved agent card and active/sold privacy, business profile upgrade, ordinary public Marketplace/discussion activity privacy and proper profile editor/avatar. See [implementation roadmap](PROFESSIONAL_PROFILES_PLAN.md). Public property remains disabled until safe publication paths, regulator review and explicit activation. Other policy recommendations not assumed approved.


## Consolidated readiness pass 9a — v0.9.104

See [current reconciliation](CURRENT_READINESS_RECONCILIATION.md). Latest verified candidate at preparation: v0.9.103 773d4b52; CI 47695857483 (416 tests / 13,056 assertions on each DB; native recovery 2 / 141 on each), desktop 47695857544, integrated 47695857552, private deployment 47696702057, independent audit 146231571617, PWA 146231571567, retention 146231661477. Older staged/activation statements are historical; approved existing 31 plus Other/Custom are recorded, eight professional proposals remain unapplied, all seven related switches off; no new authorization. Weather is selected and enabled, provider acceptance separate. Do not count deferred work or repeat prior activation to close historical checkboxes. Next independent pass: read-only privacy disposition and historical reference reconciliation for the combined schema, including unknown/indirect references and evidence holds; no erasure execution. v0.9.104 verification pending.
