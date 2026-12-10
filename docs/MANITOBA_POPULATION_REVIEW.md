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
