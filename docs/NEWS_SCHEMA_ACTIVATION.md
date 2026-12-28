# Guarded News automation schema release

This batch prepares the release guard. The three reviewed migrations stay under `database/news-automation`; ordinary private deployments leave them optional. No approval receipt accompanies this preparation.

| Approved migration | Exact Git blob | Table |
| --- | --- | --- |
| `2026_12_26_000001_create_news_automation_runs.php` | `1f694372c1efead8d5071128394175eaf6042332` | `news_automation_runs` |
| `2026_12_26_000002_create_news_automation_submissions.php` | `b797bf0a6635afb0ff105d45db19b02f286e8bd8` | `news_automation_submissions` |
| `2026_12_26_000003_create_news_article_locations.php` | `4f2399eb84b13bdc2c30e9654960ff96b7feb031` | `news_article_locations` |

Runs store claim identity, lease, scope, review outcome counters and final receipts. Submissions store request identities, input hashes and outcomes with the article reference. The location pivot stores additional selectable communities alongside the existing primary community. The planner checks existing migration history, scope-specific tables, required columns and indexes. It checks source, editorial, revision and candidate-review prerequisites before permitting this batch.

The existing published network revision stores automation settings. `/admin/news/automation` requires the network owner's theme-management permission as well as the existing News editorial route permissions. `/admin/news` remains the editor's source, draft, review and publication interface. The six authenticated endpoints and their inputs are listed in [the integration contract](news-scheduled-task.md). The scoped token, intake approval and separate automatic publication approval are protected hosting values.

## Exact activation after owner approval

1. Confirm the current release SHA with the independent [Hostinger private database and access audit](https://github.com/pixel375/canadamb/actions/workflows/hostinger-postdeploy-audit.yml). Keep both sites in password-protected prelaunch with registration and indexing off. Keep `CANADAMB_NEWS_AUTOMATION_INTAKE_APPROVED` and `CANADAMB_NEWS_AUTOMATION_AUTO_PUBLISH_APPROVED` off.
2. In a fresh reviewed release commit, move exactly the three files above to `database/migrations` with their existing names and bytes. Add `deploy/approved-news-schema-base` containing only the 40-character independently verified live release SHA and a newline. Include this file only for the approved schema release. Keep all other database files unchanged. The receipt resolver checks the fresh exact main commit, and the Hostinger guard compares it to the actual live SHA before entering maintenance.
3. Use normal exact-SHA GitHub Actions verification and the [guarded private deploy](https://github.com/pixel375/canadamb/actions/workflows/hostinger-deploy.yml). The existing maintenance, backup, preflight and migration process applies the three pending migrations. The guarded preflight requires all three tables and history records to be absent and both intake switches off. Stop and reconcile if any News table or history entry is already present. Do not run the optional migrations directly on Hostinger.
4. Verify the independent audit for the exact release. The read-only `network:staged-plan` must show no blockers and `news_automation_schema.state` equal to `recorded`, three migration entries and all three tables present. Confirm both password gates and check the [News automation page](https://canadamb.ca/admin/news/automation) shows intake paused. Keep source rights, authenticated integration acceptance and intake activation as separate owner decisions.
