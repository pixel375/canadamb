# Business imports

Use a private UTF-8 CSV from a source that permits the intended reuse. Review rights and the content before running the command. Keep the import file outside public_html. Columns are:

    external_key,name,category,location,address,website

The location value is a selectable CanadaMB location slug. The category uses a directory category key. Supply an HTTPS source reference and explicit license label.

Keep the first six headers in that order. Append any of these optional columns in any order. Leave unavailable fields blank and use standard CSV quoting for commas or line breaks in descriptions and hours.

| Column | Content |
| --- | --- |
| `business_key` | Reviewed grouping identifier shared by the branches of a single business. |
| `phone`, `public_email` | Published business telephone and email that the source permits you to reuse. |
| `description`, `hours` | A permitted plain-text description and business-wide operating hours. |
| `logo`, `cover`, `image` | Reviewed local filenames for a logo, cover and gallery photo, respectively. |

Website, contact details, description, hours and media apply to the entire profile. For a new group, provide them on the first row. Repeat the same website on each branch row. The other text fields on later rows can be blank or repeat the first row's values. Leave media fields blank on later rows.

    php artisan businesses:import /private/path/businesses.csv --source="Source name" --license="License or permission reference" --url="https://source.example/data" --dry-run --pending

A batch supports up to 1,000 entries and rolls back its business changes if a row fails. For directory expansion, use `--pending` for validation and any approved apply so new profiles stay unclaimed and pending until editorial review. Source identifiers and normalized name/address keys within a location deduplicate repeat rows. Existing profile data is preserved on reimport. Admin → Business review shows import status and counts. Multi-branch grouping across imported records requires a reviewed source identifier mapping.

### Import independently reviewed media

Keep JPEG, PNG or WebP files in a dedicated private directory. The CSV accepts the filenames directly inside that directory. The importer re-encodes each image and thumbnail into private storage and records the source, submitting administrator and approving administrator. The media flag and existing business media tables must be available. Keep a dated approval for the exact files and their reuse rights and cite it in `--media-review-note`. One eligible network administrator can prepare and approve the files. If omitted, `--media-reviewer` defaults to `--media-author`. Both roles remain in the audit trail.

    php artisan businesses:import /private/path/businesses.csv --source="Source name" --license="License or permission reference" --url="https://source.example/data" --media-directory=/private/path/approved-media --media-author=12 --media-review-note="Media clearance register, entry M-42" --dry-run --pending

Each image can be up to 8 MiB and 16 megapixels. A batch can contain up to 100 images. Supplied references must identify readable images and pass the same processing used for business profile uploads. Dry-runs and failed imports remove the generated media. Blank media columns require no media options, and profiles without a logo display their initials. Use the [logo workflow](business-logos.md) to add images to existing imported profiles.

## Section H: reviewed input and rehearsal

