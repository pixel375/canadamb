# Third Manitoba business review

The [14-row CSV](businesses.csv) covers Dauphin (12), Altona (1) and Carman (1). All 14 were owner-approved and published as unclaimed on January 1, 2027. The [review ledger](review-ledger.csv) preserves corroborating location sources and the disposition of eight held records, including stale names, possible duplicates and commercial addresses needing confirmation. The spellings and source IDs are preserved. All 14 use Overture Places release 2026-12-16.0 under CDLA-Permissive-2.0.

The [importer dry run](dry-run.txt) simulated 14 pending imports against a disposable baseline seeded from 534 previously approved source records. It found zero duplicate skips or holds and left the baseline unchanged. Production duplicate verification remains due before import.

CSV SHA-256 `5834a28b46e192370b3a269082621cd33603068aa25d434ec8263764fd85b10e`. The three expansion ledgers now account for 160 archived leads. Another 1,340 remain in the [source archive](../source-artifact.zip).

The [guarded production run](https://github.com/pixel375/canadamb/actions/runs/53180934391) held zero duplicates and left existing directory records unchanged. Both portals returned HTTP 403 with their preview password gates. The [receipt](production-receipt.json) records the production dry run and publication.
