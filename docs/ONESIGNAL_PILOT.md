# OneSignal managed Web Push evaluation — owner-directed, private pilot only

December 12, 2026. The owner favours switching to OneSignal if it improves notification reliability. OneSignal is the preferred managed candidate because of delivery/subscription operations, not demonstrated higher physical receipt rates on these portals. Existing direct VAPID remains the working comparison and recovery path until a controlled pilot passes. No third-party SDK, external account, data transfer, subscription change, provider activation or real send is authorized by this preparation alone. Preserve both private gates.

## Vendor references and commercial boundary

- https://documentation.onesignal.com/docs/en/web-sdk-setup — separate app configuration per exact origin; no automatic permission prompt or welcome broadcast.
- https://documentation.onesignal.com/docs/en/onesignal-service-worker — dedicated stable worker scope such as /push/onesignal/ rather than replacing the root PWA worker. The narrowly scoped worker must be accessible without auth; do not exempt application pages, account endpoints, root worker or arbitrary folders. Review exact public exception and CSP before enabling.
- https://documentation.onesignal.com/docs/en/identity-verification — web SDK supports server-signed JWT identity verification. Require verification before linking authenticated identities; pseudonymous site-specific alias, no email, message bodies, personal profile attributes or marketing tags. Review actual JWT key/claims and opt-out/logout lifecycle before implementation. No secrets in the repository.
- https://documentation.onesignal.com/docs/en/confirmed-delivery — provider acceptance is not device receipt; confirmed receipt paid-only and Safari web push excluded.
- https://onesignal.com/pricing — as checked Dec 12, free web push up to 10,000 subscribers per send, paid Growth starts at US$19/month plus web subscriber charge. Free pilot only; no paid subscription authorized.

## Implementation sequence

1. Keep exact private release and finish corrected direct owner test receiver CI. Establish real-device baseline on the same Android browser/install: opt in, one test, observe display, open and revoke. No ordinary sender activation.
2. Owner creates one organization and two Web apps for https://canadamb.ca and https://brandonmb.ca; no account sharing or API keys in chat or public GitHub. Disable prompts, welcome and campaigns. Securely configure app IDs and credentials only when the actual setup and provider/privacy terms are approved.
3. Implement default-off per-origin managed provider option. Separate narrow worker path, preserve root worker network-only offline behavior and PWA identities, review CSP and exact public worker exception. No SDK on guest pages or before explicit informed opt-in. Avoid automatic SDK telemetry until provider review. Keep account/device ownership authoritative in CanadaMB; use verified scoped identity and authorized subscription binding; ensure logout, account change, restriction, unsubscribe and deletion prevent stale targeted sends.
4. Provide server-side API transport with fixed provider endpoint, bounded timeout, idempotency, per-origin targeting of only authorized device(s), sanitized status. No user content, raw endpoints, tokens or private logs. Existing email and in-site notifications unchanged. No duplicate direct/managed sends or replay of historical activity.
5. Test on synthetic accounts using SQLite/MariaDB and both browser suites; test private gate exceptions, SDK isolation, cross-account identity, denied permission, key/credential failures, rate limits, provider outages, rollback and revocation. Actual pilot only with explicit owner-device opt-in and one controlled test per provider/portal. Compare receipt and notification click, including URL bar behavior; paid analytics not necessary for physical acceptance. No claim of higher delivery reliability without evidence.
6. Only after verified pilot and updated privacy disclosures, choose managed delivery or retain direct VAPID. No automatic provider switch or paid plan. Ordinary activity sending remains separately guarded until launch acceptance.

## Current direct receiver correction

v0.9.177 backend run 49052325946 failed only two new test assertions: Cache-Control directives were in framework-normalized order; the added requests reached the existing owner test rate limit. v0.9.178 corrects the fixtures to verify normalized private/no-store and explicitly assert 429 followed by revoked-device 404 after the test clock advances. No application guard or rate limit changes. Require exact fresh CI and private deployment before device retest.


## v0.9.179 worker and identity preparation

