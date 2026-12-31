# Brandon and Virden Overture review

[Source artifact](https://github.com/pixel375/canadamb/actions/runs/52889750589/artifacts/18298836244) · [Issue #36 source findings](https://github.com/pixel375/canadamb/issues/36#issuecomment-8242484591) · [Overture attribution](https://docs.overturemaps.org/attribution/#places)

The eight-row [dry-run CSV](dry-run.csv) uses the importer header and original GERS identifiers from Overture Places release 2026-12-16.0. Six came from the original review-ready set. MNP and RBC replace the two storefronts held in Issue #36. Four rows have normal weekly hours. Unclear, holiday-only and unpublished schedules are blank, as are media and email fields.

[Review ledger](review-ledger.csv) records the eight selected rows, 15 further source-corroborated premises, three holds, two ATM exclusions and one duplicate lead. The remaining 471 source-artifact records have had no review in this pass. [Provenance](provenance.csv) retains the source data for the 29 reviewed IDs. [Licence documents](licence-documents.json) records the known CC0 retrieval gap in the source artifact. The selected eight have CDLA-Permissive-2.0 source data. First-party URLs support public business facts and hours.

The source entry for this CSV is `Overture Maps Places` with `CDLA-Permissive-2.0` and `https://docs.overturemaps.org/guides/places/`. CSV SHA-256 `4202dc6a371fe51781152bd156a511cf1137cbf0cbe13166b67f0c33aec56649`. Review and pending dry run only.

## Dry-run and live collision checks

The existing importer simulated eight pending branches on disposable SQLite, skipped zero duplicates and left zero business, branch, source and import-run rows. The read-only check on the active release compared all eight input IDs with the two existing local branch records and checked source IDs, the importer’s address key, normalized names and addresses, and phones. It found zero matching records. The proposed Overture source is unregistered. [Importer receipt](https://github.com/pixel375/canadamb/actions/runs/52892500271/job/163747659270) · [Live read-only receipt](https://github.com/pixel375/canadamb/actions/runs/52892500271/job/163747659104)
