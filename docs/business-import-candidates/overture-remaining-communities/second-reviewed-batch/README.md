# Second reviewed Manitoba business batch

The [importer CSV](next-businesses.csv) contains 56 corroborated businesses across eight communities. Its SHA-256 is `d1c88c11234b43f74f22247dbe4b593ba9c0b5eba33ecc02757b839646a232fe`. It contains 52 verified public phone numbers and 19 business websites. Unverified contact details, opening hours and media are blank.

| Community | Review-ready |
| --- | ---: |
| Flin Flon | 7 |
| La Salle | 1 |
| Lorette | 1 |
| Mitchell | 1 |
| Oakbank | 1 |
| Ste. Anne | 12 |
| The Pas | 23 |
| Thompson | 10 |
| **Total** | **56** |

The [review ledger](next-review-ledger.csv) records the evidence for these 56 rows and 16 additional held or excluded leads. It retains the Overture identifier, source release, provider licence and corroborating public address. Conflicting storefront locations, a repurposed website and possible duplicate branches remain held. The cumulative expansion ledgers contain 138 dispositions from the archived 1,500 leads, leaving 1,362 leads in the source archive for future review.

The [v0.9.381 importer rehearsal](dry-run.txt) used a disposable directory seeded with the 478 approved source records from the two publication passes. It simulated 56 imports with zero duplicate skips or holds and retained zero database rows. The owner approved this batch at `0205cdca3d5f25977bd2205fa2ff19a26f46cede`. All 56 rows passed the production rehearsal with zero duplicate holds and were imported and published as active and unclaimed. Both portals returned HTTP 403 to guests. [Production receipt](../../production-reconciliation/import-56-receipt.json) · [Guarded run](https://github.com/pixel375/canadamb/actions/runs/53096117078) All rows use Overture Maps Places release 2026-12-16.0 with CDLA-Permissive-2.0. [Source archive](../source-artifact.zip) · [Overture attribution](https://docs.overturemaps.org/attribution/#places)
