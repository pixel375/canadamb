# Forums and events implementation plan

1. Test location validation, draft visibility, moderator permissions, same-host mirrored details and SEO canonical metadata, reply notifications and Canadian daylight-saving behavior through HTTP.
2. Store forum threads, approved replies, following, and read state in the shared database. Use central moderation with explicit actions.
3. Build local event submissions, Manitoba timezone validation, event calendars and detail pages. Use the same central moderation and location lookup.
4. Publish module controls in the existing settings UI and add recent activity to the location-aware homepage.
5. Verify SQLite and MariaDB migrations, web routes, view compilation and full test suites.

## Section C acceptance before activation

- On disposable SQLite/MariaDB with staged reply-link, event-date-only, event-discussion, recurrence and series-identity flags enabled, verify both hosts; reply to own and other members' approved comments, invalid/hidden parents, duplicate parent-specific replies, notifications, pagination and mobile composer cancellation.
- Submit timed and date-only events, including DST boundary rejection, inclusive last day and optional end; validate local scope and independently moderate the discussion and event. Check same-host links, cancelled/pending/rejected records, series export, date shift and all-or-nothing batch changes. Do not enable production flags merely to test.
- Recheck organizer-sourced candidates in docs/LOCAL_EVENT_SOURCES.md just before launch. Submit original factual summaries through an authorized editor account with normal moderation. No fabricated organizer accounts, stale seed records or test fixtures in production.
- Keep optional photos, reactions, mentions and separate event bookmarks/reminders deferred unless actual member needs justify the additional controls. Current follow notifications, trending, event calendar/export, and reply functionality provide the simple core experience. Review moderation scope and reminders with J/D respectively.

Closeout checks: event calendar day-to-month navigation uses the selected date's month, local event list/export ignores foreign or malformed location query parameters, provincial requests still validate selectable Manitoba slugs. Owners can withdraw a linked discussion only after its event is cancelled or withdrawn, preserving historical notices until then. Existing independent moderation and event-only fallback are intentional. Section D next after exact CI/live verification; staged acceptance and fresh editorial content are still outstanding.
