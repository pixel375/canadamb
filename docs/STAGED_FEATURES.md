# Staged features and migration review

No proposed migration is automatically discovered by ordinary migrate. Read-only inspection is available in Admin → Launch readiness and `php artisan network:staged-features`. A configured flag with missing/unrecorded schema or an unmet dependency fails deployment database validation. The inventory checks migration history, required columns on every proposed table, selected unique/primary keys, conversation listing nullability and dependencies. It is not a full foreign-key, data integrity, type or operator-acceptance audit.

Review batches in dependency order:

| Proposed migration | Scope | Approval considerations |
| --- | --- | --- |
| 000001–000002 | Commercial planning and test ledger | Financial retention, sandbox only, independent review |
| 000003–000004 | Content reports and event discussion links | Moderation and privacy; linked lifecycle |
| 000005–000007 | Business invitations, disputes, branch/contact changes | Ownership evidence and consent; no forced takeover |
| 000008 | Saved job searches | Opt-in, portal scope and personal data |
| 000009 | Conversation alteration | Review nullable foreign key, existing chat integrity, rollback; never drop inquiry history |
| 000010 | Private photos and inquiry settings | Private media backups, orphan inventory, report access; consent |
| 000011 | Privacy request intake | Staff, response procedure and fulfillment; not deletion execution |
| 000012 | Notification preferences | Existing history and follows preserved |
| 000013 | News candidate reviews | Editorial rights, retention and no auto-publication |
| 000014 | Saved Marketplace searches | Portal scope, data export and privacy |
| 000015 | Registration community | Explicit public community consent, fixed local registration scope, legacy accounts remain unknown, export and central verification checks |
| 000016 | Comment replies | Immutable same-thread parent edge; hidden parent content never quoted; direct notification deduplication and preference checks |
| 000026 | Member access restrictions | Super-admin-only, confirmed password and version; never delete content; review appeals and recovery before activation |

For each approved batch: freeze the reviewed commit, rehearse schema changes on disposable SQLite and MariaDB, inspect rollback and populated-data preservation, capture verified production database and private storage backups, review the exact migration diff, and use the existing guarded release process only with explicit database approval. Preserve prelaunch allowlist, suppressed outbound mail and polling, and registration controls. Keep feature flags off until the exact recorded schema, postdeployment checks and operational acceptance are confirmed. Test all active portals and real devices separately.

Do not use migrate:fresh, direct cascades, destructive rollback, or unreviewed seeders on production. See PRIVACY_RETENTION.md and COMMERCIAL_SCHEMA_REVIEW.md for special considerations. Recurring event submissions use a separate default-off switch and existing event schema.

| 000027 | Marketplace saved-search alerts | Optional per-search in-site match tracking, existing searches opt out; no email/push or scheduled delivery |

Marketplace alert activation: review migration 000027 alongside 000014, enable CANADAMB_MARKETPLACE_SEARCH_ALERTS only after schema and saved-search activation. Existing searches remain opted out. A member can enable or pause per search, see new visible matching listings (not their own), and mark matches checked through the displayed cutoff. Items published at or after that second remain new until a later check. Filtering uses the saved portal rather than a temporary location preference; exports include the member's opt-in and checked timestamp. No email, push, background scans, or unread-badge inflation. Test expiry, moderation, scope, same-second publications, and flag-off before acceptance.
