# Manitoba business directory round two

The [345-business importer CSV](businesses.csv) was owner-approved and published as 345 unclaimed profiles. It includes 260 Winnipeg profiles across ten commercial search windows, 23 in Steinbach, 23 in Winkler, 21 in Portage la Prairie, six in Niverville, one in La Salle and 11 from the recovered archive tail in Dauphin and Thompson. The [final importer dry run](dry-run.txt) would create all 345 against the 814-record approved snapshot. The [initial screening](screening-dry-run.txt) held 27 possible matches.

[Review ledger](review-ledger.csv) and [coverage](coverage.json) record 1,108 outcomes and 3,477 remaining leads. The [source archive](source-artifact.zip) contains the 4,389 neighbourhood and regional candidates, extraction summaries and Overture provenance. The [archive recovery run](https://github.com/pixel375/canadamb/actions/runs/53205169978) recovered the original 88 additional leads. GitHub received HTTP 429 from the catalogue for the new extract. The same pinned official Overture client and reviewed bounds completed that extraction locally. The search windows approximate commercial areas. The portal's canonical location for each Winnipeg record is Winnipeg.

The [sparse-community follow-up](sparse-source.zip) widened the six search windows and allowed lower source confidence or missing source contact details for discovery. Inclusion in the reviewed batches still required externally corroborated trading identity and civic address. Eleven additional verified businesses for Mitchell, Stony Mountain, La Salle, Oakbank, Lorette and Niverville are in the separate [Foursquare Apache-2.0](apache-review.csv) and [CC0](cc0-review.csv) review files. Production published ten additional profiles under separate source-specific attribution. One Lorette record was held as a possible duplicate.

The main batch is CDLA-Permissive-2.0. [Per-record provenance](verified-provenance.csv) includes provider IDs, release and licence. The separate sparse archive preserves the Apache licence, Foursquare NOTICE and CC0 legal code. [Overture Places attribution](https://docs.overturemaps.org/attribution/#places) · [Foursquare NOTICE](https://opensource.foursquare.com/places-notice-txt/). Optional unverified fields and logos are blank.

## Production and continuation

The [approved import](https://github.com/pixel375/canadamb/actions/runs/53212827805) published 355 unclaimed profiles. It preserved existing records and both private preview gates. The [production receipt](production-receipt.json) includes the three sources, duplicate checks and per-community counts.

The GitHub Actions [archive review](https://github.com/pixel375/canadamb/actions/runs/53212599082/job/164784714123) saved six checkpoints on the data branch. The [continuation packet](continuation-review/README.md) records 900 additional outcomes, 194 corroborated businesses awaiting owner approval, and 2577 unreviewed leads.
