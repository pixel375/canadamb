# CanadaMB: current launch handoff

Start with the [priority checklist](PRIORITY_LAUNCH_CHECKLIST.md). This page separates completed work from choices and external acceptance. Preparation is not permission to open either site.

## Verified in private preview

- CanadaMB.ca and BrandonMB.ca are still password-protected. Public signup, indexing, and public property advertising are off. [Exact access and release audit](https://github.com/pixel375/canadamb/actions/runs/48263423419/job/148163824731).
- Behind the passwords, real registration, email verification, and password recovery are enabled. The owner confirmed recovery worked. The branded SMTP smoke reached the owner's inbox, and both footers show the configured support address. Ordinary activity notification mail is enabled privately; a successful synthetic result is not an independently confirmed live notification receipt.
- Private privacy-request reviews now count each member’s email preferences and delivery records without exposing routing metadata or deleting anything. [Exact private release](https://github.com/pixel375/canadamb/actions/runs/48263423419/job/148163824731).
- Profile photos/privacy, realtor applications/portfolios, business verification, and private property listings/bookmarks are available. Private preview is not authorization for public advertising.
- Weather uses Winnipeg for CanadaMB guests, account weather choices for signed-in members, and fixed Brandon weather on BrandonMB. The shorter panel and live provider checks are recorded in the priority checklist.
- Chromium coverage includes keyboard navigation, narrow screens, worker updates, offline recovery, and no caching of private account pages. Physical Android/iOS and screen-reader acceptance are distinct. [Installed-app verification](https://github.com/pixel375/canadamb/actions/runs/48253380587).
- Scheduler execution was shown by one [controlled queue canary](https://github.com/pixel375/canadamb/actions/runs/47603332229). Disposable-runner load and SEO tests are evidence for those fixtures, not live capacity, continuous monitoring, or search indexing.

## Decisions and acceptance still needed

| Area | What remains |
| --- | --- |
| Operator and policy | Confirm final public operator/contact text, who handles privacy/support, appeals, and moderation. Review the existing draft Terms, Privacy, and Community Rules; decide retention, holds, and a safe fulfillment procedure before promising deletion. The private request review is read-only with respect to member data. |
| Real notification receipt | Use one approved controlled account to confirm an ordinary activity notification arrives. Do not repeat SMTP setup or the already-confirmed recovery test unless something changes or fails. |
| Web Push and devices | Opt-in and fail-closed signing were verified with synthetic devices. Production signing is not configured and sending remains off. Separately approve any signing setup and controlled opt-in delivery. Native install/accessibility testing does not require enabling push. |
| Public property | Keep private preview. Confirm authority, disclosures, photo/consent, how listings are moderated, and how disputes/takedowns are handled before any separately approved public activation. |
| Opening content | Approve genuine local listings, events, and jobs and any source reuse. Do not import or delete records automatically. Leave all news feed work until closer to release; the owner plans to use ChatGPT Scheduled. |
| Operations and access | Agree how to monitor service health and whether to run a bounded production capacity check. Review release-time SEO ownership. Then freeze a candidate and authorize browsing, signup, and indexing separately. |

No backup or restore checks are release prerequisites. Preserve existing archives and do not run destructive operations. No approvals, real sends, public indexing, or opening are implied by this handoff.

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
