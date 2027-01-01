# Brandon and Virden Overture review

[Source artifact](https://github.com/pixel375/canadamb/actions/runs/52889750589/artifacts/18298836244) · [Issue #36 source findings](https://github.com/pixel375/canadamb/issues/36#issuecomment-8242484591) · [Overture attribution](https://docs.overturemaps.org/attribution/#places)

The original eight-row rehearsal used the importer header and original GERS identifiers from Overture Places release 2026-12-16.0. Six came from the original review-ready set. MNP and RBC replace the two storefronts held in Issue #36. Four rows have normal weekly hours. Unclear, holiday-only and unpublished schedules are blank, as are media and email fields.

The initial review recorded the eight selected rows, 15 further source-corroborated premises, three holds, two ATM exclusions and one duplicate lead. At that point, 471 source records remained unreviewed. [Provenance](provenance.csv) includes the 29 initially reviewed IDs. [Licence documents](licence-documents.json) records the known CC0 retrieval gap in the source artifact. The selected eight have CDLA-Permissive-2.0 source data. First-party URLs support public business facts and hours.

The source entry used for the eight-row rehearsal was `Overture Maps Places` with `CDLA-Permissive-2.0` and `https://docs.overturemaps.org/guides/places/`. Original eight-row CSV SHA-256 `4202dc6a371fe51781152bd156a511cf1137cbf0cbe13166b67f0c33aec56649`.

## Dry-run and live collision checks

The existing importer simulated eight pending branches on disposable SQLite, skipped zero duplicates and left zero business, branch, source and import-run rows. The read-only check on the active release compared all eight input IDs with the two existing local branch records and checked source IDs, the importer’s address key, normalized names and addresses, and phones. It found zero matching records. The proposed Overture source is unregistered. [Importer receipt](https://github.com/pixel375/canadamb/actions/runs/52892500271/job/163747659270) · [Live read-only receipt](https://github.com/pixel375/canadamb/actions/runs/52892500271/job/163747659104)

## Cumulative review of 150 candidates

The 150-candidate rehearsal contained 162 proposed branches (105 Brandon and 57 Virden). It carries forward the eight rehearsed branches and the 15 previously corroborated branches. Of the 150 newly reviewed candidates, 139 were corroborated, 6 were held and 5 standalone ATMs were excluded. That checkpoint covered 179 of 500 source records, leaving 321 unreviewed.

The Town of Virden, Brandon Tourism, Shoppers Mall and first-party business sites corroborate the new operating locations. The new records include 94 corroborated phone numbers and 80 business websites. Hours and images are blank for the new records. The review ledger records the evidence and reasons for holds and exclusions. Directory matches are desk verification and may lag storefront changes.

The [complete source archive](source-artifact.zip) includes the original candidates, release metadata, coverage report and licence manifest. Its SHA-256 is `7d73d11017ca6a96feb482a070d8ffc792a08bf74df5493045a591686c99b5b8`. The cumulative CSV only uses CDLA-Permissive-2.0 Overture data. The archived CC0 retrieval gap still applies to the wider review pool. [Overture attribution](https://docs.overturemaps.org/attribution/#places) · [CDLA-Permissive-2.0](https://cdla.dev/permissive-2-0/)

162-row CSV SHA-256 `04694fbf1ad83956d1f3a69916893f3f5bc628fa418107460f4f30c353980457`. The CSV is for pending review. Collision checks on this batch are limited to the reviewed candidate data and disposable importer database.

The 162-row GitHub Actions dry run at `e890335fe1f2d6f756dada7480c534a219d53dc5` simulated all 162 pending branches, skipped zero duplicates and retained zero business, branch, source or import-run records. [Dry-run receipt](https://github.com/pixel375/canadamb/actions/runs/52895864574/job/163758767542)

## Final batch for owner approval

All 500 Overture records have a disposition in the [review ledger](review-ledger.csv). The final pass reviewed 321 candidates, corroborated 126, held 192 and excluded three. The [importer-ready CSV](dry-run.csv) contains 288 corroborated branches. Across the full ledger, 201 records are held, 10 were excluded and one earlier duplicate lead remains outside the batch.

| Category | Brandon | Virden | Total |
| --- | ---: | ---: | ---: |
| Agriculture | 0 | 1 | 1 |
| Arts | 9 | 4 | 13 |
| Food | 74 | 8 | 82 |
| Health | 12 | 3 | 15 |
| Other | 12 | 4 | 16 |
| Retail | 70 | 23 | 93 |
| Services | 42 | 25 | 67 |
| Trades | 0 | 1 | 1 |
| **Total** | **219** | **69** | **288** |

The final pass used published location pages and shared directories as evidence of operations and premises. The 126 added rows include 80 corroborated phone numbers and 114 business websites. Unverified contacts, hours and media are blank. The owner can approve the 288 rows as a pending batch under Overture Maps Places release 2026-12-16.0 and CDLA-Permissive-2.0. The corroborated Virden Drugs record remains held under the separate CC0 document gap recorded in the archived licence manifest. [Overture attribution](https://docs.overturemaps.org/attribution/#places)

CSV SHA-256 `8aa2fb5aeb3ee28e65a4f936e09052cf390a6d63445a72e0b2e615c598d74d7f`. GitHub Actions verified these exact bytes at `1d0f7c15dfb2d0036bad1a111a61e1cb720f8d73`. The importer simulated 288 pending branches with zero skipped duplicates and zero retained rows. The production transaction scanned two businesses and two branches and reported zero identifier, name, address or phone collision flags. The Overture import source was unregistered at the time of the check. [Dry run](https://github.com/pixel375/canadamb/actions/runs/52898215183/job/163766377603) · [Production read-only check](https://github.com/pixel375/canadamb/actions/runs/52898215183/job/163766377898)

## Approved pending import

The owner approved the exact `29d2ff53ec8554f9c89f299cd276606d64b886e4` batch. Production import run 1 saved 288 pending, unclaimed profiles and branches (219 Brandon and 69 Virden) under Overture Maps Places, CDLA-Permissive-2.0. The importer skipped zero duplicates. A separate read-only database transaction verified all source rows and confirmed the two existing profiles and two existing branches were unchanged. Both domains returned HTTP 403 to guests before and after the import. [Import and verification receipt](https://github.com/pixel375/canadamb/actions/runs/52899598130/job/163770885926)

## Production publication

See the [v0.9.381 production reconciliation](../production-reconciliation/README.md) for exact publication counts, the guarded dry run and the remaining follow-up review.
