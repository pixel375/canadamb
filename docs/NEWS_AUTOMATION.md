# News ingestion and editorial

Create a source in Admin → News editorial with its HTTPS hostname, geographic coverage and summary reuse permissions. Only enabled sources with approved summary reuse can produce a draft. Editors can write a draft manually or receive a draft through the authenticated endpoint. Every publication needs a documented review and a current article version. Source rights are checked on public reads; disabling or revoking a source hides its articles until reviewed rights are restored. The editorial queue supports keyword, source and status filters. Network administrators can revise source reuse rights; existing articles require separate review. Safety and weather stories, and any story marked sensitive, require a different editor to review the exact version and corroborating URL, and a separate publisher. A hostname difference is not evidence by itself; verify independent ownership and claims. Publication and withdrawal preserve revision snapshots. Published pages provide source attribution and canonical community metadata when eligible; internal browsing renders on the requesting host and never redirects visitors to the article’s local domain.

## API

POST /api/v1/news/ingest on the central domain. Use an Authorization Bearer header with the secret configured as CANADAMB_NEWS_INGEST_TOKEN and send JSON. Keep the token in the calling system's secret store. The endpoint is off when the token is absent or under 32 characters. Rotate the secret through deployment configuration when required.

| Field | Required |
| --- | --- |
| source_id | Yes, an approved source ID |
| external_key | Yes, stable identifier for the upstream item |
| source_url | Yes, HTTPS URL on the approved source hostname |
| source_date | Yes, YYYY-MM-DD |
| title and body | Yes, original draft summary |
| category | Yes, a configured category key such as municipal |
| location_id | Optional within the source coverage |
| sensitive | Optional boolean, with stronger rules for designated categories |

New drafts return 201. Exact resubmissions return 200 with the existing record ID and current status. Reused identifiers or source URLs with conflicting data return 409. Invalid content or coverage returns 422.

## Scheduled feed discovery

Network administrators configure an optional RSS 2.0 or Atom feed on the approved HTTPS source hostname. Set CANADAMB_NEWS_POLLING=true, rebuild the Laravel config cache, and run `php artisan news:poll` to check due sources. The scheduler checks for due sources every five minutes.

One invocation attempts up to three sources. Successful sources become due again after an hour. Failures back off for 15, 30, 60, and then 120 minutes. Recent source health and candidate counts are visible in the editorial dashboard. Polling reads at most 1 MiB and examines at most 100 entries per feed. The HTTP transfer takes at most five seconds per source or the remaining 15-second batch budget. DNS lookup itself uses the host resolver and can exceed that budget on a slow resolver, so check resolver behavior during hosting validation. The HTTP connection pins checked public IPv4 addresses, verifies TLS, and follows no redirects. IPv6-only sources require a future transport update.

A structurally valid empty feed is a successful check; a nonempty feed with no usable same-host HTTPS entries is a failed check and backs off, rather than falsely reporting health. Candidates keep deduplicated links and headline metadata. Publisher article text is discarded, and editors provide the draft summary and publication review. Feed polling is disabled by default. Review-staged candidate dismissal/restoration retains the original metadata and prevents dismissed feed items from becoming drafts through any intake path, including a duplicate URL discovered under another configured source. Pending candidate views suppress all duplicates of a dismissed URL until the dismissal is restored. AI-assisted drafting is supported by the existing authenticated draft-only endpoint; no AI provider, credential, scheduled summarization or unattended publication is enabled. See NEWS_SOURCE_REGISTER.md for the source/rights register and initial draft packet. Non-sensitive drafts can be scheduled up to 30 days ahead in Manitoba time; scheduled status is hidden by the public published_at gate. Sensitive notices must not be scheduled; refer readers to official live alerts. Withdraw scheduled stories before their due time if circumstances change.

## Editorial workflow

Use original, concise, neutral wording, no publisher images or copied articles. Verify source date, geography, legal rights, personal-data exclusions, and concrete Manitoba impact. Federal announcements only if directly relevant to Manitoba; no generic national/international news. Do not treat statements from officials as independently proven claims; attribute allegations and distinguish proposals from enacted rules. Avoid naming private individuals, minors, victims and uncharged suspects. Reject stale safety alerts. Record fact-check evidence, any corrections and independent corroboration; an AI draft is only a proposal, not evidence. Exact article revisions and source-setting audit events prevent reuse of stale approval after same-second changes. Source disabling/reuse revocation hides public results including homepage and sitemap; restoring a source may restore previously published articles, so inspect those records first.

Hostinger initial live diagnostic (run 46417584229) parsed 20 Manitoba RCMP Atom candidates (15,199 bytes), but the provincial RSS returned a body rejected by the original encoding/doctype guard. Explicit ISO-8859-1/Windows-1252 compatibility is prepared with byte cap, no NUL, no doctype, no external entity/network resolution and strict declared encoding. The repeat probe classifies only encoding and candidate counts; no content retained. Do not treat successful transport as approval to reuse.

Repeat actual Hostinger audit 46417873656 confirmed government RSS explicitly ISO-8859-1 with no doctype; diagnostic conversion accepted 30 same-host entries, RCMP Atom accepted 20. The probe used the old deployed parser with isolated conversion. The new parser source must pass CI and be verified live before source activation.

Direct live audit 46419398907 (job 141850330386) confirmed active 9de90075 after guarded deployment 46418819484: the unmodified provincial RSS response yielded 30 same-host candidates (14,265 raw bytes) and the RCMP Atom response yielded 20 (15,199 raw bytes) using the actual deployed parser, without isolated conversion. Both prelaunch gates passed. No source records, articles, polling flags or rights were changed.


## Daily draft handoff preparation (December 12)

No schedule or source activation is implied. Prepare at most a bounded daily packet for the previous completed America/Winnipeg date. Before submitting, record the actual enabled source ID and configuration version, confirm item-specific reuse rights and same-host URL, check geography and source date, and reject sensitive, stale, duplicate or ambiguous candidates from unattended intake. Use the existing rules and authenticated draft-only endpoint; never write directly to news tables. Recheck the source version immediately before review and submission. Keep the source token outside the repository and do not put actual packets or private incidents in public Actions artifacts. The November sample packet is historical and must not be replayed. No invented source IDs, automated summaries, publication or source polling.


### Read-only packet validator

Use the private CLI command news:inspect-draft-packet with a JSON object containing date (previous completed Manitoba calendar day) and items (at most ten). Each item has the existing News::rules fields and source_version (the current source configurationVersion). The input is bounded to 64 KiB. The command returns only eligible-for-editorial-review and rejected counts; it never inserts drafts or publishes. It excludes sensitive categories, stale dates, invalid or disabled source revisions, out-of-coverage locations, duplicate identifiers or normalized URLs, existing articles and dismissed candidates. An eligible result is not a rights or accuracy determination; verify item-specific licence, actual facts and Manitoba relevance manually. Do not place actual packets in public repository files or Actions logs/artifacts. Submission remains a separate authenticated editorial action using existing intake. No scheduled generator, source activation or real intake is authorized by this validator.
