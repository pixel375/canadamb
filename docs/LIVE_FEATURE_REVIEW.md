# CanadaMB — live availability review (2026-12-03)

Owner reports implemented features not visible. Prioritize actual member/admin controls over new feature development. Keep both portals password-protected; no public registration/indexing, external messages or payments. The owner confirmed the site announcement banner works. Baseline exact cff2634e, three push workflows 47167241270, 47167241147, 47167241563 succeeded, deployment 47168491213 all five jobs green, audit 144475987933 confirms exact SHA, Other/Rural active, no staged blockers. The actual live registration mode is **password-protected testing enabled**, public registration switch off. Do not confuse the two.

## Evidence standard
- Configured flag, recorded schema and dependency readiness, actual runtime guards, portal module settings, role/record eligibility, rendered control, authenticated owner acceptance are distinct.
- Read-only feature availability report now included in network:launch-assessment and independent production audits. Reports only flags, operational module states, non-secret readiness and banner counts; no content, account IDs, passwords, key material, private records or writes. No claim of authenticated production UI testing from configuration.
- A disabled module may be an intentional owner setting; record before changing it. Do not re-enable retired saved searches, alerts, incomplete public property publication, live payments, unsolicited broadcasts or external sends.
- Existing configuration and schema remain unchanged by this pass. Next read actual live report from exact successful deployment.

## Review sequence and outstanding acceptance
| Sections | Review target | Current status |
| --- | --- | --- |
| A/B | signup, profile, SSO, communities, local scope, admin queue | Other/Rural deployed and admin navigation added; A/B full authenticated controls and actual signup/SSO acceptance pending |
| C/E | specific-comment replies, linked events, recurring dates, direct/inquiry messaging, photo/text uploads, archive | Integrated profile enabled; compare actual runtime guards and render controls on both hosts next |
| D/J | notifications, preferences, reports, restrictions, announcements, admin navigation | Banner owner-confirmed; member broadcast sending and external push remain separately gated; review admin roles and hidden navigation |
| F/H | Marketplace, business claims/access/media/branches, employer jobs and bookmarks | Review module overrides, role and record states, missing links; saved searches intentionally retired |
| G/I/N | private property drafts, news candidate tools, commercial planning | Separate incomplete public listing/payment/external polling prerequisites; do not imply public availability |
| K/L/M | approved schema/flags, PWA, local utilities, operations and launch | Schema installed; weather disabled, support unconfigured, physical acceptance and operational prerequisites separate |
| O | Move to Manitoba | Private editorial standby per owner; do not expand research or publish during visibility review |

Mark each existing master item only when appropriate evidence is captured. Old TODO remaining text about unapplied 000015/000016/000010 etc. is historical, not current live truth; reconcile individually rather than bulk checking incomplete manual/legal gates.

## Pass 02 — diagnostic fixture repair and C/E source audit

Backend 47169551864 / job 144478827798 ran 367 tests: 15 errors and 12 failures downstream, all consistent with missing shared location/site fixtures after the new FeatureAvailabilityTest manually seeded within RefreshDatabase's transaction rather than setting the established $seed = true baseline. The diagnostic test itself passed; no production failure inferred. Correct test seeding convention and rerun both engines before deploying. Source inspection: per-comment Reply links require enabled schema, verified member, unlocked approved discussion; photo/text attachment controls require enabled schema and a writable conversation; direct compose requires recipient opt-in (both default false), verified members, restriction and blocking checks. Preferences are under account settings. No automatic opt-in or weakening of permissions. Next add targeted fully enabled browser acceptance and improve discoverability only where necessary; actual production report pending.

## Pass 03 — actual production availability and C/E controls

Exact 1d5169fb all three CI workflows 47170053947 / 47170053778 / 47170054178 passed, production deployment 47171361918 all five jobs succeeded. Independent audit 144486136902 returned actual availability: both activation receipts true, approved_profile_flags_off=[] and retired_flags_on=[]; all six operational modules enabled on both active portals. Runtime signup, Other/Rural, comment replies, direct messaging, photo/text attachments, business media and commercial planning true. Both portals have PWA install true and one active banner; weather off, push registration/delivery unavailable, VAPID absent, announcement member broadcast and push sender prelaunch-blocked, mail non-delivering, public property advertising and checkout disabled, news polling off. Protected registration allowed, public registration off. This resolves the configuration question, not authenticated production UI acceptance. Added compact inbox settings shortcut to anchored direct messaging preferences and feature-enabled browser assertions for per-comment selection/cancel, visible photo/text controls, optional message, attachment clear and independent opt-in at 390/1440 px. Test workflow uses disposable SQLite fixtures only; no live opt-in, sending or schema change. New CI pending. Continue C/E both-host acceptance after verifying.

