# Messaging — activation and acceptance

Section E staged implementation must remain gated until owner approval and the exact release passes both database suites, browser QA, and independent production audit. Do not create production conversations or open genuine member reports as part of development testing.

## E02 — attachments
- Review migration 000010 and 000022, private storage root, file permissions, database and media backups and a disposable restore. Verify actual feature inventory and approved flags separately.
- One JPEG/PNG/WebP up to 4 MB and 16 megapixels, re-encoded WebP; private canonical UUID paths, no symlinks. Maximum 20 photos per sender per rolling day and 100 per conversation. Text documents: UTF-8 .txt only, up to 60,000 bytes; MIME, content and hash checks, maximum 10 per sender per day and 50 per conversation. Never allow executables, archives, Office files or PDFs without separate security design. No malware-free guarantee.
- Confirm participant-only download, no public path, no inline executable rendering, cache/referrer protection, invalid input and quota handling. Verify a failed send leaves no attachment or message behind. Test photo/file picker on real devices.
- Run read-only messages:attachment-inventory --limit=500; truncation is not a clean result. Reconcile missing/orphaned media privately, verify holds and backup coverage; no automatic deletion.

## E03/E11 — conversations
- Review migration 000009/000021 and consent settings. Verify Marketplace, job, business, direct member and separately labeled official administrator threads. Direct and official preferences default off. Business inquiry preference and owner transfer must not authorize unrelated inbox access.
- Verify active verified member and official initiator identity, rate limits, opt-in, block, account suspension/ban (including management flag off), restore, participant-only sync/download, read markers, stale archive versions, new arrivals reopening archives (including Marketplace replies during a temporary extended-messaging feature pause), and both portals. Historical private messages remain available only to authorized active participants. Do not reveal the restriction reason in chat.
- Verify settings and flag-off behavior. Shared business inbox and arbitrary document formats are outside the core scope.

## E04 — reports and privacy
- Review 000003, responsible reviewers, retention/legal policy and support route. Use specifically reported received messages, photos or text attachments only. Separate explicit CSRF-protected pending-report evidence action; revalidate role, verification and restriction, reject participant/reporter conflicts and log access without body or attachment contents. Closed reports cannot reopen evidence via the download endpoint. No blanket inbox browsing or private conversation export.
- Use disposable fixture reports for acceptance; verify outsider and conflicted reviewer denial, direct URL/GET refusal, cache and referrer policies, audit records, duplicate prevention, and closed report behavior. Legal/retention decisions remain with owner.

## E07 — mobile chat
- Verify portrait/landscape Android and iOS installed and browser modes, keyboard opening/closing, safe-area, draft retention, short viewport with attachment picker expanded, Send visibility, focus navigation and history anchor. Browser viewport simulations are not real keyboard acceptance.
- Verify incremental loading failure/retry, unseen-message status, scroll preservation and that blocking disables new sends. Test no-JS server history fallback.

Record exact SHA, workflow IDs, enabled feature set, device/OS/browser and outcome in TODO. Keep prelaunch access, registration, delivery and schema gates unchanged until authorized.
