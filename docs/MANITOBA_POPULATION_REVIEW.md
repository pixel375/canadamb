# Manitoba population source rehearsal

The December 10 review compares two Statistics Canada 2021 Census count tables with the Manitoba identifiers in the 2021 cartographic boundary service. This is preparation for the requested 2,000+ community expansion, not an import, a list of unique communities, or a replacement for the existing location picker.

- [Population centres, table 98-10-0011-01](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001101)
- [Designated places, table 98-10-0012-01](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001201)
- [Boundary identifiers, layer 7 (centres) and layer 8 (designated places)](https://geo.statcan.gc.ca/geo_wa/rest/services/2021/Cartographic_boundary_files/MapServer)

Source: Statistics Canada, 2021 Census of Population; counts under the [Statistics Canada Open Licence](https://www.statcan.gc.ca/en/reference/licence), boundary identifiers under the [Open Government Licence – Canada](https://open.canada.ca/en/open-government-licence-canada). Review output is a CanadaMB calculation, not an official Statistics Canada product.

| Geography | Manitoba records matched | With at least 2,000 residents | Below 2,000 |
| --- | ---: | ---: | ---: |
| Population centres | 54 | 28 | 26 |
| Designated places | 148 | 6 | 142 |

[Exact source rehearsal](https://github.com/pixel375/canadamb/actions/runs/48466357528/job/148879277571) found no missing or unknown counts **among the boundary records it inspected**. It used Flin Flon's Manitoba count of 4,640, not the combined Manitoba–Saskatchewan total. Population-centre and designated-place boundaries can overlap; Gimli, for example, appears in both with different counts. Do not add the two columns as a community total.

The workflow reads official snapshot data in GitHub Actions and logs checksums and aggregates only. The next step is to cross-check individual place identities and existing CanadaMB IDs before recommending any additions. Separately check census subdivisions and provincial or First Nation sources for communities not represented by these two statistical geographies. Never equate the population of a rural municipality with one named settlement, treat incomplete enumeration as zero, or change existing IDs, smaller communities, or Other/Custom. Revisit the census reference year when Statistics Canada publishes the corresponding 2026 local counts.

No CanadaMB records, site settings, or access were changed.


## Repository starter-set overlap

[Read-only reconciliation](https://github.com/pixel375/canadamb/actions/runs/48469578567/job/148890089934) passed seven synthetic checks and joined the official boundary names to the eligible census geography IDs. Of the 34 **geography rows** across both tables, nine had a unique exact normalized name in the ten-entry editorial starter set; none had ambiguous starter-name overlap and 25 had no starter-name overlap. Normalization only applies Unicode composition, case folding and outer whitespace. No aliases, spelling guesses, addresses, coordinates, CGN identities or production database records were used.

Do not report those 25 rows as missing communities. The comparison covers the versioned starter seed, not any later production or custom locations. Repeated names across geographic units must be decided with boundary and identity evidence; divergent official and census names require separately reviewed references. Preserve smaller locations and existing slugs and numeric IDs.

Next, use the [Canadian Geographical Names Database](https://natural-resources.canada.ca/maps-tools-publications/tools-applications/canadian-geographical-names-database) for current authoritative names and feature keys, and [Statistics Canada table 98-10-0002-01](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810000201) to review gaps in census-subdivision coverage. Compare the settlement with the relevant geography, not just its name. Keep municipal, rural, northern and reserve boundaries separate; don't treat a rural municipality’s population as one town’s or disclose unreviewed historical names. Use a reviewed evidence crosswalk, not a fuzzy merge. No names, identifiers or records are published by this workflow.


## Census subdivisions: check for missed municipalities without overcounting

[Statistics Canada table 98-10-0002-01](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810000201) and [Manitoba subdivision boundaries, layer 9](https://geo.statcan.gc.ca/geo_wa/rest/services/2021/Cartographic_boundary_files/MapServer/9) were joined by DGUID. [Exact Actions receipt](https://github.com/pixel375/canadamb/actions/runs/48473741004/job/148904118697) passed 11 synthetic checks and the three official-source joins. It saw 239 Manitoba subdivision records in this boundary feed: 80 at or above 2,000, 149 below and 10 unknown or incomplete; no count rows were missing from that matched set.

- **Cities, towns and villages:** 21 qualifying rows (10 cities, 11 towns, no villages). Twenty matched an eligible centre or designated place by exact normalized name. The lone spelling exception was verified by the explicit boundary pair for [Flin Flon (Part), SGC 4621064](https://www23.statcan.gc.ca/imdb/p3VD.pl?CLV=5&CPV=4621064&CST=01012021&CVD=1341558&Function=getVD&MLV=5&TVD=1346772): the Manitoba subdivision and Manitoba population centre are different boundaries for the same place, not a second location. The subdivision's 4,940 and the centre's 4,640 are both valid for their respective geographies. This comparison found no additional city, town or village name, not a guarantee of full community coverage.
- **Other subdivision types:** 59 qualifying area rows stay in a separate review queue: 30 rural municipality, 16 municipality, 11 reserve and two unorganized areas. Their totals are not proof of the population or current name of any individual settlement, and are not import candidates based on this review alone. Ten unknown/incomplete rows remain unknown, not zero.
- Malformed national CSV rows can be excluded only if the raw identifier and its expected column agree on one exact non-Manitoba subdivision. A malformed Manitoba row or ambiguous identifier fails the check. The private workflow logs counts and source checksums without dumping source geography labels.

Next reconcile existing app records and stable official place identities, and find separate community-level evidence for reserve, northern and rural settlements; preserve editorial and custom IDs. This branch did not import data, change the password gates, or deploy either site.

## Integration batch 02

Carry the four reviewed source-rehearsal files onto the current main baseline without merging experimental history. This workflow runs on the scoped QA branch and main when its review code changes; manual dispatch remains available. This is read-only official-source and synthetic fixture verification, not live location inventory or an import. Master execution register: [#35](https://github.com/pixel375/canadamb/issues/35), A10–A13. Obtain fresh exact CI evidence before closing A10; A11–A13 remain separate.

## Census-to-CGN identity candidate review

The follow-up compares the eligible census geography labels against the official Manitoba Canadian Geographical Names Database archive, using exact Unicode-normalized case-insensitive names only. Classify each row as a single settlement name candidate, ambiguous or cross-class, area-only or unmatched. Preserve multiple CGN IDs; do not match by fuzzy spelling, equate administrative areas with settlements, or treat a single exact name as identity proof. Logs contain only aggregate counts and archive checksum. All rows remain unreviewed; no production database inventory, location changes, or import. The next step is separate boundary and canonical-ID evidence, especially for rural, northern and Indigenous communities. The existing importer remains unchanged. Fresh exact CI and official download results are required before claiming this rehearsal passed.

## Starter identifier reconciliation (2026-12-10)

Compare the exact versioned importer CGNDB-to-slug mapping with the editorial seed inventory and official source rows. Reject inconsistent mapping coverage or duplicate IDs/slugs; classify missing IDs, name changes and non-settlement classes for review. Separate eligible census rows that match a single mapped ID from ambiguous/cross-class rows, possible conflicts, and unmapped name candidates. Report counts and exact source hashes only. All decisions remain unreviewed. A matching ID/name/class is repository consistency, not geographic boundary proof or a numeric production ID check. No selection manifest, publication, production inventory or import. Fresh official Actions evidence required.

## Point-in-census-boundary corroboration

For the same official population and designated-place snapshots, download full WGS84 polygons and require an exact match to the earlier Manitoba DGUID inventory. Compare only exact-name CGN settlement candidates with their respective census polygons. Distinguish interior, edge, outside, invalid geometry and multiple/cross-class matches. Count distinct unmapped single-interior CGN identifiers separately from overlapping census geography rows. Use pinned Shapely in disposable CI only; no application dependency or production access. A point inside a statistical boundary corroborates, but does not prove, community identity, name suitability, or import eligibility. All remain unreviewed; no selected IDs or production import. Fresh Actions results required.

## Record-level population evidence

The population-source workflow now retains a bounded JSON receipt of public CGN identifiers, point coordinates, census DGUIDs, distinct geography populations, classification reasons, and exact source hashes. It groups repeated census geographies by CGN ID; it retains conflicting or ambiguous related rows rather than concealing them. No raw source names, production inventory, or approval are included. The receipt is deliberately not an importer selection manifest. Review each identity, name, class, overlap, and proposed canonical ID against authoritative sources and existing records before making a separate explicit CSV-checksum-bound selection. Population threshold is at least 2,000 residents in the reference census geography, not a target number of settlements. Rural, northern and Indigenous communities still require distinct community-level evidence. No production import is authorized by this workflow.

The v0.9.157 source runs ([geography](https://github.com/pixel375/canadamb/actions/runs/48873798035), [population](https://github.com/pixel375/canadamb/actions/runs/48873797930)) passed 24 and 19 synthetic checks respectively. The official archive contains 1,884 eligible source records; the population receipt groups 17 single-interior census rows into 14 distinct unreviewed candidates. The disposable repeat import preserved IDs and content/portal references. No production import. The importer now has a separate `--population-evidence=PATH` read-only mode: it validates the exact CSV checksum, source feature class and point, rejects apply/selection/rehearsal combinations, checks existing source identities, canonical slugs and normalized names within bounded Manitoba inventory, and emits only public source IDs and collision classifications. No exact collision is not identity approval; a separate approval remains required. Production execution has not yet occurred.

The v0.9.159 correction fixes the bounded evidence read offset (zero, followed by the byte limit) and adds oversized, incorrect-checksum and malformed-class rejection coverage. The separate manual GitHub Actions population collision workflow checks successful exact-SHA CI/source/deployment receipts, verifies the archive and CSV checksums, transfers only public source data to an ephemeral private directory, verifies the active release, and runs the read-only command. No production rows or names are exported; no application writes, feature toggles, or import authorization. This is separate from and not a prerequisite for the normal deployment.

## Exact release review automation (v0.9.160)

The read-only collision workflow can now start after a successful guarded main deployment, but only when that exact current commit has a successful population source receipt. No prior-release or pull-request source data is accepted. No source receipt means no production review; manual SHA/run inputs remain available. This does not grant import authority or add a deployment prerequisite. Public CGN labels for at most 100 corroborated unreviewed candidates, exact public source IDs, census identifiers, class counts, and same-name class overlaps are now emitted as JSON to allow actual editorial review; no application database names or private records are emitted. Northern/rural/First Nation administrative records remain separately classified; a source feature class does not establish inhabited status, Indigenous community identity, current official alias or approval. A separate review of ambiguity, source/identity and permission is still necessary.

## One-shot review trigger correction (v0.9.161)

The completed v0.9.160 deployment 48902837218 did not produce the expected downstream workflow-run collision receipt. Replace that trigger with a narrowly path-scoped main push workflow that waits for exact current-main successful source and guarded deployment receipts (bounded to 55 checks, 30-second intervals). This does not depend on chaining workflow_run events or a manual connector dispatch, does not run on unrelated pushes, and skips production access if main changes or either receipt remains unavailable. The normal deployment and its independent audits remain unchanged; this is not a deployment gate. Manual exact SHA/run inputs remain available. Public-source review 48901575734 passed 20 tests and identified 14 corroborated candidate labels: Altona, Beausejour, Carman, Killarney, La Salle, Minnedosa, Morden, Neepawa, Niverville, Oakbank, Selkirk, Stonewall, Stony Mountain and The Pas. None has a same-name settlement or area match in this source snapshot. Morden's source class is Town; review current municipal status separately rather than treating the historical class as definitive. No production collision result, final identity approval or import yet. The 74 cross-class name groups in the wider source inventory are not automatically distinct communities.

## Production collision receipt and bounded owner decision package (2026-12-11 Winnipeg)

Exact active release v0.9.161 `4ed818fd3a318c5f8e37294e40b67d91e6a8e391`, [guarded deployment 48909752502](https://github.com/pixel375/canadamb/actions/runs/48909752502) attempt 3, [collision review 48908694446](https://github.com/pixel375/canadamb/actions/runs/48908694446) attempt 2, job 150444228170: exact public CSV SHA-256 `8ae7dd0670dafc335f5bf6a8b9d71acd519b5d399c70ad20029df25135b9b3e2`; 14 candidates checked, 13 no exact collision detected, Morden GASBB existing-name conflict. No production writes. No exact collision is not blanket identity approval.

The following **12-place proposed first tranche** is a human-review proposal only, not an importer manifest or authority to apply. All are single-interior corroborated source candidates, no same-name CGN area or settlement collision, no exact production collision in the above receipt. All must be checked again against the same exact CSV and current production before any authorized import. No claim that this is the full 2,000+ population coverage. Census rows are not additive. Retain exact CGN IDs, source metadata, coordinates, and unique canonical slugs; no merging or renaming existing records.

| Candidate | CGN ID | Proposed editorial class | Decision |
| --- | --- | --- | --- |
| Altona | GAAPV | town | Proposed, B15 |
| Beausejour | GABYK | town | Proposed, B15 |
| Carman | GAEKX | town | Proposed, B15 |
| La Salle | GAOFZ | rural community | Proposed, B15 |
| Minnedosa | GARKU | town | Proposed, B15 |
| Neepawa | GASYI | town | Proposed, B15 |
| Niverville | GATGY | town | Proposed, B15 |
| Oakbank | GATUG | rural community | Proposed, B15 |
| Selkirk | GAYRY | city | Proposed, B15 |
| Stonewall | GBAQH | town | Proposed, B15 |
| Stony Mountain | GBARX | rural community | Proposed, B15 |
| The Pas | GBBOH | town | Proposed, B15 |
| Killarney | GANKU | community within Killarney–Turtle Mountain | HOLD: CGN Town is historical; editorial classification needs a separate reviewed override |
| Morden | GASBB | city | HOLD: existing-name collision and historical Town classification; reconcile existing ID rather than insert |

Sources: [Statistics Canada population centres, 2021](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001101), [Manitoba municipal program listings](https://www.gov.mb.ca/sd/wastewise/wastereduction/index.html), [federal Manitoba municipal registry](https://www.canada.ca/en/revenue-agency/services/charities-giving/other-organizations-that-issue-donation-receipts-qualified-donees/other-qualified-donees-listings/list-municipalities-manitoba.html), [La Salle](https://www.rmofmacdonald.com/p/la-salle), [Springfield](https://www.rmofspringfield.ca/p/community-services), [Rockwood](https://www.rockwood.ca/index.asp?SEC=69323DB2-81E2-4EF9-9340-F1111E8B07B4), [Killarney amalgamation regulation](https://web2.gov.mb.ca/laws/regs/current/160-2006.php?lang=en), [City of Morden](https://morden.ca/). CGN data source and Open Government Licence attribution remain handled by the existing importer. This table does not license copying any unrelated third-party content.

Unresolved: 7 ambiguous census rows and 4 without a settlement match, and the distinct qualifying census subdivision review. The source workflow now emits their bounded official census labels, individual census counts and public CGN match/class evidence (not application records) to enable review, including northern and First Nation administrative geography. Do not assume reserve, band membership, health district or municipal area counts are settlement population counts. [Manitoba Northern Affairs community profiles](https://www.gov.mb.ca/mr/northern/community_profiles.html) and [Statistics Canada census subdivisions/designated places](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810000401) are separate corroborating sources, not automatic crosswalks. Actual inclusion, alias and population identity decisions remain open for these held records.

After explicit B15 approval of named candidates only: revalidate exact CSV checksum and live collision receipt (fail closed on new conflict or changed source), generate a separate explicit selection manifest for approved IDs only, run existing selected dry-run and disposable import/ID preservation regression, and perform the selected import only through a separately authorized guarded GitHub procedure. Do not include the two held candidates or wider administrative inventory. No selection manifest was generated or applied here.

## Held geography disposition and subdivision evidence (v0.9.163)

Exact v0.9.162 source [48923588054](https://github.com/pixel375/canadamb/actions/runs/48923588054), job 150468475194, 21 tests passed. All 34 eligible population centre/designated place rows now have a disposition: 6 single-interior starter rows, 17 single-interior unmapped rows (14 distinct IDs), and 11 held rows. The held rows reduce to eight names (three mapped starter IDs, five additional potential communities). No change to the 12-place proposed first tranche.

| Held geography | 2021 population centre count | Official identity evidence and disposition |
| --- | ---: | --- |
| Dauphin | 8,034 | Existing starter GAGDE City; exclude RM GAGDF, preserve ID |
| Portage la Prairie | 12,944 | Existing starter GAWDD City; exclude RM GAWDG, preserve ID |
| Thompson | 12,329 | Existing starter GBBRP City; exclude RM GBBRO, preserve ID |
| Gimli | 2,345 | GAJFM historical Town versus GAJFL RM; former town urban centre within RM, proposed community identity only, separate editorial class review; designated place 2,070 is overlapping and not additive |
| Ste. Anne | 2,891 | GAXXF Town distinct from GAXXE RM; candidate for second tranche, requires fresh collision review |
| Swan River | 3,989 | GBBDR Town distinct from GBBDQ RM; candidate for second tranche, requires fresh collision review |
| Lorette | 3,230 | GAPLE Local Urban District in Taché, inhabited unincorporated community; designated place 3,512 is overlapping; administrative CGN point not yet corroborated against settlement boundary |
| Mitchell | 3,136 | GARQY Local Urban District in Hanover, inhabited unincorporated community; designated place 2,828 is overlapping; administrative CGN point not yet corroborated against settlement boundary |

Municipal sources checked: [Gimli former-town map](https://www.gimli.ca/p/location-maps), [Town of Ste. Anne](https://steannemb.ca/), [Town of Swan River](https://www.swanrivermanitoba.ca/), [Taché LUD of Lorette](https://www.rmtache.ca/en/about-us/lud-lorette), [Hanover LUDs](https://hanovermb.ca/local-urban-districts). The old CGN classes are source metadata, not current municipal status. Do not create a second record for any starter, do not add population figures across overlapping geographies, and do not apply the five held candidates with the first tranche. Current Morden conflict and Killarney class hold remain separate.

The exact source census-subdivision results cover all 239 Manitoba subdivisions: 80 at/above 2,000, including 10 cities, 11 towns, 30 rural municipalities, 16 municipalities, 2 unorganized areas, and 11 reserve areas. The 21 city/town rows already overlap centre/designated place names (20 exact, one documented Flin Flon Part variant). The 48 municipal/unorganized area totals are not standalone settlement counts. The 11 reserve geographies require community-specific identity/name/point review, not exclusion from the site because of administrative class. Nine reserve rows are unknown/incomplete and cannot be classified below threshold. The v0.9.163 review emits the bounded qualifying subdivision labels, counts, DGUIDs, types and links to overlapping centre IDs; no importer selection is emitted. This enables explicit review of all 11 qualifying reserve areas instead of inferring their identities from area-wide or membership counts. For example, [Statistics Canada subdivision counts](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?geocode=A0006460104&pid=9810000401) reports Garden Hill First Nation reserve 3,054, while the Northern Affairs community and reserve for Norway House have distinct census identities. Use [Manitoba Northern Affairs community profiles](https://www.gov.mb.ca/mr/northern/community_profiles.html) and community-authoritative names to reconcile aliases. No production record changes or automatic import. Exact fresh review remains required.

## Final bounded held-point review (v0.9.164)

v0.9.163 exact [source review 48926145922](https://github.com/pixel375/canadamb/actions/runs/48926145922) passed 22 tests; all 80 qualifying subdivision rows separately classified. The eleven qualifying reserve census names and 2021 population counts were corroborated against [Indigenous Services Canada Community Well-Being](https://sac-isc.gc.ca/SAC-ISC/CWB/cartovista/map/accessibility/en/CWB.html). See issue #35 comment 7643691587 for exact names, counts, DGUIDs and identity references. Preserve distinct reserve and Northern Affairs community identities, including Cross Lake, Norway House, Nelson House, and adjacent places. The first 12-place proposal remains unchanged; seven municipal held cases and eleven reserve cases are not approved imports.

A final source-only review now checks exact public CGN name/alias candidates against the eleven specific reserve polygons and the four Lorette/Mitchell census geometries. Explicit alias research terms are not accepted display names. All interior, edge, outside and missing candidates remain held until identity, canonical point and production collision review; no selection, approval, source class override, data import or private data access. Two synthetic tests cover same-name area/settlement separation, boundary/outside, missing and invalid geometry, threshold refusal. Exact CI and source results remain necessary. Avoid further speculative code cycles where a held identity requires community confirmation; record unresolved cases as a separate review queue rather than implying complete coverage.

## Owner-approved tranche 01 — v0.9.166

B15 approved the exact twelve IDs in [tranche manifest](geography/manitoba-approved-tranche-01.json), bound to reviewed CSV SHA-256 8ae7dd0670dafc335f5bf6a8b9d71acd519b5d399c70ad20029df25135b9b3e2. All 18 held cases excluded. The selected disposable rehearsal validates the same source, exact twelve settlement IDs, no starter or repeated source name, dry-run, two actual applies in a disposable SQLite database, stable IDs, preserved original references and foreign keys. Strict settlement mode also rejects live normalized-name collisions and mismatched source identity inside the existing province-locked transaction, and rejects area/administrative records. Existing generic import and same-name reviewed cases are unaffected unless strict mode explicitly selected. The read-only production collision workflow is retriggered for this exact release. Only after successful exact source/rehearsal/CI/deployment/collision receipts may the approved private targeted apply proceed. No data import performed by this commit.

## Verified tranche rehearsal and guarded apply (v0.9.167)

Exact v0.9.166 c3de527be7f0282cc8aa91a164da0492e4a70d3c: backend 48997044834 passed 473 tests/14,672 assertions on both SQLite and MariaDB; desktop 48997044833, integrated 48997044825, geography 48997044841 (job 150704618290 two successful exact selected applies in disposable SQLite), population 48997044612, guarded deployment 48997832363 (all four jobs) green. Read-only live collision 48997044830 job 150712663514 confirmed all 12 selected IDs clear against exact active SHA and approved CSV checksum; Morden remains a conflict, Killarney remains held. No production import occurred in .166.

The one-shot hostinger-approved-community-import workflow waits for exact-main successful backend, desktop, integrated, geography, population, guarded deployment and actual collision review job. It binds fresh official CSV and the explicit twelve-ID selection to the approved hash, verifies the private gates before any write, serializes the apply job against production deploy, checks current exact main and active release, repeats read-only collision review and strict selected dry run, then executes only the selected transactional import. A new read-only SSH connection verifies all 12 public source identities, selectable state and coordinates; both gates checked afterward. No automatic retry after ambiguous apply transport failure: inspect state first. No held cases, schema changes, broad import, data export, backups, public activation or notification sends. Fresh workflow and actual receipt must be verified before claiming completion. Trigger is a scoped main push, not a recurring task.

## Actual private import receipt — 2026-12-12

v0.9.167 ae8c9a7b1379bb540537535b3f0174ef51ec5a67 all five CI/source runs passed, guarded deployment 49001324438 all four jobs passed. Actual import 49000280033 job 150724818535 confirmed fresh collision validation, selected dry run, transactional apply, and separate read-only verification of all 12 approved source IDs with selectable state and coordinates at 17:22:07 UTC. Both private gates passed afterward. All 18 held cases excluded. B15/A12 completed; do not repeat import.


## Network expansion inventory

Statistics Canada schedules the first 2026 Census results for February 10, 2027. The 2021 local geography tables are the released census benchmark for this review. [Statistics Canada release schedule](https://www.statcan.gc.ca/en/census/census-engagement/community-supporter/articles/encourage-completion)

The read-only population workflow now lists each published 2021 population-centre and designated-place geography at or above 2,000 and compares its name with canonical names and existing aliases in the live Manitoba location catalogue on the independently verified active release. Each receipt includes the official DGUID, count, selectability or collision status, and the existing canonical slug for a unique selectable match. Compare same-name geography rows together. An unmatched row calls for a boundary and CGNDB identity check. It provides no authority to insert a row. Census-subdivision and First Nation reserve boundaries remain in the separate classification above.

The production receipt continues to verify the exact CGNDB archive and CSV. Community candidates use the existing checksum-bound `locations:import-cgn` review path. A refreshed source checksum is valid for a disposable rehearsal of the historical identities. The production-approved first-tranche manifest keeps its original checksum. Keep previously approved identifiers, valid communities below 2,000, and Other/Rural unchanged. Use the official dates and same-source geography types when refreshing the comparison.

The refreshed source receipt corroborates the same official Lorette point (GAPLE, 49.739167, −96.871667) and Mitchell point (GARQY, 49.534167, −96.761944) in both the corresponding population centre and designated place for each community. Their CGNDB feature class is Local Urban District. Continue to use the held identity path for both until their community classification and live identity comparison are reviewed. An interior reserve point does not establish the population of one named settlement.

For any fresh approval, start the settlement review with Ste. Anne (2021S0511460872, 2,891; GAXXF) and Swan River (2021S0511460911, 3,989; GBBDR). Each town has its own CGNDB identity and a separate same-name rural municipality. Compare current canonical names and aliases before preparing a checksum-bound selection. Gimli's former town, Killarney's source class, Lorette and Mitchell remain separate editorial decisions.

Use the exact live inventory receipt for selectable-name and alias results. The source report checks official names and coordinates before it compares with the live catalogue.


## Approved settlement classification for the second tranche

The owner authorized classification and import of the five missing named communities in the December 30 follow-up. The [live pre-import inventory](https://github.com/pixel375/canadamb/actions/runs/52676263227/job/163019300964) found no selectable-name or exact-alias match for these communities. The pinned [second-tranche selection](geography/manitoba-approved-tranche-02.json) uses one CGNDB identifier per settlement.

| Community | CanadaMB classification | Official source identity | Evidence |
| --- | --- | --- | --- |
| Gimli | Rural community | GAJFM, Town | [Provincial amalgamation record](https://www.gov.mb.ca/mr/muniamalg/pubs/gimli_rm.pdf) and [CGNDB settlement point](https://geogratis.gc.ca/services/geoname/en/geonames/GAJFM) |
| Lorette | Rural community | GAPLE, Local Urban District | [RM of Taché](https://www.rmtache.ca/en/about-us/lud-lorette) and [CGNDB](https://geonames.nrcan.gc.ca/search-place-names/unique?id=GAPLE) |
| Mitchell | Rural community | GARQY, Local Urban District | [RM of Hanover](https://hanovermb.ca/local-urban-districts) and [CGNDB](https://geonames.nrcan.gc.ca/search-place-names/unique?id=GARQY) |
| Ste. Anne | Town | GAXXF, Town | [Town of Ste. Anne](https://steannemb.ca/) and [CGNDB](https://geogratis.gc.ca/services/geoname/en/geonames/GAXXF) |
| Swan River | Town | GBBDR, Town | [Town of Swan River](https://www.swanrivermanitoba.ca/) and [CGNDB](https://geogratis.gc.ca/services/geoname/en/geonames/GBBDR) |

The CanadaMB classification describes the settlement shown in the location picker. Gimli’s historic town source, the two Local Urban Districts, and each town’s namesake rural municipality are distinct source identities. Each settlement uses its selected point and documented 2021 population-centre boundary. The [Statistics Canada counts](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001101) and [Natural Resources Canada source](https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/download-geographical-names-data) retain their original attribution. The separate reserve-area decisions, existing canonical IDs and tranche-01 selection remain in place.

After the exact release passes the guarded private rollout, the one-shot workflow checks the source digest, selected points and census rows, then runs the existing strict importer first in validation mode and then in a single transaction. A fresh read-only connection verifies names, IDs, coordinates and selectability.
