# Consolidated A–O launch review — 2026-11-30

Scope: reconciliation of the current master requirements and Section O source QC; not a new exhaustive code audit, migration approval, launch authorization or claim of public readiness. All changes on main. Preserve the historical TODO and individual acceptance documents.

## Verified baseline
- Exact `cb591fa33ab7412dd2140ee61e8d430e5927f5a3`: backend [46475062468](https://github.com/pixel375/canadamb/actions/runs/46475062468) (310 tests / 7,928 assertions on both SQLite and MariaDB, offline newcomer checks and populated migration/restore rehearsals); Chromium [46475062466](https://github.com/pixel375/canadamb/actions/runs/46475062466).
- Deployment [46476004589](https://github.com/pixel375/canadamb/actions/runs/46476004589): independent live 142050838395, external access/PWA 142050838434, retention 142050988399 all succeeded. Both hosts anonymous HTTP 403, registration private-test only, public registration/indexing off, property advertising/checkout/weather off. No migration-plan blockers; 29 core and 2 commercial proposals all unapplied. Queue ready/delayed/reserved/failed all zero; sampled Marketplace 2 rows/4 files, no missing/invalid. Support address not configured. Retained two releases and backup sets (22,277 release entries). These are bounded observations, not proof of capacity or activated feature acceptance.
- Section O monitor correction in this review requires fresh exact CI/deploy verification. Do not use an older green receipt as proof of a newer commit.

## Requirement reconciliation
| Section | Independent work still applicable | Owner/configuration/acceptance gate |
| --- | --- | --- |
| A | A08 safe deletion/anonymization execution design; no destructive automation without retention decisions | A01–03, A07–09 schema/privacy/restrictions/physical auth; A06 SMTP, DNS/TLS, monitored support and real inbox |
| B | B10 repeat import on disposable populated data and authoritative geographic source/relationship review; B12–13 targeted cross-module navigation regression/owner-reported scope | Approved source import and boundaries; B11 portal DNS/TLS/SSO; real browser navigation |
| C | C10 genuine dated organizer-source candidate refresh near launch; no fabricated events | C03–04/C08–09 staged reply/event/series features, moderator/reminder decisions and real-device acceptance |
| D | D05 optional scheduled event reminders and email digest/frequency only if selected; existing in-site alerts are not scheduled external delivery | D01/D03–05 staged migrations, consent, VAPID, controlled push, cron and acceptance |
| E | No additional arbitrary attachment formats or shared inbox in current scope | E02–04/E07/E11 schema, media retention/restore, evidence policy and real keyboard tests |
| F | F01–02/F05/F07 targeted site-wide simplicity, accessible form/layout and real navigation checks; F04 radius deferred | Saved searches/alerts activation, gallery/edit/sold, owner visual acceptance |
| G | G02 remaining actual publication/renewal/removal workflow after policy decisions; do not advertise on flags alone | G01–03 Manitoba regulatory/authority, privacy, disclosure, retention and schema approval; map deferred |
| H | H01 source rights/curation/deduplication and real import candidate preparation; H04 legitimate current job candidates | H02–04 transfers, media, saved jobs, retention and activation/acceptance |
| I | I01–03 current Manitoba source rights/curation, launch news drafts; monitor actual source failures | Editorial responsibility, approved RSS polling/source config, AI provider only if chosen |
| J | J04 safe erasure/retention design linked to A08; no destructive action | J01–04 moderator/appeal, report/evidence retention, privacy and staged role/flag approval |
| K | Maintain exact manifest and evidence when code changes; no unapproved schema promotion | K01 approve selected core subset, fresh backup, promotion plan and dependency-aware individual activation; K02 commercial separate |
| L | No additional provider/device work without actual configured access | L01 real Android WebAPK/iOS and both hosts; L02 weather key/terms/outbound acceptance |
| M | M03 candidate/runbook checks, realistic bounded load/restore planning; M04 genuine launch content; M05 exact final freeze | Legal policies/operator/support, hosting resource and restore acceptance, device checks, DNS/SEO/optional analytics; separate opening, registration, indexing |
| N | N01/N02 optional future ad delivery, paid entitlements, provider routes, invoices/refunds/cancellation/tax/fraud and measurement; no real payment | Separate post-free-launch decision, schema, sandbox and explicit live authorization |
| O | O01/O03–05 full current primary-source pathway/country research; O10–11 maintain source/claim review, editorial correction workflow, actual scheduled report; O12 translations only if requested; O14 tags optional | O10/O13 independent legal/editorial review, reviewed claims/baselines, physical acceptance and dedicated public release design. Hub currently private; no automatic publication |

## Next independent priorities before owner work
1. Verify exact QC commit and consolidate latest evidence; B10 repeat populated import rehearsal; B12–13 broad same-host and persistent-scope tests; F site-wide targeted regression/simplicity audit.
2. Prepare lawful source-backed Manitoba location/business/jobs/news/events candidate datasets and explicit import previews; content freshness at launch.
3. A08/J04 design-only retention/erasure impact and safe execution options; M03 realistic capacity and restoration acceptance plan.
4. O deep country/pathway research in batches, conservative verified facts only, no translations or publication without approval. Keep G public property workflow and N commercial delivery deferred behind their decision gates.

## Consolidated owner-last sequence (not executed)
1. Set operator/legal/support and policy decisions, retention, appeals and staffing. Agree enabled launch scope; real estate, commercial and newcomer editorial public release remain separate.
2. Confirm private SMTP/DNS/monitored support, approved VAPID/weather/source settings where needed; no secrets in repository.
3. Freeze green candidate, verify exact live staged plan, backup and isolated restore; approve selected migrations and individual flags in dependency order, with controlled acceptance.
4. Test real Android/iOS/desktop, account/mail, cross-host scope, uploads, moderation, notifications, capacity and restore; prepare genuine launch content and remove controlled fixtures by reviewed IDs.
5. Approve public access, registration and indexing separately; verify both hosts externally, monitor errors and resources. Optional promotion/analytics only with consent. Reassess separately gated modules later.

No checklist item dependent on manual action is marked complete. Historical checkpoint statements of pending verification are superseded only for the verified baseline above; this review does not assert that every individual historical test or feature was separately re-audited.

## Pass 1 — geographic scope and navigation

Prior Section O commits 56f8947e and 21e8355b both passed backend/browser CI (latest 46478210126 / 46478210013). Deployment 46479223119 update and external audit passed; independent SSH audit timed out three times and retention skipped. Requested retry of failed audit job 142062226273 before new commit. No live receipt inferred. Geographic pass: read-only collision validation, populated repeat-import and official snapshot workflow, staged property detail save/remove return preserving explicit temporary browsing scope, jobs/business/news/property cross-module and wrong-host regression extensions. Exact new CI/source rehearsal/live receipts pending. Boundary and names review, broad remaining browser/physical acceptance, and production import still open. No feature switch, schema or public access changes.

## Pass 2 — targeted site-wide UX and functionality

Pass 1 exact e16f3eda independently live: backend 46554433528 (310 / 7,965 each), Chromium 46554433633, source rehearsal 46554433554 (1,884 records, repeat IDs/content/portal references preserved), deploy 46554976221, independent 142328004525, external 142328004625 and retention 142328086538. Both 403 gates and two release/backup sets intact (22,283 release entries). Pass 2 targets primary/advanced discovery controls in business/jobs/news, duplicate result links and native disclosure/error accessibility, with responsive both-host and DOM-only validation tests. Exact new CI and deployment still pending; no changes to staged activation, policy, production data or opening controls. Owner visual/device and broader member/admin acceptance remain open; next independent pass is Manitoba data/content preparation.

## Pass 3 — Manitoba content and source preparation

9981e1f6 Chromium 46559193977 passed; backend 46559193827 failed one newly added news regression (remembered community caused expected redirect when explicit location absent). Fixed test to assert redirect and explicit all-Manitoba filter; no application redirect relaxation. Guarded deploy withheld; last exact live e16f3eda. Business importer now rejects reused conflicting keys, empty and malformed UTF-8/control rows; pending/dry-run rollback tests. Added bounded aggregate-only official Statistics Canada ODBus workflow (no raw artifact, no production access), source register and dated official event/news/job discovery candidates. No current business operating status or commercial address rights inferred from 2022 source; no fabricated employers, public articles, events or jobs. Exact new CI, source rehearsal and deployment pending. Next pass O research expansion after verification.

## Pass 4 — newcomer expansion

Passes 2/3 exact 5ffe6666 live verified: backend 46561148687 (311 / 7,982 each engine), Chromium 46561148832, deploy 46561891803, independent 142351493589 and retention 142351585907 green (22,285 entries, two retained, both 403 gates). ODBus independent 46561148658 archive review failed after download; added sanitized diagnostics and recognized-province checks, no coverage assertion. Added twelve country police-document notes (19 total), five pathway-specific notes, both-host expiry tests. Source fingerprints still empty; no independent editorial approval or verified scheduled monitor receipt. No translations, schema or public activation. New exact CI, source review and deploy pending; next technical readiness pass.

## Pass 5 — technical readiness and owner handoff

Exact d0a2cdbb live verified, backend 46562725810 (311 / 8,164 each), Chromium 46562725752, deploy 46563409870, independent audit 142356715099, retention 142356854432 (22,287 entries, both 403 gates, two release/backup sets). ODBus 46562725846 failed closed on three CSV candidates; schema-based selection with strict ambiguity guard and auxiliary fixtures added. Privacy impact coverage expanded for OAuth and operator relationships; no destructive fulfillment. New owner checklist consolidates policy, configuration, dependencies, restore/capacity, acceptance and separate opening approvals. Exact new CI/live still pending. No real production restore, schema, flags or public opening authorized. Initial A–O passes and five targeted implementation passes are covered, not full closure of all checklist items.

## Final consolidated QC — 2026-11-30

Pass 5 ec150cf5 backend 46568286584 stopped at Pint (one import style error in AccountPrivacyTest); independent business rehearsal 46568286591 found no geographic business schema candidate among three CSVs. Corrected import exactly as formatter indicated and enhanced bounded source diagnostics/alternate delimiters, with synthetic tests. Last independently verified live d0a2cdbb (311 tests / 8,164 assertions per DB). Master requirement recount: A–N 82 entries, 26 checked and 56 open; O separate 14 open; total 96, 26 checked/70 open. No additional completion boxes inferred from implementation passes. Removed stale populated import rehearsal blocker from B10; production/owner gates retained. New exact CI and deploy pending; optional business source and independent newcomer source-monitor evidence remain outstanding. No manual action performed.

## Independent closeout — 2026-11-30

Exact d779bbb2 verified live: backend 46568861594 (312 / 8,176 each engine), Chromium 46568861552, deploy 46569421283, independent 142376935006, retention 142377004601 (22,288 entries, two retained, both 403 gates). ODBus rehearsal 46568861671 isolated large business CSV containing CSDUID/CSDNAME; revised aggregate classification uses documented province prefix and counts unclassified rows explicitly. Added targeted HTTP noindex to filtered discovery and member profiles, HTML noindex for profiles, both-host regression. No change to visitor access, canonical public records or activation. Exact new CI/live and actual source counts pending; remaining policy, SEO acceptance, capacity and manual gates unchanged.

## Remaining independent requirements — 2026-11-30

Exact 9d3c3d10 independently live verified: backend 46578183528 (313 / 8,214 each DB), Chromium 46578183535, deploy 46578700713, independent 142407991055 and retention 142408057258 green (22,289 entries, two retained, both 403 gates). H01 source rehearsal 46578183550 identified invalid census identifiers; aggregate-only partial classification separates unknown and missing, no fabricated geography, fails if no reliable coverage. O11 read-only source monitor also runs on relevant main changes, without checkout credentials. Exact new source receipts and CI/live pending. No owner gates, public scope, schema or flags changed. Continue individual open requirements rather than reopening settled code indiscriminately.

## A08/J04 erasure plan — 2026-12-01

Exact b8dd021f independently verified live: backend 46579624597 (313 / 8,214 each DB), Chromium 46579624649, deploy 46580319031, independent 142413279824 and retention 142413359605 green (22,289 entries, two retained, both 403 gates). Newcomer source workflow 46579624553 succeeded: 124 inventory, 18 checked, 18 review-required, artifact 15454875190. Historical business rehearsal 46579624572 row validation failed; malformed-width rows now explicitly excluded and counted with separate hard limit. Added grouped read-only erasure plan and bounded direct FK review for open deletion requests only, plus non-destructive regressions. No execution, retention decision or schema/flag change. New CI and live verification pending.

## D05 notification improvements — 2026-12-01

Exact f6f062d5 independently live verified: backend 46587864399 (314 / 8,226 each DB), Chromium 46587864409, deploy 46588418333, independent 142440302334, retention 142440384360 (22,289 entries, two retained, both 403 gates). Historical business source rehearsal 46587864362 found no identifiable Manitoba rows in incomplete classification; retain unapproved, no further speculative mapping. D05 adds explicit optional timed calendar alarm, same UID and no date-only/elapsed alarms, both-host regression; aggregate bounded search-alert eligibility preview, no dispatch or cursor writes. No schema/flag changes or external delivery. New exact CI/live pending; server-side scheduler and delivery policy/consent remain open.

## F04 Marketplace discovery — 2026-12-01

Exact 2ba008a6 verified live: backend 46599696021 (314 / 8,256 each DB), Chromium 46599695875, deploy 46600296348, independent 142479923811, retention 142480040627 green (22,290 entries, both 403 gates, two retained). F04 added optional negotiable-only filter across public/API/saved searches and individually removable validated filters; category removal clears category details, explicit all-Manitoba scope and fixed portal enforcement retained. Both-host and saved-search regression added. New exact CI/live pending. No schema, flags, public access or external delivery changes.

## M03 operations and F04 correction — 2026-12-01

7b8bc620 backend 46727554685 failed Pint parse (MarketplaceSearch::removableFilters contained duplicated source from replacement expansion); browser 46727554732 stopped on loopback Marketplace HTTP 500; guarded deploy skipped. Last exact live 2ba008a6. Repaired malformed helper without altering intended filter behavior; add read-only operational observations to launch assessment and readiness panel (scheduler timestamp, filesystem bytes, explicit queue review signals) with fixture regression. No cron installation/dispatch, actual quota or backup restore claimed. Exact new CI/live pending.

## M04 SEO quality — 2026-12-01

Exact d8274774 backend 46741755569 green (316 / 8,295 each DB); browser 46741755650 passed saved Marketplace flows but timed out at business media approval receipt; auto orchestration 46742906371 explicitly withheld dispatch pending both green. Last verified live 2ba008a6. Browser approval now checks exact POST response, requires redirect and success receipt and separately confirms approved queue state, with bounded diagnostic on missing receipt; no relaxation of actual publication/withdrawal checks. Root cause of browser timeout remains unconfirmed. Added both-host parsed sitemap integrity regression, URL deduplication and HTTP noindex for calendar downloads. New exact CI/live pending. No production schema/flags, public indexing or external services changed.

## Consolidated live verification — 2026-12-01

Exact 972370967f3a0c25515812dd0f81d0a2d2459ff8: backend 46747856142 / 143002481846 (317 tests / 8,391 assertions on each DB), Chromium 46747856294 / 143002481839 (business photo approval/public gallery/withdrawal passed, prior timeout cause still unconfirmed), guarded deployment 46748793701 all five jobs successful. Independent exact-SHA audit 143006463500 at 21:27:12 UTC, PWA 143006463655, retention 143006580419 (22,292 entries; two releases and two backup sets retained). Both external gates HTTP 403, no staged blockers (29 core, 2 commercial proposed), queue ready/delayed/reserved/failed zero, scheduler log age 7s, no operational warnings, Marketplace media 2 rows/4 files no missing or invalid references. Support unconfigured; actual scheduler execution, hosting account quota and production restore remain unverified. Loopback 48 GETs/6 clients median 113ms, p95 180ms, not production capacity. F04/M03/M04 code verified live; acceptance and activation not inferred. H01 source register identifies provincial sector candidates and Brandon lookup; catalogue opens blocked, exact export/licence/records unresolved, no import. No application code or switches changed in this documentation follow-up.

## Remaining-work reconciliation — 2026-12-01

Exact a4be5caf independently verified live 2026-12-01 21:56:47 UTC: backend 46753115187 (317 / 8,391 per DB suite), Chromium 46753115188, deployment 46754164468, audit 143025897440, PWA 143025897343, retention 143026041804 (22,293 entries, two retained, both HTTP 403). Scheduler log 42 seconds old; not an execution canary.

Independent development still useful: O03–O08 deeper authority-linked research and expiry/coverage tests, O10–O11 editorial/source maintenance (no automatic approval), and focused defects from actual QA. C10/H04/I03 genuine Manitoba event/job/news draft refresh only close to actual launch; do not age static opening content while date is unknown. H01/B10 actual approved source layers, geography/address/rights and import approval now depend on reviewed provider/owner evidence (populated disposable Manitoba location rehearsal already passed). A08/J04 destructive execution, D05 scheduled external delivery, G public write lifecycle and N commercial functionality are conditional on explicit policy/scope decisions, not unconditional free-launch blockers. M05 final candidate freeze only after selected scope and acceptance. The full owner-last checklist remains mandatory for selected scope; no additional A–O completion boxes changed. New O notes, both-host expiry test and H01 app-format evidence added; CI/live/source monitor pending for new SHA.

## O07/O08 practical preparation and settlement — 2026-12-01

Exact d394df23 independently verified live 2026-12-01 23:08:55 UTC: backend 46765787411 / 143065972630 (318 tests, 8,422 assertions per DB), Chromium 46765787401, deployment 46766760873, independent 143069925565, PWA 143069925540, retention 143070013258 (22,293 entries, two retained, both HTTP 403). Source monitor 46765787415 / 143065973213 validated 124 URLs, checked 18, all 18 review-required; artifact 15550077884. Triggered execution, not proof of daily scheduled run or editorial review. Added five directly checked draft notes (ECA, biometrics, Manitoba health coverage, MPI licensing, SIN), explicit MPI authority allowlist and both-host expiry/lookalike-host regression. No editorial approval, migration, switch or public indexing change. New exact CI/live/source review pending. Remaining deeper country/exit procedures and pathway intake review; no policy-dependent feature activation.

## O04/O06 country contacts and procedure research — 2026-12-01

Exact d4d4594c backend 46792043058 (319 tests / 8,462 assertions on both DBs), Chromium 46792043025, deployment 46792843940 update/PWA/independent audit 143159910139 green, exact live 2026-12-02 02:10:26 UTC. Retention job 143159989297 initially SSH timeout (exit 255); failed-job retry 143189411139 succeeded at 03:19 UTC, 22,293 release entries, two releases and two backup sets, both HTTP 403 gates. Source monitor 46792042983 / 143156643624 checked 18 of 124 URLs, all 18 review-required, artifact 15561547869. Triggered execution, not editorial approval or scheduled-run proof. Refresh eight individually compared IRCC office/VAC directory snapshots, correct missing Osaka location, add separately dated US biometrics, passport request and local study-document notes. Other dates unchanged; no public activation, schema, external delivery or approval. Exact new CI/live/monitor pending. Remaining departure rules and complete application packages still require research.
