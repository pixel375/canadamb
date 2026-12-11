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
