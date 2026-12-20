# CanadaMB: current launch handoff

Start with the [priority checklist](PRIORITY_LAUNCH_CHECKLIST.md). This page separates completed work from choices and external acceptance. Preparation is not permission to open either site.

## Verified in private preview

- CanadaMB.ca and BrandonMB.ca remain password-protected. Public signup, indexing and public property advertising remain off. [December 9 exact access audit](https://github.com/pixel375/canadamb/actions/runs/48361323291/job/148509725983).
- Behind the passwords, real registration, email verification, and password recovery are enabled. The owner confirmed recovery worked. The branded SMTP smoke reached the owner's inbox, and both footers show the configured support address. Ordinary activity notification mail is enabled privately; the owner attested actual ordinary activity email receipt (C09).
- Private privacy-request reviews now count each member’s email preferences and delivery records without exposing routing metadata or deleting anything. [Exact private release](https://github.com/pixel375/canadamb/actions/runs/48263423419/job/148163824731).
- Profile photos/privacy, realtor applications/portfolios, business verification, and private property listings/bookmarks are available. Member signup and posted content use the versioned one-time agreement. Real estate posting and renewal use it too, without removing independent professional approval. Listing-specific advertiser messaging is live behind both gates for accounts accepting direct member messages. Private preview is not authorization for public advertising.
- [Live community, privacy and support pages](https://github.com/pixel375/canadamb/actions/runs/48348974507) include rules, moderation appeals and copyright reports. One operator watches the support inbox and aims for an initial response within five business days. This is not a resolution guarantee or a legal deadline.
- Weather uses Winnipeg for CanadaMB guests, account weather choices for signed-in members, and fixed Brandon weather on BrandonMB. The shorter panel and live provider checks are recorded in the priority checklist.
- Chromium coverage includes keyboard navigation, narrow screens, worker updates, offline recovery, and no caching of private account pages. Physical Android/iOS and screen-reader acceptance are distinct. [Installed-app verification](https://github.com/pixel375/canadamb/actions/runs/48253380587).
- Scheduler execution was shown by one [controlled queue canary](https://github.com/pixel375/canadamb/actions/runs/47603332229). Disposable-runner load and SEO tests are evidence for those fixtures, not live capacity, continuous monitoring, or search indexing.

## Decisions and acceptance still needed

| Area | What remains |
| --- | --- |
| Operator and policy | Private policy and user consent are deployed. Before public opening, verify applicable operator mailing/contact disclosure and provider descriptions; decide retention, evidence holds and how to fulfill access/deletion requests. The private request review does not modify member data. |
| Real notification receipt | Owner-attested ordinary activity email receipt recorded in C09. Do not repeat SMTP setup or already-confirmed recovery unless something changes or fails. |
| Web Push and devices | OneSignal credentials saved; the owner confirmed manual test receipt in both portals on .182. The .190 general-member OneSignal rollout is verified live on both portals. Explicit opt-in, new activity receipt, notification click and provider unsubscribe/revocation remain C10 physical acceptance; no owner-only restriction. |
| Public property | Private advertiser contact is live; keep the preview gates. Before separate public approval, confirm Manitoba scope and professional disclosure requirements and review the authority, moderation and takedown procedure. |
| Opening content | Deferred by B13; not a launch prerequisite. No artificial seeding, unauthorized imports or automatic deletion. News remains deferred. |
| Operations and access | B18 exception-only monitoring, B19 no artificial production load, B20 Search Console and B22–B25 conditional opening choices are resolved. C11 actual hosting resource/incident evidence, final acceptance and separate opening execution authorization remain. |

No backup or restore checks are release prerequisites. Preserve existing archives and do not run destructive operations. No approvals, real sends, public indexing, or opening are implied by this handoff.

See [remaining recommendations and owner decisions](LAUNCH_REMAINING_DECISIONS.md) for the focused handoff, without reopening decisions already made.

## Geography source prep

Use separate Statistics Canada geographies so a municipality's total is not misread as a town's population. The [2021 population-centre table](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001101) and [2021 census-subdivision table](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810000201) are authoritative starting points for Manitoba place review. Record year, geography type and official identifier, filter cross-border centres to the Manitoba part, and reconcile coextensive places, communities with multiple geographic records and pre-existing CanadaMB location IDs before preparing rows. Preserve existing names and account preferences; don't turn unreviewed regional municipalities into single community options. Keep the [Statistics Canada attribution and licence terms](https://www.statcan.gc.ca/en/terms-conditions/open-licence). The [first 2026 census counts are scheduled for February 10, 2027](https://www.statcan.gc.ca/en/census/census-engagement/community-supporter/posters/indigenous-communities). No location import is part of this reconciliation and the 2,000+ enhancement remains on the post-checklist backlog.

## Opening rehearsal — non-executable review plan

All transitions are separately authorized, first tested on disposable data, and tied to a reviewed SHA and both-domain verification. Do not edit production env or remove password protection based on this file. The existing private deployment workflow is not a public launch procedure.

| Phase | Preview gate | Public registration | Public indexing | Expected external behavior |
| --- | --- | --- | --- | --- |
| Private candidate | On | Off | Off | Both homepages and sensitive routes gated; robots disallow all; public install metadata only. |
| Public browse | Off | Off | Off | Approved public pages available; public registration GET/POST denied; robots disallow all and HTML noindex; account/admin routes still require authorization. |
| Public signup | Off | On | Off | Approved signup and verification flows work; local registration fixes community; signup abuse limits and recovery verified; no indexing. |
| Public indexing | Off | On (if separately approved) | On | Only approved public pages eligible; correct same-host sitemaps/canonical metadata; private/account/admin/profile/filtered pages stay nonindexable or access-controlled. |

The actual launch may omit signup or indexing until separately ready. Test both domains, anonymous/private routes, existing members and local scope, protected media, robots, sitemaps, email delivery and disabled optional features. Verify no accidental mail/push/news delivery. Record gates and exact release after each approved change. On exposure, severe errors, data/authorization regression or unintended external sends, stop opening, restore the approved safe configuration through the reviewed procedure, preserve evidence, and verify both hosts. No automated destructive rollback; database compatibility and rollback approval remain mandatory.

## Older pull requests: don't lose work or merge duplicates

Reviewed against `5ada8c19`. The open PR count is not the number of missing features.

- [#33 scope browsing](https://github.com/pixel375/canadamb/pull/33) has a direct counterpart in `MarketplaceCategoryNavigationTest`. Home/discovery and desktop navigation in [#31](https://github.com/pixel375/canadamb/pull/31) and [#29](https://github.com/pixel375/canadamb/pull/29) have current dedicated coverage (`HomeDiscoveryNavigationTest` and `DesktopNavigationHotfixTest`); assess remaining visual preferences separately rather than replacing current navigation with the old stack.
- [#27 business changes](https://github.com/pixel375/canadamb/pull/27) overlaps current invitation/independent transfer and reviewed branch-change coverage. [#26 bulk imports](https://github.com/pixel375/canadamb/pull/26) is a source-rights decision, not a requirement for manually approved opening content.
- [#24 events](https://github.com/pixel375/canadamb/pull/24) and [#22 discussions](https://github.com/pixel375/canadamb/pull/22) overlap main's linked-event, local agenda, discussion hub, and account edit/review coverage. Current main also has separate tests for moderation, private messaging/attachments, Marketplace seller flows, and account notification preferences: older [#20](https://github.com/pixel375/canadamb/pull/20), [#18](https://github.com/pixel375/canadamb/pull/18), [#16](https://github.com/pixel375/canadamb/pull/16), and [#14](https://github.com/pixel375/canadamb/pull/14) do not by themselves establish missing release work.

This crosswalk is evidence of overlapping behavior, not patch equivalence or authorization to close the PRs. Port a specific, reproduced gap from current main only; do not merge a legacy stack.

## Deferred and historical

Paid ads/checkout, newcomer publication, new portals, translations, and bulk imports are outside the active release checklist. News is deferred as described above. For the original Stage 2 preferences and older engineering evidence, see the [previous handoff](https://github.com/pixel375/canadamb/blob/5ada8c19cdb1b17f32d6f40ff8aa41e47100eb27/docs/CURRENT_LAUNCH_HANDOFF.md#stage-2-owner-revision--2026-12-05-winnipeg) and the [launch policy draft](LAUNCH_POLICY_DRAFTS.md). Those records are not current configuration or launch authorization.


## December 13 current ordered acceptance checkpoint

Historical .185 checkpoint (superseded by .190 below): exact 2dd6c37cdaac074f0da6061374b682c1434d874f. Backend 49071891012 passed 442 formatted PHP files and 486 tests / 14,923 assertions on each database. Desktop 49071891029, integrated 49071891048 and actual guarded deployment 49072588506 attempt 2 passed; independent DB audit 150960134108 verified both 403 gates at 06:20:48 UTC, PWA audit 150952872291 passed both dedicated OneSignal workers. Scheduler log age was 39 seconds, not proof of individual job execution. Scheduled private monitor 49093657606 completed; receipt is not proof of healthy observations or hPanel quota. [Master execution register #35](https://github.com/pixel375/canadamb/issues/35) controls acceptance.

Owner-attested C05 cross-domain login/logout, C09 ordinary activity email and C16 branding/icon approval are complete. C10 partial: manual OneSignal receipt both apps confirmed; automatic delivery, notification click and revocation need actual tests. Use Turn on Notifications on each portal's Messages or Notifications page, generate a new incoming message/eligible activity, verify receipt and destination, turn notifications off and verify subsequent activity is not sent. No dashboard broadcasts. Provider acceptance or synthetic QA cannot close physical acceptance. Owner explicitly authorized all eligible subscribed members behind the private gates.

Outstanding engineering A08 hosting triage, A28 intermittent 503 root cause (C11 actual hPanel evidence), A34 scheduled news near launch, and A37 final exact-candidate freeze/regression. No schedule or publication for news yet. Owner decisions complete (26/26); genuine opening content deferred. Remaining physical device, accessibility, mobile, provider/legal, resource and final visual checks remain as listed in #35. No public opening, signup or indexing without separate authorization.

## Current verified baseline: v0.9.190

Exact 34efabaf4dd05d42c94466c66a6dcecb2699fef4, backend 49099760749 (487 tests / 15,006 assertions per DB), desktop 49099760780 (including managed push browser regression), integrated 49099760747, actual guarded deployment 49100264096 and independent DB/PWA audits green. Both credentials configured, member sending enabled, legacy sender disabled, gates intact. Food implementation .191 pending exact verification and category-only deployment. See #35 for the complete three-group checklist; C15 deferred and not a seeding prerequisite. No public activation.

## v0.9.191 receipt and v0.9.192 cleanup

Exact .191 64b51d5966e93129376ed80d071095ced7da4dbf CI 49119486689/49119486650/49119486663 green (489 tests / 15,036 assertions per engine); actual private deployment 49120079750 attempt 2 and independent audits 151104052308/151104052190 green, both gates intact. Food category live. .192 improves OneSignal API lookup authentication, dedicated worker scope, ownership-status handling and diagnostic separation. No news or public launch change; .192 exact CI and deployment now verified (see current receipt below).

## Current verified baseline — v0.9.192 (December 13)

Exact c911fc6fd10de5c1ede33946670112b80e61d104; backend 49125448146 (445 formatted PHP files; 489 tests / 15,062 assertions on each engine), desktop 49125448130, integrated 49125448144, actual deployment 49126395308 attempt 1, independent database 151123561517 and PWA 151123561470 all passed. Exact live SHA and both HTTP 403 gates confirmed at 15:29 UTC. Both OneSignal apps configured and general member delivery enabled; snapshot one registered CanadaMB device, zero BrandonMB devices, no accepted/failed states on current rows. No physical receipt inferred. No staged blockers or operational warnings reported. A42/A43/A44 implementation complete; C10 remains actual receipt/click/opt-out acceptance. No news change or public opening.

v0.9.193 adds bounded transport-only retries to private deployment intake and read-only 503 diagnostics, with disposable CI regression. Activation is not automatically retried; remote nontransport failures stop. Final integrated freeze A37 remains open until final acceptance. A08/A28 still require actual hosting quota/incident-window evidence C11; SSH timeouts are not proof of the cause of HTTP 503.

## v0.9.195 website polish batch

Verified baseline .194 f1109c0c0b1a7f498af27400229ef0004b5864f2: backend 49205310061, desktop 49205310103, integrated 49205310062, actual deployment 49205961033 and monitoring 49207539299 passed. .195 keeps active searches visible on Marketplace, Jobs, Business directory, Real Estate and Messages, shows filter counts, expands advanced filters when selected, preserves default collapsed unfiltered behavior, and improves push toggle accessibility and enrollment confirmation. Re-enrollment preserves pending notifications and cursor high-water marks, device removal uses consistent user lock, and message-only notifications open Messages rather than Notifications. Generic payloads remain unchanged. Tests cover re-enrollment and correct destination, visible active filters and narrow-screen overflow. No news, migration, public gate or deferred-feature change. Exact .195 CI and deployment pending; physical acceptance remains separate.


### v0.9.196 — active-filter regression correction (CI pending)

The .195 exact-main backend run 49208981273 failed 22 tests; both browser runs 49208981258 and 49208981295 failed on Business directory HTTP 500. Use block-form Blade calculations before rendering, retain the intended active search disclosure, make non-default Marketplace sort visible, add clear links to Business and Jobs, and align the mobile regression with the new intended behavior on both portals. No production deployment or acceptance is claimed until exact-main checks and the guarded release pass. News, public access and all unrelated flags remain unchanged.

### v0.9.197 — filter disclosure acceptance alignment (CI pending)

The .196 backend (49210211664) and integrated browser (49210211693) succeeded. Desktop browser 49210211731 failed an obsolete expectation that applied advanced filters remain collapsed. Scope automatic advanced expansion to Marketplace, Business, Jobs and Real Estate; preserve the prior disclosure behavior for News and account/admin forms. Desktop regression now verifies actual active category and advanced values, visibility, manual collapse/reopen, and preserved News behavior. No production release is claimed pending exact-main checks.

### v0.9.198 — distinct search recovery controls (CI pending)

Exact .197 backend 49211489009 and Other Rural browser 49211488976 passed; desktop/authenticated browser 49211488975 failed because Business/Jobs sidebar and empty-result reset links shared the same accessible name. Sidebar now uses Reset filters, shown only when resettable filters exist, while empty results retain Clear search filters. Regression exercises both links, their identical scoped destination and actual reset navigation. .197 automatic deploy coordinator completed but no actual .197 release was established. Keep A45 open until exact green checks and guarded deployment are verified.

### v0.9.199 — inbox search and recovery acceptance (CI pending)

Exact .198 backend 49214710099 and Other Rural browser 49214710036 passed; desktop/authenticated portions passed before staged browser QA 49214710012 stopped at an obsolete active-inbox collapse assertion. Preserve expanded active inbox filters, distinguish default recent sort from actual search criteria, and offer a clear empty-result recovery that retains unread/archive context. Staged Chromium now tests default, active and cleared inbox searches plus manual disclosure toggling; backend checks both hosts. A45 remains open pending exact CI and guarded live release. No flags, access gates, data, or news changes.

### v0.9.200 — member workspace and editor navigation (CI pending)

.199 exact main ffc814eb8b13a0e1650ebb3c9cb3909f84991b68: all three CI runs 49357526875/49357526916/49357526981 and actual guarded deployment 49359092283 succeeded; independent database/access 151910817631 and PWA/access 151910817770 succeeded. A45 complete. Next implementation A46: group existing dashboard shortcuts, add keyboard-focusable same-document section links for Settings and Marketplace/property/business/job editors, make active owner inventory filters visible (including seller advanced fields), move existing authorized job-management link into business overview, add scoped return links, mobile touch styling and both-host/Chromium checks. No changes to authorization, moderation, data, gates or news. Exact CI/deployment pending.

### v0.9.201 — saved content and search management (CI pending)

.200 exact main a1ccb4d22c5e6833c5803ee1e4142bfbaafdc3b2: all three CI checks and deployment 49375057280 passed, independent PWA/gates 151967611802 and DB/gates 151967612654 passed. A46 complete. A47 introduces server-rendered saved listing/job/followed-discussion search disclosures with active counts, current saved navigation including followed discussions, scoped search management links, clearer filter summary and empty-result recovery, available property navigation and dashboard shortcut, unavailable bookmark anchors without changing privacy/cleanup semantics. Regression extends both-host server rendering and Chromium flows. No flags, moderation, database changes, news or gate changes. Exact CI/deploy pending.

### v0.9.202 — saved filter text compatibility (CI pending)

.201 desktop/staged browser 49378829066 and Other Rural 49378829109 passed. Backend 49378829076 stopped at SQLite with 492 tests, 15,029 assertions and six failures, all on contiguous saved-filter label/value assertions across jobs, Marketplace and real estate. Remove only the newly introduced inline strong markup splitting the label/value string, preserve chip styling, empty-value handling, zero values and all saved-content behavior. Existing regression assertions retained unchanged. No flag, data, gate or news changes. A47 pending exact verification and guarded deployment; last verified live .200 a1ccb4d22c5e6833c5803ee1e4142bfbaafdc3b2.

### v0.9.203 — community workspace and event composer usability (CI pending)

.202 exact main 8d6384de2a7f4c6fecc90f4e7bbaeb767ce5409b: backend 49379947191, desktop/staged 49379947045, integrated 49379947091 and actual deployment 49381188377 passed; independent PWA/gates 151989913115 and DB/gates 151989913191 passed. A47 complete. A48 adds conditional community workspace navigation, expanded active discussion/reply/event inventory and reply notification filters, contextual empty states, accessible card headings, fragment navigation on discussion and event create/edit forms including event-only composer, separate destructive reply control, and both-host/browser coverage. No changes to posting policy, permissions, event scheduling behavior, schema, flags, gates or news. Exact CI and private rollout pending.

### v0.9.204 — public detail discovery and private account tools (CI pending)

.203 exact main 49747a1688175bf3d59d682b6ae6ba320991e3c1: all three CI green. Initial deployment 49408141582 failed on SSH intake, attempt 2 successful with independent DB/access 152195646085 and PWA/access 152195646226; no hosting config changes. A48 complete. A49 adds conditional detail navigation for Marketplace/business/jobs/property, clearer saved-job/property return paths, card-level price negotiation/deadline/property size, appropriate gallery labels, message/claim character counts, report filters and empty recovery, privacy/export section navigation, overflow protections and regression coverage. Existing authorization, contact gates, property redaction, policy, schema and feature flags unchanged. Exact CI and private deployment pending.

### v0.9.205 — administration review and discovery (CI pending)

.204 exact main 84dd37b5c69e799424fcda740092c221d4fac9d0: backend 49448365695, desktop/staged 49448365712, integrated 49448365665 and actual deployment 49449607352 green, independent PWA/access 152225379169 and DB/access 152225379228 passed. A49 complete. A50 extends server-rendered active filters across review, member, portal, business, audit and privacy queues, counts and recovery links, accessible review and overview shortcuts, advisory selection count and explicit clear control for Marketplace/job batch review. Existing review permissions, self-review exclusions, version checks, confirmations and server batch limits unchanged. No news, schema, feature flag, gate or hosting changes. Exact CI and guarded deployment pending.

### v0.9.206 — administration queue responsive correction (CI pending)

.205 backend 49451997997 and integrated 49451997935 passed. Desktop/staged 49451997985 failed Chromium at 768px on expanded Marketplace moderation filters: the grid and flex form exceeded the available admin content column. Use a zero-minimum grid track and responsive form columns with bounded input/select widths, keeping active filters open and all server review semantics intact. No test relaxation, no schema, flags, news, access or hosting changes. A50 remains open; last verified live .204. Exact fresh CI and guarded deployment pending.

### v0.9.207 — business management workspaces (CI pending)

.206 exact b38cc3a00146176fd4392f58e8ac529d8de18874 passed backend 49455445379, desktop/staged 49455445373 and integrated 49455445358; guarded deploy 49456278581 attempt 2 passed with independent PWA/access 152312795101 and DB/access 152312795225. A50 complete. A51 adds conditional business account navigation, independent profile/claim filters and reset paths, access/dispute filtering, team/branch/media section shortcuts, targeted branch validation recovery, media status/selection, verification context, update filtering, advisory owner batch-selection controls, character counts and regression coverage. Existing ownership rules, permissions, passwords, policy, publication, schema, feature flags, gates and news unchanged. Exact CI and guarded deployment pending.

### v0.9.208 — business verification status correction (CI pending)

.207 backend 49546912012 and desktop/staged 49546912021 passed; integrated 49546912131 failed at professional-profiles.cjs:260 because the pending badge was included in the exact verification status text. Keep pending and verified badges visually distinct from their existing status paragraphs; preserve the original lifecycle test and all verification behavior. .207 guarded deployment 49548572522 was already in progress when the integrated failure was inspected. A51 stays open pending all exact .208 CI and private deployment/audits; no authorization, policy, schema, flags, gates or news changes.

### v0.9.209 — member account and professional profile usability (CI pending)

.208 exact df25b6328b7a1febee10877036bb99a0ec1e2688 passed backend 49549520959, desktop/staged 49549521014 and integrated 49549521031; deployment 49550685262 attempt 2 passed, independent PWA/access 152604986100 and DB/access 152604986122 successful. A51 complete. A52 adds conditional visible member-profile shortcuts, active listing filters, profile editing feedback, agent application navigation, validated return status for agent review, notification preferences navigation, account privacy and data export cross-links, privacy request retry selection and backend/browser regression. Tighten automatic dispatcher and independent prebuild exact-CI guard to require all three existing push checks on every release, addressing .207 integrated failure escaping ordinary guard. Existing feature-manifest validation, migration gates, SSH and access safeguards remain unchanged. No policy wording, flags, schema, news or hosting changes. Exact CI and guarded deployment pending.

### v0.9.210 — mobile notifications layout correction (CI pending)

.209 backend 49565808635 and integrated 49565808716 passed; desktop 49565808490 failed at 320px on notifications hub overflow. New all-three-CI automatic gate held .209: no actual deploy was dispatched. Allow wrapping of long inline notification preference links and constrain expanded preference content; extend Chromium checks at all five existing widths to exercise expanded preferences and report overflowing elements. No test relaxation, schema, policy, flags, gate weakening, hosting or news changes. Last verified live .208. A52 remains open pending exact fresh CI, guarded deployment and independent audits.

### v0.9.211 — owner-requested bounded SSH tolerance (CI pending)

.210 all three exact CI passed; deployment 49573296146 activated successfully and independent PWA/access passed, but independent DB/exact-SHA audit timed out twice (attempt 2 job 152662222304, exit 255). Owner requested longer SSH waits/retries. Increase connect timeout from 20 to 45 seconds, six rather than three outer attempts for idempotent intake and read-only audit/503 diagnostic, linear 10–50 second backoff (up to about seven minutes of transport waiting), audit/deploy/diagnostic job limits 18/45/15 minutes. SCP and activation use three OpenSSH connection-establishment attempts, not remote-command replay. Preserve pinned host key, identity, exact three-CI release guard, migrations/feature checks, remote validation failures, independent audits and both gates. No hosting configuration or data changes. .210 activated but independent exact audit unresolved; A52 pending, A53 deferred until corrected release verified. Exact .211 CI and rollout pending.

### v0.9.212 — SSH retry regression correction (CI pending)

.211 desktop 49579333529, integrated 49579333553 and read-only diagnostic 49579333577 passed; backend 49579333564 failed because the existing disposable SSH fixture hardcoded the previous three-attempt loop. Update fixture for six attempts, test final-attempt success/exhaustion, nontransport failure and 10–50 second backoff; include independent read-only postdeploy audit loop with disposable input and no network calls. No changes to actual .211 retry policy or deployment safeguards. .210 remains verified live; .212 exact CI and rollout pending.

### v0.9.213 — queue return context (CI pending)

.212 exact de6e6a31c993645b62fe19cdf1335599f8a0da2a all CI and private deployment 49584544466 attempt 1 passed, independent DB/access 152695839610 and PWA/access 152695839558 successful. A54 complete. A53 preserves validated Marketplace moderation/report filters and unaffected pagination on action, resets affected paginator, links to the affected queue; preserves report filters in listing status/search/reset; preserves owner business update filters on revision/withdrawal, resets changed results to page one, keeps portal scope. Shared allowlisted return-filter support and hidden field component, regression coverage for literal zero, malformed filters, untrusted redirect keys and unrelated queue pagination. No authorization, review policy, data, schema, feature or gate changes. Exact CI and guarded rollout pending.

### v0.9.214 — synchronize browser attachment validation check (CI pending)

.213 backend 49588984828 and desktop 49588986086 passed; integrated 49588985028 failed on the second viewport's empty message required-state assertion in otherwise unchanged messaging code. Server-rendered attachment-enabled composer initially omits required; app.js initializes native validation. The test can sample before initialization. Wait up to five seconds for the original required/valueMissing predicate, then retain the exact assertion and all attachment-selection/clear checks; no production messaging behavior or backend validation changed. This is a timing hypothesis, not a proven functional diagnosis until CI passes. Three-check guard correctly held .213. Exact .214 CI and guarded deployment pending; .212 last verified live.

### v0.9.215 — business management queue continuity (CI pending)

.214 exact 0ac31f0dda606eac92d676d306c9ce10a463f52e all three CI and guarded rollout 49593444666 passed, independent DB/access 152727648182 and PWA/access 152727648162 green. A55 extends allowlisted return filters to branch/contact withdrawals and reviews, access response/cancel, dispute withdrawals/reviews and media moderation; adds owner media status/type/reference filtering, active filter disclosure, history anchors and counts. Reset changed page, keep portal browsing context on owner redirects, preserve decision authorization, credentials, exact versions and transactional behavior. Test tampering, valid fixed destinations, hidden inputs and matching media. No migrations, feature flags, gates, news or policy changes. Exact .215 CI and guarded deployment pending.

### v0.9.216 — controller formatting correction (CI pending)

.215 backend 49597937541 stopped at Pint: five missing method-separation blank lines across four controllers. Apply exact Pint-reported whitespace corrections only; no changes to filter or authorization behavior. Fresh exact CI and guarded deployment pending; .214 remains last verified live.

### v0.9.217 — scope media browser QA to upload and filter forms (CI pending)

.216 backend 49598484952 and integrated 49598484627 passed; desktop/staged 49598484955 failed because the new history filter adds a second kind selector. Scope upload interactions to the upload form; exercise the separate history filter, reference selection and retained withdrawal context. Preserve existing image approval/privacy checks. No production implementation or policy changes. Exact fresh CI and rollout pending; .214 last verified live.

### v0.9.218 — media disclosure QA and property discovery consistency (CI pending)

.217 backend 49602764096 and integrated 49602764071 passed; desktop 49602764204 timed out locating hidden role inside collapsed media filter. Locate actual details via reference input, open summary, then exercise form and original assertion. Owner reported Real Estate coming soon. .214 independent audit 152727648182 confirms private property preview/bookmarks enabled both portals and public advertising off; home and Marketplace had hardcoded coming-soon labels and header search used public flag instead of guarded effective availability. Align display with PublicProperties::enabled; explain private preview and keep public advertising disabled, preserve gates/authorization and publication rules. Two-host disposable password-gated discovery test. No migrations, flags, listing creation, or public opening. Exact CI and rollout pending.

### v0.9.219 — correct literal Blade text and schema-aware preview regression (CI pending)

.218 backend 49606579110 failed at new preview homepage assertion; rendered HTML explicitly contained literal `land@if(...) ... @endif` because Blade directive immediately followed a word. Desktop 49606578541 reported homepage overflow at 768; literal long token is a plausible cause, not yet verified. Replace conditional with escaped Blade expression. Move two-host preview acceptance test to PropertyPublicationProvenanceTest, whose disposable migration setup installs the reviewed publication snapshot schema required by PublicProperties::enabled. Retain gate/noindex assertions. Add overflow diagnostic to original unchanged width assertion. No flag, data, policy, migration or gate changes. .214 last verified live; fresh exact CI and rollout pending.

### v0.9.220 — remaining review queue and member history continuity (CI pending)

.219 de6acbf21004245c57ec05952c36c99105d01442 all three CI and guarded deployment 49609295288 passed, independent DB/access 152783836701 and PWA/access 152783836711 green; A55 closed. A56 adds reference/business-ID filters, matching counts, disclosures and allowlisted return context to eligible ownership transfers and independent verification applications. Member privacy history gains reference filter, matching count and validated withdrawal return with history anchor; business verification submit/withdraw retains temporary portal browsing scope. Existing eligibility, password, version, consent, privacy and transaction constraints unchanged. Expanded three feature suites for filter isolation, tampering and fixed redirect paths. No schema, flags, policy, deferred news or public access changes. Fresh exact CI and guarded deployment pending.


## December 15 — v0.9.221 external PWA audit transport correction

v0.9.220 c9cc103fe1604941b180da7dc15d8a67b5045ac3 passed backend 49616319409, desktop 49616319903 and integrated 49616319722. Guarded deployment 49617541295 updated production successfully; independent database/access job 152813098434 confirmed exact live SHA, both HTTP 403 gates, private property preview, no migration blockers or queue backlog. Independent PWA audit attempts 1 and 2 (152813098329 and 152858346410) failed on the initial CanadaMB manifest request with curl exit 28, not a returned HTTP status or content mismatch. Root cause unknown. v0.9.221 adds bounded transport-only retries to all public PWA/private route probes and offline fixtures in normal backend CI; HTTP status, header, manifest, icon, worker and robots checks remain strict. No gates, data, flags or migration changes. Pending exact CI and guarded deployment/audit.

### v0.9.222 — owner-directed independent review queue bulk pass

.221 b138e4e2c4b8ef24526835c9ead181a906130e45 all three exact CI, monitor 49633125240 and guarded deployment 49634657938 green; independent database/access 152874764243 and PWA/access 152874764479 passed. A56/A57 closed by evidence. Owner Dec 15 directs defer outstanding manual acceptance (not passed) and automatically approve routine engineering changes, in larger batches; retain private gates, required automated verification and distinct public launch/external actions authorization. A58 adds agent name/brokerage/registration and account reference search, status counts, custom-community name/reference search, job/property exact reference filters, validated fixed return paths and pagination context on review. Existing review eligibility, independent registry/email/authority checks, action versions, explicit member and administrator decisions, publication and access gates unchanged. No schema, policy, news, data import or feature activation changes. Four expanded regression suites. Pending exact CI and guarded rollout.

### v0.9.223 — custom community browser regression correction

.222 fd6e8ab637e9ccf9ad35d0c8118c0f645b8201f7 backend 49639933339 and desktop 49639933361 passed; integrated 49639933913 failed in the custom community card because the new suggestion reference and existing distinct-member count were combined in one text element, so the exact `1 member` locator no longer matched. Separate the two inline spans, retain exact count assertion, and extend browser coverage to actual name search, matching totals, reference rendering and search context after promotion. Existing promotion, location identity, authorization, policy and feature gates unchanged. Guarded deployment correctly held .222; .221 last verified live. Fresh exact CI and guarded rollout pending.

### v0.9.224 — targeted dependency security resolution (pending lock update)

.223 40ed925e42527a5f597c4cc0cedfb86ea2845e3c desktop 49682751548 and integrated 49682751623 passed, including the corrected community browser flow. Backend 49682751550 job 153036117644 stopped before tests at composer audit: vlucas/phpdotenv v5.8.0 is affected by PKSA-z26z-pvg7-6wn1 and PKSA-w814-cy5q-nwjc (excessive CPU time for multiline values and nested variable references; fixed in 5.8.1). Existing read-only resolver now targets ^5.8.1 with minimal changes, no scripts/plugins/install, strict validation, audit, metadata delta and lock artifact. No advisory exemptions or weakened checks. The lockfile is not yet changed; apply only the reviewed resolver result in a subsequent commit. .221 remains last verified live. No public access, migration or feature changes.

### v0.9.225 — apply resolved phpdotenv patch

.224 de546a18cba5a641cf8516e7f3e9ff090d3da243 targeted resolver 49693709430 / 153073570610 passed strict validation and security audit with one update, no installs/removals: vlucas/phpdotenv v5.8.0 to v5.8.1, upstream reference ba37876e98122ca15151247ce1187d20ee8bf4e0. Both browser runs 49693709462 and 49693709402 passed; backend on old lock 49693709399 failed. Apply exact emitted package metadata only, root metadata and all other packages unchanged; resolver SHA256 08bc268f66c3ec456e5e9cc74f533dabe51d36776e0f12479a829eb81baac1c6. Fresh exact CI and guarded rollout pending. No root constraint changes, audit exemptions, migrations, flags, policy or public opening. .221 last verified live.

### v0.9.226 — exact review record discovery and report navigation (CI pending)

.225 exact `5e5e7cf3d3a9ad693952eb0ab968f6554a25a1ba`: backend 49720859401 (446 formatted files; 495 tests / 15,424 assertions on each database; Composer and npm audits clean), desktop 49720859414, integrated 49720859358 and locked dependency review 49720859378 passed. Actual guarded deployment 49722039892 and independent database/access 153173431600 and PWA/access 153173431659 passed; both HTTP 403 gates intact. A58 complete.

A59 adds type-scoped exact reference filters, visible references and allowlisted action return context to community moderation (discussions, replies, events) and business review (profiles, claims, updates, import history). Related content report links lead to the exact existing community/job/member/business review record, and eligible network reviewer queues link back to related reports. Business history remains read-only; report resolution and content decisions remain separate. Local moderators retain their existing community/self-review restrictions and cannot access reports. Private message evidence stays individually audited and never receives a queue shortcut. Expanded three feature suites and integrated browser navigation and tablet overflow checks. No schema, policy, feature, publication, hosting, external send, data import, news or public-access changes. Fresh exact CI and guarded private deployment pending.

### v0.9.227 — exact redirect assertion correction (CI pending)

.226 exact `8b5f12511fe224454d6157abd2509a7cc240cde9` desktop 49727868466 and integrated 49727868388 passed. Backend 49727868398 job 153186630694 passed dependency audit and Pint, then SQLite reported 495 tests / 15,315 assertions with one failure in the verified ownership claim test: validated URL parameters had the expected values but were serialized as q, kind, reference, updates_page (rather than q, updates_page, kind, reference). Correct only the exact assertion to match the observed deterministic order, retaining all parameter and fragment checks. No production application behavior, security guard, policy, schema, flags, news or access changes. No actual .226 deployment was dispatched. Last independently verified live .225. A59 remains open until fresh exact CI and actual deployment/audits pass.

### v0.9.228 — newly disclosed Symfony security patch resolution (CI pending)

.227 exact `baafacac30a532518ce6a9eb1d523050d4f450f2`: desktop 49792880732 and integrated 49792880920 passed. Backend 49792880724 job 153404705039 stopped before PHPUnit at composer audit: 34 newly published advisories affecting eight Symfony packages (error-handler, http-foundation, http-kernel, mailer, mime, psr-http-message-bridge, routing, serializer). Their locked 7.4 patch releases are below the audit's 7.4.27 fixed boundary. Target only these eight packages on the existing compatible 7.4 line using the existing minimal-change, no-install, no-script, no-plugin read-only Actions resolver; require strict validation and clean audit before reviewing the exact emitted metadata. No advisory exemptions, root constraint changes, application changes, or migration, policy, access, flags or news changes. Lockfile not changed by this resolver commit. No actual .227 deployment; last independently verified live .225. A59 remains open.

### v0.9.229 — apply exact resolved Symfony security patches (CI pending)

.228 `d3d6dda404c3c6db9685ef67dc15d5124936c6d8` targeted resolver 49838743714 / 153566230663 passed strict validation and audit. Exactly eight locked packages upgraded to v7.4.27: symfony/error-handler, http-foundation, http-kernel, mailer, mime, psr-http-message-bridge, routing and serializer. Zero installs/removals; no other package or root lock metadata changed. Resolved lock file SHA-256 `ed2b59bb58013462aec116805162f61f029780c616169826304bd3fef4c9cd94`, reproduced exactly byte-for-byte from Actions metadata before committing. Fresh complete backend and browser suites, normal exact-private deployment, and independent audits are required before A59 closes. No change to application behavior, audit rules, root constraints, migration, flags, policy, news or access. Last independently verified live .225.

### v0.9.230 — member workspace context and private property draft reference discovery (CI pending)

.229 `2163350b5b2aecd3712ff30d0ce3b496544563df` exact backend 49838989333 (495 tests / 15,506 assertions on each database; clean Composer/npm), desktop 49838989054, integrated 49838990190 and locked dependency review 49838989215 passed. Guarded deploy 49840320336 first attempt SSH reset after activation; read-only 154029566643 confirmed exact active SHA with no pause or maintenance marker, connectivity 154029791288 confirmed both password gates. Attempt 3 exact-active verification and PWA audit passed; independent database audit timed out on six SSH connections, then attempt 4 job 154228122723 passed exact SHA, readiness and both external gates. A59 closed. No reactivation or gate changes. Transport root cause remains unknown.

A60 retains allowlisted search/category/status/reference/sort context when editing or withdrawing a member's discussion or reply; public reply return continues to derive the original discussion and page from the owned record. Exact references are visible in the member workspaces. Private draft index gains exact owner-scoped property reference filtering, visible card references and validated return context through the existing draft lifecycle. Expanded existing disposable database lifecycle tests for matching counts, filter validation, tampering, reload/back and mutation return. No authorization, policy, feature, schema, news, data import, or access changes. Fresh exact CI and guarded private rollout pending.

### v0.9.231 — targeted Guzzle security resolution (lock update pending)

.230 backend 50031807454 job 154231252486 stopped at Composer audit before tests: guzzlehttp/guzzle 8.6.4 affected by high-severity PKSA-m2sm-vwsc-j9wy (GHSA-jxpx-53gf-mvvw), reported December 17; fixed 8.x boundary 8.8.1. Existing read-only resolver targets only the compatible 8.8 security patch line with minimal changes, no application installation, scripts or plugins; require strict validation and clean audit, inspect exact delta and lock checksum before applying. Root constraints and security checks unchanged. .230 browser runs still pending at last observation; A60 remains open. No deployment or changes to policy, data, gates or flags. .229 last fully verified live.

### v0.9.232 — required Guzzle companion dependency and dashboard directive correction (pending verification)

.231 resolver 50032096476 job 154232230014 explicitly requires guzzlehttp/psr7 ^3.6.2 for Guzzle 8.8.1; current 3.6.1 is locked. Add only the compatible 3.6.2 patch line to the targeted resolver; do not allow broad dependency changes. .230 desktop browser 50031807435 failed at opening the private discussion dashboard. Two newly introduced inline withdrawal forms contained adjacent Blade directives (@csrf followed immediately by @foreach); add the required separator in both. Preserve existing browser assertion and include response status for future diagnosis. Exact corrected CI required; no claim yet that the separator was the sole cause. No gate, policy, migration or activation changes. Last fully verified live .229.

### v0.9.233 — apply exact reviewed Guzzle/PSR-7 lock update (CI pending)

.232 `a0159d1c5316217f05c7feef6419f382cc490bf2` resolver 50032412204 job 154233306048 passed strict Composer validation and clean audit. Exactly two compatible packages updated, no installs/removals: guzzlehttp/guzzle 8.6.4 to 8.8.1 (fbc5dc33a2e3acbac915b72caa9a61340c4103e4) and guzzlehttp/psr7 3.6.1 to 3.6.2 (508025c8526a1b38b6a00e2323e574aeab168e48). Exact lock checksum `1a242c244c3d09d633289c19a9a86b8ad6c535828f7de5de95f44c64b3ec60e0` reproduced from emitted metadata; all other packages and root metadata unchanged. Fresh full backend, browser and guarded rollout required. No audit exemptions or root constraint change. A60 remains open; .229 last fully verified live.

### v0.9.234 — bounded GET filter recovery across newer workspaces (CI pending)

.233 `d5218cd8c1641bb5efc36ec44dbca49c32709cf5` exact CI 50032590838 (495 tests / 15,545 assertions per database, clean Composer/npm and Pint), desktop 50032590773, integrated 50032590780, dependency review 50032590891 and guarded deploy 50033597451 all passed; receipt 154237617125, independent PWA/access 154245418158 and DB/access 154245418224 confirm both gates, private property preview and current scheduler. A60 closed.

A61 covers missing HTML GET validation recovery for member profile inventory, participant conversation filters, agent and business verification queues, admin dashboard/media inventory and owner media/private advertising history. Known owned editor/history URLs recover invalid optional return-filter contexts to the same path. Preserve a valid explicit temporary browsing community (including all Manitoba); never preserve an unrecognized browse value. Fixed internal paths, normal 404/403 and JSON 422 behavior retained; no reinterpretation of malformed cursor tokens. Bound the listing paginator when enhanced profiles are off but public Marketplace inventory is still enabled. Expanded eight existing disposable feature suites for malformed scalar/array filters, invalid context, private ownership and portal scope. No schema, policies, flags, news, commercial activation or public access changes. Fresh exact CI and guarded rollout pending.

### v0.9.235 — private property workspace browsing continuity (CI pending)

.234 exact main/live `69e0091be53f94ba72c34a82d57a6beb1d941ac1`: backend 50052634813 passed 495 tests / 15,626 assertions per database, desktop 50052634881 and integrated 50052635345 passed. Guarded update 50053686672 attempt 1 failed pre-upload on SSH; attempt 2 job 154315028018 activated and verified exact SHA, both HTTP 403 gates and independent PWA/access 154323259035 passed. Independent DB/access attempt 2 failed six SSH connections (exit 255), retry of only that audit job 154410882407 independently confirmed exact active SHA, both HTTP 403 gates and scheduler log age 46 seconds at 15:06:55 UTC on December 17. All four jobs now green; A61 closed. Transport failures are intermittent, root cause not established.

A62 preserves the explicit temporary browsing scope (including all Manitoba) separately from the draft's actual location and numeric owner workspace location filter. Account shortcut, real estate workspaces, filter navigation, pagination, create/duplicate/edit actions and owner private review/batch/archive redirects retain scope; validated return filters remain independent. Existing publication/sold transitions preserve browse context without changing their authorization, consent, flags or publication behavior. Invalid optional composer return context recovers a valid explicit legacy location selection. Regression covers distinct actual/remembered/browsed community, explicit all, private status transitions, local fixed authority, and form/return/pagination links on disposable data. No schema changes, data migration, news, paid advertising, gate changes or public opening. Exact CI and guarded rollout pending.

### v0.9.236 — continuity through account settings, privacy and agent profiles (CI pending)

.235 originally `8e28ff486969f28cb9df8809aebe24001abe501b`, failed backend Pint and validation-path browser stages after the Marketplace condition was accidentally removed from SearchRecovery. One-line correction `af370e1d7bbf4b00d3cb544bdc68b8aba069a224` restored it; tests unchanged. Exact backend 50085978451 passed 496 tests / 15,672 assertions per database, Pint 446 files and clean dependency audits; browser desktop 50085977229 and integrated 50085977345 passed. Deployment 50087267555 all four jobs succeeded: update 154423933518, PWA/access 154434226587, DB/access 154434226706 independently verified exact active SHA, both HTTP 403 gates at 15:37:12 UTC December 17 and scheduler log age 2 seconds. A62 closed.

A63 preserves temporary network browse scope (including explicit all Manitoba) across account links from the header, profile and property composer; settings display name, email, avatar, public profile, weather and direct messaging saves; agent application/withdrawal; privacy filters/pagination, password-confirmed request/withdrawal, and report/block return links. Actual stored preferences, signup location, password/sign-out behavior, publication authority, private request ownership, existing feature switches and BrandonMB's fixed scope are unchanged. Two disposable regression scenarios cover alternate browse versus remembered Winnipeg, explicit all, settings saves, privacy filter/reset and request withdrawal, pending agent profile and withdrawal without approval, fixed local portal. No new schema, data export/deletion, feature activation, news, commercial or gate changes. Exact CI and guarded rollout pending.

### v0.9.237 — private business verification and planning navigation (CI pending)

.236 initial backend failed only two new disposable tests because staged profile/agent tables were absent; corrected fixture-only at `5d906f8f1b7c706bbc3880124e5b9d6fbfeadbc7`. Exact backend 50103419234 passed 498 tests / 15,753 assertions on each database, Pint 446 files and clean dependency audits; desktop 50103419223 and integrated 50103419168 passed. Guarded deployment 50105363290 all four jobs succeeded, exact update 154488015915, independent PWA/access 154498019272 and DB/access 154498019404, both external HTTP 403 gates and scheduler log age 40 seconds. A63 closed.

A64 extends the narrowly enumerated temporary browse context to business verification and existing private campaign planning. Dashboard, filter and pagination links, campaign creation/edit/withdrawal, validated return filters and malformed editor-context recovery retain the selected community without changing campaign eligibility or the campaign's separate target portal. Existing business verification request/withdrawal uses the same scope; Brandon remains fixed. Expanded disposable commercial and verification test scenarios cover alternative and explicit all Manitoba, invalid filter recovery, owner checks, independent approval and no payment or ad activation. No migrations, flags, commercial activation, news, policies or public gate changes. Exact CI and guarded rollout pending.

### v0.9.238 — community picker and privacy workspace navigation (CI pending)

.237 exact main/live `14cb183c6ff1af28e7e6efa73e003c2e2237cfc9`: backend 50109673699 passed 498 tests / 15,787 assertions on each database, Pint 446 files and clean dependency audits; desktop 50109673693 and integrated 50109673609 passed. Guarded deployment 50111463545 all four jobs green, exact activation receipt 154509595776 and both external gates, independent PWA/access 154519055648 and DB/access 154519055826 confirmed exact SHA, both HTTP 403 gates at 17:30:36 UTC December 17, no queued or failed jobs and scheduler log age 26 seconds. A64 closed.

A65 carries temporary browsing scope into the community picker from the header, drawer, footer and home. The selector shows the current temporary location, including explicit All Manitoba and known custom communities, separately from the saved preference; merely opening the picker does not change the stored cookie. Only the existing explicit Set location action persists a choice. Brandon stays fixed. Account settings, privacy requests and the private data-export page carry temporary browse scope across links and the password-confirmed form; mark the export landing response explicitly private/no-store and no-referrer. Account-wide export counts, ownership, password validation, sections and records are unchanged. Expanded existing PHP feature coverage and actual Chromium guest cookie/picker navigation in the integrated browser script. No production export, migration, flag, policy, news, commercial or public gate changes. Exact CI and guarded rollout pending.

### v0.9.239 — mobile message navigation and WebKit companion (CI pending)

.238 exact main/live `6df7dc89ee5736dfe20750f9c578efde6befe5e3`: backend 50114764990 passed 499 tests / 15,829 assertions per database, Pint 446 files and clean dependency audits; desktop 50114765258 and integrated 50114765073 passed. Guarded deploy 50116006703 attempt 1 failed before private intake/activation after six SSH timeouts (job 154525458766; exit 255). Retry of failed jobs only succeeded: exact activation 154578045769, PWA/access 154587104553 and DB/access 154587104536 confirmed both external HTTP 403 gates at 19:06:05 UTC December 17, no queued or failed jobs, scheduler log age 1 second. All four deploy jobs green; A65 closed.

A66 preserves temporary network scope from the inbox Messaging preferences link to the existing settings anchor. Extend the existing companion WebKit workflow using a guarded disposable localhost SQLite member, marketplace listing and conversation; establish ordinary login and real child SSO. Exercise iPhone-style simulated standalone inbox → conversation → back → notifications → inbox on both portals, asserting same-origin and in-manifest-scope navigation, same page, noindex, mobile fit, explicit all Manitoba against remembered Winnipeg and fixed Brandon. Bounded WebKit installation retries; no changes to required production deploy guards, policies, features, live data, notification activation or public gates. This is complementary simulated browser QA, not native address-bar or installed-app acceptance; companion and exact core CI pending.

### v0.9.240 — bounded read-only postdeploy reconnect retry (CI pending)

.239 exact main/live `06d3ed8b950619b04ea111f9692575b142e7aca9`: backend 50144128861 passed 499 tests / 15,835 assertions on each database, Pint 447 files and clean dependency audits; desktop 50144128762, integrated 50144128757 and WebKit 50144128754 passed (including same-origin authenticated simulated standalone journeys on both portals). Guarded deployment 50146108085 exact activation 154631350864 and PWA/access 154640557559 passed. Independent DB/access 154640557716 failed after six connection timeouts, exit 255; job-only retry 154698320927 succeeded and verified the exact active SHA, both external HTTP 403 gates at 21:47:19 UTC Dec 17, queue zero and scheduler log age 9 seconds. All four job outcomes green; A66 closed. Physical native app acceptance remains separate.

A67 keeps every existing guarded deploy and independent DB/access requirement. Emit a fixed eligibility annotation only if all six read-only SSH attempts fail with an unambiguous pre-connect timeout. A separate trusted workflow-run handler requests at most one retry of that exact audit job after successful build, activation and PWA/access, only when that job alone failed, the original run is the first trusted main dispatch attempt, exact main still matches, and the actual runner annotation is present. Reconfirm current SHA and attempt immediately before the GitHub Actions job-only retry; never rerun an activation or modify Hostinger. No self-triggered repeated retries, auth/key/remote failures or substantive audit bypass. No new schedule or production credential access. Synthetic CLI and SSH fixtures test both eligible and denied branches; operational effectiveness requires a future qualifying incident. No schema, policy, flags, news/commercial or public gate changes. Exact CI and guarded rollout pending.

Initial .240 candidate `7d0456fd1e58ec83314eb62527c52aa2f4fcda13` was flagged by GitHub workflow validation run 50166040211: the replacement of the regex end anchor accidentally injected the following source into one line. Correct only that malformed workflow line and remove the duplicate injected block; do not reuse or deploy the invalid candidate. Implementation scope and tests unchanged; fresh exact CI required.


### v0.9.242 — explicit bounded read-only recovery handoff (CI pending)

.240 exact main/live `1e3a99b9fc3b8bebfefefb0b1b48eec18e2d2d40`: required CI and actual guarded 50167319823 all green. .241 exact main/live `87867eb064021c8d16e64563066dbd6401bccd13`: backend 50184762412, desktop 50184762360, integrated 50184762387 and WebKit 50184762358 green. Actual guarded deploy 50185725057 build, activation and PWA passed; independent read-only audit 154776684877 received six plain-looking SSH pre-connect timeouts and exited 255, but no fixed eligibility annotation or automatic recovery run was observed. Job-only retry 154892113447 succeeded, exact live receipt and both external HTTP 403 gates at 04:08:32 UTC December 18, scheduler log age 23 seconds, zero ready/delayed/reserved/failed jobs.

A69 corrects two observed reliability gaps without weakening the authority boundary. Count logical diagnostic lines and accept only the exact single OpenSSH pre-connect timeout diagnostic, including LF, CRLF or no terminal LF; the actual original stderr bytes are not available from the normalized runner log, so the missing receipt's precise cause is not established. An isolated no-environment, no-credential final job may request explicit SHA-pinned workflow dispatch after the sole independent DB audit fails and the other three jobs succeed. The receiver waits at most one minute for the source to finalize, requires exact trusted main and first attempt, exact five completed-job shape, fixed runner marker, and rechecks run/current main before requesting a single job-only retry. Any nonqualifying failure is not retried; the source still reports failure until a successful independent receipt. Successful deployments skip recovery entirely. Expanded isolated exact-shell regression tests cover terminators, mixed errors, stale or untrusted source, bounded finalization, source dispatch and single job retry. No deployment/activation replay, production fixtures, policy, flags, schema, public indexing or gate changes. Live fault-injection is not authorized; future automatic recovery still needs actual qualifying evidence.


### v0.9.243 — nearby search discovery (all four CI suites and private deployment passed)

[Exact private deployment and independent audits](https://github.com/pixel375/canadamb/actions/runs/50225757389) passed. Marketplace, Jobs and Real Estate radius searches now show an approximate community-to-community straight-line distance on each result, plus an optional Nearest first sorting action and menu option. Distance ranking uses trusted canonical community points and stable existing tie-breakers before pagination; job distances use the active job branch, property distances use the approved public snapshot, and Marketplace uses the listing community. Same-community results are labelled distinctly. Fixed-city portals and searches without a radius retain their existing behavior; clearing the radius removes irrelevant nearest sorting. Saved job match cards also show the community-level distances. No private address, device GPS, new permission, production data update, schema, news or public activation changes. Tests exercise nearest ordering, pagination, shared API order, saved job matches, exclusion of unpublished/expired/closed records and fixed Brandon scope.

### v0.9.244 — adjacent-community discovery and photo selection (superseded by .245)

Adds nearest open branch ordering for Business Directory and nearest-community list sorting for Events, with chronological calendars and exports. Adds distance labels, active discussion/event filter disclosure, category shortcuts and scoped filter clearing. Homepage search includes Real Estate when its existing visibility gate is enabled; supported modules offer radius only from a known selected network community. Marketplace and private property photo pickers append selections, retain valid files and show skipped files and remaining slots; server validation and existing review/approval rules remain authoritative. Simplifies posting-form headings and photo instructions. No production data, activation, workflow, schema or public gate changes. Exact CI and private deployment remain to be verified.

### v0.9.245 — discovery acceptance corrections (verified live behind both gates)

The .244 backend and Chromium checks exposed duplicate empty-discussion clearing, whitespace-sensitive disclosure assertions, a stale expected collapsed state for active discussion/event searches, and a homepage property test without the explicit snapshot migration. Remove the duplicate clearing link; assert actual open disclosure attributes, expect expansion with active criteria, and exercise gated property search in the existing separately migrated suite. No deployment logic changed; .244 was not eligible for deployment.

All four exact .245 Actions suites and the [guarded private rollout with independent database and PWA/access audits](https://github.com/pixel375/canadamb/actions/runs/50229326018) succeeded. No workflow changes needed.

### v0.9.246 — continuous browsing and detail navigation (CI pending)

Marketplace, Jobs, Real Estate, Discussions, Business Directory and Business Updates now carry validated, same-portal browse context (keyword, category, scope, radius, ordering, page as applicable) into detail links. Back to results restores the originating selection; listing/job/property bookmarks and discussion follow/reply/permalink navigation retain it. Business Updates adds compact type shortcuts, visible active filter counts and scoped clear/broaden actions. Return URLs are limited to known browse paths; malformed or stale context falls back to normal navigation; fixed local portals ignore network-only parameters. Existing authorization, publication, canonical URLs and gates are unchanged. No external sends, production records, schema, paid/news activation or workflow changes. Exact CI and guarded deployment pending.

### v0.9.247 — verify scoped detail links (verified live behind both gates)

The .246 SQLite suite reached 501 tests with two legacy exact-URL failures (temporary discussion scope and rural listing photo detail). Update those assertions to require the new nested context as well as the original browsing scope, and check the restored browse URL and authorized photo rendering. The existing scope and media-denial checks remain. No runtime or workflow changes; .246 had not been deployed.

All four exact .247 CI suites passed. The [guarded rollout and independent private access, PWA and database checks](https://github.com/pixel375/canadamb/actions/runs/50234045534) passed on the second attempt; no workflow modification was made.

### v0.9.248 — individually removable browse filters and valid search combinations (CI pending)

Jobs, Real Estate, Business Directory, Events, Discussions and Business Updates show individually removable applied filters. Removing a criterion retains unrelated filters and resets pagination. Removing the community explicitly searches all Manitoba; radius and nearest ordering are cleared together when necessary. Network browse forms allow nearest sorting as soon as a valid radius is chosen; all-Manitoba, custom and unlocated communities cannot submit a radius through these controls. Jobs prevent mixed-unit pay sorting and require a pay period for minimum compensation. Existing server validation, fixed local scope, private gates, publication policies, schema and workflows remain unchanged. Exact CI and deployment pending.

### v0.9.249 — regression-test naming correction (CI pending)

The .248 backend check caught a test helper named query, which conflicts with Laravel's inherited TestCase method. Rename the helper to chipQuery while retaining all assertions. No website behavior or workflow changes in this correction; .248 was not deployed.

### v0.9.250 — preserve explicit province-wide filter scope (verified live behind both gates)

The .249 SQLite suite completed 504 tests with one new assertion failing: removing the pay period discarded an explicit blank location when no preferred community existed. Preserve an explicit all-Manitoba query independently of preference, without altering local portal scope. The regression assertion is unchanged. No workflow, schema or gate changes; .249 was not deployed.

All four exact .250 verification suites passed, followed by the [guarded rollout and independent private-access, PWA and database checks](https://github.com/pixel375/canadamb/actions/runs/50294629148).

### v0.9.251 — posting and editing usability (CI pending)

Marketplace and private property editors add earlier/later photo ordering, a photo-only reset that restores the saved cover and selections without touching text, file re-selection feedback after rejected submissions, and decoded preview checks for the existing 16-megapixel limit. Native date/time and job salary range constraints now reflect server rules; HTTPS-only application and event links are checked before submission. Stale event or business-profile edits direct the owner back to a fresh editor without discarding input or bypassing version checks. Added server and browser regressions. No production data, schema, moderation policy, feature activation, public access or deployment workflow changes. Exact CI and guarded deployment pending.

### v0.9.252 — photo recovery feedback correction (CI pending)

The .251 SQLite suite reached 505 tests with three photo recovery assertions failing. Display the re-selection message from flashed input rather than depending on the view's shared error bag, retain the established previous-photo-choice wording, and explicitly verify that the failed submit flashes the selected-file indicator. Existing photo ownership, retained IDs, saved positions and version checks remain intact. No workflow or gate changes; .251 was not deployed.

### v0.9.253 — independently exercise photo-recovery submission (verified live)

All photo recovery assertions passed in .252. The additional property edit request exhausted an existing lifecycle fixture's shared throttle before its final submission (HTTP 429). Move the new scenario into a separate test using its own owner and draft, preserving the original lifecycle test, both assertion sets and all production rate limits. No website runtime, policy or workflow changes; .252 was not deployed.

Exact release 3906f692 passed all main checks and the [guarded private rollout](https://github.com/pixel375/canadamb/actions/runs/50302240680), including private access, PWA and database checks on both portals.

### v0.9.254 — publication dashboards and business workspace (verified live)

Keep all seven owner status navigations visible while advanced search remains collapsed by default. Marketplace shows an upcoming expiry shortcut using the existing aggregate query, and batch selection gives immediate eligible-action and selection-limit feedback. Business profile, updates, jobs and team share scoped navigation; the account dashboard groups entries by activity, Marketplace, work and business, real estate and community with compact mobile shortcuts. Server and browser regressions cover publication filters, counts and navigation. No schema, moderation rules, production records, feature flags or workflow changes.

Exact 5b99be34 all four CI checks passed, followed by [guarded private deployment and independent PWA/access and DB audits](https://github.com/pixel375/canadamb/actions/runs/50307309828).

### v0.9.255 — public detail, gallery and discovery usability (CI pending)

Marketplace, Jobs, public Real Estate, Business, Events and Discussions have explicit sharing of the server-provided canonical record URL (native share, clipboard, then manual copy fallback); no account or browse parameters are shared. Public record headers provide direct in-page contact/application navigation, visible job deadlines and event venues; conventional validated business phone numbers get a dial action while nonstandard numbers retain their original text. The shared photo viewer adds directly selectable thumbnails, touch-oriented full-width mobile layout and rejects predominantly vertical swipes, preserving keyboard and full-size fallback. Related listing, job and property links retain validated original browsing context. Homepage empty local content can broaden to all Manitoba on the main portal only, and active event/job/discussion cards expose useful venue, pay/deadline and recent activity information. Saved property pages distinguish available cards from unavailable private-safe reference rows; compact settings and saved content presentation. Tests cover canonical sharing and copy fallback, thumbnail navigation, mobile image viewer, and explicit province-wide links. No workflow, schema, activation, news, policy or gate changes.

Population review: the existing [2026-12-12 tranche receipt](MANITOBA_POPULATION_REVIEW.md#actual-private-import-receipt--2026-12-12) already establishes 12 approved added communities. The held 18 require identity, geometry or collision review and must not be duplicated or imported automatically. Ste. Anne and Swan River are identified in the existing held-geography report as potential second-tranche candidates; no new source, approval or live collision receipt is claimed. No community data changed in .255.

### v0.9.256 — correct homepage empty-state Blade conditionals (CI pending)

Exact .255 backend 50312435059 reached 507 tests with 52 failures caused by the homepage template parse error; WebKit and Other Rural browser runs failed at the fixture homepage readiness check. Three new adjacent Blade conditional terminators were not compiled as intended. Use a single combined condition for each province-wide discovery link, leaving the requested feature and regression assertions unchanged. No workflow or deployment guard modifications; .255 was not deployed.

### v0.9.257 — direct detail-navigation acceptance (verified private live)

.256 restored all homepage render paths; backend 50312918145 completed 507 tests, with one failure counting the old job section anchors. WebKit passed; authenticated desktop browser and private gallery regressions passed before staged browser 50312917965 failed an obsolete minimum business-section shortcut count. Public job and business headers deliberately place prominent application/contact links outside the secondary section list. Preserve the existing unique/focusable target coverage across the header action and secondary links, and assert the primary links are not duplicated. All actual website changes and existing unrelated assertions retained. No runtime or workflow changes in .257; .256 was not eligible for deployment.

Exact .257 guarded private release [50314718190](https://github.com/pixel375/canadamb/actions/runs/50314718190) passed, including the independent database/PWA verification. Both portal gates remained in place.

### v0.9.258 — member activity and inbox (not deployed)

Unified Notifications can filter reply, submission and announcement activity independently of unread status. Members can mark one notification or the exact unread records displayed on a page as read without opening their targets; recipient/portal scope, atomic mixed-type writes, later arrivals, idempotence and filtered pagination are covered. Followed discussions link directly to unread replies while retaining reply history. Messages display attachment-only previews without exposing attachments, provide removable search/type/role/sort chips, and include property inquiries as a separate type. Email preference navigation preserves browsing context. No schema, workflow, delivery, activation, news, or password gate changes.

### v0.9.259 — member activity test formatting (verified private live)

Backend run 50320775433 reported only one Pint style issue in the new property-inquiry regression fixture: import PropertyInquiry instead of using its fully qualified name. Apply the exact formatter correction, preserving all member-facing changes and regression assertions. No workflow or deployment change.

Exact .259 backend and all browser suites passed, and [guarded private deployment 50323351002](https://github.com/pixel375/canadamb/actions/runs/50323351002) verified exact main and both external password gates; the independent PWA audit passed on its job-only transport retry. No workflow changes were needed.

### v0.9.260 — member reports, moderation queues and team requests (not deployed)

The account settings report entry links into matching Marketplace/general report histories, with visible status counts and removable filters. Public target links recheck actual visibility before appearing; no private message, attachment, profile or property-revision data is fetched for history navigation. Content moderation retains conflict-scoped review and provides related pending report counts for matching nonprivate, nonproperty targets, submission age, removable criteria and clamped filtered pagination after resolution. Major moderation queues have compact navigation and visible status choices. Business team access requests have per-business filtering, participant-scoped open counts and quick links; existing role, acceptance, independent transfer and revocation rules are unchanged. No schema, workflow, delivery, policy, activation, news or public gate changes. Exact CI and guarded rollout pending.

### v0.9.261 — property report browser acceptance (CI pending)

Exact .260 backend 50329049121, desktop Chromium 50329049049 and WebKit 50329049050 passed. Integrated run 50329049109 passed its main private feature journeys and stopped in the professional/property suite at an obsolete combined `Misleading content · Pending` text assertion. The new admin report row intentionally presents the same status and report reason separately. Update both pending and resolved assertions to require the explicit status badge and exact reason on the same report, retaining all original property lifecycle/evidence/private-access checks. No production code, workflow, schema, policy or gate changes; .260 had not been deployed.

### v0.9.262 — account, member inventory and weather usability (CI pending)

Public member inventory has removable active filter chips, retained unavailable category selections, active advanced filters expanded, singular/plural result counts, and consistent portal/browse context. Profile picture uploads have a local preview and clear action without uploading; the current public picture remains until Update picture. Forecast and settings link directly to location controls, distinguish weather and browsing preferences, use Winnipeg when no account or override community exists, retain lookup and selection feedback, and return to the weather section after saving. Invalid array input is handled safely; fixed local portals remain isolated. No schema, workflow, delivery, moderation policy, activation, news or public gate changes. Exact CI and guarded rollout pending.

### v0.9.263 — member profile recovery and local discovery (CI pending)

Exact .261 all four push checks completed successfully; its guarded dispatcher was superseded by .262. The .262 backend reached 512 tests with 18 profile-template render failures and one weather-form feedback failure; integrated/desktop Chromium also stopped at member profile rendering, while WebKit passed. Move the inventory chip label calculation to its controller to avoid mixed Blade PHP directives, retain filter and visibility assertions, explicitly redirect weather validation failures to their form section with safe scalar input and errors, and retain JSON 422 validation. Recover malformed owned-profile GET filters using the same validated browsing context as public seller profiles.

The community selector now offers direct, module-aware links for its current browsing community without changing the saved preference. Discussions, Events and Jobs distinguish unfiltered empty content from filtered searches, provide a first-page recovery when matching records exist on earlier pages, and maintain local scope and filtered links. Own discussions/events shortcuts preserve temporary browse context. Added regressions for each area. No schema, workflow, delivery, activation, news or password gate changes. Exact CI and guarded rollout pending.

### v0.9.264 — weather form redirect/session acceptance (CI pending)

The .263 SQLite run reached 513 tests and eliminated the previous profile-render failures. Its two remaining failures were an account-privacy assertion expecting the old weather reset URL without the new weather section fragment, and a weather regression following a redirect without explicitly carrying the same session cookie. Assert both the preserved empty browse scope and weather-section fragment, then use the repository's established cookie-preserving redirect test pattern to require the actual malformed-input error text and safe empty field. JSON validation and all prior ownership/portal assertions remain. No website runtime, workflow, schema or gate changes.

### v0.9.265 — marketplace, property and business discovery recovery (CI pending)

Exact .264 `66c74308e35e8bb75a56993003b52a09a42e9cc4` verified: backend 50337313378 ran 513 tests / 16,300 assertions on each database; desktop 50337313371, integrated 50337313259, WebKit 50337313435 and actual guarded deployment 50338843906 passed. Independent database/access 155295471149 stamped exact live SHA and both HTTP 403 gates; PWA/access 155295471484 passed. Scheduler log age 28 seconds and no queued/failed work; private monitoring 50354043371 succeeded. Native delivery/provider and owner acceptance remain separate.

Marketplace, Real Estate, Business Directory and Business Updates distinguish empty result pages from no matching records and offer an exact-filter first-page link. Location-only empty states no longer imply a failed keyword search; Real Estate offers province-wide browsing without losing non-location filters, removes incompatible nearest sort, and correctly pluralizes result counts. Business Directory resolves valid hidden custom communities for headings, clear links and broader browsing while retaining reviewed-community requirements for business registration. Extended populated regressions cover stale pages, scope, omitted unvalidated query parameters and local-portal isolation. No migrations, workflow, publication/registration/indexing switches, scheduled news, commercial or delivery changes. Exact CI and rollout pending.

### v0.9.266 — separate Business Updates Blade conditionals (CI pending)

Exact .265 backend 50367786624 completed 513 SQLite tests with 10 failures, all caused by the Business Updates compiled Blade parse error (unexpected endif). Integrated Chromium 50367786533 reproduced HTTP 500 on the same page; mobile WebKit 50367786557 passed. Separate the adjacent inline directives into distinct block-form conditions without changing the displayed values, links, permissions or regression assertions. .265 was not deployed. No other application, schema, workflow or gate change.

### v0.9.267 — final member-access and recovery journey (CI pending)

Verified v0.9.266 exact main/live `c03a092340713313c4d2fb7d7c50c0a3798a8e6d`: deployment 50369465874 passed; backend 50368274364 (513 tests / 16,353 assertions on each database), desktop 50368274358, integrated 50368274501 and WebKit 50368274432 passed. Production DB audit 155400739533 and PWA 155400739529 passed; external gates both denied access. 

This UX batch keeps validated same-portal destinations and filter queries through guest sign-in and sign-up, including the existing PKCE flow. BrandonMB members receive a local verification notice, guarded resend and check action instead of arriving at an unrelated unauthenticated central notice; verification links remain central. Existing members accepting updated terms can return to the originating posting form, without replaying the blocked payload. Invalid password reset links recover at the request form while JSON errors remain unchanged. Added dedicated journey regressions, adjusted expected child verification redirect, retained existing authorization, mail restrictions, feature flags, schema, workflows and password gate. No public activation. Exact CI and rollout pending.

### v0.9.268 — align journey regression checks (CI pending)

Exact .267 backend 50408470333 ran 519 tests; the only failure was a legacy assertion expecting a bare community sign-in link instead of the new encoded discussion destination, and the only error was calling a response assertion on the test case. Assert the encoded same-portal destination and chain the session assertion on the actual redirect response. Mobile WebKit 50408470264 passed. No application behavior or workflow changes; .267 not deployed.

### v0.9.269 — public opening account-mail readiness and outage recovery (CI pending)

Exact .268 `77e15e6ee63b040dec5548ddd50da9e7298dc51f` passed backend 50408865205, desktop 50408865193, integrated 50408865113 and WebKit 50408865331. Guarded deploy 50409920465 activated exact SHA; initial DB/access audit 155539956663 passed, both gates intact. Initial PWA audit exhausted three curl exit-28 connection timeouts without returning HTTP. Existing failed-job retry completed successfully, including independent PWA 155548930640 and DB/access 155548932762. No workaround or weaker check.

Public signup must not create accounts that cannot receive verification because preview masking hid a non-delivering public mailer. Check the future MAIL_MAILER independently while the current preview mailer remains array. On actual public production only accept the configured authenticated CanadaMB SMTP profile; temporarily pause signup and reset requests if missing, preserving existing login and valid previously issued reset/verification links. Temporary SMTP transport exceptions now preserve created unverified accounts, show retry/support on the verification screen, and retain indistinguishable reset responses for known and unknown email addresses. Bound SMTP transport timeout to 12 seconds; no ambiguous automatic retries, no logging of recipients, SMTP dialogue, credentials or token. Central signup directly lands on verification; child keeps local notice. Extended production-mode disposable tests exercise missing/restored transport, both signup portals, no accidental token generation, SMTP failure, and non-enumerating recovery. Configure verification before any approved public signup: inspect `network:identity-mail-check` and admin readiness (post-preview account mailer). Real provider/inbox and physical-device acceptance remain separate. Public property and activity mail still require their own explicit approved switches. No change to gate, live environment, flags, policies, schema, workflow, news, commercial features or public activation. Exact CI and guarded deployment pending.

### v0.9.270 — exercise real production CSRF in launch fixtures (CI pending)

Exact .269 backend 50415176283 passed formatting and ran 526 SQLite tests with two failures, both simulated production POSTs receiving expected Laravel CSRF 419 because the fixture lacked a token. Submit valid matching session/form tokens for both portals and JSON reset checks. Keep production CSRF enforcement, actual public switches and all application behavior intact. No workflow, schema or public activation change; .269 not deployed.

### v0.9.271 — verified deployed and independently audited

All four exact main push checks passed: backend 50426907977 (531 tests / 16,634 assertions on each engine), desktop 50426907980, integrated 50426908009 and WebKit 50426907961. Guarded deployment 50427545029 activated exact d8e18d62ff707c1e1209f4b66752cc70c49ed021 with both gates intact, PWA audit passed. Independent database audit originally exhausted six SSH connection timeouts; bounded automatic audit retry could not read ANSI-containing logs. A specific failed-job retry completed successfully: job 155649790725 confirmed exact live SHA and zero ready/delayed/reserved/failed jobs at the audit snapshot. No application defect or change to opening authorization.

### v0.9.272 — opening content and legacy identity review (CI pending)

Owner-only opening content review uses existing public read scopes for Marketplace, directory/business updates, discussions/replies, events (including still-public historical/cancelled events), jobs, news and Real Estate. Select either portal, search public labels or exact reference, and use existing moderation actions independently without exposing private drafts, messages, attachments or account information in the content queue. No content is removed automatically, and scope/permission conflicts still require an independent reviewer. C17 requires actual owner review; B13 genuine opening-content seeding stays deferred.

Legacy test registration and manually verified accounts are distinct from genuine private signup. An unresolved explicit manual verification audit event now blocks prospective public readiness. The owner can require genuine verification on the selected legacy account only, after confirming the current password and exact account version. This revokes existing authentication and device registrations, preserves account/content records, sends no mail, and records the disposition. No production account changes are authorized or executed by this release. Existing private registration and signup/recovery remain unchanged.

One operational correction only: the existing bounded failed audit retry can capture raw log bytes in its private temporary file when the runner logs contain ANSI escape sequences. All exact-run checks, fixed timeout annotation, no-output rule and one-retry limit are unchanged. Exact CI and guarded private rollout pending. No migrations, gates, public signup/indexing, provider activation, news, commercial or data changes.

### v0.9.273 — required formatter correction (CI pending)

Exact .272 backend 50445544920 stopped at Pint, which reported one extra trailing blank line in TestAccountController. Apply only the emitted formatter diff; preserve all opening-content, legacy verification and regression coverage. .272 was not eligible for deployment.


### v0.9.274 — accountable privacy-request response and follow-up (CI pending)

Exact .273 browser runs 50445660906, 50445660892 and 50445660905 passed. Backend 50445660910 passed formatting, dependencies and 534 tests / 16,694 assertions on each database engine, then failed two synthetic audit-retry tests because the fake gh CLI did not accept the newly required raw-log flag. Update the fake CLI and add a colored-log fixture without changing any production workflow or retry authorization. .273 did not deploy; .271 remains the last independently verified private release.

Distinguish internal review from an actual initial response delivered through an approved private channel. The restricted admin queue exposes open requests awaiting response, recorded receipts, and a five-weekday operational target (not a holiday calendar, resolution guarantee or legal deadline). Recording the initial response requires current reviewer password, exact request version, verified identity and secure delivery attestation. It leaves the request open; no mail is sent, account data erased, or deletion marked complete. Existing completed data-review response receipts remain valid. Members can follow their own receipt and reference on both portals without exposure to internal notes, other accounts, or audit context. Preserve explicit independent reviewer access and private history cache protections. No new migration, feature activation, data handling or gate change. Actual private-response handling, operator acceptance and opening authorization remain separate from this implementation.


### v0.9.274 — verified live and independently audited

Exact main/live bbeb51b78f23e890b50cd61fc506e202f2b4238b. Backend 50489837168 passed 535 tests / 16,759 assertions on each engine, formatting, dependency and synthetic retry checks; desktop 50489837159, integrated 50489837167 and WebKit 50489837243 passed. Guarded deploy 50490748476 activated the exact SHA. PWA/access 155799029444 passed. The bounded read-only recovery 50492789268 requested one specific failed-audit retry; independent DB/access 155799026239 proved exact SHA and both HTTP 403 gates, scheduler log age 39s. No public opening.

### v0.9.275 — final public phase rehearsal and explicit indexing isolation (CI pending)

The current private opening assessment remains read-only and reports both current conditions and the runtime predicates of the explicitly selected prospective phase. Evaluate identity delivery configuration, allowed registration, independent ordinary activity email and real-estate visibility/bookmarks/renewals, and member device availability on both portals using temporary in-memory configuration only, restoring all values in a finally block. No network send, configuration persistence, migration or public activation. Current content inventory stays in current access mode. Check member privacy/messaging/photo/document availability and recent scheduler log observation (not proof of execution). An explicitly selected active phase checks actual runtime predicates instead. Public sitemap inventory now returns a non-cacheable, noindex 404 until public indexing is enabled and the deployment is neither staging nor preview.

Production-mode disposable tests exercise each of browse, signup and indexing on both portals, with guest public routes, registration, private account/attachment guards, PWA, sitemap/robots and fail-closed reclosure; selected property visibility and retention of existing bookmarks are separately checked. Exact CI and guarded private deployment pending. This is a rehearsal of the approved cumulative phases, not authorization to transition, alter provider settings, dispose of records, or launch. Actual physical acceptance, policy/provider/hosting evidence, opening content review and explicit authorization remain separate. Do not initiate optional work merely to increment the release number.

### v0.9.276 — exact required formatter correction (CI pending)

Exact .275 browser runs 50495255976, 50495255936 and 50495255989 passed; backend 50495255977 stopped at Pint with one style issue in RealEstateBrowsingTest. Apply solely the emitted import and fully qualified class-name replacement, preserving the new rehearsal and all assertions. .275 did not deploy. No other functionality, workflow, access or production configuration change. Development freeze pending successful exact-main checks and private rollout; unresolved owner acceptance and separate public activation remain.


### v0.9.277 — production opening readiness and approved public identity mail profile

Baseline .276 exact main/live 1d6b0adb4816363a5075d3aeef64027046e472c9: backend 50539446875 passed both database suites (537 tests, 17,114 assertions each), desktop 50539446826, integrated 50539446773 and WebKit 50539446768 passed. Guarded private rollout 50540092349 independently verified exact production release, both external gates, schema and PWA; no pending or failed queue jobs at audit. Actual assessment found private mail configured but post-preview identity mail not configured. Prepare approved SMTP identity transport for the canonical production origin independently of preview suppression, with explicit non-SMTP public pause control, canonical public sender name, and no credential, provider, flag or gate changes. Report individual nonsecret mail checks and the configured prospective launch scope in normal deployment assessment; expose limited opening and emergency reclosure plan assignments in the read-only verifier. Regression coverage includes preview suppression, nonproduction behavior, explicit transport pause and temporary projected configuration restoration. Exact-main CI and guarded private deployment pending. No activation or public delivery authorized; actual delivery, content acceptance, policy/provider evidence, hosting headroom, and guarded phase transition and public-phase-preserving deployment engineering are still separate.


### v0.9.278 — final pass 1: guarded public transition and emergency reclosure (CI pending)

Verified baseline .277 `c07d9fd7b131bc2603edbb696cce56854af491fc`: backend 50544842030 (540 tests / 17,183 assertions per database), desktop 50544842117, integrated 50544842079, WebKit 50544842118, actual guarded deploy 50545768847 and independent database/access 155967690476 / PWA 155967690435 green. Future public identity SMTP now passes; the prospective opening assessment blocks only on unresolved manually verified legacy preview accounts. Existing owner-only exact-account disposition remains separate and no accounts changed.

Implement manual owner-only, SHA/scope-bound opening and explicit emergency reclosure, serialized with existing locks and cron pause. Use allowlisted atomic .env assignments, separate candidate cache, exact database/schema and phase checks, persistent fail-closed runtime boundary, bounded read-only two-host trial and external verification before matching confirmation. Recovery is specific to the unfinished run or separately authorized reclosure; no migrations, data changes, email/push sends, activation, backup/restore, or weakening of private deployment safeguards. Disposable checks cover authorization, phase order, temporary cache failure, interrupted/expired trials, matched confirmation, independent switches, private recovery and anonymous HTTP phase assertions. No workflow dispatch for actual opening/reclosure. Exact CI and guarded private deployment pending. Public-phase-preserving ordinary release path is Pass 2; privacy reconciliation and release freeze Pass 3. Deferred personal module preferences and isolated test mirror/Admin Update Center remain recorded in #35.


### v0.9.279 — pass 1 trial mutation containment

Same release-blocker batch. .278's SQLite, Pint, desktop, integrated and WebKit checks passed; its second database suite and shell rehearsal were still running when the reviewer identified that GET is not universally read-only (signed email verification and SSO callback are examples). Restrict the unconfirmed trial to the fixed credential-free anonymous HTTP probe paths, with no cookies, authorization header or query parameters. Confirmed stable phases retain normal behavior; the emergency gate still applies. Added middleware and pure predicate cases. This supersedes the initial candidate, not a new feature pass. Exact CI and guarded private rollout required; no phase transition dispatched.

## Pass 2 — future public releases and operational continuity

v0.9.280 implements the phase-preserving code-only release policy and monitoring described in [public opening verification](public-opening-verification.md). No public phase or independent feature scope is authorized by this change. The prior v0.9.279 private release passed exact main backend (546 tests, 17,265 assertions per engine), Chromium and WebKit, opening/reclosure rehearsals, and [actual guarded private deployment](https://github.com/pixel375/canadamb/actions/runs/50565776637). Pass 2 awaits its own exact CI and production receipts.

Owner's postlaunch ideas remain deferred: per-member module visibility preferences and password-protected, non-indexed test mirror/update center. Pass 3 covers remaining governance, privacy and launch freeze.

## Pass 3 — final governance and release freeze candidate v0.9.281

Pass 2 exact v0.9.280 `5b897636ff7b91cdb91db70a14dbc8dda3fa57cc` is independently verified live by [guarded deployment 50574296630](https://github.com/pixel375/canadamb/actions/runs/50574296630), DB/access job 156056942930 and PWA 156056942850; both password forms returned HTTP 403 and authorized scope was private:false:false. Four exact CI workflows and monitoring 50573453822 passed. Latest prospective signup/property/activity-email assessment had one technical blocker: unresolved legacy manually verified preview accounts. Approved support-contact match is checked in the final governance candidate.

The [final governance handoff](LAUNCH_GOVERNANCE.md) is the freeze plan and current summary of approved B01–B26 policy, actual configuration evidence, retention/response/hold/incident procedures, separate operator/provider acceptance and deferred scope. v0.9.281 reconciles privacy and property policies without rewriting immutable terms; protected opening assessment includes bounded governance evidence and direct existing review links. No live account/data/flag changes, public activation, new features or backup/restore work. Candidate pending exact green main CI and actual guarded private deployment. Record final verified exact SHA/run in issue #35, then stop routine coding.
