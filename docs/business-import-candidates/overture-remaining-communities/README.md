# Remaining Manitoba communities business review

The [community reconciliation](community-reconciliation.json) maps the 34 previously reviewed 2021 population-centre and designated-place rows to 28 unique selectable names and canonical location slugs. Brandon, Virden, Winnipeg, Steinbach, Portage la Prairie, Winkler, Morden and Selkirk were processed separately. This packet covers the remaining 20 communities.

The [scope](scope.json) records the StatsCan census geography identifiers, production slugs and search windows. The windows use WGS84 envelopes of the reviewed settlement geographies with a small margin. The Overture locality and Manitoba address filters still apply. The extraction scanned 4,801 Places records, produced 1,588 eligible leads before the cap, and retained 1,500 for verification. The 88 outside the cap remain eligible extraction leads. No source ID overlapped the earlier two packets.

| Community | Eligible before cap | Retained |
| --- | ---: | ---: |
| Altona | 83 | 83 |
| Beausejour | 95 | 95 |
| Carman | 100 | 100 |
| Dauphin | 220 | 165 |
| Flin Flon | 101 | 101 |
| Gimli | 101 | 101 |
| Killarney | 20 | 20 |
| Minnedosa | 69 | 69 |
| Neepawa | 93 | 93 |
| Ste. Anne | 38 | 38 |
| Stonewall | 99 | 99 |
| Stony Mountain | 3 | 3 |
| Swan River | 149 | 149 |
| The Pas | 103 | 103 |
| Thompson | 198 | 165 |
| Niverville | 79 | 79 |
| Oakbank | 14 | 14 |
| Lorette | 11 | 11 |
| Mitchell | 5 | 5 |
| La Salle | 7 | 7 |
| **Total** | **1588** | **1500** |

The [complete source archive](source-artifact.zip) contains the review candidates, Overture IDs, provider provenance, available licence documents, and screening coverage. [Detailed coverage](coverage.json) records counts and rejection reasons. The retained leads need operating-premises verification. The CC0-1.0 download remains unavailable and must be resolved before approving affected rows for import. CDLA-Permissive-2.0 terms and mixed-source notices are recorded in the archive. The exact archive SHA-256 is `54c2724da8cd1a51d3ee16733b9443b374d2cbbbb1e9a0169325c1b756efa795`. [Extraction receipt](https://github.com/pixel375/canadamb/actions/runs/52996075537/job/164090379845) · [Overture provider attribution](https://docs.overturemaps.org/attribution/#places)

## First reviewed expansion batch

See the [58-business owner review packet](first-reviewed-batch/README.md) for the importer CSV, verification ledger, dry run and logo reuse checks.

## Second reviewed expansion batch

The [next 56-business packet](second-reviewed-batch/README.md) is ready for owner review, with evidence in eight communities.
