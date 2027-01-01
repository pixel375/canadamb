# Final Manitoba archive review

All 1,500 archived expansion candidates have a recorded disposition. This last pass reviewed the remaining 483 leads and prepared [19 businesses in six communities](businesses.csv). The [review ledger](review-ledger.csv) records 456 holds and eight exclusions. The [final importer dry run](dry-run.txt) would create 19 branches, with zero duplicates or writes against a disposable snapshot of 795 approved records. Two likely collisions were held after screening. The owner approved the exact 19 records. All 19 were published as unclaimed after the [guarded production dry run](https://github.com/pixel375/canadamb/actions/runs/53204840101) found zero duplicate holds. Both portals retained the preview password gate.

[Per-record provenance](provenance.csv) preserves the Overture source IDs, release 2026-12-16.0, and CDLA-Permissive-2.0 terms. The [original archive](../source-artifact.zip) contains the licence and attribution. Optional unverified fields are blank.

## Coverage and next extraction

[Community totals](community-totals.csv) reconcile 795 owner-approved Overture profiles across 28 communities using the production receipts, including the previously active Virden profile. The totals exclude this new 19-record batch and profiles outside the Overture program. Counts are historical receipt totals. Population uses the 2021 Manitoba population-centre count, with overlapping designated places kept separate in the official source. The thin-coverage flag is a planning screen of fewer than five approved profiles or fewer than two per 1,000 residents. [Statistics Canada population-centre counts](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001101)

1. Start with Mitchell, Stony Mountain, La Salle, Oakbank and Lorette. Use municipal or local chamber directories and current operator sources to corroborate storefronts. Give Niverville a small follow-up alongside this group.
2. Use a separate neighbourhood-based Winnipeg extraction. Then fill out Steinbach, Winkler and Portage la Prairie using community-level caps, with independent shops, food businesses, trades and professional services prioritized.
3. After checking source terms, recover the 88 eligible records that were outside the first 1,500-row archive cap. Deduplicate by Overture ID and normalized premises before review. Keep branch ownership conflicts and separate-licence sources in their own review queues.