Owner supplied both public application IDs and identical vendor worker packages. Exact .178 CI and guarded deployment 49055026449 passed. Commit one shared vendor worker source under resources, exposed by exact GET/HEAD route on the two configured hosts only, with no-store, noindex and /push/onesignal/ scope. Root PWA worker and all application routes remain password protected; no broad folder or legacy updater exception. Extend independent external PWA audit to compare script bytes and scope and deny neighboring paths. Typical Site dashboard supplies path/scope. No page SDK, browser registration, send, account linking, data transfer or provider activation is performed.

Stage ES256 identity signing with distinct public app IDs and separate base64 PEM secrets, short-lived per-portal pseudonyms, and default hard-off private pilot flag. No HTTP token endpoint or caller yet. Identity keys must be generated in each OneSignal app's Settings > Keys & IDs > Identity Verification; do not enable enforcement until the server endpoint and SDK login are prepared and verified. App API credentials are separate. Do not share either private key in chat or repository content. Next work: secure secret intake via existing protected admin/deployment mechanism, consent-bound SDK/ownership/revocation implementation, scoped send test and actual physical receipt. No paid plan, migration, duplicate send or public opening.

## v0.9.180 credential intake

Private super-admin-only /admin/onesignal on CanadaMB: exact portal selection, both keys together, current password confirmation, CSRF/throttle and stale form check. Encrypted 0600 file in shared private storage, atomic per-app replace/remove, no secret echo or session flash, no provider calls. UI only available with private pilot off and preview/public signup/index flags safe. Local format validation is not provider authentication. Existing direct VAPID and PWA unchanged. No SDK, sending, pilot activation or new migrations. After verified deployment, enter each portal's own PEM and app API key here, with enforcement off. Next batch implements controlled binding and delivery; do not use dashboard broadcasts. Prior .179 activation and external worker audit passed, independent SSH audit timed out; failed-job retry initiated.

## v0.9.181 owner-only controlled test

Owner confirmed both credential pairs saved. .180 exact CI and private deployment 49059769684 passed. New manual owner test on each portal at /account/notifications/onesignal, linked from the credential admin and owner notifications. Enable Token Identity Verification at provider only after this release is deployed and verified; explicitly confirm enforcement and consent on the test page. SDK loaded only after explicit owner consent, signed alias login before opt-in, separate browser permission gesture. Token user lookup uses Bearer JWT per current identity docs; send uses app API Key and one verified enabled web subscription ID, fixed generic content, same-origin destination, 300s TTL and one idempotent attempt per ten-minute grant; no retry, segment or replay. Session and credential version binding, current user lock and rate limiting, provider opt-out/logout plus readback on disconnect. Provider receipt is not device display. Closing or logging out leaves no automatic sender; explicit unsubscribe or browser permission removal still required to clean provider registration. No actual SDK execution, provider call, ordinary activity sender, paid service, public activation or migration in CI. Physical receipt and identity enforcement status are owner acceptance; provider switch not yet complete.

### v0.9.182 acceptance fixture refinement

The owner test fixture now explicitly proves the existing two-per-minute throttle, then advances the test clock before the authorized attempt. Prevent mutable consent checkboxes after initiating the test (use disconnect to withdraw), and exclude subscription identifiers from old form input. No rate limit relaxation, provider activation, or extra sends.

## v0.9.183 private owner activity pilot

Both portals' manual receipt owner-attested, exact .182 deployment and audits green. Reuse existing encrypted push_devices and push_delivery_states with os1: namespace, no migration. Explicit per-device messages/activity opt-in via owner page, baseline at enrollment, fresh provider ownership check for each delivery, bounded two devices per minute, generic message, no retries of uncertain sends, stable provider idempotency key. Legacy direct scans exclude managed rows and same-member/site direct rows if managed opt-in exists; no automatic fallback. Existing network-wide logout, restriction and deletion remove local device rows; explicit disconnect first revokes local enrollment, then attempts provider opt-out. Private owner-only scheduler guarded by both preview and public flags; no general member activity sending. Verify exact CI and private deployment, then owner must opt in anew and test new activity, click and revocation. Provider-side deletion/retention is not confirmed by local removal. Privacy overview updated for pilot. No public launch or migration.

### v0.9.184 acceptance and UI completion

