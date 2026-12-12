# CanadaMB: current launch handoff

Start with the [priority checklist](PRIORITY_LAUNCH_CHECKLIST.md). This page separates completed work from choices and external acceptance. Preparation is not permission to open either site.

## Verified in private preview

- CanadaMB.ca and BrandonMB.ca remain password-protected. Public signup, indexing and public property advertising remain off. [December 9 exact access audit](https://github.com/pixel375/canadamb/actions/runs/48361323291/job/148509725983).
- Behind the passwords, real registration, email verification, and password recovery are enabled. The owner confirmed recovery worked. The branded SMTP smoke reached the owner's inbox, and both footers show the configured support address. Ordinary activity notification mail is enabled privately; a successful synthetic result is not an independently confirmed live notification receipt.
- Private privacy-request reviews now count each member’s email preferences and delivery records without exposing routing metadata or deleting anything. [Exact private release](https://github.com/pixel375/canadamb/actions/runs/48263423419/job/148163824731).
- Profile photos/privacy, realtor applications/portfolios, business verification, and private property listings/bookmarks are available. Member signup and posted content use the versioned one-time agreement. Real estate posting and renewal use it too, without removing independent professional approval. Listing-specific advertiser messaging is live behind both gates for accounts accepting direct member messages. Private preview is not authorization for public advertising.
- [Live community, privacy and support pages](https://github.com/pixel375/canadamb/actions/runs/48348974507) include rules, moderation appeals and copyright reports. One operator watches the support inbox and aims for an initial response within five business days. This is not a resolution guarantee or a legal deadline.
- Weather uses Winnipeg for CanadaMB guests, account weather choices for signed-in members, and fixed Brandon weather on BrandonMB. The shorter panel and live provider checks are recorded in the priority checklist.
- Chromium coverage includes keyboard navigation, narrow screens, worker updates, offline recovery, and no caching of private account pages. Physical Android/iOS and screen-reader acceptance are distinct. [Installed-app verification](https://github.com/pixel375/canadamb/actions/runs/48253380587).
- Scheduler execution was shown by one [controlled queue canary](https://github.com/pixel375/canadamb/actions/runs/47603332229). Disposable-runner load and SEO tests are evidence for those fixtures, not live capacity, continuous monitoring, or search indexing.

## Decisions and acceptance still needed

| Area | What remains |
| --- | --- |
| Operator and policy | Private policy and user consent are deployed. Before public opening, verify applicable operator mailing/contact disclosure and provider descriptions; decide retention, evidence holds and how to fulfill access/deletion requests. The private request review does not modify member data. |
| Real notification receipt | Use one approved controlled account to confirm an ordinary activity notification arrives. Do not repeat SMTP setup or the already-confirmed recovery test unless something changes or fails. |
| Web Push and devices | Opt-in and fail-closed signing were verified with synthetic devices. Production signing is not configured and sending remains off. Separately approve any signing setup and controlled opt-in delivery. Native install/accessibility testing does not require enabling push. |
| Public property | Private advertiser contact is live; keep the preview gates. Before separate public approval, confirm Manitoba scope and professional disclosure requirements and review the authority, moderation and takedown procedure. |
| Opening content | Approve genuine local listings, events, and jobs and any source reuse. Do not import or delete records automatically. Leave all news feed work until closer to release; the owner plans to use ChatGPT Scheduled. |
| Operations and access | Agree how to monitor service health and whether to run a bounded production capacity check. Review release-time SEO ownership. Then freeze a candidate and authorize browsing, signup, and indexing separately. |

No backup or restore checks are release prerequisites. Preserve existing archives and do not run destructive operations. No approvals, real sends, public indexing, or opening are implied by this handoff.

See [remaining recommendations and owner decisions](LAUNCH_REMAINING_DECISIONS.md) for the focused handoff, without reopening decisions already made.

## Geography source prep

Use separate Statistics Canada geographies so a municipality's total is not misread as a town's population. The [2021 population-centre table](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810001101) and [2021 census-subdivision table](https://www150.statcan.gc.ca/t1/tbl1/en/tv.action?pid=9810000201) are authoritative starting points for Manitoba place review. Record year, geography type and official identifier, filter cross-border centres to the Manitoba part, and reconcile coextensive places, communities with multiple geographic records and pre-existing CanadaMB location IDs before preparing rows. Preserve existing names and account preferences; don't turn unreviewed regional municipalities into single community options. Keep the [Statistics Canada attribution and licence terms](https://www.statcan.gc.ca/en/terms-conditions/open-licence). The [first 2026 census counts are scheduled for February 10, 2027](https://www.statcan.gc.ca/en/census/census-engagement/community-supporter/posters/indigenous-communities). No location import is part of this reconciliation and the 2,000+ enhancement remains on the post-checklist backlog.

## Opening rehearsal — non-executable review plan

All transitions are separately authorized, first tested on disposable data, and tied to a reviewed SHA and both-domain verification. Do not edit production env or remove password protection based on this file. The existing private deployment workflow is not a public launch procedure.

| Phase | Preview gate | Public registration | Public indexing | Expected external behavior |
| --- | --- | --- | --- | --- |
| Private candidate | On | Off | Off | Both homepages and sensitive routes gated; robots disallow all; public install metadata only. |
| Public browse | Off | Off | Off | Approved public pages available; public registration GET/POST denied; robots disallow all and HTML noindex; account/admin routes still require authorization. |
| Public signup | Off | On | Off | Approved signup and verification flows work; local registration fixes community; signup abuse limits and recovery verified; no indexing. |
| Public indexing | Off | On (if separately approved) | On | Only approved public pages eligible; correct same-host sitemaps/canonical metadata; private/account/admin/profile/filtered pages stay nonindexable or access-controlled. |

The actual launch may omit signup or indexing until separately ready. Test both domains, anonymous/private routes, existing members and local scope, protected media, robots, sitemaps, email delivery and disabled optional features. Verify no accidental mail/push/news delivery. Record gates and exact release after each approved change. On exposure, severe errors, data/authorization regression or unintended external sends, stop opening, restore the approved safe configuration through the reviewed procedure, preserve evidence, and verify both hosts. No automated destructive rollback; database compatibility and rollback approval remain mandatory.

## Older pull requests: don't lose work or merge duplicates

Reviewed against `5ada8c19`. The open PR count is not the number of missing features.

- [#33 scope browsing](https://github.com/pixel375/canadamb/pull/33) has a direct counterpart in `MarketplaceCategoryNavigationTest`. Home/discovery and desktop navigation in [#31](https://github.com/pixel375/canadamb/pull/31) and [#29](https://github.com/pixel375/canadamb/pull/29) have current dedicated coverage (`HomeDiscoveryNavigationTest` and `DesktopNavigationHotfixTest`); assess remaining visual preferences separately rather than replacing current navigation with the old stack.
- [#27 business changes](https://github.com/pixel375/canadamb/pull/27) overlaps current invitation/independent transfer and reviewed branch-change coverage. [#26 bulk imports](https://github.com/pixel375/canadamb/pull/26) is a source-rights decision, not a requirement for manually approved opening content.
- [#24 events](https://github.com/pixel375/canadamb/pull/24) and [#22 discussions](https://github.com/pixel375/canadamb/pull/22) overlap main's linked-event, local agenda, discussion hub, and account edit/review coverage. Current main also has separate tests for moderation, private messaging/attachments, Marketplace seller flows, and account notification preferences: older [#20](https://github.com/pixel375/canadamb/pull/20), [#18](https://github.com/pixel375/canadamb/pull/18), [#16](https://github.com/pixel375/canadamb/pull/16), and [#14](https://github.com/pixel375/canadamb/pull/14) do not by themselves establish missing release work.

This crosswalk is evidence of overlapping behavior, not patch equivalence or authorization to close the PRs. Port a specific, reproduced gap from current main only; do not merge a legacy stack.

## Deferred and historical

Paid ads/checkout, newcomer publication, new portals, translations, and bulk imports are outside the active release checklist. News is deferred as described above. For the original Stage 2 preferences and older engineering evidence, see the [previous handoff](https://github.com/pixel375/canadamb/blob/5ada8c19cdb1b17f32d6f40ff8aa41e47100eb27/docs/CURRENT_LAUNCH_HANDOFF.md#stage-2-owner-revision--2026-12-05-winnipeg) and the [launch policy draft](LAUNCH_POLICY_DRAFTS.md). Those records are not current configuration or launch authorization.


## December 12 current ordered acceptance checkpoint

Last verified live v0.9.171 (6f42744ed81008e91c7bff54f2709c653cb285c3): backend 478 tests and 14,714 assertions on each engine; exact guarded deployment 49021500180 and independent private-access/database audits passed. Web Push provisioning 49020574271 attempt 2 succeeded; ordinary preview sender remains off. No physical push or activity email receipt is claimed. v0.9.172 formatting failed; v0.9.173 contains the exact import-order correction, improved initial monitoring receipt and read-only news packet validation. Verify all exact CI and deployment before advancing. Checklist #35 remains authoritative.

Manual sequence after verified candidate: (1) branding and both-host navigation/registration/SSO and account workflows on real devices; (2) one approved ordinary activity email to an owner-controlled verified recipient and one opted-in device test, followed by revocation; (3) actual hPanel resource charts and private monitoring readiness; (4) representative owner content, privacy/support/moderation and legal acceptance as applicable, with genuine opening content deferred; (5) record exact release and separate owner approval for opening, signup and indexing. Do not mark a physical or operational acceptance complete from synthetic QA. News schedules and publishing remain off; paid advertising and newcomer publication remain deferred.
