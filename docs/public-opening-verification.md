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