Run with `--dry-run --pending` first. The preview rolls back the source, run and all profile/branch rows; `--pending` leaves newly created profiles out of public results until administrative approval in [Business review](https://canadamb.ca/admin/business-review?kind=profiles). A reviewer can approve the directory profile before its owner submits a claim. The ownership badge follows verification of that claim. A seventh optional column `business_key` explicitly groups branches within a reviewed source batch. Include an existing exact source branch as the first anchor on incremental imports; never infer a group from name, website, or address similarity. Claimed, closed, conflicting, mixed-source or changed profiles require manual reconciliation. The existing six-column format is preserved. Do not apply a real import until source licensing, current business activity, exact public commercial address, category and branch mapping have been reviewed. Never collect personal or home addresses, licence identifiers or proprietor data just because a dataset is public.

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

A08/J04 pass follow-up: b8dd021f source rehearsal 46579624572 reached row-shape/row-limit validation. Separate the hard maximum row limit (always fails) from malformed-width rows (explicitly counted and excluded from any geographic classification). All-unclassifiable and uncertain zero Manitoba census results still fail; mixed fixture proves malformed rows never inflate counts. CSV syntax/encoding failure still rejects entire archive. No full coverage claim or import; new result pending.

2026-12-01 decision: f6f062d5 rehearsal 46587864362 reached full bounded row classification but found no identifiable Manitoba records in an incompletely classified dataset; retain candidate as unapproved, no inferred zero coverage or import. Do not keep guessing alternate geography encodings. Prioritize independently reviewed Manitoba/Brandon sources with explicit reuse rights or opt-in submissions; exact archive coverage remains unknown.

## H01 Manitoba-first candidate register — 2026-12-01

Prefer these sector-specific sources to further speculative ODBus geography decoding. None is an approved import feed.

| Candidate | Evidence and limits | Next review |
| --- | --- | --- |
| [Manitoba food ingredient and product directory](https://www.gov.mb.ca/agriculture/local-food/discover-local-food-mb.html) | Province's directory of food/beverage companies and products. [Catalogue](https://open.canada.ca/data/en/dataset/a42decb2-a29e-15dd-e283-b3ddd4850df9) search index lists OpenMB licence and 2025-12-10 metadata date. | Identify authoritative export and verify actual underlying layer licence, public commercial branch address, activity, attribution and third-party exclusions. |
| [Food and bio-product warehousing/distribution directory](https://open.canada.ca/data/en/dataset/a0041e97-943f-de3c-7f84-8328e299f149) | Catalogue search index lists provincial agriculture publisher, OpenMB licence and 2026-04-01 metadata date. Sector-specific, not complete Manitoba coverage. | Same export and individual branch review; overlap with food directory is not a reason to merge profiles automatically. |
| [City of Brandon business directory](https://vch.brandon.ca/VCH/city/busdirectory/bldirectoryinquiry.aspx) | Official municipal lookup, not established licensed bulk export. [Home-based licensing](https://www.brandon.ca/business-building-development/business-licences-and-permits/home-based-business-license/) makes residential-address exclusion particularly important. | Obtain specific written reuse/export terms from the city's licensing office (contact listed on [general business licensing](https://www.brandon.ca/business-building-development/business-licences-and-permits/general-business-license/)). Do not scrape or contact businesses automatically. |

Direct federal catalogue opens returned HTTP 403 in this review; metadata was available through search results only. No actual feature layer, CSV, counts or record accuracy verified. [Manitoba copyright guidance](https://www.gov.mb.ca/legal/print%2Ccopyright.html) permits reuse of covered government information with attribution and excludes personal information and unlicensed third-party content. Review the applicable licence and exact dataset before use; do not infer rights for logos, photographs, private addresses or contact names. Use opt-in profiles first; retain only reviewed public commercial branch data. No imports or external outreach conducted.

## Provincial directory format follow-up — 2026-12-01

Manitoba Agriculture's [Discover Local Food page](https://www.gov.mb.ca/agriculture/local-food/discover-local-food-mb.html) directly links the [food directory ArcGIS Experience](https://experience.arcgis.com/experience/0a2b6069876b4beba671efd8e494f42c/), and describes free voluntary inclusion in its directory. The federal [distribution directory catalogue](https://open.canada.ca/data/en/dataset/a0041e97-943f-de3c-7f84-8328e299f149) identifies the [distribution ArcGIS Experience](https://experience.arcgis.com/experience/7bd13352dcb240389f09bbfe5dbba4b1). Both interactive app endpoints returned no readable dataset lines in this review. An app-level OpenMB licence does not by itself establish the underlying layer's export permissions or private-address exclusions. No service/layer identifier guessed; no API extraction or row-level count claimed. Request the exact approved layer/export, metadata, attribution and reuse terms from the listed government data contact; alternatively invite business owners to create their own profiles. This is now an owner/source-provider dependency, not a reason to keep rewriting the historical ODBus parser. No outreach or import performed.

## Feature Pass 4 source inventory — 2026-12-26

Two Winnipeg storefronts are ready for owner review in the [Winnipeg candidate CSV](business-import-candidates/2026-12-26-winnipeg.csv). The review records public trade name, category, canonical community, storefront address and the website when verified. Phone numbers, email addresses, hours, logos, application links and licence identifiers were left out of this batch. The City’s licensing records cover specific regulated activities. The historic licence details are not evidence of current licensing, ownership, or activity.

| Community | Official source or provider | Review outcome |
| --- | --- | --- |
| Winnipeg | [City of Winnipeg business licences](https://data.winnipeg.ca/Neighbourhood-Liveability-Property-Standards-Licen/Business-Licenses/d5k3-sfzx) and [Open Government Licence – Winnipeg](https://data.winnipeg.ca/open-data-licence) | Two public commercial locations cross-checked below. A wider batch requires filtering out homes, rooming houses and private fields, deduplicating repeat licence records and checking current operations address by address. |
| Brandon | [City business directory](https://vch.brandon.ca/VCH/city/busdirectory/bldirectoryinquiry.aspx) and [Brandon Chamber member directory](https://members.brandonchamber.ca/members) | No reusable branch export or clear republication terms established. Request a commercial-location-only export or use owner opt-in. |
| Steinbach | [City registration and licence information](https://www.steinbach.ca/business-development/business-registration-licences/) | Licensing distinguishes home-based activity. Require a permitted commercial-only export or submissions from owners. |
| Thompson | [City licence information](https://thompson.ca/p/business-licensing-by-law) and [city business resources](https://www.thompson.ca/p/profile-resources) | Licensing includes home-based and temporary activity. Require a licensed export filtered to operating commercial premises. |
| Portage la Prairie | [District chamber directory](https://www.portagedistrictchamber.com/member-directory) | Member listings are a discovery lead. Require written field-level reuse permission or owner opt-in and confirm the storefront location. |
| Selkirk | [City business resources](https://www.myselkirk.ca/doing-business/general-business/) and [Selkirk Biz member directory](https://selkirkbiz.com/member-directory) | The member directory is being updated. Require a current permitted export and distinguish Selkirk from surrounding municipalities. |
| Winkler | [Winkler and District Chamber directory](https://winklerchamber.com/directory/) | Require permission from the data provider or owners and verify the actual branch community. |
| Morden | [City business directory](https://morden.ca/business-directory) and [Morden Chamber directory](https://business.mordenchamber.com/list) | The city points to the chamber for the directory. Review permissions with the chamber and exclude members without a Morden storefront. |
| Dauphin | [City business licensing](https://www.dauphin.ca/business-license) | The November 2026 list includes licensees from outside Dauphin. Confirm republication rights and current commercial premises before considering records. |
| The Pas | [The Pas and OCN Chamber member directory](https://thepasocnchamber.ca/member-directory/) | The directory covers several communities and mixes addresses. Require reuse clearance, verify actual public premises and map each branch to its own community. |
| Flin Flon | [City business directory](https://cityofflinflon.ca/business-directory) | Require republication terms for the commercial directory. Exclude the separately published home-business directory and branches outside Manitoba. |
| Virden | [Town business directory](https://www.virden.ca/p/business-directory) | Listings span Virden and surrounding municipalities and may contain private contacts. Require commercial-field permission and an exact location check. |
| Other rural communities | [Town of Neepawa business resources](https://www.neepawa.ca/), [Manitoba food ingredient and product directory metadata](https://open.canada.ca/data/en/dataset/a42decb2-a29e-15dd-e283-b3ddd4850df9), and [Manitoba warehousing and distribution catalogue](https://open.canada.ca/data/en/dataset/a0041e97-943f-de3c-7f84-8328e299f149) | The agri-food app carries OpenMB metadata with an unknown update frequency. Require the underlying export and applicable provider terms, check public premises, and verify each community. Opt-in submissions can cover places without a cleared dataset. |

### Winnipeg candidate provenance

Contains information licensed under the [Open Government Licence – Winnipeg](https://data.winnipeg.ca/open-data-licence). The city's [source metadata](https://data.winnipeg.ca/Neighbourhood-Liveability-Property-Standards-Licen/Business-Licenses/d5k3-sfzx) identifies the reuse licence and trade name and address fields. An [indexed view of the municipal data](https://opendatawinnipeg.ca/business-licences) supplied the name/address matches when the city’s JSON endpoint could not be retrieved. Address and active public-facing presentation were checked on 2026-12-26. The municipal table has multiple licence history records, so the CSV uses stable review keys for storefronts instead of selecting a licence number.

| Review key | Current storefront check |
| --- | --- |
| `wpg-licences-gold-buyer-3127-portage` | [Business location page](https://www.winnipeggoldbuyer.com/locations/west-winnipeg) confirms the public West Winnipeg storefront and business website. |
| `wpg-licences-gatewest-1711-corydon` | [Royal Canadian Mint dealer directory](https://www.monnaie.ca/en-us/visit-the-mint/numismatic-dealers) and [Canadian Association of Numismatic Dealers directory](https://cand.org/places/page/3/) corroborate the commercial address. The separately linked company site could not be verified, so the website column is empty. |

The broader inventory remains a set of leads. Only the two Winnipeg candidates have supporting reuse and address evidence in this pass. The other rows in automated tests are synthetic. No actual records are authorized for production insertion. Confirm exact scope, source terms and the current storefronts again before any real import. Compare the proposed records with existing businesses and use the approved source name and attribution to preserve repeat-import behavior.

Run `businesses:import` with `--dry-run --pending` on approved review input before any import. For this batch the source is `City of Winnipeg Business Licenses`, the URL is the municipal catalogue link above, and the attribution to supply as the licence text is `Contains information licensed under the Open Government Licence – Winnipeg`. Inspect branch creation and duplicates. A rejection identifies the failing row and rolls back the business changes. Any separately approved real import should use `--pending` so administrative review controls availability. A later file must not replace an owner-managed record.


The importer holds potential matches for review using the same address, name, phone and website checks as business creation. Review lines include the CSV source identifier, matched profile and location IDs, and the matching fields. Source identifiers remain with their original branches. Held rows require review before they can be submitted as separate businesses. An exact repeat from the same source is skipped.

## Community coverage and review queue

| Community | First source to evaluate | Coverage and reuse decision |
| --- | --- | --- |
| Winnipeg | [Winnipeg Business Licenses](https://data.winnipeg.ca/Neighbourhood-Liveability-Property-Standards-Licen/Business-Licenses/d5k3-sfzx) and the [existing review-only batch](business-import-candidates/2026-12-26-winnipeg.csv) | Review the [City licence](https://data.winnipeg.ca/open-data-licence) and corroborate current commercial branches. Exclude home addresses and individual licence-holder details. |
| Brandon | [Brandon Chamber directory](https://members.brandonchamber.ca/members) and first-party business pages | Leads for review. Ask for permission before reusing a directory export or media. |
| Other reviewed Manitoba communities | [Statistics Canada ODBus](https://www150.statcan.gc.ca/n1/pub/21-26-0003/212600032023001-eng.htm), [Manitoba Chambers directory](https://business.mbchamber.mb.ca/list/search?sa=true), municipal/economic-development directories and first-party pages | Maintain an individual coverage row under each canonical community slug as research proceeds. Assess each source's terms and locality separately. |

Use this header for the next candidate batch:

    external_key,name,category,location,address,website,business_key,phone,public_email,description,hours,logo,cover,image

Keep a review record with the community slug, source URL, terms or permission, review date, number of eligible candidates and image clearance. Choose an existing category only when the business activity supports it. Hold unresolved identities and categories. Use a short original statement of confirmed business activity and community, and leave unavailable fields blank. Prefer default imagery unless independent reuse approval exists. Copy only public commercial contact details that are approved for reuse.

Use existing Business review to approve or reject pending profiles and ownership claims. Verify the claimant through the existing evidence review. Approval grants the normal owner controls, and the verified badge follows verified ownership. Confirm profile metadata and sharing preview in the private acceptance pass. The synthetic integration test covers repeat import, pending publication, ownership approval and protection against overwrites. Real provider collection and production candidate imports remain subject to source and batch approval.
