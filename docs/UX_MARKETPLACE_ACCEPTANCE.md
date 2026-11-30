# UX and Marketplace acceptance — Section F

## F01 / F02 / F05 / F07
Verify required markers, native errors, server summary links and conditional fields on public, member and admin forms at desktop and mobile widths; verify no hidden fields submit when JavaScript is unavailable. Keep text feedback as well as colour. Check keyboard focus, form errors, light/dark/system, provincial and Brandon branding, signup, posting, browsing, messaging and admin moderation. Keep safety, consent, privacy, irreversible actions and real error guidance. Avoid new competing CTAs. The global CSS and browser tests do not replace physical-device or owner visual acceptance.

## F04
Existing leaf IDs remain stable. Browser form replay protection is session-scoped and bounded to 20 successful receipts; it is not API idempotency or comprehensive spam detection. Test repeat submission and a fresh form for a legitimate second item. New optional detail fields use the existing allowlisted JSON data; test old records with missing attributes, scoped results, saved searches and alerts on both hosts, URL/API filters, category changes, and owner edits. Keep paid promotions, real estate publication and staged saved-search flags unchanged until approved. Review real photos (portrait/landscape, orientation, five files, invalid files, cover changes), seller pages, report/duplicate handling, sold/expired/renewal paths and backup-safe media cleanup. Never delete files from an inventory finding alone.

## F06 — radius decision
Do not activate a radius search in this pass. The B10 official place-name snapshot passed parser rehearsal, but actual reviewed import, boundary/municipality relationships, coordinate completeness and suitability remain unverified. A place centroid is not an item's address, road distance or a municipality boundary. A future optional Manitoba-only approximate straight-line filter must use an explicitly selected canonical community, validated bounded radius and reviewed coordinates, exclude missing/invalid coordinates without silent widening, respect dedicated portal scope, work without precise user location, use bounded indexed queries, and support stable pagination/saved-search semantics. Compare coverage and query performance in disposable tests before adding controls. Continue using current Manitoba location filters.

## Release gate
Require exact SQLite/MariaDB and Chromium CI and independent live deployment receipt. Do not apply proposed migrations or enable saved searches/alerts without K01; real-device and visual acceptance remain manual-last.
