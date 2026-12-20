# Public opening verification

This procedure is read-only. It does not authorize changing the password gate, production configuration, data, migrations, public registration, indexing or delivery. Ordinary releases still use the existing private deployment guard; an already-open environment is **not** accepted by that deployment path.

## Choose the actual opening scope

The owner chooses one cumulative phase:

| Phase | Preview gate | Public registration | Public indexing |
| --- | --- | --- | --- |
| browse | Off | Off | Off |
| signup | Off | On | Off |
| indexing | Off | On | On |

Real estate and property bookmarks are an independent selection; ordinary activity email is another independent selection. Do not infer either selection from the opening of browsing, signup or indexing. Verified identity email is required regardless of these selections. Existing member preferences and private content must be preserved. News polling and commercial checkout remain off.

- Admin → Launch readiness → Public opening check: select the phase and independent scopes, then review current/required settings, blockers, portal-specific content counts and acceptance requirements.
- Command-line equivalent: `php artisan network:public-opening-check --phase=signup --include-property --include-activity-email`. Specify only the scope actually approved; omit each independent switch if it is not selected. The command emits a redacted JSON report and returns failure when a technical check fails. Prospective assessment evaluates only read-only runtime predicates under temporary in-memory target settings, then restores all configuration; it never dispatches a request, message, migration or actual phase change. The sitemap itself remains unavailable (404) during public browse/signup, staging or password-protected preview, even if a preview user has access. This keeps publication of the crawler inventory behind the indexing decision.
- Recorded schema, grants, actual settings and technical checks are distinct from delivery proof, public content acceptance and authorization. Aggregate counts use current visibility; they are not a determination that records are genuine and do not authorize deletion.

## After an independently authorized transition

Repeat the same check with `--active`. On Hostinger, include the existing exact MariaDB database and grant check:

```
php artisan network:deployment-check --hostinger --database --production-database=<confirmed-database> --public-phase=signup --include-property --include-activity-email
```

Use the actual selected phase and scopes. Public-phase verification refuses to run against a still-gated environment, staging, an unspecified database or with a migration-state operation. Without the explicit phase, the existing production guard continues to require private mode.

Check both HTTPS hosts externally, including guest browsing, protected account paths, central and local registration/SSO, robots and same-host sitemap behavior. Confirm actual email and device delivery and owner acceptance independently. Do not expose credentials or record contents in evidence. Keep the password hash configured so emergency reclosure remains possible. If an acceptance or technical check fails, stop the transition and use the separately authorized closure procedure; the verifier itself never writes configuration or activates anything.


## Prepared public identity profile and release handoff

On the exact non-staging production origin, the approved future SMTP profile is independent of the old preview `MAIL_MAILER`. Preview still uses the array default and keeps its existing private SMTP controls. `CANADAMB_PUBLIC_MAILER` defaults to `smtp`; an explicit value of `array` (or any non-SMTP value) pauses ordinary public identity transport. The future sender name is CanadaMB; existing SMTP connection settings and sender address are untouched. Configuration evidence does not establish actual inbox receipt. No public mail is sent by either readiness command.

The normal production preview deployment audit's `network:launch-assessment` now includes a read-only projection of signup with property and ordinary activity email, or it can be requested explicitly with `--opening-projection`. The projection uses the configured future mailer rather than assuming SMTP, restores the in-memory state, and does not authorize opening. `network:public-opening-check` includes nonsecret allowlisted `environment_target` and `emergency_reclosure` assignments; these are plans, not a writer or an activation command.

For the future separately authorized GitHub cutover: require exact main/live SHA, successful prospective assessment and recorded acceptance of the requested phase and independent scopes; serialize with both existing deployment locks, pause cron and gate requests during configuration transition, change only the allowlisted phase assignments, build and check the exact release's configuration before resuming traffic, and verify active-phase database/schema and external both-domain behavior. Preserve all credentials, the password hash, private notification/member controls and data. If a check fails, use the emergency reclosure assignments (preview on, registration/indexing/property/activity email off, deferred features off), rebuild the configuration and externally confirm both gates; do not delete records or revert unrelated private preferences. A distinct guarded phase-transition executor and a normal public-phase-preserving release path remain to be implemented and verified before opening. The existing private-only deployment guard is unchanged; do not bypass it or run a migration-state operation using the read-only public-phase verifier.


## Authorized transition executor (v0.9.278)

The separate **CanadaMB authorized public opening or emergency reclosure** GitHub workflow is manual-dispatch only, on main, with the repository owner as both original and triggering actor. It uses the existing pinned Hostinger environment and exact active release. No push or private deployment dispatches it. For an opening, require current main, all four exact-SHA push suites, a successful guarded deployment, and the fresh prospective and actual runtime checks. The approval receipt must literally match `open:SHA:phase:property:activity_email` (booleans `true` or `false`). Select one cumulative phase at a time: private → browse → signup → indexing. An explicit same-phase scope change is allowed; no jumps, automatic promotion or downgrade. Owner acceptance and the outstanding legacy account disposition must be resolved first. Keep public activation separate from private deployment of this implementation.

