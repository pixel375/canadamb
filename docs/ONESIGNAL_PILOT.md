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
