# Six-community Overture Places review

This review covers Winnipeg, Steinbach, Portage la Prairie, Winkler, Morden and Selkirk. The search windows in [scope.json](scope.json) include central Winnipeg and selected areas of the five smaller cities. The search covered 15,840 Places records and produced 5,109 leads before selecting 60 per community for this first batch. These are sample counts.

| Community | Screened | Corroborated | Further verification | Held | Excluded |
| --- | ---: | ---: | ---: | ---: | ---: |
| Winnipeg | 60 | 12 | 39 | 1 | 8 |
| Steinbach | 60 | 12 | 45 | 2 | 1 |
| Portage la Prairie | 60 | 21 | 37 | 0 | 2 |
| Winkler | 60 | 20 | 39 | 0 | 1 |
| Morden | 60 | 21 | 37 | 2 | 0 |
| Selkirk | 60 | 25 | 33 | 0 | 2 |
| **Total** | **360** | **111** | **230** | **5** | **14** |

The [review candidate CSV](review-candidates.csv) contains the corroborated cohort, with 97 business websites and 75 corroborated phone numbers. The [review ledger](review-ledger.csv) records evidence and dispositions for all 360 candidates. Corroboration used current business location pages and shared local directories, including Tourism Winnipeg, Discover Portage la Prairie, MySteinbach and Selkirk Biz. Optional hours, emails and images are blank.

All six-community candidates in this packet use Overture Maps Places release 2026-12-16.0 under CDLA-Permissive-2.0. The [source archive](source-artifact.zip) preserves the exact extraction, including source IDs, publisher attribution, per-provider provenance, terms and coverage. Its SHA-256 is `daa256e54526c37b56360044870a183ff9717ec1125250d5951e5b167a359f2f`. [Extraction receipt](https://github.com/pixel375/canadamb/actions/runs/52900085205) · [Overture attribution](https://docs.overturemaps.org/attribution/#places)

Owner approval is pending. Review CSV SHA-256 `d816367963e4c638f54c4f16235d4e2b710d24fd49e8b2465114bb190b31e2af`.

## Pending owner approval

The [approval CSV](approval-candidates.csv) contains 90 branches whose canonical locations are selectable in production. It includes 12 Winnipeg, 12 Steinbach, 21 Portage la Prairie, 20 Winkler and 25 Selkirk branches. The Selkirk rows use `selkirk-gayry`. The 21 corroborated Morden rows remain in the review materials while Morden has no matching selectable city entry.

The production read-only comparison checked the 111 review candidates against 290 saved branches, using global source IDs and civic branch matching for confirmed localities. It found zero collision flags. Approval CSV SHA-256 `02c7580e547186ff3b9376883e6a36ff1a51bba763669b8bd5c6cf8009961982`. This batch awaits owner approval and the pending importer rehearsal. [Read-only receipt](https://github.com/pixel375/canadamb/actions/runs/52987545163/job/164061693792)

## Approved import and catalogue reconciliation

The owner approved all 111 corroborated records from `e3fd5c83737fe8e6edbc684ebfecbeb053c1f79f`. Morden was already selectable on its existing custom community record. The earlier city-type check had excluded it. The import checked canonical names and aliases, reused Morden location ID 12, and confirmed Selkirk location ID 21 as `selkirk-gayry`, CGNDB key `GAYRY`. The comparison found that all 34 qualifying census rows map to 28 distinct selectable community names. [Catalogue comparison](../overture-remaining-communities/community-reconciliation.json)

The existing importer first simulated 111 pending profiles in production with zero duplicate skips and rolled back. Import run 3 then saved 111 profiles and branches with zero skips and verified all as pending and unclaimed. The two mapped location slugs were the only substitutions for the exact approved records. All 290 pre-existing profiles and branches matched their pre-import state. Both sites returned HTTP 403 to guests before and after the import. The mapped CSV SHA-256 was `a3a706f713c063ee27b74d4dfc3d414e46ff64a50f9f2dc05f14b8e3b906ec34`. [Guarded import and verification](https://github.com/pixel375/canadamb/actions/runs/52995002348/job/164086836436)

## Follow-up verification

The follow-up pass screened the 230 unresolved records using current business locators and local directories. It corroborated 29, held 3 for identity or branch reconciliation, and kept 198 in the queue for further evidence. The [follow-up CSV](follow-up-candidates.csv) contains the newly corroborated locations with canonical community slugs. It awaits separate approval and the normal importer checks. The updated [review ledger](review-ledger.csv) retains source IDs, evidence and outcomes for the entire sample.

## Production publication

See the [v0.9.381 production reconciliation](../production-reconciliation/README.md) for exact publication counts, the guarded dry run and the remaining follow-up review.
