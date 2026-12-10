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
