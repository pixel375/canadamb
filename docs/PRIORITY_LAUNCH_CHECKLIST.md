# CanadaMB priority launch checklist

Updated 2026-12-09 (UTC). Start here for the current working order. [Master checklist](../TODO.md) and [launch register](FINALIZATION_CHECKLIST.md) are detail and history, not separate work queues. Checked means verified on the relevant environment; a branch, a passed test and a verified live release are different.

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

- [x] Web Push production status checked: installable apps and device-storage schema are present, but no valid signing configuration is loaded. Registration is unavailable and private preview suppresses the sender. [Read-only production audit](https://github.com/pixel375/canadamb/actions/runs/48242780847/job/148094556859).
- [x] Web Push synthetic signing, opt-in/revocation, and fail-closed sender checks passed with no external sends. [GitHub Actions](https://github.com/pixel375/canadamb/actions/runs/48245087806).
- [ ] Web Push: separately approve signing setup and a controlled, opt-in device delivery test before activation. Keep preview sending disabled.
- [x] In-gate real estate: listing-specific messaging is live for opted-in advertisers. Chromium verified opt-in, same-portal compose, cross-portal conversation, mobile fit, no private detail exposure and retained history after opt-out; no real test messages. [Browser](https://github.com/pixel375/canadamb/actions/runs/48358651842), [private deployment](https://github.com/pixel375/canadamb/actions/runs/48361323291).
- [ ] Public real estate: keep the password gate. Final Manitoba scope, paid/off-platform arrangements, legal disclosures, actual operator procedures and separate public opening approval remain; the free private portal does not certify regulatory compliance.
- [ ] Reconcile the few branch-only legacy changes against the running app; port only a useful, demonstrated gap. Do not merge the old PR stack or revive retired saved searches.

## 3. Launch readiness

- [ ] Final public legal review: verify what mailing contact, if applicable, and provider details need to be published. Confirm retention, evidence holds and request/erasure fulfillment. Private policy and agreed consent are already deployed; automated deletion has not been enabled.
- [ ] Genuine opening content and source rights: Manitoba locations, business listings, local events and jobs. Prepare and review geography against official place records and source licence before any database change. News is deferred; no bulk import or test-record removal is assumed.
- [x] Both portal desktop/narrow-screen Chromium checks passed, including keyboard navigation, installed worker replacement, offline privacy and recovery. [Browser batch](https://github.com/pixel375/canadamb/actions/runs/48253380587).
- [ ] Native Android/iOS installation and screen-reader acceptance remain separate from Chromium coverage. Reuse automated account, listing, messaging, event, business/job and moderation evidence; do not ask the owner to create fixtures.
- [x] Disposable-runner concurrent smoke and automated SEO checks passed; both live gates and indexing restrictions verified. [Runner evidence](https://github.com/pixel375/canadamb/actions/runs/48246350648/job/148105680217). This is not a production capacity or search-indexing measurement.
- [x] Read-only release audit: no schema blockers, no ready/reserved/retrying/failed queue jobs, and no missing references or truncated scans in inspected media. Scheduler log was 111 seconds old; that is not a new execution proof. [Audit](https://github.com/pixel375/canadamb/actions/runs/48361323291/job/148509725983).
- [ ] Production account quota/capacity and ongoing monitoring need a real account baseline. No live load test or indexing changes until explicitly authorized.
- [ ] Freeze verified candidate. Obtain separate approval for opening public browsing, public signup and public indexing. Until then both sites stay password-protected.

Deferred until closer to release: news feeds and their verification. The owner plans to run news through ChatGPT Scheduled. Do not configure, enable, or publish feeds as part of the active checklist.

Deferred: paid ads/checkout, Business Pro, public Move to Manitoba, additional portals, translations and optional promotion. Maintain this checklist with every rollout update: done, in progress, next, and only the specific owner action genuinely needed. Work through GitHub and Actions only; no backup or restore tests as release requirements.

See the [owner’s post-checklist backlog](POST_CHECKLIST_BACKLOG.md) for later location and Marketplace additions.
