# Interface cleanup

Owner accepted the live cleanup and authorized resuming planned development on 2026-12-02. Exact cleanup release c4e2a71f: backend 46954672286 (336 tests / 9,701 assertions on each database), Chromium 46954672063, deployment 46955610311 and independent production audit 143729761403 passed; retention 143729929814 passed. Preserve these design rules during further development.

## Design rules

- Compact, mobile-first pages; prioritize content and primary actions.
- Search and filter disclosures closed by default, open for validation errors where applicable. Keep submitted filter values and scoped destinations.
- Use accessible names for icon-only controls; preserve confirmations for destructive actions and important privacy or publication warnings.
- No production saved searches or search alerts. Keep ordinary bookmarks and legacy records; property search creation is blocked in production, with existing searches still removable.
- Keep a single chronological notification feed, clickable rows, compact discussion actions and private full-resolution chat lightboxes. Automatically approved new content does not generate self-approval alerts. Preserve manual review outcomes and other members' reply notifications.
- Prefer native disclosures rather than hiding essential forms behind JavaScript.

## Verification gate

- Exact current main SHA must pass Verify CanadaMB and Chromium QA before guarded deployment.
- Confirm deployed SHA and both portals through the trusted deployment audit.
- Do not describe a pending or skipped deployment as live.
- Review remaining authenticated management screens visually; manual phone testing is separate from automated browser QA.
