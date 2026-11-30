# Business imports

Use a private UTF-8 CSV from a source that permits the intended reuse. Review rights and the content before running the command. Keep the import file outside public_html. Columns are:

    external_key,name,category,location,address,website

The location value is a selectable CanadaMB location slug. The category uses a directory category key. Supply an HTTPS source reference and explicit license label.

    php artisan businesses:import /private/path/businesses.csv --source="Source name" --license="License or permission reference" --url="https://source.example/data"

A batch supports up to 1,000 entries, adds unclaimed active profiles, and rolls back its business changes if a row fails. Source identifiers and normalized name/address keys within a location deduplicate repeat rows. Existing profile data is preserved on reimport. Admin → Business review shows import status and counts. Multi-branch grouping across imported records requires a reviewed source identifier mapping.

## Section H: reviewed input and rehearsal

Run with `--dry-run --pending` first. The preview rolls back the source, run and all profile/branch rows; `--pending` leaves newly created profiles out of public results until independent approval. A seventh optional column `business_key` explicitly groups branches within a reviewed source batch. Include an existing exact source branch as the first anchor on incremental imports; never infer a group from name, website, or address similarity. Claimed, closed, conflicting, mixed-source or changed profiles require manual reconciliation. The existing six-column format is preserved. Do not apply a real import until source licensing, current business activity, exact public commercial address, category and branch mapping have been reviewed. Never collect personal or home addresses, licence identifiers or proprietor data just because a dataset is public.