## Pass 04 — attachment-only browser assertion correction

Exact e2c38f76 dedicated browser run 47172149753/job 144488108504 passed Other/Rural and reached the C/E test at 390px: reply select/cancel, inbox shortcut, photo and document icon visibility all executed before the failure. The test incorrectly expected the empty body to be optional before any file was selected. Existing app.js deliberately sets body.required = !file; leave application behavior unchanged. Correct the test to verify empty-message rejection, optional text with selected document or photo, mutually exclusive files, and restored required text after removing the attachment. No real message sent. Rerun exact CI before extending cross-host checks. Last independently verified live 1d5169fb.

## Other/Custom owner revision

04869899 passed all three CI workflows (47172606634, 47172606373, 47172606512) and live deployment 47173643681. Owner replaces approval-based Other/Rural with immediately usable, hidden Other/Custom entries, automatic capitalization, promotion-only admin and all selectors/filters. Implement core first with existing schema and guarded scoped use; extend filter coverage and tests in the same development batch. Never change public registration or content moderation policy. Existing prior pending references need separate reconciliation. New commit not live until verified.

## Pass 05 — Other/Custom closure and D/J notification review

Exact 39cd7bb6 all three CI workflows 47185277567 / 47185277663 / 47185277576 passed; production deployment 47186218887 all five jobs green, independent audit 144539475278 and retention 144539633791 succeeded. Additional numeric owner/admin filters and consent-based legacy signup self-service verified; Other/Custom development batch technically closed, owner live acceptance still recommended. Resumed D/J: member notification preference UI was below potentially long feeds and the word announcements could be confused with site banners. Move collapsed preferences above feed, distinguish member notifications from site announcements, link banner admin directly from notification centre. Preserve all device removal controls and independent broadcast consent; no external sends or new feature activation. Dedicated browser adds notification preferences, owner notifications, broadcast preview and device registry flags with delivery explicitly off and tests persistence and retired search absence at 390/1440. Next verify CI and deployment, then review administration role-specific navigation and reports. Authenticated production UI not independently accessed.

## Urgent search/history recovery

Owner screenshots after successful 158889b1 deployment 47189609624: custom incomplete name 422; raw worker JavaScript on empty search; stale conditional field on Back. Confirmed raw abort(422) and missing history synchronization; unsafe previous-URL tracking is a plausible mechanism for worker redirect, not proven from production logs. Safe same-page HTML GET validation recovery across public and account/admin search routes, preserve custom selection and typed value; JSON/API errors and permissions unchanged. PWA resources sessionless with global preview gate unchanged; document-only session previous URL tracking excludes background assets. Calendar month/day mismatch corrected. Regression tests cover real mobile form, back restoration, active service worker, invalid and blank searches. Fresh CI and production confirmation required before resuming admin review.

## Deep stability pass 01

Initial hotfix 97c1544b blocked by CI. Session-lock resolver and nested Blade compilation caused 500s in disposable fixtures; corrected both. Added secondary-error recovery preservation, excessive page-number guard, malformed-array and local portal regressions. Existing calendar export test now distinguishes recoverable browser navigation from JSON validation errors. No deployment or authenticated live acceptance claim. Next inspect exact CI and continue deeper route/form testing.

## Deep stability pass 02

Exact b73fd68e: standard browser 47192743613 and dedicated browser 47192743966 passed; dedicated logs explicitly confirm actual mobile invalid-name/empty-search/Back recovery and active service-worker navigation. Backend 47192744085/job 144562406444 ran 371 tests, 10340 assertions, two failures (both follow-up HTML requests missing flashed custom input and errors). The original redirect assertions passed; browser retains flash state. Correct feature tests to carry the actual session ID in the cookie when following redirects, using existing SSO test convention, and assert flashed input before follow-up. No runtime changes; hypothesis must be confirmed by fresh CI. Last verified live remains 158889b1. Do not bypass CI. Once deployed, continue malformed inputs, expired sessions, duplicate submissions and authentication audit.
