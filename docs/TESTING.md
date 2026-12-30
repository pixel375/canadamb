# Testing

Run composer install and npm ci, then run vendor/bin/phpunit and npm run build. PHP tests use a private in-memory SQLite database by default. Use an empty disposable database and explicit DB_CONNECTION=mariadb, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD to exercise the same suite against MariaDB. RefreshDatabase migrates fresh. Never point it at production data.

## Browser smoke test

Follow the local setup in README.md. Create a local-only verified account in the disposable test database:

    php artisan tinker --execute 'App\Models\User::factory()->create(["name" => "Browser QA", "email" => "browser-qa@example.test", "role" => "super_admin"]);'

The factory password is password. Use a test-only local server and a fresh browser session. Then:

    npx --yes --package @playwright/cli playwright-cli -s=canadamb open http://canadamb.localhost:8000/ --browser=chrome
    npx --yes --package @playwright/cli playwright-cli -s=canadamb run-code --filename tests/Browser/two-host-smoke.js

The browser check covers both brand identities, separate sessions, appearance persistence, sign-in across the simulated origins, the locked Brandon location, approval and distinct geographic visibility for test listings, same-host mirrored content with independent SEO canonical metadata, the theme preview and network-wide sign-out. Run deploy/smoke.sh separately over site URLs with real HTTPS after setting up and restricting the production origin. Use CANADAMB_SMOKE_MAIN and CANADAMB_SMOKE_LOCAL to point it at local or staging URLs.

The browser fixture needs the new community, events, and jobs modules enabled. A fresh seeded database enables them. When launching Artisan with a temporary DB_DATABASE override, use `php artisan serve --no-reload --host=127.0.0.1 --port=8000` to preserve it in Laravel’s development-server child process.

For staging acceptance, use clearly labelled test records in Brandon and a rural community. Check both detail links and sitemaps. Use a real SMTP test mailbox, submit a form with its CSRF token, reject a cross-origin submission without one, test Vite URLs on both hosts, and remove staging fixtures before launch.


## Permanent update testing

The existing Hostinger staging release mode is the foundation. Use a dedicated HTTPS origin such as `updatetesting.canadamb.ca`. Avoid serving a sandbox from the production origin. Route `https://canadamb.ca/updatetesting` to the sandbox only after its isolation passes acceptance.

1. Allocate a separate site root, repository release directory and private storage. Create a database ending in `_staging` and a database account granted access only to that database. Keep staging and production database URLs, app keys, cookie names, Passport keys, queues, cache storage and media paths distinct. Keep cookie scope host-only, infrastructure credentials in the hosting environment and the storage disk local. Leave the staging worker and host scheduler disabled.
2. In the staging environment set `CANADAMB_STAGING=true`, the exact staging `APP_URL`, `APP_DEBUG=false` and a secure session cookie. Install the authorized preview password hash through protected hosting configuration. Keep real integrations unconfigured and enabled only where a disposable test transport exists. Use the existing guarded staging deployment and its named-database check. Web requests retain the password gate and noindex. The staging session uses a distinct cookie, app installation and root workers are disabled, and staging mail uses the array transport.
3. Start with synthetic verified member, business and administrator accounts. Prepare the empty staging database with the existing migration and seed commands. In that database, set the central site's domain to the staging hostname, disable any seeded child portal until it has an isolated hostname, and run the existing `network:sync-sso` command with staging-only keys. Verify that the sandbox database contains only the intended host configuration before activation. Verify production account credentials and storage paths are absent. Test member activity, business/claim flows and admin changes. Verify the production hosts and persisted content after sandbox writes, plus anonymous sandbox HTTP 403 and all-disallow robots. Use fake mail and no real provider delivery.
4. For a later refresh, export explicitly allowlisted published content and public presentation settings only. Review the export before staging import. Exclude users, credentials, messages, reports, IP records, private media, queued work and internal notes. Keep source IDs on mirrored staging rows and update only those rows. Keep synthetic fixtures and local edits outside the refreshed set. Use a manual disposable rehearsal before introducing refresh automation.

The staging origin, database, credentials, public-content refresh and production redirect require hosting setup and separate acceptance. No deployment to a real sandbox or production redirect is part of this pass.