Complete managed-device labels and safe legacy test exclusion; stop also removes local opt-in even if provider readback fails. Update credential screen to distinguish owner pilot from general sending, prevent overlapping enroll/disconnect, and add full staged-schema synthetic integration test for per-origin credentials, preferences, encrypted registration, historical baseline, new-only generic delivery, disabled-provider removal, preview flag gating and logout cascade. No new migrations. Private automatic test requires explicit new enrollment; the public sender is still disabled.

### v0.9.185 verification correction

Exact .184 desktop and integrated browser suites passed; backend 49066819745 stopped at Pint with three formatting/import issues (no database test verdict). Apply the reported import and namespace corrections in PushDeviceController, OneSignalActivity and routes/console.php; no logic, schema, guard or rate-limit changes. Provider idempotency reference https://documentation.onesignal.com/reference/idempotent-notification-requests documents RFC 9562 UUID keys retained for 30 days; physical automatic delivery remains unverified. Fresh exact CI and private deployment required.

## December 13 verified OneSignal checkpoint

Exact v0.9.185 2dd6c37cdaac074f0da6061374b682c1434d874f backend/desktop/integrated green; actual guarded deployment 49072588506 attempt 2 completed, independent exact-SHA DB audit 150960134108 and PWA audit 150952872291 passed, both 403 gates intact. Owner-attested C09 ordinary activity email and .182 manual OneSignal notifications on both apps recorded in issue #35. .185 owner-only persistent opt-in and automatic delivery engine available on both sites; no general member delivery. C10 remains partial until actual automatic receipt, click and revocation verified. .186 adds read-only per-portal managed configuration, active device/accepted-state and failed-state aggregates to launch readiness and the existing daily snapshot; no provider calls, personal IDs, credential exposure, schema, schedule or activation changes. Counts are for current local rows, not lifetime delivery totals or proof of physical receipt.

## v0.9.187 owner-approved member rollout

Owner explicitly superseded owner-only activity restriction: password-gated sites should behave as production. Managed delivery available to all verified, unrestricted opted-in members, both portals, including behind the password gate and after separately authorized public launch. No automatic browser permission or provider SDK before user gesture; initial signed-in session prompt, repeated on new login after verification, plus Messages and Notifications toggle. Per-browser account-scoped local recovery handle, status checked against local enrollment, browser permission/worker and provider. Signed member login, explicit consent grant and provider verification before enrollment; server revocation precedes browser/provider opt-out. Generic new activity only, no history replay, no marketing, no direct VAPID fallback. Both password gates unchanged. .186 desktop QA narrow readiness overflow addressed with wrapping and shorter aggregate labels. Exact .187 CI and deployment pending; physical acceptance remains unverified. No migration.

### v0.9.188 verification corrections and subscriber capacity

.187 backend stopped at two Pint issues (blank line and unused import); corrected precisely. Add isolated Chromium source-level regression of first prompt, consent gesture, synchronized toggles, reload status, revoke and blocked permission without external calls. Managed production scans now examine up to 25 due rows with a 30-second start budget, retaining two for isolated owner mode; each provider request retains its bounded timeout. This improves idle-device throughput, not a measured hosting capacity guarantee. A confirmed provider-disabled status immediately revokes the local enrollment. Exact CI/deployment required.

### v0.9.189 narrow readiness layout correction

.187 Chromium still reported /admin/readiness overflow at 320 px. Apply explicit minmax(0,1fr) grid tracks to readiness panels, shrinkable children and stacked narrow rows, without hiding overflow or changing any access/delivery policy. Add class/width-only browser failure diagnostics, no private content. .189 includes the complete owner-approved member rollout. Verify exact CI and deploy.

### v0.9.190 exact browser correction

.189 backend 49098636002 and integrated browser 49098635981 passed. Desktop 49098636024 identified a single .text-link (319px wide, right edge 348px) on /admin/readiness at 320px. The shared text-link class intentionally uses nowrap. Override only inline links within readiness paragraphs to wrap, and shorten the managed settings link. No overflow masking, test relaxation, sender, consent or gate change. All preceding member rollout changes retained. Exact CI and actual guarded deployment required.
