# Interface cleanup

Regular feature development is paused until interface QA and live verification are complete.

## Design rules

- Compact, mobile-first pages; prioritize content and primary actions.
- Search and filter disclosures closed by default, open for validation errors where applicable. Keep submitted filter values and scoped destinations.
- Use accessible names for icon-only controls; preserve confirmations for destructive actions and important privacy or publication warnings.
- No production saved searches or search alerts. Keep ordinary bookmarks and legacy records; property search creation is blocked in production, with existing searches still removable.
- Prefer native disclosures rather than hiding essential forms behind JavaScript.

## Verification gate

- Exact current main SHA must pass Verify CanadaMB and Chromium QA before guarded deployment.
- Confirm deployed SHA and both portals through the trusted deployment audit.
- Do not describe a pending or skipped deployment as live.
- Review remaining authenticated management screens visually; manual phone testing is separate from automated browser QA.
