# CanadaMB priority launch checklist

Final autonomous freeze candidate v0.9.281; see [launch governance and owner handoff](LAUNCH_GOVERNANCE.md) for current release evidence, remaining opening prerequisites and deferred backlog. Older dated evidence below remains historical. Start here for the current working order. [Master checklist](../TODO.md) and [launch register](FINALIZATION_CHECKLIST.md) are detail and history, not separate work queues. Checked means verified on the relevant environment; a branch, a passed test and a verified live release are different.

**Active execution register:** [GitHub issue #35](https://github.com/pixel375/canadamb/issues/35) tracks automated batches, owner decisions and manual acceptance with individual IDs and evidence. Check off only verified work; preserve this historical checklist and the master TODO as supporting detail. Do not treat a green isolated candidate as deployed.

## Done

- [x] December 9 private release receipt: `a1ce45c9` on both sites. [Exact SHA and access audit](https://github.com/pixel375/canadamb/actions/runs/48361323291/job/148509725983).
- [x] Real accounts, verification and recovery enabled behind the site password; owner confirmed retries of password recovery worked.
- [x] New message/notification email preferences default on and configurable separately; private delivery enabled.
- [x] Branded SMTP smoke reached the owner inbox; support address accepts mail and Contact us is configured on both sites.
- [x] Profile pictures and privacy settings, realtor applications and portfolios, enhanced business verification, private property listings and bookmarks enabled.
- [x] Both site password gates verified; public signup and indexing stay off.

[Production audit](https://github.com/pixel375/canadamb/actions/runs/48230083073/job/148052684233)

- [x] Versioned Terms and one-time 18+ consent behind both gates: signup and existing members, plus the agreed posting surfaces. Private reading, reporting, withdrawal and account controls stay available independently. [Agreement release](https://github.com/pixel375/canadamb/actions/runs/48340303592).
- [x] Real community, privacy, contact, moderation appeal and copyright guidance on both portals, with one support inbox and five business days as an initial reply target. Both sites' policy and contact pages fit four tested widths. [Policy release](https://github.com/pixel375/canadamb/actions/runs/48348974507).
- [x] Private property sale/rental posting and renewal use the shared agreement. Existing default owner/landlord publication and independent professional approval remain. [Property release](https://github.com/pixel375/canadamb/actions/runs/48352282616).

## 1. First batch: no owner testing needed

- [x] Live: configured support email in plain text under the site description and above the version on both portals. Contact us and both passwords remain. [Private production audit](https://github.com/pixel375/canadamb/actions/runs/48236091637/job/148072142998).
- [x] Inspect public mail DNS: one Hostinger SPF record, a published DKIM key, and DMARC in monitoring mode. [GitHub Actions audit](https://github.com/pixel375/canadamb/actions/runs/48233399998). No DNS change or new mail; DNS presence is not proof of per-message authentication.
- [x] Synthetic account verification, recovery, email preferences, and notification delivery/suppression checks passed with no inbox traffic. [GitHub Actions](https://github.com/pixel375/canadamb/actions/runs/48246431113).
- [x] Both branded activity email variants reached an owner-controlled inbox after the December 9 04:42 UTC private audit. This verifies prior receipt, not what enqueued each email or current production delivery. Corrected notification wording and added an in-memory rendered mail regression for both variants; no new live send. Investigate the transient reset error only if it recurs or there is actionable evidence.
- [x] Scheduler entry and recent scheduler log observed; no queue backlog or failures. A prior [controlled canary](https://github.com/pixel375/canadamb/actions/runs/47603332229) confirmed one automatic queue execution, not continuous uptime or email receipt. [Recent read-only audit](https://github.com/pixel375/canadamb/actions/runs/48234406077).
- [x] Brandon/Winnipeg weather and private CanadaMB saved weather preferences live; an Oak Lake lookup passed in production. [On-host verification](https://github.com/pixel375/canadamb/actions/runs/48239750495/job/148083602646).
- [x] Shorter weather panel and Winnipeg default for signed-out CanadaMB visitors are live. BrandonMB stays fixed, and signed-in account choices are unchanged. [Private production audit](https://github.com/pixel375/canadamb/actions/runs/48242780847/job/148094556859).

## 2. Next: selected features with configuration or review gates

- [x] Historical Web Push production status checked before signing setup: installable apps and device-storage schema present; at that checkpoint signing/registration were unavailable. Superseded by the verified OneSignal pilot below. [Read-only production audit](https://github.com/pixel375/canadamb/actions/runs/48242780847/job/148094556859).
- [x] Web Push synthetic signing, opt-in/revocation, and fail-closed sender checks passed with no external sends. [GitHub Actions](https://github.com/pixel375/canadamb/actions/runs/48245087806).
- [x] Web Push signing preparation and controlled OneSignal manual test deployed: v0.9.182 owner attested receipt on both portals; v0.9.185 private owner automatic activity opt-in independently verified live. See [OneSignal pilot](ONESIGNAL_PILOT.md). C10 still open for physical automatic delivery, click and revocation. General member delivery verified enabled in .190 under both password gates (49100264096).
- [x] In-gate real estate: listing-specific messaging is live for opted-in advertisers. Chromium verified opt-in, same-portal compose, cross-portal conversation, mobile fit, no private detail exposure and retained history after opt-out; no real test messages. [Browser](https://github.com/pixel375/canadamb/actions/runs/48358651842), [private deployment](https://github.com/pixel375/canadamb/actions/runs/48361323291).
- [ ] Public real estate: keep the password gate. Final Manitoba scope, paid/off-platform arrangements, legal disclosures, actual operator procedures and separate public opening approval remain; the free private portal does not certify regulatory compliance.
- [x] Reconciled the legacy feature stack on December 10. No bulk merge; document genuine gaps separately. See branch disposition below.


### December 10 branch disposition

Reviewed 16 legacy feature/fix/foundation refs and 11 open stacked PRs against the last independently verified live main, [`1ccfa478`](https://github.com/pixel375/canadamb/commit/1ccfa478dad994a2c0a04d5afda4e0ca4bc605d4). The 12 legacy feature refs are 1,129–1,130 commits behind and diverged; two fix/foundation refs are already ancestors. Treat diffs as historical proposals, not unapplied release patches.

- Retain current main for profiles and notifications ([#14](https://github.com/pixel375/canadamb/pull/14)), Marketplace photos and seller workflows ([#16](https://github.com/pixel375/canadamb/pull/16)), messages ([#18](https://github.com/pixel375/canadamb/pull/18)), moderation/reports ([#20](https://github.com/pixel375/canadamb/pull/20)), and discussions/events ([#22](https://github.com/pixel375/canadamb/pull/22), [#24](https://github.com/pixel375/canadamb/pull/24)). Main has updated implementations, including scoped reports, linked discussions and the events agenda; this is not a claim that every historical subfeature is identical.
- Retain current main for navigation and Marketplace category browsing ([#29](https://github.com/pixel375/canadamb/pull/29), [#31](https://github.com/pixel375/canadamb/pull/31), [#33](https://github.com/pixel375/canadamb/pull/33)). Main's market controller/view keeps validated location on category, subcategory, and quick-search links; the homepage already has search and module shortcuts. Do not restore the old “Coming later” tile or saved searches.
- Business imports ([#26](https://github.com/pixel375/canadamb/pull/26)): current `businesses:import` already supports pre-reviewed licensed CSV, dry run and staging for review. The old revision registry/identity reconciliation is not in main in that form. Revisit only when an approved source actually requires it; never use the legacy stack as import authority.
- Business team ([#27](https://github.com/pixel375/canadamb/pull/27)): main supports direct owner-managed team roles on existing verified accounts. The proposed invitee acceptance before granting a role is a concrete option for a separate, launch-hardening change; test no access before acceptance, revocation, and protection of historical conversations, without sending new mail by default. The old independent transfer/dispute/branch-change controls are not a prerequisite for getting first-party launch content ready and must not be copied as a block. Keep existing team access and business claims unchanged in this audit.
- Keep the November PWA experiments archived. Current PWA implementation and private browser coverage supersede them; physical-device checks remain open. No branch was merged, closed or deleted.

### Opening content: source review and private staging list

| Area | Starter candidates and approved preparation boundary |
| --- | --- |
| Events | Two genuine drafts to prepare as original fact-only summaries: **Festival du Voyageur**, Winnipeg, Feb 12–21, 2027 ([organizer](https://heho.ca/en/)); **Royal Manitoba Winter Fair**, Brandon, Mar 29–Apr 3, 2027 ([organizer](https://provincialexhibition.com/)). Reconfirm dates and venue before posting. Winnipeg belongs on CanadaMB; scope Brandon to its existing community so both eligible portals can discover it. Use the organizers' links, not copied descriptions, images or logos. |
| Jobs | First-party submission first. [City of Brandon careers](https://www.brandon.ca/city-hall/careers) and [Manitoba government jobs](https://jobsearch.gov.mb.ca/jow/search.action) are source links for manual verification only. Verify employer permission, original application URL and closing date before creating any listing; never submit as the employer or copy a public job board feed without authorization. |
| Business directory | Use the [Brandon Chamber member directory](https://members.brandonchamber.ca/list) to discover candidates, not as a licensed import. Safest opening set is profiles submitted or expressly approved by the businesses. Verify official URL, community and branch identity; never mark a profile claimed or verified on the basis of directory appearance. |
| Locations | Use current verified locations first. For later expansion, review Statistics Canada population centres and census subdivisions separately, retain census year/identifier and attribution, and reconcile with existing IDs. This preparation does not activate or import the separate 2,000+ community backlog. |

**Unpublished editorial drafts (source-checked Dec 10):**

- **Festival du Voyageur** · Winnipeg · Feb 12–21, 2027. A winter festival in Winnipeg. See the [organizer](https://heho.ca/en/) for the program and tickets. CanadaMB scope. Reconfirm site-specific venue and times before posting; no copied text or graphics.
- **Royal Manitoba Winter Fair** · Brandon · Mar 29–Apr 3, 2027 · Keystone Centre. The Royal Manitoba Winter Fair returns to Brandon for six days. Check the [organizer’s event page](https://provincialexhibition.com/rmwf-royal-manitoba-winter-fair/) for schedule and tickets. Use the Brandon community for eligible CanadaMB and BrandonMB views.

Before staging a real record, capture source URL, last-checked date, scope, permission/attribution, intended expiry/recheck, and an existing-record duplicate check. Keep unpublished drafts out of production pending content approval. Do not copy third-party text/photos, contact anyone, import a feed, create synthetic public content, or remove existing records. News stays deferred to ChatGPT Scheduled.

## 3. Launch readiness

- [ ] C13/C14 owner/provider/legal acceptance: final governance candidate reconciles named provider purposes, approved retention review targets, privacy response and evidence/incident procedures without claiming compliance. Verify actual provider region/contract, any required mailing contact and regulatory role. No automated deletion or new consent version.
- Deferred by owner (B13/B16): genuine opening content seeding and news automation/publication. Only separately authorized genuine/licensed submissions or imports; no bulk import or test-record removal. Review currently visible preview content before opening.
- [x] Prepared initial event candidates and a source-rights review for jobs, businesses and geography. No records created or sources approved for copying.
- [x] Both portal desktop/narrow-screen Chromium checks passed, including keyboard navigation, installed worker replacement, offline privacy and recovery. [Browser batch](https://github.com/pixel375/canadamb/actions/runs/48253380587).
- [ ] Native Android/iOS installation and screen-reader acceptance remain separate from Chromium coverage. Reuse automated account, listing, messaging, event, business/job and moderation evidence; do not ask the owner to create fixtures.
- [x] Disposable-runner concurrent smoke and automated SEO checks passed; both live gates and indexing restrictions verified. [Runner evidence](https://github.com/pixel375/canadamb/actions/runs/48246350648/job/148105680217). This is not a production capacity or search-indexing measurement.
- [x] Read-only release audit: no schema blockers, no ready/reserved/retrying/failed queue jobs, and no missing references or truncated scans in inspected media. Scheduler log was 111 seconds old; that is not a new execution proof. [Audit](https://github.com/pixel375/canadamb/actions/runs/48361323291/job/148509725983).
- [x] Established a read-only operational baseline from the Dec 10 deployment and documented a low-noise triage procedure below.
- [ ] Confirm current hosting-account quota and enable ongoing monitoring only within separately reviewed scope. Do not infer capacity from the shared host; no live load test or indexing changes.

### Private-preview operational baseline and triage

At Dec 10 01:11 UTC, the [independent deployment audit](https://github.com/pixel375/canadamb/actions/runs/48446057077/job/148810724842) confirmed exact live `d18656e1` on both sites and unauthenticated HTTP 403 on both. The queue snapshot showed zero ready, delayed, reserved, retryable or failed jobs. Scheduler log age was 108 seconds, with no operational observations. These are a point-in-time receipt, not continuous uptime, proof of cron execution or mail delivery, nor application latency for a signed-in member.

| Signal | Review rule while private |
| --- | --- |
| Password-gated response | Expected 403 from both exact HTTPS hosts with no cookie or credentials. A response that appears to expose content or redirect to another origin warrants immediate review; do not follow redirects or change the gate automatically. |
| Brief network/5xx error | Recheck once after a short interval, away from a known deployment window. Report repeated or multi-host failure, not a single transient runner/host error. Do not generate load or run repeated probes. |
| Queue or scheduler | Review a failed job count, a ready job older than five minutes, or a stale or missing scheduler observation from an authorized aggregate audit. Distinguish unavailable data from zero. Observe only; do not retry jobs or enqueue mail. |
| Performance and limits | Distinguish unauthenticated gate timings, authenticated HTML timings and account resource charts. The historical hPanel handoff is an older account-wide snapshot; obtain current quota/fault evidence before drawing capacity conclusions. Do not publish account metrics or raw logs. |
| Evidence and notification | Record UTC, exact verified SHA where available, the affected site, sanitized status or aggregate fact, and the supporting run. Report the first meaningful change or recovery only. A green parser annotation is not a new uptime, access or capacity measurement. |

This baseline uses existing post-deploy evidence and installs no recurring production job. See the [proposed monitoring cadence, thresholds and incident response](PRIVATE_MONITORING_PROPOSAL.md) for A30/B18; nothing is activated. [Existing operating runbook](LAUNCH_OPERATIONS.md) has the authorized read-only audit and optional protected guest timing procedure.
- [ ] Freeze the exact v0.9.281 candidate when CI, private deployment and independent assessment are verified. Resolve specifically identified legacy manual verification accounts using existing owner-only review. Obtain separate exact-scope public opening approval; both sites stay password-protected. Stop routine development after verified freeze.

Deferred until closer to release: news feeds and their verification. The owner plans to run news through ChatGPT Scheduled. Do not configure, enable, or publish feeds as part of the active checklist.

Deferred: paid ads/checkout, Business Pro, public Move to Manitoba, additional portals, translations and optional promotion. Maintain this checklist with every rollout update: done, in progress, next, and only the specific owner action genuinely needed. Work through GitHub and Actions only; no backup or restore tests as release requirements.

See the [owner’s post-checklist backlog](POST_CHECKLIST_BACKLOG.md) for later location and Marketplace additions.
