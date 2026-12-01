# Business imports

Use a private UTF-8 CSV from a source that permits the intended reuse. Review rights and the content before running the command. Keep the import file outside public_html. Columns are:

    external_key,name,category,location,address,website

The location value is a selectable CanadaMB location slug. The category uses a directory category key. Supply an HTTPS source reference and explicit license label.

    php artisan businesses:import /private/path/businesses.csv --source="Source name" --license="License or permission reference" --url="https://source.example/data"

A batch supports up to 1,000 entries, adds unclaimed active profiles, and rolls back its business changes if a row fails. Source identifiers and normalized name/address keys within a location deduplicate repeat rows. Existing profile data is preserved on reimport. Admin → Business review shows import status and counts. Multi-branch grouping across imported records requires a reviewed source identifier mapping.

## Section H: reviewed input and rehearsal

Run with `--dry-run --pending` first. The preview rolls back the source, run and all profile/branch rows; `--pending` leaves newly created profiles out of public results until independent approval. A seventh optional column `business_key` explicitly groups branches within a reviewed source batch. Include an existing exact source branch as the first anchor on incremental imports; never infer a group from name, website, or address similarity. Claimed, closed, conflicting, mixed-source or changed profiles require manual reconciliation. The existing six-column format is preserved. Do not apply a real import until source licensing, current business activity, exact public commercial address, category and branch mapping have been reviewed. Never collect personal or home addresses, licence identifiers or proprietor data just because a dataset is public.

## Manitoba source assessment (2026-11-30)

- [Statistics Canada ODBus](https://www150.statcan.gc.ca/n1/pub/21-26-0003/212600032023001-eng.htm): v1 released 2023-11-28, underlying records May–December 2022, Open Government Licence – Canada. Candidate only: not a comprehensive or current business register. ZIP download is linked by the official page; coverage and individual records were not yet verified. Do not auto-publish 2022 records. Require source/provider attribution, current public commercial branch, no private addresses and reviewed classification. A source-only aggregate review workflow may count Manitoba/Brandon records without retaining personal or raw data.
- [Manitoba Agriculture food ingredient/product directory](https://open.canada.ca/data/en/dataset/a42decb2-a29e-15dd-e283-b3ddd4850df9): sector-specific candidate under OpenMB; verify actual export fields, consent and current status. Not a general business register.
- [Brandon open data](https://www.brandon.ca/city-hall/open-data/) and [Virtual City Hall](https://vch.brandon.ca/vch/): locate appropriate licensed bulk business branch records; directory being public does not establish republication permission. No confirmed current complete reusable Brandon dataset yet.
- [Job Bank network](https://www.jobbank.gc.ca/network): seek explicit permission/approved feed terms before copying jobs. Do not scrape third-party listings or create employer accounts from directories. Prefer verified employers submitting directly and linking their actual application pages. No fabricated jobs or businesses, no automatic live import.

Approved source rows display source name, licence and import month on public branch pages, not a verification badge. Preserve original attribution requirements. Review import staging and licence before launch.

## Pass 3 source preparation (2026-11-30)

The official Statistics Canada ODBus v1 ZIP is https://www150.statcan.gc.ca/n1/pub/21-26-0003/2023001/ODBus_2023.zip (linked from the official release). The archive contains historical data, not proof of operating status. New independent aggregate-only rehearsal downloads a bounded archive, reads CSV in-place, counts Manitoba and exact Brandon municipality rows without publishing or logging record values; it does not produce an import CSV. Schema/coverage failures require review. Brandon's [catalogue](https://opengov.brandon.ca/catalog.php) and [API documentation](https://opendata.brandon.ca/api.aspx) are discovery leads, not a verified business dataset. Job Bank's [network page](https://www.jobbank.gc.ca/network) offers inbound employer posting/XML feeds, not permission to ingest its listings. The Manitoba [food directory](https://www.gov.mb.ca/agriculture/local-food/discover-local-food-mb.html) is a sector-specific prospect for reviewed opt-in branch profiles.

Importer now rejects reused external keys with different canonical community/address, invalid UTF-8/control characters and empty batches. UTF-8 BOM accepted; dry-run rollback, pending-only staging and existing record preservation retained. Before applying, require current commercial address, public trading name, licence and provider attribution, exact location mapping, review duplicate warnings, record source vintage/checksum, and use --dry-run --pending. No actual business row approved or imported.

Pass 4: exact 5ffe6666 backend (311 tests/7,982 assertions each engine), browser and deployment passed; ODBus 46561148658 downloaded but failed aggregate review. Updated diagnostic reason/count output without revealing filenames, header values or individual records; zero Manitoba is reportable only if every province value is recognized. Unknown encodings and ambiguous archive structure remain fail-closed. No actual Manitoba/Brandon counts asserted; rerun pending.

Pass 5: rehearsal 46562725846 found three CSV candidates in the official ZIP; now select by unique documented business name/province/municipality header schema rather than member count alone. Bounds apply across candidate files, ambiguous overlapping datasets fail closed; no raw row/header/filename logging. Multiple auxiliary-file synthetic regression added. Rehearsal result still required.

Final QC: 46568286591 returned zero geographic schema matches across three archive members. Publisher variable labels are not confirmed machine-readable headers. Added bounded known-label/column-count diagnostics, alternative separators and conservative alias support with a bilingual synthetic fixture. No arbitrary header values, filenames or records emitted. Optional source discovery is not a free-core launch gate; if unresolved leave imports disabled and use individually reviewed opt-in sources. Actual coverage remains unverified.

Closeout: 46568861671 isolated the 112,017,039-byte 32-column business CSV with business name, city, CSDUID and CSDNAME. Statistics Canada 2023 census subdivision boundary reference (https://www150.statcan.gc.ca/n1/pub/92-162-g/92-162-g2023001-eng.htm) documents the province prefix of CSD identifiers. When both CSD fields exist, classify by validated seven-digit CSDUID (46 = Manitoba), use CSDNAME for exact Brandon count, report missing geography separately and fail closed on malformed codes. Direct text province mode retained for other schemas. Do not infer business operating status or address rights. Synthetic census regression added; actual counts pending.

Remaining independent task: 46578183550 located correct source CSV but encountered an unrecognized census identifier. Retain valid seven-digit geographic classifications only; report unknown and missing values separately as partial geographic coverage, never infer province from malformed values, names or postal addresses. All-unclassified datasets still fail, and zero identified Manitoba records in partially classified census data cannot be presented as zero coverage. Synthetic mixed/invalid-only cases added. This is a bounded aggregate assessment, not full coverage or approval. Actual historical counts pending.
