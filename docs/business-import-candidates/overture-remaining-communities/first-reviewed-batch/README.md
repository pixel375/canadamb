# Manitoba business expansion for owner review

The [importer CSV](independent-businesses.csv) contains 58 corroborated local business locations in 11 communities. Its SHA-256 is `313cc6a84f7723123ed7ab97fe3a2699d5929459c6b3360d184ae2247e37cb4e`. The batch uses the canonical selectable community slugs in the earlier production catalogue check. It includes 53 verified public phone numbers and 34 websites or official location pages. Hours, emails and images are blank.

| Community | Rows |
| --- | ---: |
| Altona | 3 |
| Beausejour | 2 |
| Carman | 5 |
| Dauphin | 1 |
| Gimli | 5 |
| Killarney | 3 |
| Minnedosa | 18 |
| Neepawa | 13 |
| Niverville | 3 |
| Stonewall | 3 |
| Swan River | 2 |
| **Total** | **58** |

The [verification ledger](verification-ledger.csv) includes the 58 corroborated rows and eight exclusions or holds. It retains evidence links, source IDs, source release and per-provider licences. Public addresses and operations were corroborated using municipal or community directories and official business location pages. Conflicting phone numbers were omitted where an authoritative public number could not be tied to the same premises. The [source archive](../overture-remaining-communities/source-artifact.zip) preserves the other 1,434 extracted leads and complete provenance. Another 88 eligible leads were outside the original extraction cap.

All 58 use Overture Places release 2026-12-16.0 under CDLA-Permissive-2.0. Source name `Overture Maps Places`. The previously unavailable [CC0 legal code](CC0-1.0.txt) is now archived for later provider-specific review. This CSV contains no CC0 rows. [Overture attribution](https://docs.overturemaps.org/attribution/#places) · [Creative Commons legal code](https://creativecommons.org/publicdomain/zero/1.0/legalcode)

The [v0.9.381 rehearsal](dry-run.txt) simulated all 58 rows against a disposable database seeded with the 399 earlier approved source records. It found zero duplicate skips or holds and retained zero rows. The owner approved this exact batch at `11d057851af2fcf1891cfd861b9faddb62587af6`. All 58 rows passed the production duplicate check and were published as active and unclaimed. [Production receipt](../../production-reconciliation/import-79.md)

The [logo ledger](logo-sources.csv) identifies official asset URLs where located and records the reuse status. The reviewed sources did not grant directory reuse rights. The CSV keeps the logo fields blank until reuse is confirmed and the existing independent media review is completed.
