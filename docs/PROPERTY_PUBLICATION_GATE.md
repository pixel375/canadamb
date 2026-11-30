# Manitoba property publication gate (G01–G04)

Status: preliminary engineering and regulatory-source review, 2026-11-30. Not legal advice, registration verification, permission to advertise or a production activation decision. Keep both property publication and saved discovery flags off.

## Official sources to recheck before launch

- Manitoba [Real Estate Services Act, C.C.S.M. c. R21](https://web2.gov.mb.ca/laws/statutes/ccsm/r021.php), particularly sections 3–4 (registration and exemptions) and 35–37 (advertising, authority and misleading advertising).
- Manitoba [Real Estate Services Regulation, M.R. 84/2021](https://web2.gov.mb.ca/laws/regs/current/_pdf-regs.php?reg=84/2021), including section 1.4 own-account provisions. Review actual frequency, remuneration, activity and seller/lessor role; do not assume all owners are exempt.
- [Manitoba Financial Services Agency](https://mbfinancialservicesagency.ca/): confirm applicable registration and verify brokerage/individual status using current official resources.
- Manitoba [Human Rights Code](https://web2.gov.mb.ca/laws/statutes/ccsm/h175.php), sections 16–17 (tenancy and purchase of real property). Review rental and sale content for discriminatory conditions and prohibited advertising.
- [Residential Tenancies Branch](https://www.gov.mb.ca/cca/rtb/): confirm relevant rental advertising, deposits, tenancy and dispute requirements.

## Decision and operational acceptance

1. Obtain written assessment of CanadaMB's actual role: neutral classified advertising versus regulated real estate services, referrals, representation, negotiation, remuneration or lead generation. Confirm obligations for owner, agent, brokerage and other advertiser categories. No inference that a neutral website is automatically exempt.
2. Verify authority for each advertisement: written owner consent or valid agent authority, named parties, scope, duration, permitted photos/content, withdrawal method, evidence reference and review date. A member declaration is not verification. Keep evidence in approved restricted storage, not a public listing or unrestricted upload.
3. Verify any required Manitoba registration and brokerage relationship; obtain approved displayed name, brokerage and other mandatory disclosures. Recheck when registration, brokerage, content or authority changes. Do not publish a non-registrant depiction or name where prohibited.
4. Approve public copy independently of the private draft. Check sale/rent terms and factual claims, fair-housing compliance, fraud signals, photos and image rights. Do not expose exact private address, legal description, personal contact information, documents, metadata or authority/registration references. Decide whether any precise location or approved contact method is necessary and authorized.
5. Approve duration and re-review/renewal rules, expiry and immediate takedown procedure, report handling, ownership disputes, review conflicts, retention/archival, backup restoration and deletion requests. Do not assume Marketplace's 30/7-day policy applies to property advertising.
6. Only after the above decisions: implement/approve the final independent publication, renewal and revocation write paths, transactional status transitions, audit and reviewer safeguards. Rehearse migrations and rollback with populated disposable DBs; check backups and storage; authorize flags explicitly. Test live behavior under private prelaunch before launch. Never insert synthetic approvals into production.

## Prepared source

Private owner submission, revision-bound declaration, locked reviewer authorization, reviewed snapshot schema (000028), separate photo allowlist with exact image/thumbnail digests, expiry/revocation read gate, scoped listing/detail/gallery/sitemap paths, public cards, filters and related approved records. Saved discovery proposal 000029: portal/member-owned bookmarks and filters; unavailable listings expose no private data; no automated delivery. Approval reference fields remain private. No publishing, renewal, revocation or public seller-contact write endpoint is implemented by this pass. Public exposure must remain blocked until the legal/operational decision and remaining implementation are approved.

Map discovery deferred until reviewed Manitoba coordinate coverage (B10) and privacy acceptance. Commercial plans/promotions (G04) deferred per owner core-launch scope; no transactions, payments, commissions or lead capture. Complete physical gallery/keyboard/mobile acceptance in the manual-last queue.