The executor takes the existing update and release locks, creates a private shared opening boundary and owned cron pause, enters maintenance, changes only the allowlisted .env assignments, compiles a separate private cache, verifies exact MariaDB/schema and prospective/active phase, then atomically installs the validated cache. It performs no migrations, seeders, provider sends, record changes, data export or restore. Unrelated settings, credentials, passwords and bookmarks are preserved. The application refuses dynamic requests when the boundary is blocked, malformed, expired or disagrees with the actual runtime flags. The temporary trial admits only the fixed anonymous GET/HEAD probe paths, with no cookies, bearer credentials or query parameters, for at most 15 minutes (signed verification and callback routes are blocked), cron stays paused, and an independent GitHub runner checks both HTTPS origins (home, public browsing, registration, real-estate scope, protected routes, local SSO redirect, robots/sitemap and PWA). Only that run can confirm its exact trial, lift the write restriction and resume cron. Actual SSO login, identity mail and device deliveries still need separate owner acceptance; anonymous probing is not delivery proof. If testing fails, the workflow attempts same-receipt recovery to private and checks both password gates. A disconnected or interrupted workflow cannot leave an indefinitely writable unconfirmed public trial; after expiry traffic is blocked, and a separately authorized emergency reclosure is required. No automatic replay of ambiguous SSH commands.

For emergency closure select `action=reclose`, the exact active SHA, `phase=private`, both scopes false and `reclose:SHA:private:false:false`. It does not need green CI or a current-main match, but refuses mismatched active code, unrelated maintenance or foreign pause ownership. It sets the verified private controls, retains the configured gate password and unrelated settings, rebuilds/checks the active cache and verifies both external password gates. If reclosure itself is interrupted, the boundary blocks traffic; rerun a new explicit reclosure after reviewing the specific failure. If a successful confirm is interrupted after it publishes the stable receipt but before removing its pause, the phase is verified but cron may remain paused; do not assume normal delivery until confirmed. An abandoned exact candidate cache can be left privately after interruption; never export it. No data deletion or restoration is required.

The normal private update guard remains private. Ordinary public-mode updates are the separate remaining Pass 2; the stable boundary intentionally refuses runtime scope drift. Do not open until that work and final acceptance are complete.

## Pass 2 — routine releases after opening (v0.9.280)

Normal exact-main auto-deployment requires Verify CanadaMB, desktop Chromium, integrated Chromium and WebKit to pass. The routine workflow reads the stable authorized access boundary and actual cached configuration; it cannot select a new phase or independently enable registration, indexing, property advertising or activity email. A missing boundary only permits the existing private-preview mode. A blocked, expired, trial or inconsistent state refuses deployment.

Public routine updates are deliberately **code-only**. Changes to migrations/seeders/proposed migrations, activation receipts, fixed shared entrypoints, favicon or fixed shared images require separately reviewed maintenance; do not bypass this policy through a manual ordinary dispatch. Public updates compare the exact MariaDB schema/migration-history fingerprint at the old, prepared and activated releases and verify unchanged environment and opening receipt. No migration, seed, feature activation, OAuth key generation, SSO synchronization, or replay is performed. Existing hashed assets may not be overwritten with different bytes. Both origins receive the same release. Preparation happens while the prior release serves requests; the brief cutover pauses cron and writes. Existing ordinary private release behavior is retained.

If a public update fails before attempting to resume, the wrapper may resume the preceding code only when the schema and opening boundary still match and the update owns the pause. No database or user-record rollback occurs. After a resume attempt or uncertain state, do not retry automatically; review the exact active SHA and private release logs. The owner-authorized emergency reclosure can take over a matching code-only maintenance marker and return both sites to private with the ordinary opening executor. Use the actual active SHA, which may differ from main. Reopening still requires exact green main and independent deployment verification.

Independent postdeploy verification checks the authorized scope, both-domain HTTP, guest authorization, registration/robots/sitemap, property visibility and PWA metadata/worker. The existing fifteen-minute monitoring samples all phase policies and selects the matching stable authorization on the host; a phase transition during sampling invalidates that observation. Security findings within either sample are retained; routine availability degradation during maintenance is handled separately. Daily aggregate queue, scheduler and provider monitoring continues after public opening. No new alerts or outbound messages are sent. The scheduled two-sample interval is two minutes.

The disposable release-shell rehearsal exercises all three public phases, mismatched and unfinished authorization refusal, schema-change refusal, and code-only recovery. Exact main CI and the private guarded production deployment must pass before Pass 2 is verified. Actual public production cutover is deferred until owner approval.
