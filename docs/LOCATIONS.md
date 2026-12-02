# Manitoba locations

The starter seeder creates a Manitoba parent and a small set of cities, towns and named rural communities. Content, publishing scope, dedicated portals and geographic lookups use canonical location IDs. Brandon publishing binds the Brandon ID and rejects a conflicting value. Rural content keeps its own location.

To expand selectable geography, download the Manitoba English CSV from the Canadian Geographical Names Database, review the terms and entries, and extract it privately. The importer defaults to validation and recognizes inhabited places, towns, rural municipalities, northern communities and First Nation administrative or reserve names. It excludes roads, lakes, railway points, parks and other unsupported feature types.

    php artisan locations:import-cgn /private/path/cgn_mb_csv_eng.csv
    php artisan locations:import-cgn /private/path/cgn_mb_csv_eng.csv --apply

Source keys and imported coordinates are attributed to the Canadian Geographical Names Database under the Open Government Licence – Canada. The importer preserves seeded location IDs when matching known CGNDB identifiers. Coordinates identify named places. Boundary data, municipality relationships below province level and physical-address verification require separate reviewed data. Coverage of all valid Manitoba locations remains to be verified.

[Download geographical names data](https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/download-geographical-names-data) · [Open Government Licence – Canada](https://open.canada.ca/en/open-government-licence-canada)

## B10 source inventory (reviewed 2026-11-29)

- [NRCan Manitoba official English CSV archive](https://ftp.maps.canada.ca/pub/nrcan_rncan/vector/geobase_cgn_toponyme/prov_csv_eng/cgn_mb_csv_eng.zip): official names, refreshed weekly; Open Government Licence – Canada. Download and inspect extracted CSV privately before applying. NRCan warns that some official records retain offensive historical terminology; review names and aliases before public inclusion.
- [Manitoba municipal boundaries](https://open.canada.ca/data/en/dataset/ca91c981-d6ed-edbc-1a03-00808f3d46a7): authoritative polygon and municipality identifier source; use reviewed spatial containment and resolve boundary overlaps/ambiguities, not nearest-centroid guesses.
- [Manitoba Northern Affairs community profiles](https://www.gov.mb.ca/mr/northern/community_profiles.html): cross-check named northern communities and service areas.
- [Indigenous Services Canada First Nation Profiles](https://services.sac-isc.gc.ca/fnp/main/Index.aspx?lang=eng): check community identity and reserve relationships; distinguish Nation/governance, reserve and inhabited place. This source is not a complete Indigenous community inventory.

Import validation rejects conflicting source identifiers, duplicate headers and unique-slug collisions before they can overwrite unrelated canonical records (including MariaDB's alternate unique-key upsert behavior). Existing IDs, user content, names and slugs are not renamed or merged automatically. Coordinate rectangles are plausibility checks, not boundary verification. Real snapshot coverage and address/municipality crosswalk review are still outstanding; no production import or unverified parent relationships.

The independent Manitoba geographical source rehearsal workflow downloads the official archive with HTTPS and size/time limits, reads a single bounded CSV without extracting arbitrary archive paths, and validates it against a disposable SQLite database. It prints an aggregate type inventory and CSV checksum, not place-name content; it does not apply an import or touch production. A green run establishes parser compatibility only, not full coverage, suitable names, boundary accuracy or permission to publish. The official Indigenous names dataset (https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/indigenous-geographical-names-data) is an additional review source; do not equate every named natural feature with a selectable inhabited community. Generated new slugs fit the existing 100-character public filters; existing source-bound IDs remain stable.

Source rehearsal 46328383248 succeeded on 2026-11-29 Winnipeg time: 1,884 eligible records, SHA-256 `92d45484469a91745cf60ef1f2421065db34ab690361bdcdd129fdb9df293e45`; counts include 63 First Nation administrative locations, 419 reserves, 56 northern communities, 117 rural municipalities, 559 rural localities, 9 cities, 54 towns, 20 villages. These are source records, not a distinct inhabited-community count. Extended independent workflow to rehearse applying the snapshot twice in a disposable SQLite database, asserting existing IDs and repeat counts/IDs are stable. No production DB or approval credentials are available to this workflow. Human name review, municipality and boundary crosswalk, and authorized production import remain pending.

## Geographic follow-up — 2026-11-30

Validation-only import now checks existing canonical/source collisions without writing source metadata or location records; applying rechecks under transaction locks. Added populated content/portal reference and repeat-import assertions in both-engine backend CI and official-source disposable SQLite rehearsal. Official-source repeat workflow triggered by its updated definition; exact results pending. No production import, name approval, municipal/reserve crosswalk or boundary assertion.

Verified exact e16f3eda on 2026-11-30 Winnipeg: official source rehearsal 46554433554 (1,884 eligible/selectable rows, checksum unchanged from above); two imports preserved all location IDs/counts, populated thread/portal references and foreign-key integrity. Backend 46554433528 (310 tests / 7,965 assertions each engine), Chromium 46554433633, deployment 46554976221 and independent exact SHA 142328004525 passed. No production import or authoritative boundary/name approval.


## Phase 2 source review — 2026-12-02

Refreshed official source metadata before expanding geography; no new snapshot downloaded or applied in this pass.

- [NRCan geographical names downloads](https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/download-geographical-names-data): provincial CSV, SHP and KML are available; the official database warns about historical offensive terminology. Use current named inhabited places, not every geographic feature. Keep historical/offensive names out of public labels and aliases pending review.
- [Manitoba Municipal Boundaries](https://open.canada.ca/data/en/dataset/ca91c981-d6ed-edbc-1a03-00808f3d46a7): record updated 2026-11-25; municipality identifier MUNI_NO, legal MUNI_NAME, and MUNI_TYPE support a reviewed crosswalk. Dataset documents water-boundary approximations in lake areas; use polygon geometry, not a CSV name list or nearest centroid, for containment. Review licence and exact geometry snapshot before processing.
- [Northern Affairs](https://www.gov.mb.ca/mr/northern/index.html) and [community profiles](https://www.gov.mb.ca/mr/northern/community_profiles.html): provincial administrative coverage includes 48 designated communities and settlements; this is not a count of all northern or Indigenous communities. Reconcile by official identity and community evidence, not count equality with CGNDB feature classes.
- [NRCan Indigenous geographical names dataset](https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/indigenous-geographical-names-data): derived from the official national names database, includes natural features; use as naming evidence, not an independent list of inhabited settlements or a substitute for Nation-specific sources.

Next independent work: obtain dated bounded official snapshots, record licence/checksum/feature categories, separate settlement candidates from municipalities and administrative/reserve entities, create a review-only crosswalk with unresolved ambiguous cases, and rehearse stable IDs with populated references in disposable databases. Do not infer parent municipality from a reserve/Nation name, approximate a boundary from coordinates, merge same-named communities, or add unsupported public records. Current official source rehearsal 46554433554 remains historical parser evidence only. DATA-01/02/03 remain open; no production import, source-rights approval or complete coverage claim.
