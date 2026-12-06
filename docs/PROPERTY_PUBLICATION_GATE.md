# Manitoba property publication gate (G01–G04)

Status: preliminary engineering and regulatory-source review, 2026-11-30. Not legal advice, registration verification, permission to advertise or a production activation decision. Keep both property publication and saved discovery flags off.

## Official sources to recheck before launch

- Manitoba [Real Estate Services Act, C.C.S.M. c. R21](https://web2.gov.mb.ca/laws/statutes/ccsm/r021.php), particularly sections 3–4 (registration and exemptions) and 35–37 (advertising, authority and misleading advertising).
- Manitoba [Real Estate Services Regulation, M.R. 84/2021](https://web2.gov.mb.ca/laws/regs/current/084-2021.php?lang=en), including section 1.4 own-account provisions. Review actual frequency, remuneration, activity and seller/lessor role; do not assume all owners are exempt.
- [Manitoba Financial Services Agency](https://themfsa.ca/real-estate/) ([registration search](https://themfsa.ca/securities/registration/search-registration/), [notices and policies](https://themfsa.ca/real-estate/notices-policies-directives/)): confirm applicable registration and verify brokerage/individual status using current official resources.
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

## Review pass, 2026-11-30

Rechecked current Act sections 35–37 and regulation 1.4 against official consolidated text. Section 36 requires consent for registrant advertising; written documented consent is CanadaMB's proposed evidence policy, not a claim that section 36 expressly requires writing in every case. Regulation 1.4 distinguishes isolated non-remunerated own-account sales from recurring trades and sets separate leasing/remuneration conditions. Confirm applicability before any real advertising. Brokerage identification must remain visible on cards, details and related results where applicable. Review versions include the last lifecycle audit identity so same-second withdrawal and resubmission cannot reuse a stale review token; only the most recent matching declaration qualifies. Existing declaration fingerprints remain compatible. No schema activation.

## Owner scope decision — 2026-12-05 Winnipeg

Public real estate listings selected for initial launch preparation, not activation. This makes RE-01–07 mandatory for the chosen scope. Paid promotions, checkout, commissions and commercial delivery deferred. Preserve current private drafts, reviewed snapshots and photo safeguards. Confirm advertiser roles, legal obligations and policy before implementing final publication/renewal/revocation write paths; no new public property flag, records, schema or payments authorized. See CURRENT_LAUNCH_HANDOFF.md. Earlier references to optional/post-launch property scope are superseded.

## Stage 2 advertiser scope — 2026-12-05 Winnipeg

Owner selects both sale and rental, private owners/landlords and registered professionals subject to law/verification. Rechecked consolidated Act 35–37 and Regulation 1.4 at official URLs; confirm individual eligibility, exact platform role, brokerage disclosures and written authority evidence policy. Neutral classifieds without deposit handling, negotiation, commissions or representation is a proposal pending confirmation, not a legal exemption. Draft lifecycle and retention proposals in LAUNCH_POLICY_DRAFTS.md; actual publication/renewal/revocation still unimplemented and flag off. No real evidence collection or publication authorized.

## Owner-directed revision — 2026-12-05 Winnipeg

Mandatory manual review of every listing is superseded by default automatic publication after legal/authority/media/privacy checks, admin-selectable manual moderation. Agent profiles and business ownership claims always need independent verification. Existing read gate remains unchanged until a separately reviewed snapshot provenance/lifecycle and agent eligibility dependency are implemented. See PROFESSIONAL_PROFILES_PLAN.md. No public exposure or migration authorized.


## Professional profiles pass 5a — v0.9.86

Exact v0.9.85 662ab867 backend 47613932779 / 145969645952, desktop 47613932723, integrated browser 47613932761, deployment 47614500739 all green; independent audit 145971710899 verified live 2026-12-06 05:45:37 UTC, PWA 145971710785 and retention 145971773479 passed. Stage agent property association schema, approval generation rotation on changes/revocation/lapsed recheck, verified professional ad gate across existing public snapshot paths, agent detail card and scoped active/sold profile sections with independent privacy switches. Sold transition only for owner/currently visible professional sale, explicit confirmation and optional authority declaration for limited type/community/reported date display, no prices/photos/addresses in sold history, no inference from expiry. New binding helper for future publication writer, no actual publication creation or automatic approval mode yet; sold history can be hidden via profile privacy, per-item withdrawal/recovery and sold management acceptance remain follow-up. Tighten existing brokerage-only fixture to fail closed; add disposable association/visibility/sold regression. New flags false and migrations review-only; no production schema, settings, public opening or outbound sends. Next verify and proceed with publication lifecycle and moderation policy. Registry validity and authority/legal requirements remain prelaunch blockers, reported sold is not verified transaction evidence. Future writer must bind/rotate in same locked transaction and preserve or explicitly retire historical association on republish; no legacy synthetic approvals.
