# Private real-estate launch: publishing and inquiries

Keep CanadaMB and BrandonMB behind their existing password gates. No public setting changes. G01–G03 implementation and synthetic verification only; separate public release decisions remain open.

1. Add acceptance tests for the shared one-time 18+ Terms on property publish, cross-portal rental publication and hidden private address. Confirm the proposed consent gate fails on current code. Preserve normal verified-owner sale and rent auto-publication, current manual overrides and agent profile/authority checks.
2. Extend the existing Terms requirement to enabled publish and renew only; preserve disabled responses and all existing privacy and withdrawal actions. Add a small linked terms notice and explain seller/agent responsibilities where those confirmations are already collected; do not add a duplicate Terms checkbox.
3. Add separate synthetic browser coverage for in-gate buyer/renter contact. Reuse member messaging where possible, respecting membership, preferences, blocks, location scope, current listing visibility and advertiser eligibility. No disclosure of contact or private address, no automatic message. No migration unless a separate scoped change actually needs it.
4. Run existing GitHub Actions backend and integrated browser suites on exact branch and main. Verify actual private deployment and both password gates before marking shipped. Do not create live test records.
