# Brandon and Virden Overture review

[Source artifact](https://github.com/pixel375/canadamb/actions/runs/52889750589/artifacts/18298836244) · [Issue #36 source findings](https://github.com/pixel375/canadamb/issues/36#issuecomment-8242484591) · [Overture attribution](https://docs.overturemaps.org/attribution/#places)

The original eight-row rehearsal used the importer header and original GERS identifiers from Overture Places release 2026-12-16.0. Six came from the original review-ready set. MNP and RBC replace the two storefronts held in Issue #36. Four rows have normal weekly hours. Unclear, holiday-only and unpublished schedules are blank, as are media and email fields.

The initial review recorded the eight selected rows, 15 further source-corroborated premises, three holds, two ATM exclusions and one duplicate lead. At that point, 471 source records remained unreviewed. [Provenance](provenance.csv) includes the 29 initially reviewed IDs. [Licence documents](licence-documents.json) records the known CC0 retrieval gap in the source artifact. The selected eight have CDLA-Permissive-2.0 source data. First-party URLs support public business facts and hours.

The source entry used for the eight-row rehearsal was `Overture Maps Places` with `CDLA-Permissive-2.0` and `https://docs.overturemaps.org/guides/places/`. Original eight-row CSV SHA-256 `4202dc6a371fe51781152bd156a511cf1137cbf0cbe13166b67f0c33aec56649`.

## Dry-run and live collision checks

The existing importer simulated eight pending branches on disposable SQLite, skipped zero duplicates and left zero business, branch, source and import-run rows. The read-only check on the active release compared all eight input IDs with the two existing local branch records and checked source IDs, the importer’s address key, normalized names and addresses, and phones. It found zero matching records. The proposed Overture source is unregistered. [Importer receipt](https://github.com/pixel375/canadamb/actions/runs/52892500271/job/163747659270) · [Live read-only receipt](https://github.com/pixel375/canadamb/actions/runs/52892500271/job/163747659104)

## Cumulative review of 150 candidates

The [cumulative importer CSV](dry-run.csv) contains 162 proposed branches (105 Brandon and 57 Virden). It carries forward the eight rehearsed branches and the 15 previously corroborated branches. Of the 150 newly reviewed candidates, 139 were corroborated, 6 were held and 5 standalone ATMs were excluded. The ledger now covers 179 of 500 source records, leaving 321 unreviewed.

The Town of Virden, Brandon Tourism, Shoppers Mall and first-party business sites corroborate the new operating locations. The new records include 94 corroborated phone numbers and 80 business websites. Hours and images are blank for the new records. The review ledger records the evidence and reasons for holds and exclusions. Directory matches are desk verification and may lag storefront changes.

The [complete source archive](source-artifact.zip) includes the original candidates, release metadata, coverage report and licence manifest. Its SHA-256 is `7d73d11017ca6a96feb482a070d8ffc792a08bf74df5493045a591686c99b5b8`. The cumulative CSV only uses CDLA-Permissive-2.0 Overture data. The archived CC0 retrieval gap still applies to the wider review pool. [Overture attribution](https://docs.overturemaps.org/attribution/#places) · [CDLA-Permissive-2.0](https://cdla.dev/permissive-2-0/)

Cumulative CSV SHA-256 `04694fbf1ad83956d1f3a69916893f3f5bc628fa418107460f4f30c353980457`. The CSV is for pending review. Collision checks on this batch are limited to the reviewed candidate data and disposable importer database.

The consolidated GitHub Actions dry run at `e890335fe1f2d6f756dada7480c534a219d53dc5` simulated all 162 pending branches, skipped zero duplicates and retained zero business, branch, source or import-run records. [Dry-run receipt](https://github.com/pixel375/canadamb/actions/runs/52895864574/job/163758767542)
